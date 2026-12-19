import 'dart:async';
import 'dart:convert';

import 'package:codyng/core/notifications/push_service.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';

class FakePushBackend implements PushBackend {
  FakePushBackend({this.enabled = true, this.initial});
  final bool enabled;
  final PushMessage? initial;
  String? currentToken = 'jeton-1';
  bool deleted = false;
  final refresh = StreamController<String>.broadcast();
  final foreground = StreamController<PushMessage>.broadcast();
  final opened = StreamController<PushMessage>.broadcast();

  @override
  Future<bool> init() async => enabled;
  @override
  Future<String?> token() async => currentToken;
  @override
  Stream<String> get tokenRefresh => refresh.stream;
  @override
  Stream<PushMessage> get foregroundMessages => foreground.stream;
  @override
  Stream<PushMessage> get openedMessages => opened.stream;
  @override
  Future<PushMessage?> initialMessage() async => initial;
  @override
  Future<void> deleteToken() async => deleted = true;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('enregistre le jeton après connexion, le renouvelle et le retire', () async {
    final (api, adapter) = await makeApi((o) async => jsonBody({'message': 'ok'}, 201));
    await api.store.saveToken('session');
    final backend = FakePushBackend();
    final push = PushService(api, backend);

    await push.register();
    expect(adapter.requests.single.path, endsWith('/devices'));
    expect(adapter.requests.single.method, 'POST');
    expect(jsonDecode(jsonEncode(adapter.requests.single.data)), {'token': 'jeton-1', 'platform': 'android'});

    backend.refresh.add('jeton-2');
    await pumpEventQueue();
    expect(push.token, 'jeton-2');

    await push.unregister();
    expect(adapter.requests.last.method, 'DELETE');
    expect(adapter.requests.last.data, {'token': 'jeton-2'});
    expect(backend.deleted, isTrue);
    expect(push.token, isNull);
  });

  test('sans Firebase configuré, rien n\'est envoyé', () async {
    final (api, adapter) = await makeApi((o) async => jsonBody({}, 201));
    await api.store.saveToken('session');
    final push = PushService(api, FakePushBackend(enabled: false));

    await push.register();
    await push.unregister();
    expect(adapter.requests, isEmpty);
  });

  test('toucher une notification ouvre la fiche prospect', () async {
    final (api, _) = await makeApi((o) async => jsonBody({}, 201));
    await api.store.saveToken('session');
    final backend = FakePushBackend(initial: const PushMessage(prospectId: 7));
    final opened = <int>[];
    final shown = <String?>[];
    final push = PushService(api, backend)
      ..onOpenProspect = opened.add
      ..onForeground = (m) => shown.add(m.title);

    await push.register();
    backend.opened.add(const PushMessage(prospectId: 12));
    backend.foreground.add(const PushMessage(title: 'Relance à faire'));
    await Future<void>.delayed(Duration.zero);

    expect(opened, [7, 12]);
    expect(shown, ['Relance à faire']);
  });
}
