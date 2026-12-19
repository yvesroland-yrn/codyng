import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

import '../config.dart';
import '../storage/cache_store.dart';
import '../storage/secure_store.dart';
import 'api_exception.dart';

/// Client HTTP de l'API CODYNG.
///
/// - Ajoute le jeton Sanctum à chaque requête.
/// - Convertit toutes les erreurs en [ApiException] (messages en français).
/// - Pour les lectures marquées `cache: true`, enregistre la réponse et la
///   ressert hors connexion ; [offlineSince] indique alors la date des données.
class ApiClient {
  ApiClient({
    required this.store,
    required this.cache,
    Dio? dio,
  }) : _dio = dio ?? Dio() {
    _dio.options
      ..connectTimeout = AppConfig.connectTimeout
      ..receiveTimeout = AppConfig.receiveTimeout
      ..headers['Accept'] = 'application/json';
    _dio.interceptors.add(
      InterceptorsWrapper(onRequest: (options, handler) {
        options.baseUrl = '${store.baseUrl}/';
        final token = store.token;
        if (token != null) options.headers['Authorization'] = 'Bearer $token';
        handler.next(options);
      }),
    );
  }

  final SecureStore store;
  final CacheStore cache;
  final Dio _dio;

  /// Appelé lorsque le serveur refuse le jeton (session expirée ou compte désactivé).
  VoidCallback? onUnauthorized;

  /// Date des données affichées si elles viennent du cache (sinon null).
  final ValueNotifier<DateTime?> offlineSince = ValueNotifier(null);

  Future<dynamic> get(String path, {Map<String, dynamic>? query, bool cache = false}) async {
    final key = cache ? _cacheKey(path, query) : null;
    try {
      final data = await _send(() => _dio.get<dynamic>(path, queryParameters: _clean(query)));
      if (key != null) {
        await this.cache.put(key, data);
        offlineSince.value = null;
      }
      return data;
    } on ApiException catch (e) {
      if (key != null && e.isNetwork) {
        final entry = this.cache.get(key);
        if (entry != null) {
          offlineSince.value = entry.savedAt;
          return entry.data;
        }
      }
      rethrow;
    }
  }

  Future<dynamic> post(String path, {Object? data}) =>
      _send(() => _dio.post<dynamic>(path, data: data));

  Future<dynamic> patch(String path, {Object? data}) =>
      _send(() => _dio.patch<dynamic>(path, data: data));

  Future<dynamic> put(String path, {Object? data}) =>
      _send(() => _dio.put<dynamic>(path, data: data));

  Future<dynamic> delete(String path, {Object? data}) =>
      _send(() => _dio.delete<dynamic>(path, data: data));

  Future<dynamic> _send(Future<Response<dynamic>> Function() request) async {
    try {
      final response = await request();
      return response.data;
    } on DioException catch (e) {
      final error = toApiException(e);
      if (error.isUnauthorized && store.token != null) onUnauthorized?.call();
      throw error;
    }
  }

  static ApiException toApiException(DioException e) {
    final response = e.response;
    if (response == null) {
      final timeout = e.type == DioExceptionType.connectionTimeout ||
          e.type == DioExceptionType.receiveTimeout ||
          e.type == DioExceptionType.sendTimeout;
      return ApiException(
        timeout
            ? 'Le serveur met trop de temps à répondre. Réessayez.'
            : 'Pas de connexion au serveur. Vérifiez votre réseau.',
      );
    }

    final status = response.statusCode;
    final body = response.data is Map ? Map<String, dynamic>.from(response.data as Map) : null;
    final errors = <String, List<String>>{};
    final rawErrors = body?['errors'];
    if (rawErrors is Map) {
      rawErrors.forEach((key, value) {
        errors['$key'] = value is List ? value.map((v) => '$v').toList() : ['$value'];
      });
    }

    var message = body?['message'] is String ? body!['message'] as String : null;
    if (status == 422 && errors.isNotEmpty) message = errors.values.first.first;
    message ??= switch (status) {
      401 => 'Session expirée. Reconnectez-vous.',
      403 => 'Action non autorisée.',
      404 => 'Élément introuvable.',
      429 => 'Trop de demandes. Patientez un instant.',
      int s when s >= 500 => 'Le serveur rencontre un problème. Réessayez plus tard.',
      _ => 'Une erreur est survenue.',
    };
    if (status == 401) message = 'Session expirée. Reconnectez-vous.';

    return ApiException(
      message,
      status: status,
      code: body?['code'] as String?,
      errors: errors,
      body: body,
    );
  }

  static Map<String, dynamic>? _clean(Map<String, dynamic>? query) {
    if (query == null) return null;
    final out = <String, dynamic>{};
    query.forEach((k, v) {
      if (v == null || (v is String && v.isEmpty)) return;
      out[k] = v is bool ? (v ? 1 : 0) : v;
    });
    return out;
  }

  static String _cacheKey(String path, Map<String, dynamic>? query) {
    final q = _clean(query) ?? {};
    final keys = q.keys.toList()..sort();
    return '$path?${keys.map((k) => '$k=${q[k]}').join('&')}';
  }
}
