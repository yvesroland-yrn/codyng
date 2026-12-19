import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../core/widgets/pickers.dart';
import '../../data/models/prospect.dart';
import '../../data/models/reminder.dart';
import '../prospects/prospect_providers.dart';
import 'reminder_sheets.dart';

/// Relances en attente ; chaque chargement reprogramme les rappels du téléphone.
final pendingRemindersProvider = FutureProvider<List<Reminder>>((ref) async {
  final list = await ref.watch(reminderRepositoryProvider).pending();
  await ref.read(reminderNotifierProvider).sync(list);
  return list;
});

final followUpSuggestionsProvider =
    FutureProvider.autoDispose<List<FollowUpSuggestion>>((ref) => ref.watch(reminderRepositoryProvider).suggestions());

class RemindersScreen extends ConsumerStatefulWidget {
  const RemindersScreen({super.key});

  @override
  ConsumerState<RemindersScreen> createState() => _RemindersScreenState();
}

class _RemindersScreenState extends ConsumerState<RemindersScreen> {
  @override
  void initState() {
    super.initState();
    // Demande l'autorisation d'afficher les rappels (Android 13+).
    ref.read(reminderNotifierProvider).requestPermission().catchError((_) => false);
  }

  void _refresh([int? prospectId]) {
    ref.invalidate(pendingRemindersProvider);
    ref.invalidate(followUpSuggestionsProvider);
    refreshProspects(ref, prospectId);
  }

  @override
  Widget build(BuildContext context) => DefaultTabController(
        length: 2,
        child: Scaffold(
          appBar: AppBar(
            title: const Text('Relances'),
            bottom: const TabBar(tabs: [Tab(text: 'À faire'), Tab(text: 'Suggestions')]),
          ),
          body: TabBarView(children: [_pendingTab(), _suggestionsTab()]),
        ),
      );

  Widget _pendingTab() {
    final value = ref.watch(pendingRemindersProvider);
    return AsyncView(
      value: value,
      onRetry: () => ref.invalidate(pendingRemindersProvider),
      builder: (items) {
        if (items.isEmpty) {
          return const EmptyState(
            icon: Icons.alarm_on,
            title: 'Aucune relance en attente',
            message: 'Programmez une relance depuis la fiche d\'un prospect, ou consultez les suggestions.',
          );
        }
        final now = DateTime.now();
        final endOfToday = DateTime(now.year, now.month, now.day, 23, 59, 59);
        final overdue = items.where((r) => r.dueAt.isBefore(now)).toList();
        final today = items.where((r) => !r.dueAt.isBefore(now) && !r.dueAt.isAfter(endOfToday)).toList();
        final later = items.where((r) => r.dueAt.isAfter(endOfToday)).toList();

        return RefreshIndicator(
          onRefresh: () => ref.refresh(pendingRemindersProvider.future),
          child: ListView(padding: const EdgeInsets.fromLTRB(16, 0, 16, 32), children: [
            if (overdue.isNotEmpty) ...[SectionTitle('En retard (${overdue.length})'), ...overdue.map(_tile)],
            if (today.isNotEmpty) ...[SectionTitle("Aujourd'hui (${today.length})"), ...today.map(_tile)],
            if (later.isNotEmpty) ...[SectionTitle('À venir (${later.length})'), ...later.map(_tile)],
          ]),
        );
      },
    );
  }

  Widget _tile(Reminder r) {
    final theme = Theme.of(context);
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        onTap: () => context.push('/prospects/${r.prospectId}'),
        leading: Icon(Icons.alarm, color: r.isOverdue ? theme.colorScheme.error : theme.colorScheme.primary),
        title: Text(r.prospectName ?? 'Prospect'),
        subtitle: Text([
          '${r.type?.label ?? 'Relance'} · ${Fmt.relative(r.dueAt)}',
          if (r.note?.isNotEmpty == true) r.note!,
        ].join('\n')),
        isThreeLine: r.note?.isNotEmpty == true,
        trailing: PopupMenuButton<String>(
          onSelected: (v) async {
            try {
              switch (v) {
                case 'done':
                  if (await showCompleteReminderSheet(context, ref, r)) _refresh(r.prospectId);
                case 'message':
                  context.push('/compose?prospect=${r.prospectId}');
                case 'later':
                  final d = await pickDateTime(context, initial: r.dueAt.isAfter(DateTime.now()) ? r.dueAt : null);
                  if (d == null) return;
                  await ref.read(reminderRepositoryProvider).reschedule(r.id, d);
                  _refresh(r.prospectId);
                case 'cancel':
                  if (!mounted || !await confirmDialog(context, title: 'Annuler la relance ?', message: r.prospectName ?? '')) return;
                  await ref.read(reminderRepositoryProvider).cancel(r.id);
                  _refresh(r.prospectId);
              }
            } catch (e) {
              if (mounted) showSnack(context, errorMessage(e), error: true);
            }
          },
          itemBuilder: (_) => const [
            PopupMenuItem(value: 'done', child: Text('Marquer comme faite')),
            PopupMenuItem(value: 'message', child: Text('Préparer un message')),
            PopupMenuItem(value: 'later', child: Text('Reporter')),
            PopupMenuItem(value: 'cancel', child: Text('Annuler')),
          ],
        ),
      ),
    );
  }

  Widget _suggestionsTab() {
    final value = ref.watch(followUpSuggestionsProvider);
    return AsyncView(
      value: value,
      onRetry: () => ref.invalidate(followUpSuggestionsProvider),
      builder: (items) => items.isEmpty
          ? const EmptyState(icon: Icons.thumb_up_alt_outlined, title: 'Aucune suggestion', message: 'Tous vos prospects actifs ont un suivi à jour.')
          : RefreshIndicator(
              onRefresh: () => ref.refresh(followUpSuggestionsProvider.future),
              child: ListView(padding: const EdgeInsets.all(16), children: [
                const InfoBanner(text: 'Prospects contactables sans relance prévue, avec la raison tirée de vos données.'),
                const SizedBox(height: 12),
                for (final s in items)
                  Card(
                    margin: const EdgeInsets.only(bottom: 8),
                    child: ListTile(
                      onTap: () => context.push('/prospects/${s.prospect.id}'),
                      title: Text(s.prospect.fullName),
                      subtitle: Text(s.reason),
                      trailing: IconButton(
                        tooltip: 'Programmer',
                        icon: const Icon(Icons.alarm_add),
                        onPressed: () async {
                          if (await showScheduleReminderSheet(context, ref, prospectId: s.prospect.id, prospectName: s.prospect.fullName)) {
                            _refresh(s.prospect.id);
                          }
                        },
                      ),
                    ),
                  ),
              ]),
            ),
    );
  }
}
