import 'package:codyng/core/utils/format.dart';
import 'package:codyng/core/utils/validators.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';

void main() {
  setUpAll(() async {
    Intl.defaultLocale = 'fr';
    await initializeDateFormatting('fr');
  });

  group('Fmt', () {
    test('montants en FCFA', () {
      expect(Fmt.money(15000).replaceAll(RegExp(r'\s'), ' '), '15 000 FCFA');
      expect(Fmt.money(null), 'Prix non renseigné');
    });

    test('dates relatives', () {
      final now = DateTime(2026, 12, 19, 8);
      expect(Fmt.relative(DateTime(2026, 12, 19, 10, 30), now: now), "aujourd'hui à 10:30");
      expect(Fmt.relative(DateTime(2026, 12, 20, 9), now: now), 'demain à 09:00');
      expect(Fmt.relative(DateTime(2026, 12, 16), now: now), 'il y a 3 j');
    });

    test('pourcentages', () {
      expect(Fmt.percent(20), '20 %');
      expect(Fmt.percent(12.5), '12.5 %');
      expect(Fmt.percent(null), '—');
    });
  });

  group('Validators', () {
    test('téléphone ivoirien', () {
      expect(Validators.phone('07 07 07 07 07'), isNull);
      expect(Validators.phone('+225 07 07 07 07 07'), isNull);
      expect(Validators.phone('0707'), isNotNull);
      expect(Validators.phone(''), isNull);
      expect(Validators.phone('', optional: false), isNotNull);
    });

    test('mot de passe : 8 caractères, lettres et chiffres', () {
      expect(Validators.password('abc'), isNotNull);
      expect(Validators.password('abcdefgh'), isNotNull);
      expect(Validators.password('abcd1234'), isNull);
    });

    test('e-mail et adresse du serveur', () {
      expect(Validators.email('a@b.ci'), isNull);
      expect(Validators.email('pas-un-email'), isNotNull);
      expect(Validators.email('', optional: true), isNull);
      expect(Validators.url('https://api.codyng.ci/api/v1'), isNull);
      expect(Validators.url('api.codyng.ci'), isNotNull);
    });
  });
}
