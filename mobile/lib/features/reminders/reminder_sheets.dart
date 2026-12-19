import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../core/widgets/pickers.dart';
import '../../data/models/reminder.dart';

/// Programme une relance pour un prospect. Renvoie true si elle a été créée.
Future<bool> showScheduleReminderSheet(BuildContext context, WidgetRef ref, {required int prospectId, required String prospectName}) async {
  final result = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _ScheduleSheet(prospectId: prospectId, prospectName: prospectName),
  );
  return result ?? false;
}

class _ScheduleSheet extends ConsumerStatefulWidget {
  const _ScheduleSheet({required this.prospectId, required this.prospectName});

  final int prospectId;
  final String prospectName;

  @override
  ConsumerState<_ScheduleSheet> createState() => _ScheduleSheetState();
}

class _ScheduleSheetState extends ConsumerState<_ScheduleSheet> {
  DateTime _due = DateTime.now().add(const Duration(days: 2)).copyWith(hour: 9, minute: 0, second: 0);
  String _type = 'follow_up';
  final _note = TextEditingController();

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    try {
      await ref.read(reminderRepositoryProvider).schedule(
            prospectId: widget.prospectId,
            dueAt: _due,
            type: _type,
            note: _note.text.trim().isEmpty ? null : _note.text.trim(),
          );
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final types = ref.watch(referenceDataProvider).value?.reminderTypes ?? const [];
    final now = DateTime.now();
    Widget quick(String label, DateTime d) => ActionChip(label: Text(label), onPressed: () => setState(() => _due = d));

    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text('Relancer ${widget.prospectName}', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 12),
        Wrap(spacing: 8, children: [
          quick('Demain', now.add(const Duration(days: 1)).copyWith(hour: 9, minute: 0)),
          quick('Dans 3 jours', now.add(const Duration(days: 3)).copyWith(hour: 9, minute: 0)),
          quick('Dans 1 semaine', now.add(const Duration(days: 7)).copyWith(hour: 9, minute: 0)),
          quick('Dans 1 mois', now.add(const Duration(days: 30)).copyWith(hour: 9, minute: 0)),
        ]),
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: const Icon(Icons.event),
          title: Text(Fmt.dateTime(_due)),
          trailing: const Text('Modifier'),
          onTap: () async {
            final d = await pickDateTime(context, initial: _due);
            if (d != null) setState(() => _due = d);
          },
        ),
        if (types.isNotEmpty)
          DropdownButtonFormField<String>(
            initialValue: _type,
            decoration: const InputDecoration(labelText: 'Type'),
            items: [for (final t in types) DropdownMenuItem(value: t.value, child: Text(t.label))],
            onChanged: (v) => setState(() => _type = v ?? _type),
          ),
        const SizedBox(height: 12),
        TextField(controller: _note, decoration: const InputDecoration(labelText: 'Note (facultatif)'), maxLines: 2),
        const SizedBox(height: 16),
        BusyButton(label: 'Programmer la relance', icon: Icons.alarm_add, onPressed: _save),
      ]),
    );
  }
}

/// Termine une relance : ce qui s'est passé, et éventuellement la suivante.
Future<bool> showCompleteReminderSheet(BuildContext context, WidgetRef ref, Reminder reminder) async {
  final result = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _CompleteSheet(reminder: reminder),
  );
  return result ?? false;
}

class _CompleteSheet extends ConsumerStatefulWidget {
  const _CompleteSheet({required this.reminder});
  final Reminder reminder;

  @override
  ConsumerState<_CompleteSheet> createState() => _CompleteSheetState();
}

class _CompleteSheetState extends ConsumerState<_CompleteSheet> {
  String _type = 'call';
  final _summary = TextEditingController();
  final _outcome = TextEditingController();
  DateTime? _next;

  @override
  void dispose() {
    _summary.dispose();
    _outcome.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    try {
      final online = await ref.read(reminderRepositoryProvider).complete(
            widget.reminder.id,
            interactionType: _type,
            summary: _summary.text.trim().isEmpty ? null : _summary.text.trim(),
            outcome: _outcome.text.trim().isEmpty ? null : _outcome.text.trim(),
            nextDueAt: _next,
          );
      if (!mounted) return;
      if (!online) showSnack(context, 'Hors connexion : sera envoyé au retour du réseau.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final types = (ref.watch(referenceDataProvider).value?.interactionTypes ?? const []).where((t) => t.value != 'message_prepared' && t.value != 'stage_change').toList();
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
      child: SingleChildScrollView(
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text('Relance faite : ${widget.reminder.prospectName ?? ''}', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 12),
          if (types.isNotEmpty)
            DropdownButtonFormField<String>(
              initialValue: types.any((t) => t.value == _type) ? _type : types.first.value,
              decoration: const InputDecoration(labelText: 'Comment avez-vous contacté ?'),
              items: [for (final t in types) DropdownMenuItem(value: t.value, child: Text(t.label))],
              onChanged: (v) => setState(() => _type = v ?? _type),
            ),
          const SizedBox(height: 12),
          TextField(controller: _summary, decoration: const InputDecoration(labelText: "Résumé de l'échange"), maxLines: 2),
          const SizedBox(height: 12),
          TextField(controller: _outcome, decoration: const InputDecoration(labelText: 'Résultat (ex. intéressé, rappeler…)')),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Programmer une nouvelle relance'),
            subtitle: _next == null ? null : Text(Fmt.dateTime(_next)),
            value: _next != null,
            onChanged: (v) async {
              if (!v) return setState(() => _next = null);
              final d = await pickDateTime(context);
              if (d != null) setState(() => _next = d);
            },
          ),
          const SizedBox(height: 8),
          BusyButton(label: 'Enregistrer', icon: Icons.check, onPressed: _save),
        ]),
      ),
    );
  }
}
