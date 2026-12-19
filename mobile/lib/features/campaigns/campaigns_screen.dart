import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/campaign.dart';

final campaignsProvider = FutureProvider.autoDispose<List<Campaign>>((ref) => ref.watch(businessRepositoryProvider).campaigns());

class CampaignsScreen extends ConsumerWidget {
  const CampaignsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(campaignsProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Campagnes')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () async {
          await context.push('/campaigns/new');
          ref.invalidate(campaignsProvider);
        },
        icon: const Icon(Icons.add),
        label: const Text('Nouvelle campagne'),
      ),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(campaignsProvider),
        builder: (items) => items.isEmpty
            ? const EmptyState(
                icon: Icons.campaign_outlined,
                title: 'Aucune campagne',
                message: 'Regroupez des prospects autour d\'un objectif (ex. lancement d\'un produit) et suivez les résultats réels.',
              )
            : RefreshIndicator(
                onRefresh: () => ref.refresh(campaignsProvider.future),
                child: ListView.separated(
                  padding: const EdgeInsets.only(bottom: 88),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    final c = items[i];
                    final dates = [if (c.startsOn != null) 'du ${Fmt.date(c.startsOn)}', if (c.endsOn != null) 'au ${Fmt.date(c.endsOn)}'].join(' ');
                    return ListTile(
                      leading: const CircleAvatar(child: Icon(Icons.campaign_outlined)),
                      title: Text(c.name),
                      subtitle: Text([c.status?.label, if (dates.isNotEmpty) dates].whereType<String>().join(' · ')),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () async {
                        await context.push('/campaigns/${c.id}');
                        ref.invalidate(campaignsProvider);
                      },
                    );
                  },
                ),
              ),
      ),
    );
  }
}
