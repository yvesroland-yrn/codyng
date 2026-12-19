import 'package:material_ui/material_ui.dart';

/// Choix d'une date puis d'une heure (dans le futur par défaut).
Future<DateTime?> pickDateTime(BuildContext context, {DateTime? initial, bool futureOnly = true}) async {
  final now = DateTime.now();
  final start = initial ?? now.add(const Duration(days: 1)).copyWith(hour: 9, minute: 0);
  final date = await showDatePicker(
    context: context,
    initialDate: start,
    firstDate: futureOnly ? DateTime(now.year, now.month, now.day) : DateTime(now.year - 5),
    lastDate: DateTime(now.year + 2),
  );
  if (date == null || !context.mounted) return null;
  final time = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(start));
  if (time == null) return null;
  return DateTime(date.year, date.month, date.day, time.hour, time.minute);
}

Future<DateTime?> pickDate(BuildContext context, {DateTime? initial}) {
  final now = DateTime.now();
  return showDatePicker(
    context: context,
    initialDate: initial ?? now,
    firstDate: DateTime(now.year - 5),
    lastDate: DateTime(now.year + 3),
  );
}
