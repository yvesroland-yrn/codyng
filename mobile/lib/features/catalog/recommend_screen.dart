import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/ai.dart';

/// Recommandation de produits du catalogue selon les besoins exprimés.
class RecommendScreen extends ConsumerStatefulWidget {
  const RecommendScreen({super.key, this.prospectId});
  final int? prospectId;

  @override
  ConsumerState<RecommendScreen> createState() => _RecommendScreenState();
}

class _RecommendScreenState extends ConsumerState<RecommendScreen> {
  final _needs = TextEditingController();
  List<ProductRecommendation>? _items;
  String? _note;

  @override
  void initState() {
    super.initState();
    if (widget.prospectId != null) {
      ref.read(prospectRepositoryProvider).get(widget.prospectId!).then((p) {
        if (mounted && _needs.text.isEmpty) {
          setState(() => _needs.text = [p.needs, if (p.interests.isNotEmpty) 'Intérêts : ${p.interests.join(', ')}'].whereType<String>().join('. '));
        }
      }).catchError((Object _) {});
    }
  }

  @override
  void dispose() {
    _needs.dispose();
    super.dispose();
  }

  Future<void> _run() async {
    if (_needs.text.trim().length < 3) {
      showSnack(context, 'Décrivez le besoin du prospect.', error: true);
      return;
    }
    try {
      final r = await ref.read(aiRepositoryProvider).recommend(_needs.text.trim(), prospectId: widget.prospectId);
      setState(() {
        _items = r.items;
        _note = r.note;
      });
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Conseiller un produit')),
        body: ListView(padding: const EdgeInsets.all(16), children: [
          TextField(
            controller: _needs,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'Besoins exprimés', hintText: 'Ex. cherche une boisson pour la vitalité au quotidien'),
          ),
          const SizedBox(height: 12),
          BusyButton(label: 'Trouver dans le catalogue', icon: Icons.auto_awesome, onPressed: _run),
          const SizedBox(height: 16),
          if (_note != null) InfoBanner(text: _note!),
          if (_items != null && _items!.isEmpty && _note == null)
            const InfoBanner(text: 'Aucun produit du catalogue ne correspond à ce besoin.'),
          for (final r in _items ?? const <ProductRecommendation>[])
            Card(
              margin: const EdgeInsets.only(top: 10),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text(r.name, style: Theme.of(context).textTheme.titleMedium)),
                    Text(Fmt.money(r.price, r.currency)),
                  ]),
                  const SizedBox(height: 6),
                  Text(r.reason),
                  for (final w in r.warnings) Padding(padding: const EdgeInsets.only(top: 6), child: InfoBanner(text: w, icon: Icons.warning_amber, color: Colors.orange)),
                  const SizedBox(height: 8),
                  Wrap(spacing: 8, children: [
                    TextButton(onPressed: () => context.push('/catalog/${r.productId}'), child: const Text('Voir la fiche')),
                    TextButton(
                      onPressed: () => context.push('/compose?product=${r.productId}${widget.prospectId != null ? '&prospect=${widget.prospectId}' : ''}'),
                      child: const Text('Préparer un message'),
                    ),
                  ]),
                ]),
              ),
            ),
        ]),
      );
}
