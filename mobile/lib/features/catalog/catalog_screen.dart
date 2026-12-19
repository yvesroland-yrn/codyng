import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/common.dart';
import '../../data/models/product.dart';

typedef CatalogQuery = ({String search, int? categoryId});

final catalogQueryProvider = NotifierProvider<_Query, CatalogQuery>(_Query.new);

class _Query extends Notifier<CatalogQuery> {
  @override
  CatalogQuery build() => (search: '', categoryId: null);
  void set(CatalogQuery q) => state = q;
}

final categoriesProvider = FutureProvider<List<ProductCategory>>((ref) => ref.watch(catalogRepositoryProvider).categories());

final productsProvider = FutureProvider.autoDispose<Paginated<Product>>((ref) {
  final q = ref.watch(catalogQueryProvider);
  return ref.watch(catalogRepositoryProvider).products(search: q.search, categoryId: q.categoryId);
});

class CatalogScreen extends ConsumerStatefulWidget {
  const CatalogScreen({super.key});

  @override
  ConsumerState<CatalogScreen> createState() => _CatalogScreenState();
}

class _CatalogScreenState extends ConsumerState<CatalogScreen> {
  Timer? _debounce;

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final q = ref.watch(catalogQueryProvider);
    final categories = ref.watch(categoriesProvider).value ?? const [];
    final products = ref.watch(productsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Catalogue FOREVER')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => context.push('/catalog/recommend'),
        icon: const Icon(Icons.auto_awesome),
        label: const Text('Conseiller un produit'),
      ),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
          child: TextField(
            decoration: const InputDecoration(hintText: 'Rechercher un produit…', prefixIcon: Icon(Icons.search), isDense: true),
            onChanged: (v) {
              _debounce?.cancel();
              _debounce = Timer(const Duration(milliseconds: 400), () => ref.read(catalogQueryProvider.notifier).set((search: v, categoryId: q.categoryId)));
            },
          ),
        ),
        if (categories.isNotEmpty)
          SizedBox(
            height: 44,
            child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12), children: [
              for (final c in categories)
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                  child: FilterChip(
                    label: Text('${c.name}${c.productsCount != null ? ' (${c.productsCount})' : ''}'),
                    selected: q.categoryId == c.id,
                    onSelected: (v) => ref.read(catalogQueryProvider.notifier).set((search: q.search, categoryId: v ? c.id : null)),
                  ),
                ),
            ]),
          ),
        Expanded(
          child: AsyncView(
            value: products,
            onRetry: () => ref.invalidate(productsProvider),
            builder: (page) => page.items.isEmpty
                ? const EmptyState(
                    icon: Icons.spa_outlined,
                    title: 'Aucun produit',
                    message: "Le catalogue officiel est renseigné par l'administrateur.",
                  )
                : ListView.separated(
                    padding: const EdgeInsets.only(bottom: 88),
                    itemCount: page.items.length,
                    separatorBuilder: (_, _) => const Divider(height: 1),
                    itemBuilder: (context, i) {
                      final p = page.items[i];
                      return ListTile(
                        leading: _ProductImage(url: p.imageUrl),
                        title: Text(p.name),
                        subtitle: Text([p.categoryName, if (!p.isAvailable) 'Indisponible'].whereType<String>().join(' · ')),
                        trailing: Text(p.price == null ? '—' : Fmt.money(p.price, p.currency)),
                        onTap: () => context.push('/catalog/${p.id}'),
                      );
                    },
                  ),
          ),
        ),
      ]),
    );
  }
}

class _ProductImage extends StatelessWidget {
  const _ProductImage({this.url, this.size = 48});
  final String? url;
  final double size;

  @override
  Widget build(BuildContext context) => ClipRRect(
        borderRadius: BorderRadius.circular(10),
        child: SizedBox(
          width: size,
          height: size,
          child: url == null
              ? ColoredBox(color: Theme.of(context).colorScheme.primaryContainer, child: const Icon(Icons.spa_outlined))
              : Image.network(url!, fit: BoxFit.cover, errorBuilder: (_, _, _) => const Icon(Icons.spa_outlined)),
        ),
      );
}

class ProductImage extends _ProductImage {
  const ProductImage({super.url, super.size});
}
