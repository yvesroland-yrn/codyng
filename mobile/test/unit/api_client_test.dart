import 'package:codyng/core/api/api_exception.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';

void main() {
  test('422 : le premier message de validation est remonté, avec les erreurs par champ', () async {
    final (api, _) = await makeApi((o) async => jsonBody({
          'message': 'Données invalides',
          'errors': {
            'first_name': ['Le prénom est obligatoire.'],
          },
        }, 422));

    final error = await api.post('prospects', data: {}).then<ApiException?>((_) => null, onError: (Object e) => e as ApiException);
    expect(error!.status, 422);
    expect(error.message, 'Le prénom est obligatoire.');
    expect(error.fieldError('first_name'), 'Le prénom est obligatoire.');
  });

  test('409 doublon : code et corps conservés', () async {
    final (api, _) = await makeApi((o) async => jsonBody({
          'message': 'Ce contact existe déjà.',
          'code': 'duplicate_prospect',
          'duplicates': [
            {'id': 3, 'first_name': 'Awa', 'full_name': 'Awa Koné'},
          ],
        }, 409));

    try {
      await api.post('prospects', data: {'first_name': 'Awa'});
      fail('Une exception était attendue');
    } on ApiException catch (e) {
      expect(e.isDuplicate, isTrue);
      expect(e.code, 'duplicate_prospect');
      expect((e.body!['duplicates'] as List).length, 1);
    }
  });

  test('erreur réseau : message en français, isNetwork', () async {
    final (api, _) = await makeApi((o) async => networkDown(o));
    try {
      await api.get('dashboard');
      fail('Une exception était attendue');
    } on ApiException catch (e) {
      expect(e.isNetwork, isTrue);
      expect(e.message, contains('connexion'));
    }
  });

  test('hors ligne : une lecture en cache ressert la dernière réponse et signale sa date', () async {
    var online = true;
    final (api, _) = await makeApi((o) async => online ? jsonBody({'value': 42}) : networkDown(o));

    expect(await api.get('dashboard', query: {'period': 'month'}, cache: true), {'value': 42});
    expect(api.offlineSince.value, isNull);

    online = false;
    expect(await api.get('dashboard', query: {'period': 'month'}, cache: true), {'value': 42});
    expect(api.offlineSince.value, isNotNull);

    // Une autre requête jamais mise en cache échoue normalement.
    expect(() => api.get('dashboard', query: {'period': 'week'}, cache: true), throwsA(isA<ApiException>()));
  });

  test('401 sans jeton enregistré : pas de déconnexion forcée', () async {
    final (api, _) = await makeApi((o) async => jsonBody({'message': 'Unauthenticated.'}, 401));
    var called = false;
    api.onUnauthorized = () => called = true;
    // Sans jeton : pas de déconnexion forcée.
    await expectLater(api.get('auth/me'), throwsA(isA<ApiException>()));
    expect(called, isFalse);
  });

  test('les paramètres vides sont retirés de la requête et les booléens convertis', () async {
    final (api, adapter) = await makeApi((o) async => jsonBody({'data': []}));
    await api.get('prospects', query: {'search': '', 'stage': null, 'follow_up_due': true, 'page': 2});
    expect(adapter.requests.single.queryParameters, {'follow_up_due': 1, 'page': 2});
  });
}
