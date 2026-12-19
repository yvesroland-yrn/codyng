import 'package:intl/intl.dart';

/// Mise en forme pour la Côte d'Ivoire : français, FCFA, +225.
class Fmt {
  Fmt._();

  static final _money = NumberFormat.decimalPattern('fr');
  static final _date = DateFormat('d MMM yyyy', 'fr');
  static final _dateTime = DateFormat("d MMM yyyy 'à' HH:mm", 'fr');
  static final _time = DateFormat('HH:mm', 'fr');
  static final _dayMonth = DateFormat('d MMM', 'fr');
  static final _weekday = DateFormat('EEEE d MMMM', 'fr');

  static String money(num? amount, [String currency = 'XOF']) {
    if (amount == null) return 'Prix non renseigné';
    final unit = currency == 'XOF' ? 'FCFA' : currency;
    return '${_money.format(amount.round())} $unit';
  }

  static String date(DateTime? d) => d == null ? '—' : _date.format(d);
  static String dateTime(DateTime? d) => d == null ? '—' : _dateTime.format(d);
  static String time(DateTime d) => _time.format(d);
  static String dayMonth(DateTime d) => _dayMonth.format(d);
  static String weekday(DateTime d) {
    final s = _weekday.format(d);
    return s.isEmpty ? s : s[0].toUpperCase() + s.substring(1);
  }

  /// « aujourd'hui à 10:00 », « demain à 09:30 », « il y a 3 j »…
  static String relative(DateTime? d, {DateTime? now}) {
    if (d == null) return '—';
    final ref = now ?? DateTime.now();
    final today = DateTime(ref.year, ref.month, ref.day);
    final day = DateTime(d.year, d.month, d.day);
    final diff = day.difference(today).inDays;
    return switch (diff) {
      0 => "aujourd'hui à ${time(d)}",
      1 => 'demain à ${time(d)}',
      -1 => 'hier à ${time(d)}',
      > 1 && < 7 => 'dans $diff j (${dayMonth(d)})',
      < -1 && > -30 => 'il y a ${-diff} j',
      _ => date(d),
    };
  }

  static String percent(num? v) => v == null ? '—' : '${v.toStringAsFixed(v % 1 == 0 ? 0 : 1)} %';
}
