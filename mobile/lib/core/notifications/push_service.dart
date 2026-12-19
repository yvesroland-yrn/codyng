import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../config.dart';

/// Message push reçu, réduit à ce dont l'application a besoin.
class PushMessage {
  const PushMessage({this.title, this.body, this.prospectId});
  final String? title;
  final String? body;
  final int? prospectId;

  static PushMessage fromRemote(RemoteMessage m) => PushMessage(
        title: m.notification?.title,
        body: m.notification?.body,
        prospectId: int.tryParse('${m.data['prospect_id'] ?? ''}'),
      );
}

/// Accès à Firebase Cloud Messaging (remplaçable dans les tests).
abstract class PushBackend {
  Future<bool> init();
  Future<String?> token();
  Stream<String> get tokenRefresh;
  Stream<PushMessage> get foregroundMessages;
  Stream<PushMessage> get openedMessages;
  Future<PushMessage?> initialMessage();
  Future<void> deleteToken();
}

/// Utilise le jeton FCM classique (getToken), qui reste le mode par défaut
/// sur Android et que le serveur envoie via l'API HTTP v1. Le nouveau mode
/// « Installation ID » (register / onRegistered) demande une option dans le
/// manifeste et désactive ce jeton : il n'est pas utilisé ici.
// ignore_for_file: deprecated_member_use
class FirebasePushBackend implements PushBackend {
  @override
  Future<bool> init() async {
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android || !AppConfig.pushConfigured) return false;
    if (Firebase.apps.isEmpty) {
      await Firebase.initializeApp(
        options: const FirebaseOptions(
          apiKey: AppConfig.firebaseApiKey,
          appId: AppConfig.firebaseAppId,
          messagingSenderId: AppConfig.firebaseSenderId,
          projectId: AppConfig.firebaseProjectId,
        ),
      );
    }
    final settings = await FirebaseMessaging.instance.requestPermission();
    return settings.authorizationStatus != AuthorizationStatus.denied;
  }

  @override
  Future<String?> token() => FirebaseMessaging.instance.getToken();

  @override
  Stream<String> get tokenRefresh => FirebaseMessaging.instance.onTokenRefresh;

  @override
  Stream<PushMessage> get foregroundMessages => FirebaseMessaging.onMessage.map(PushMessage.fromRemote);

  @override
  Stream<PushMessage> get openedMessages => FirebaseMessaging.onMessageOpenedApp.map(PushMessage.fromRemote);

  @override
  Future<PushMessage?> initialMessage() async {
    final m = await FirebaseMessaging.instance.getInitialMessage();
    return m == null ? null : PushMessage.fromRemote(m);
  }

  @override
  Future<void> deleteToken() => FirebaseMessaging.instance.deleteToken();
}

/// Notifications push : enregistre le jeton de l'appareil auprès du serveur
/// après la connexion, le retire à la déconnexion. Facultatif : sans
/// configuration Firebase, rien ne se passe (les rappels locaux restent actifs).
class PushService {
  PushService(this._api, [PushBackend? backend]) : _backend = backend ?? FirebasePushBackend();

  final ApiClient _api;
  final PushBackend _backend;
  final List<StreamSubscription<dynamic>> _subs = [];
  bool _ready = false;
  String? _token;

  /// Push reçu pendant que l'application est ouverte.
  void Function(PushMessage message)? onForeground;

  /// L'utilisateur a touché une notification push.
  void Function(int prospectId)? onOpenProspect;

  String? get token => _token;

  /// À appeler une fois connecté. Ne lève jamais d'erreur.
  Future<void> register() async {
    try {
      if (!_ready) {
        _ready = await _backend.init();
        if (!_ready) return;
        _subs
          ..add(_backend.tokenRefresh.listen(_send))
          ..add(_backend.foregroundMessages.listen((m) => onForeground?.call(m)))
          ..add(_backend.openedMessages.listen(_open));
        final initial = await _backend.initialMessage();
        if (initial != null) _open(initial);
      }
      final t = await _backend.token();
      if (t != null) await _send(t);
    } catch (e) {
      debugPrint('Notifications push indisponibles : $e');
    }
  }

  /// À appeler avant la déconnexion (le jeton de session est encore valide).
  Future<void> unregister() async {
    final t = _token;
    if (!_ready || t == null) return;
    try {
      await _api.delete('/devices', data: {'token': t});
      await _backend.deleteToken();
    } catch (e) {
      debugPrint('Appareil non retiré : $e');
    }
    _token = null;
  }

  Future<void> _send(String t) async {
    if (_api.store.token == null) return; // pas connecté
    await _api.post('/devices', data: {'token': t, 'platform': 'android'});
    _token = t;
  }

  void _open(PushMessage m) {
    final id = m.prospectId;
    if (id != null) onOpenProspect?.call(id);
  }

  Future<void> dispose() async {
    for (final s in _subs) {
      await s.cancel();
    }
    _subs.clear();
  }
}
