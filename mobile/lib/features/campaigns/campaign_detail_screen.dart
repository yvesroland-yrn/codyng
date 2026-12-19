import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/campaign.dart';
import '../../data/models/prospect.dart';
import '../prospects/prospect_picker.dart';

final campaignDetailProvider = FutureProvider.autoDispose.family<({Campaign campaign, CampaignResults results}), int>(
  (ref, id) => ref.watch(businessRepositoryProvider).campaign(id),
);

final campaignProspectsProvider = FutureProvider.autoDispose.family<List<({Prospect prospect, String? status})>, int>(
  (ref, id) => ref.watch(businessRepositoryProvider).campaignProspects(id),
);

class CampaignDetailScreen extends ConsumerWidget {
  const CampaignDetailScreen({super.key, required this.campaignId});
  final int campaignId;

  void _refresh(WidgetRef ref) {
    ref.invalidate(campaignDetailProvider(campaignId));
    ref.invalidate(campaignProspectsProvider(campaignId));
  }

  Future<void> _addProspects(BuildContext context, WidgetRef ref) async {
    final picked = await pickProspects(context, multiple: true, contactableOnly: true, title: 'Ajouter à la campagne');
    if (picked == null || picked.isEmpty) return;
    try {
      final r = await ref.read(businessRepositoryProvider).addCampaignProspects(campaignId, picked.map((p) => p.id).toList());
      _refresh(ref);
      if (context.mounted) {
        showSnack(context, '${r.added} ajouté(s)${r.skipped > 0 ? ', ${r.skipped} ignoré(s) (déjà présents ou non contactables)' : ''}.');
      }
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(campaignDetailProvider(campaignId));
    final prospects = ref.watch(campaignProspectsProvider(campaignId));

    return Scaffold(
      appBar: AppBar(
        title: Text(value.value?.campaign.name ?? 'Campagne'),
        actions: [
          IconButton(
            tooltip: 'Modifier',
            icon: const Icon(Icons.edit_outlined),
            onPressed: () async {
              await context.push('/campaigns/$campaignId/edit');
              _refresh(ref);
            },
          ),
          IconButton(
            tooltip: 'Supprimer',
            icon: const Icon(Icons.delete_outline),
            onPressed: () async {
              if (!await confirmDialog(context,
                  title: 'Supprimer la campagne ?', message: 'Les prospects ne sont pas supprimés.', confirmLabel: 'Supprimer', destructive: true)) {
                return;
              }
              try {
                await ref.read(businessRepositoryProvider).deleteCampaign(campaignId);
                if (context.mounted) context.pop();
              } catch (e) {
                if (context.mounted) showSnack(context, errorMessage(e), error: true);
              }
            },
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _addProspects(context, ref),
        icon: const Icon(Icons.group_add_outlined),
        label: const Text('Ajouter des prospects'),
      ),
      body: AsyncView(
        value: value,
        onRetry: () => _refresh(ref),
        builder: (d) {
          final c = d.campaign;
          final r = d.results;
          return RefreshIndicator(
            onRefresh: () async => _refresh(ref),
            child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 96), children: [
              Wrap(spacing: 8, children: [
                if (c.status != null) Chip(label: Text(c.status!.label)),
                if (c.startsOn != null || c.endsOn != null) Chip(label: Text('${Fmt.date(c.startsOn)} → ${Fmt.date(c.endsOn)}')),
              ]),
              if (c.objective != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('Objectif : ${c.objective}')),
              if (c.targetAudience != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text('Public : ${c.targetAudience}')),
              if (c.products.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 4), child: Text('Produits : ${c.products.map((p) => p.name).join(', ')}')),
              const SectionTitle('Résultats réels'),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Wrap(spacing: 18, runSpacing: 12, children: [
                    _Stat('Ciblés', '${r.targeted}'),
                    _Stat('Contactés', '${r.contacted}'),
                    _Stat('Intéressés', '${r.interested}'),
                    _Stat('Convertis', '${r.converted}${c.targetConversions != null ? ' / ${c.targetConversions}' : ''}'),
                    _Stat('Conversion', Fmt.percent(r.conversionRate)),
                    _Stat('Ventes', '${r.salesCount}'),
                    _Stat("Chiffre d'affaires", Fmt.money(r.revenue)),
                    _Stat('Messages préparés', '${r.messagesPrepared}'),
                  ]),
                ),
              ),
              const SectionTitle('Prospects ciblés'),
              AsyncView(
                value: prospects,
                onRetry: () => ref.invalidate(campaignProspectsProvider(campaignId)),
                builder: (list) => list.isEmpty
                    ? const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('Aucun prospect dans cette campagne.')))
                    : Card(
                        child: Column(children: [
                          for (final item in list)
                            ListTile(
                              title: Text(item.prospect.fullName),
                              subtitle: Text(campaignProspectStatuses[item.status] ?? 'Ciblé'),
                              onTap: () => context.push('/prospects/${item.prospect.id}'),
                              trailing: PopupMenuButton<String>(
                                onSelected: (v) async {
                                  try {
                                    if (v == 'message') {
                                      context.push('/compose?prospect=${item.prospect.id}&campaign=$campaignId');
                                      return;
                                    }
                                    if (v == 'remove') {
                                      await ref.read(businessRepositoryProvider).removeCampaignProspect(campaignId, item.prospect.id);
                                    } else {
                                      await ref.read(businessRepositoryProvider).setCampaignProspectStatus(campaignId, item.prospect.id, v);
                                    }
                                    _refresh(ref);
                                  } catch (e) {
                                    if (context.mounted) showSnack(context, errorMessage(e), error: true);
                                  }
                                },
                                itemBuilder: (_) => [
                                  if (item.prospect.isContactable) const PopupMenuItem(value: 'message', child: Text('Préparer un message')),
                                  for (final s in campaignProspectStatuses.entries)
                                    PopupMenuItem(value: s.key, enabled: s.key != item.status, child: Text('Statut : ${s.value}')),
                                  const PopupMenuItem(value: 'remove', child: Text('Retirer de la campagne')),
                                ],
                              ),
                            ),
                        ]),
                      ),
              ),
            ]),
          );
        },
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.label, this.value);
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => SizedBox(
        width: 130,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(value, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold)),
          Text(label, style: Theme.of(context).textTheme.bodySmall),
        ]),
      );
}
