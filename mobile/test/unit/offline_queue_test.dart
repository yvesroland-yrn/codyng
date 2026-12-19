import 'package:codyng/core/offline/offline_queue.dart';
import 'package:hive_ce/hive_ce.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';

void main() {
  test('hors ligne : l\'enregistrement est mis en file puis envoyé au retour du réseau', () async {
    var online = false;
    final (api, adapter) = await makeApi((o) async => online ? jsonBody({'data': {'id': 1}}, 201) : networkDown(o));
    final queue = OfflineQueue(await Hive.openBox<String>('queue_a'), api);

    final result = await queue.postOrQueue('prospects/1/notes', {'body': 'Rappeler lundi'}, label: 'Note');
    expect(result, isNull);
    expect(queue.pending.value, 1);
    expect(queue.operations.single.path, 'prospects/1/notes');

    online = true;
    expect(await queue.flush(), 1);
    expect(queue.pending.value, 0);
    expect(adapter.requests.last.data, {'body': 'Rappeler lundi'});
  });

  test('un refus du serveur pendant la synchronisation est signalé et retiré de la file', () async {
    var online = false;
    final (api, _) = await makeApi((o) async => online
        ? jsonBody({'message': 'Ce contact existe déjà.', 'code': 'duplicate_prospect'}, 409)
        : networkDown(o));
    final queue = OfflineQueue(await Hive.openBox<String>('queue_b'), api);

    await queue.postOrQueue('prospects', {'first_name': 'Awa', 'phone': '0707070707'}, label: 'Nouveau prospect Awa');
    online = true;
    expect(await queue.flush(), 0);
    expect(queue.pending.value, 0);
    expect(queue.failures.value.single, contains('existe déjà'));
  });

  test('une erreur de validation en ligne n\'est pas mise en file', () async {
    final (api, _) = await makeApi((o) async => jsonBody({'message': 'Invalide', 'errors': {'body': ['Requis']}}, 422));
    final queue = OfflineQueue(await Hive.openBox<String>('queue_c'), api);
    await expectLater(queue.postOrQueue('prospects/1/notes', {}, label: 'Note'), throwsA(anything));
    expect(queue.pending.value, 0);
  });
}
