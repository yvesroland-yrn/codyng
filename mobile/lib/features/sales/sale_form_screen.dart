import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_exception.dart';
import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/product.dart';
import '../../data/models/prospect.dart';
import '../prospects/prospect_picker.dart';
import '../prospects/prospect_providers.dart';

class _Line {
  _Line(this.product) : qty = TextEditingController(text: '1'), price = TextEditingController(text: product.price?.round().toString() ?? '');
  final Product product;
  final TextEditingController qty;
  final TextEditingController price;
}

/// Enregistrement d'une vente réelle. Le prix vient de la saisie, sinon du catalogue.
class SaleFormScreen extends ConsumerStatefulWidget {
  const SaleFormScreen({super.key, this.prospectId});
  final int? prospectId;

  @override
  ConsumerState<SaleFormScreen> createState() => _SaleFormScreenState();
}

class _SaleFormScreenState extends ConsumerState<SaleFormScreen> {
  Prospect? _prospect;
  List<Product> _products = const [];
  final List<_Line> _lines = [];
  final _notes = TextEditingController();
  String? _error;

  @override
  void initState() {
    super.initState();
    if (widget.prospectId != null) {
      ref.read(prospectRepositoryProvider).get(widget.prospectId!).then((p) {
        if (mounted) setState(() => _prospect = p);
      }).catchError((Object _) {});
    }
    ref.read(catalogRepositoryProvider).products().then((p) {
      if (mounted) setState(() => _products = p.items.where((x) => x.isAvailable).toList());
    }).catchError((Object _) {});
  }

  @override
  void dispose() {
    _notes.dispose();
    for (final l in _lines) {
      l.qty.dispose();
      l.price.dispose();
    }
    super.dispose();
  }

  double get _total => _lines.fold(0, (sum, l) => sum + (int.tryParse(l.qty.text) ?? 0) * (double.tryParse(l.price.text) ?? 0));

  Future<void> _addProduct() async {
    final p = await showModalBottomSheet<Product>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (context) => FractionallySizedBox(
        heightFactor: 0.8,
        child: ListView(children: [
          for (final p in _products)
            ListTile(title: Text(p.name), trailing: Text(Fmt.money(p.price, p.currency)), onTap: () => Navigator.pop(context, p)),
        ]),
      ),
    );
    if (p != null) setState(() => _lines.add(_Line(p)));
  }

  Future<void> _save() async {
    if (_prospect == null) {
      setState(() => _error = 'Choisissez le prospect ou client.');
      return;
    }
    if (_lines.isEmpty) {
      setState(() => _error = 'Ajoutez au moins un produit.');
      return;
    }
    setState(() => _error = null);
    try {
      await ref.read(businessRepositoryProvider).recordSale(
            prospectId: _prospect!.customerId == null ? _prospect!.id : null,
            customerId: _prospect!.customerId,
            notes: _notes.text.trim().isEmpty ? null : _notes.text.trim(),
            items: [
              for (final l in _lines)
                {
                  'product_id': l.product.id,
                  'quantity': int.tryParse(l.qty.text) ?? 1,
                  if (double.tryParse(l.price.text) != null) 'unit_price': double.parse(l.price.text),
                },
            ],
          );
      refreshProspects(ref, _prospect!.id);
      if (!mounted) return;
      showSnack(context, 'Vente enregistrée. Félicitations !');
      context.pop();
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Enregistrer une vente')),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          Card(
            child: ListTile(
              leading: const Icon(Icons.person_outline),
              title: Text(_prospect?.fullName ?? 'Choisir le client'),
              subtitle: Text(_prospect == null ? 'Prospect ou client existant' : (_prospect!.customerId != null ? 'Déjà client' : 'Deviendra client')),
              trailing: const Icon(Icons.edit_outlined),
              onTap: () async {
                final picked = await pickProspects(context, title: 'Client');
                if (picked != null && picked.isNotEmpty) setState(() => _prospect = picked.first);
              },
            ),
          ),
          const SectionTitle('Produits'),
          for (final l in _lines)
            Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text(l.product.name, style: const TextStyle(fontWeight: FontWeight.w600))),
                    IconButton(tooltip: 'Retirer', icon: const Icon(Icons.close), onPressed: () => setState(() => _lines.remove(l))),
                  ]),
                  Row(children: [
                    SizedBox(
                      width: 90,
                      child: TextField(
                        controller: l.qty,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(labelText: 'Qté', isDense: true),
                        onChanged: (_) => setState(() {}),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: TextField(
                        controller: l.price,
                        keyboardType: TextInputType.number,
                        decoration: InputDecoration(
                          labelText: 'Prix unitaire (FCFA)',
                          helperText: l.product.price == null ? 'Prix non renseigné au catalogue : saisissez-le' : null,
                          isDense: true,
                        ),
                        onChanged: (_) => setState(() {}),
                      ),
                    ),
                  ]),
                ]),
              ),
            ),
          OutlinedButton.icon(
            onPressed: _products.isEmpty ? null : _addProduct,
            icon: const Icon(Icons.add),
            label: Text(_products.isEmpty ? 'Catalogue vide' : 'Ajouter un produit'),
          ),
          const SizedBox(height: 12),
          TextField(controller: _notes, decoration: const InputDecoration(labelText: 'Note (facultatif)')),
          const SizedBox(height: 16),
          Text('Total : ${Fmt.money(_total)}', style: Theme.of(context).textTheme.titleLarge, textAlign: TextAlign.end),
          if (_error != null) ...[
            const SizedBox(height: 12),
            InfoBanner(text: _error!, icon: Icons.error_outline, color: Theme.of(context).colorScheme.error),
          ],
          const SizedBox(height: 16),
          BusyButton(label: 'Enregistrer la vente', icon: Icons.check, onPressed: _save),
        ]),
      );
}
