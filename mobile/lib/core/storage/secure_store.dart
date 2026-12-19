import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../config.dart';

/// Stockage chiffré du téléphone (Android Keystore) : jeton de session
/// et adresse du serveur. Rien de sensible n'est écrit en clair.
class SecureStore {
  SecureStore([FlutterSecureStorage? storage])
      : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;

  static const _tokenKey = 'auth_token';
  static const _baseUrlKey = 'api_base_url';

  String? _token;
  String _baseUrl = AppConfig.defaultApiBaseUrl;

  String? get token => _token;
  String get baseUrl => _baseUrl;

  Future<void> load() async {
    _token = await _storage.read(key: _tokenKey);
    _baseUrl = await _storage.read(key: _baseUrlKey) ?? AppConfig.defaultApiBaseUrl;
  }

  Future<void> saveToken(String? token) async {
    _token = token;
    if (token == null) {
      await _storage.delete(key: _tokenKey);
    } else {
      await _storage.write(key: _tokenKey, value: token);
    }
  }

  Future<void> saveBaseUrl(String url) async {
    _baseUrl = url.trim().replaceAll(RegExp(r'/+$'), '');
    await _storage.write(key: _baseUrlKey, value: _baseUrl);
  }
}
