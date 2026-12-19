import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/ai.dart';
import '../../data/models/common.dart';
import '../../data/models/prospect.dart';
import '../reminders/reminder_sheets.dart';
import 'prospect_providers.dart';

class ProspectDetailScreen extends ConsumerWidget {
  const ProspectDetailScreen({super.key, required this.prospectId});

  final int prospectId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(prospectDetailProvider(prospectId));
    return Scaffold(
      appBar: AppBar(
        title: Text(value.value?.fullName ?? 'Prospect'),
        actions: [if (value.value != null) _Menu(prospect: value.value!)],
      ),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(prospectDetailProvider(prospectId)),
        builder: (p) => RefreshIndicator(
          onRefresh: () => ref.refresh(prospectDetailProvider(prospectId).future),
          child: _Body(prospect: p),
        ),
      ),
    );
  }
}

class _Body extends ConsumerWidget {
  const _Body({required this.prospect});

  final Prospect prospect;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final p = prospect;
    final theme = Theme.of(context);

    Widget info(IconData icon, String label, String? value) => value == null || value.isEmpty
        ? const SizedBox.shrink()
        : ListTile(dense: true, leading: Icon(icon, size: 20), title: Text(value), subtitle: Text(label));

    return ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 40), children: [
      Row(children: [
        CircleAvatar(radius: 28, child: Text(p.initials, style: const TextStyle(fontSize: 20))),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(p.fullName, style: theme.textTheme.titleLarge),
            const SizedBox(height: 6),
            Wrap(spacing: 6, runSpacing: 4, children: [
              if (p.stage != null) ValueChip.stage(p.stage!),
              if (p.interestLevel != null) ValueChip.interest(p.interestLevel!),
            ]),
          ]),
        ),
      ]),
      if (!p.isContactable) ...[
        const SizedBox(height: 12),
        InfoBanner(
          icon: Icons.block,
          color: theme.colorScheme.error,
          text: p.doNotContact
              ? 'Ce prospect a demandé à ne plus être contacté. Aucun message ni relance ne sont possibles.'
              : 'Ce prospect n\'est pas contactable (refus ou prospect perdu).',
        ),
      ],
      const SizedBox(height: 16),
      Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [
        _Action(Icons.call_outlined, 'Appeler', p.phone == null || !p.isContactable ? null : () => _call(context, ref, p)),
        _Action(Icons.chat_outlined, 'WhatsApp', !p.isContactable || p.phone == null ? null : () => context.push('/compose?prospect=${p.id}')),
        _Action(Icons.alarm_add_outlined, 'Relance', !p.isContactable
            ? null
            : () async {
                if (await showScheduleReminderSheet(context, ref, prospectId: p.id, prospectName: p.fullName)) {
                  refreshProspects(ref, p.id);
                  if (context.mounted) showSnack(context, 'Relance programmée.');
                }
              }),
        _Action(Icons.point_of_sale_outlined, 'Vente', () => context.push('/sales/new?prospect=${p.id}')),
      ]),
      const SizedBox(height: 8),
      Row(children: [
        Expanded(
          child: OutlinedButton.icon(
            onPressed: () => _changeStage(context, ref, p),
            icon: const Icon(Icons.swap_horiz),
            label: const Text("Changer d'étape"),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: OutlinedButton.icon(
            onPressed: () => _qualify(context, ref, p),
            icon: const Icon(Icons.auto_awesome_outlined),
            label: const Text('Qualifier (IA)'),
          ),
        ),
      ]),
      const SectionTitle('Informations'),
      Card(
        child: Column(children: [
          info(Icons.phone_outlined, 'Téléphone', p.phone),
          info(Icons.mail_outline, 'E-mail', p.email),
          info(Icons.location_on_outlined, 'Ville', p.city),
          info(Icons.work_outline, 'Profession', p.profession),
          info(Icons.favorite_border, "Centres d'intérêt", p.interests.join(', ')),
          info(Icons.lightbulb_outline, 'Besoins exprimés', p.needs),
          info(Icons.source_outlined, 'Source', p.sourceName),
          info(Icons.verified_user_outlined, 'Consentement', p.consentStatus?.label),
          info(Icons.history, 'Dernier contact', p.lastContactedAt == null ? 'Jamais contacté' : Fmt.relative(p.lastContactedAt)),
          info(Icons.event_outlined, 'Prochaine relance', p.nextFollowUpAt == null ? null : Fmt.relative(p.nextFollowUpAt)),
          info(Icons.psychology_alt_outlined, "Justification de l'intérêt", p.interestReason),
          info(Icons.cancel_outlined, 'Raison de la perte', p.lostReason),
        ]),
      ),
      if (p.reminders.isNotEmpty) ...[
        const SectionTitle('Relances prévues'),
        Card(
          child: Column(children: [
            for (final r in p.reminders)
              ListTile(
                leading: Icon(Icons.alarm, color: r.isOverdue ? theme.colorScheme.error : null),
                title: Text('${r.type?.label ?? 'Relance'} · ${Fmt.relative(r.dueAt)}'),
                subtitle: r.note == null ? null : Text(r.note!),
                trailing: TextButton(
                  child: const Text('Fait'),
                  onPressed: () async {
                    if (await showCompleteReminderSheet(context, ref, r)) refreshProspects(ref, p.id);
                  },
                ),
              ),
          ]),
        ),
      ],
      SectionTitle('Historique', trailing: TextButton.icon(
        onPressed: () => _addInteraction(context, ref, p),
        icon: const Icon(Icons.add),
        label: const Text('Ajouter'),
      )),
      if (p.interactions.isEmpty)
        const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('Aucun échange enregistré.')))
      else
        Card(
          child: Column(children: [
            for (final i in p.interactions)
              ListTile(
                leading: Icon(_interactionIcon(i.type?.value)),
                title: Text(i.summary?.isNotEmpty == true ? i.summary! : (i.type?.label ?? 'Échange')),
                subtitle: Text([i.type?.label, Fmt.dateTime(i.occurredAt), if (i.outcome != null) 'Résultat : ${i.outcome}'].whereType<String>().join(' · ')),
              ),
          ]),
        ),
      SectionTitle('Notes', trailing: TextButton.icon(
        onPressed: () => _addNote(context, ref, p),
        icon: const Icon(Icons.add),
        label: const Text('Ajouter'),
      )),
      if (p.notes.isEmpty)
        const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('Aucune note.')))
      else
        Card(
          child: Column(children: [
            for (final n in p.notes)
              ListTile(
                title: Text(n.body),
                subtitle: Text(Fmt.dateTime(n.createdAt)),
                trailing: IconButton(
                  tooltip: 'Supprimer',
                  icon: const Icon(Icons.delete_outline),
                  onPressed: () async {
                    if (!await confirmDialog(context, title: 'Supprimer la note ?', message: n.body, confirmLabel: 'Supprimer', destructive: true)) return;
                    try {
                      await ref.read(prospectRepositoryProvider).deleteNote(p.id, n.id);
                      refreshProspects(ref, p.id);
                    } catch (e) {
                      if (context.mounted) showSnack(context, errorMessage(e), error: true);
                    }
                  },
                ),
              ),
          ]),
        ),
    ]);
  }

  static IconData _interactionIcon(String? type) => switch (type) {
        'call' => Icons.call_outlined,
        'whatsapp' => Icons.chat_outlined,
        'email' => Icons.mail_outline,
        'sms' => Icons.sms_outlined,
        'meeting' => Icons.handshake_outlined,
        'message_prepared' => Icons.edit_note,
        _ => Icons.circle_outlined,
      };

  Future<void> _call(BuildContext context, WidgetRef ref, Prospect p) async {
    final ok = await launchUrl(Uri(scheme: 'tel', path: p.phone));
    if (!ok && context.mounted) showSnack(context, "Impossible d'ouvrir le téléphone.", error: true);
    if (ok && context.mounted) {
      // Propose d'enregistrer l'appel une fois revenu dans l'application.
      await Future<void>.delayed(const Duration(milliseconds: 600));
      if (context.mounted) await _addInteraction(context, ref, p, presetType: 'call');
    }
  }

  Future<void> _changeStage(BuildContext context, WidgetRef ref, Prospect p) async {
    final stages = ref.read(referenceDataProvider).value?.stages ?? const <EnumValue>[];
    final stage = await showModalBottomSheet<EnumValue>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(shrinkWrap: true, children: [
          for (final s in stages)
            ListTile(
              leading: Icon(s.value == p.stage?.value ? Icons.radio_button_checked : Icons.radio_button_off),
              title: Text(s.label),
              onTap: () => Navigator.pop(context, s),
            ),
        ]),
      ),
    );
    if (stage == null || stage.value == p.stage?.value || !context.mounted) return;
    String? reason;
    if (stage.value == 'lost') {
      reason = await _askText(context, 'Raison de la perte', 'Ex. pas intéressé, budget, déjà client ailleurs');
      if (reason == null) return;
    }
    try {
      await ref.read(prospectRepositoryProvider).moveToStage(p.id, stage.value, lostReason: reason);
      refreshProspects(ref, p.id);
      if (context.mounted) showSnack(context, 'Étape : ${stage.label}');
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _qualify(BuildContext context, WidgetRef ref, Prospect p) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _QualifySheet(prospect: p),
    );
  }

  Future<void> _addInteraction(BuildContext context, WidgetRef ref, Prospect p, {String presetType = 'whatsapp'}) async {
    final types = (ref.read(referenceDataProvider).value?.interactionTypes ?? const <EnumValue>[]).where((t) => t.value != 'message_prepared' && t.value != 'stage_change').toList();
    var type = types.any((t) => t.value == presetType) ? presetType : (types.isEmpty ? 'other' : types.first.value);
    final summary = TextEditingController();
    final outcome = TextEditingController();
    final saved = await showDialog<bool>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setState) => AlertDialog(
          title: const Text('Nouvel échange'),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              DropdownButtonFormField<String>(
                initialValue: type,
                decoration: const InputDecoration(labelText: 'Type'),
                items: [for (final t in types) DropdownMenuItem(value: t.value, child: Text(t.label))],
                onChanged: (v) => setState(() => type = v ?? type),
              ),
              const SizedBox(height: 12),
              TextField(controller: summary, maxLines: 3, decoration: const InputDecoration(labelText: 'Résumé')),
              const SizedBox(height: 12),
              TextField(controller: outcome, decoration: const InputDecoration(labelText: 'Résultat')),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Annuler')),
            FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Enregistrer')),
          ],
        ),
      ),
    );
    if (saved != true) return;
    try {
      final online = await ref.read(prospectRepositoryProvider).addInteraction(
            p.id,
            type: type,
            summary: summary.text.trim().isEmpty ? null : summary.text.trim(),
            outcome: outcome.text.trim().isEmpty ? null : outcome.text.trim(),
          );
      refreshProspects(ref, p.id);
      if (context.mounted) showSnack(context, online ? 'Échange enregistré.' : 'Hors connexion : sera envoyé plus tard.');
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _addNote(BuildContext context, WidgetRef ref, Prospect p) async {
    final body = await _askText(context, 'Nouvelle note', 'Ce que vous voulez retenir', lines: 4);
    if (body == null) return;
    try {
      final online = await ref.read(prospectRepositoryProvider).addNote(p.id, body);
      refreshProspects(ref, p.id);
      if (context.mounted) showSnack(context, online ? 'Note ajoutée.' : 'Hors connexion : sera envoyée plus tard.');
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }
}

Future<String?> _askText(BuildContext context, String title, String hint, {int lines = 2}) async {
  final controller = TextEditingController();
  final text = await showDialog<String>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title),
      content: TextField(controller: controller, autofocus: true, maxLines: lines, decoration: InputDecoration(hintText: hint)),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Annuler')),
        FilledButton(
          onPressed: () => Navigator.pop(context, controller.text.trim().isEmpty ? null : controller.text.trim()),
          child: const Text('OK'),
        ),
      ],
    ),
  );
  return text;
}

class _Action extends StatelessWidget {
  const _Action(this.icon, this.label, this.onTap);

  final IconData icon;
  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final color = onTap == null ? Theme.of(context).disabledColor : Theme.of(context).colorScheme.primary;
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        child: Column(children: [
          CircleAvatar(backgroundColor: color.withValues(alpha: 0.12), child: Icon(icon, color: color)),
          const SizedBox(height: 4),
          Text(label, style: TextStyle(fontSize: 12, color: color)),
        ]),
      ),
    );
  }
}

class _Menu extends ConsumerWidget {
  const _Menu({required this.prospect});

  final Prospect prospect;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final p = prospect;
    final repo = ref.read(prospectRepositoryProvider);

    Future<void> run(Future<void> Function() action, String done, {bool leave = false}) async {
      try {
        await action();
        refreshProspects(ref, p.id);
        if (!context.mounted) return;
        showSnack(context, done);
        if (leave) context.pop();
      } catch (e) {
        if (context.mounted) showSnack(context, errorMessage(e), error: true);
      }
    }

    return PopupMenuButton<String>(
      onSelected: (v) async {
        switch (v) {
          case 'edit':
            await context.push('/prospects/${p.id}/edit');
            refreshProspects(ref, p.id);
          case 'recommend':
            context.push('/catalog/recommend?prospect=${p.id}');
          case 'optout':
            if (await confirmDialog(context,
                title: 'Ne plus contacter ?',
                message: 'Les relances seront suspendues et aucun message ne pourra plus être préparé pour ${p.fullName}.',
                confirmLabel: 'Confirmer')) {
              await run(() => repo.optOut(p.id), 'Prospect marqué « ne plus contacter ».');
            }
          case 'archive':
            if (context.mounted &&
                await confirmDialog(context, title: 'Archiver ?', message: 'Le prospect sera retiré de vos listes.', confirmLabel: 'Archiver')) {
              await run(() => repo.archive(p.id), 'Prospect archivé.', leave: true);
            }
          case 'erase':
            if (context.mounted &&
                await confirmDialog(context,
                    title: 'Effacer définitivement ?',
                    message: 'Toutes les données de ${p.fullName} seront supprimées (droit à l\'oubli). Cette action est irréversible.',
                    confirmLabel: 'Effacer',
                    destructive: true)) {
              await run(() => repo.erase(p.id), 'Données du prospect effacées.', leave: true);
            }
        }
      },
      itemBuilder: (_) => [
        const PopupMenuItem(value: 'edit', child: Text('Modifier')),
        const PopupMenuItem(value: 'recommend', child: Text('Recommander des produits')),
        if (!p.doNotContact) const PopupMenuItem(value: 'optout', child: Text('Ne plus contacter')),
        const PopupMenuItem(value: 'archive', child: Text('Archiver')),
        const PopupMenuItem(value: 'erase', child: Text('Effacer définitivement')),
      ],
    );
  }
}

/// Suggestion de l'IA : affichée, puis appliquée seulement si l'utilisateur le décide.
class _QualifySheet extends ConsumerStatefulWidget {
  const _QualifySheet({required this.prospect});
  final Prospect prospect;

  @override
  ConsumerState<_QualifySheet> createState() => _QualifySheetState();
}

class _QualifySheetState extends ConsumerState<_QualifySheet> {
  late Future<Qualification> _future;

  @override
  void initState() {
    super.initState();
    _future = ref.read(aiRepositoryProvider).qualify(widget.prospect.id);
  }

  Future<void> _apply(Qualification q) async {
    final p = widget.prospect;
    try {
      final repo = ref.read(prospectRepositoryProvider);
      if (q.interestLevel != null) {
        await repo.update(p.id, {
          'interest_level': q.interestLevel!.value,
          'interest_reason': q.reasons.isEmpty ? null : q.reasons.join(' ; '),
        });
      }
      if (q.suggestedStage != null && q.suggestedStage!.value != p.stage?.value && q.suggestedStage!.value != 'lost') {
        await repo.moveToStage(p.id, q.suggestedStage!.value);
      }
      refreshProspects(ref, p.id);
      if (mounted) {
        Navigator.pop(context);
        showSnack(context, 'Qualification appliquée.');
      }
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<Qualification>(
        future: _future,
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return const SizedBox(height: 200, child: Center(child: Text("L'agent analyse les échanges enregistrés…")));
          }
          if (snap.hasError) {
            return SizedBox(height: 200, child: ErrorView(message: errorMessage(snap.error!)));
          }
          final q = snap.data!;
          final theme = Theme.of(context);
          Widget list(String title, List<String> items) => items.isEmpty
              ? const SizedBox.shrink()
              : Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(title, style: theme.textTheme.titleSmall),
                    for (final i in items) Padding(padding: const EdgeInsets.only(top: 4), child: Text('• $i')),
                  ]),
                );
          return SafeArea(
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text('Suggestion de qualification', style: theme.textTheme.titleLarge),
                const SizedBox(height: 4),
                Text('Basée uniquement sur les échanges et notes enregistrés. Rien n\'est modifié sans votre accord.',
                    style: theme.textTheme.bodySmall),
                const SizedBox(height: 12),
                Wrap(spacing: 8, runSpacing: 8, children: [
                  if (q.interestLevel != null) ValueChip.interest(q.interestLevel!) else const Chip(label: Text('Intérêt : données insuffisantes')),
                  if (q.suggestedStage != null) ValueChip.stage(q.suggestedStage!),
                ]),
                list('Faits enregistrés', q.reasons),
                list('Déductions (hypothèses)', q.inferences),
                list('Informations manquantes', q.unknowns),
                if (q.nextAction != null) ...[
                  const SizedBox(height: 12),
                  InfoBanner(text: 'Prochaine action : ${q.nextAction}', icon: Icons.flag_outlined),
                ],
                const SizedBox(height: 16),
                if (q.interestLevel != null || q.suggestedStage != null)
                  BusyButton(label: 'Appliquer cette qualification', icon: Icons.check, onPressed: () => _apply(q)),
                TextButton(onPressed: () => Navigator.pop(context), child: const Text('Fermer')),
              ]),
            ),
          );
        },
      );
}
