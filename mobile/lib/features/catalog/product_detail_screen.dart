import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/product.dart';
import 'catalog_screen.dart';

final productDetailProvider = FutureProvider.autoDispose.family<Product, int>((ref, id) => ref.watch(catalogRepositoryProvider).product(id));

class ProductDetailScreen extends ConsumerWidget {
  const ProductDetailScreen({super.key, required this.productId});
  final int productId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(productDetailProvider(productId));
    return Scaffold(
      appBar: AppBar(title: Text(value.value?.name ?? 'Produit')),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(productDetailProvider(productId)),
        builder: (p) {
          final theme = Theme.of(context);
          Widget section(String title, String? text) => text == null || text.isEmpty
              ? const SizedBox.shrink()
              : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [SectionTitle(title), Text(text)]);
          return ListView(padding: const EdgeInsets.all(16), children: [
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              ProductImage(url: p.imageUrl, size: 96),
              const SizedBox(width: 16),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(p.name, style: theme.textTheme.titleLarge),
                  if (p.reference != null) Text('Réf. ${p.reference}', style: theme.textTheme.bodySmall),
                  if (p.categoryName != null) Text(p.categoryName!),
                  const SizedBox(height: 8),
                  Text(Fmt.money(p.price, p.currency), style: theme.textTheme.titleMedium?.copyWith(color: theme.colorScheme.primary)),
                  if (p.format != null) Text(p.format!),
                  if (!p.isAvailable) Text('Actuellement indisponible', style: TextStyle(color: theme.colorScheme.error)),
                ]),
              ),
            ]),
            const SizedBox(height: 12),
            const InfoBanner(
              icon: Icons.health_and_safety_outlined,
              text: "Informations officielles uniquement. Les produits FOREVER ne sont pas des médicaments : ne promettez ni guérison ni résultat garanti.",
            ),
            section('Description', p.description),
            section('Composition', p.composition),
            if (p.sellingPoints.isNotEmpty) ...[
              const SectionTitle('Arguments autorisés'),
              for (final s in p.sellingPoints) Padding(padding: const EdgeInsets.only(bottom: 4), child: Text('• $s')),
            ],
            section("Conseils d'utilisation", p.usageInstructions),
            if (p.officialSourceUrl != null)
              TextButton.icon(
                onPressed: () => launchUrl(Uri.parse(p.officialSourceUrl!), mode: LaunchMode.externalApplication),
                icon: const Icon(Icons.open_in_new),
                label: const Text('Fiche officielle'),
              ),
            const SizedBox(height: 20),
            FilledButton.icon(
              onPressed: () => context.push('/compose?product=${p.id}'),
              icon: const Icon(Icons.chat_outlined),
              label: const Text('Présenter ce produit à un prospect'),
            ),
          ]);
        },
      ),
    );
  }
}
