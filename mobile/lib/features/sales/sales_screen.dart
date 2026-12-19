import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/sale.dart';

final salesProvider = FutureProvider.autoDispose<List<Sale>>((ref) => ref.watch(businessRepositoryProvider).sales());
final customersProvider = FutureProvider.autoDispose<List<Customer>>((ref) => ref.watch(businessRepositoryProvider).customers());

class SalesScreen extends ConsumerWidget {
  const SalesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => DefaultTabController(
        length: 2,
        child: Scaffold(
          appBar: AppBar(
            title: const Text('Ventes et clients'),
            bottom: const TabBar(tabs: [Tab(text: 'Ventes'), Tab(text: 'Clients')]),
          ),
          floatingActionButton: FloatingActionButton.extended(
            onPressed: () async {
              await context.push('/sales/new');
              ref.invalidate(salesProvider);
              ref.invalidate(customersProvider);
            },
            icon: const Icon(Icons.add),
            label: const Text('Vente'),
          ),
          body: TabBarView(children: [_SalesTab(), _CustomersTab()]),
        ),
      );
}

class _SalesTab extends ConsumerWidget {
  @override
  Widget build(BuildContext context, WidgetRef ref) => AsyncView(
        value: ref.watch(salesProvider),
        onRetry: () => ref.invalidate(salesProvider),
        builder: (items) => items.isEmpty
            ? const EmptyState(icon: Icons.point_of_sale_outlined, title: 'Aucune vente enregistrée')
            : RefreshIndicator(
                onRefresh: () => ref.refresh(salesProvider.future),
                child: ListView.separated(
                  padding: const EdgeInsets.only(bottom: 88),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    final s = items[i];
                    return ListTile(
                      title: Text(s.customerName ?? 'Client'),
                      subtitle: Text([
                        Fmt.date(s.soldAt),
                        s.items.map((it) => '${it.quantity} × ${it.productName ?? 'produit'}').join(', '),
                        if (s.isCancelled) 'ANNULÉE',
                      ].where((t) => t.isNotEmpty).join(' · ')),
                      trailing: Text(
                        Fmt.money(s.total, s.currency),
                        style: TextStyle(decoration: s.isCancelled ? TextDecoration.lineThrough : null, fontWeight: FontWeight.w600),
                      ),
                      onLongPress: s.isCancelled
                          ? null
                          : () async {
                              if (!await confirmDialog(context,
                                  title: 'Annuler cette vente ?', message: 'Elle sera exclue des statistiques.', confirmLabel: 'Annuler la vente', destructive: true)) {
                                return;
                              }
                              try {
                                await ref.read(businessRepositoryProvider).cancelSale(s.id);
                                ref.invalidate(salesProvider);
                              } catch (e) {
                                if (context.mounted) showSnack(context, errorMessage(e), error: true);
                              }
                            },
                    );
                  },
                ),
              ),
      );
}

class _CustomersTab extends ConsumerWidget {
  @override
  Widget build(BuildContext context, WidgetRef ref) => AsyncView(
        value: ref.watch(customersProvider),
        onRetry: () => ref.invalidate(customersProvider),
        builder: (items) => items.isEmpty
            ? const EmptyState(icon: Icons.people_alt_outlined, title: 'Aucun client', message: 'Un prospect devient client à sa première vente.')
            : ListView.separated(
                padding: const EdgeInsets.only(bottom: 88),
                itemCount: items.length,
                separatorBuilder: (_, _) => const Divider(height: 1),
                itemBuilder: (context, i) {
                  final c = items[i];
                  return ListTile(
                    leading: CircleAvatar(child: Text(c.name.isEmpty ? '?' : c.name[0].toUpperCase())),
                    title: Text(c.name),
                    subtitle: Text([c.phone, c.city, if (c.salesCount != null) '${c.salesCount} achat(s)'].whereType<String>().join(' · ')),
                    trailing: c.totalSpent == null ? null : Text(Fmt.money(c.totalSpent)),
                  );
                },
              ),
      );
}
