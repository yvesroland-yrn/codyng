import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_exception.dart';
import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/utils/validators.dart';
import '../../core/widgets/common.dart';
import '../../core/widgets/pickers.dart';
import '../../data/models/product.dart';

class CampaignFormScreen extends ConsumerStatefulWidget {
  const CampaignFormScreen({super.key, this.campaignId});
  final int? campaignId;

  @override
  ConsumerState<CampaignFormScreen> createState() => _CampaignFormScreenState();
}

class _CampaignFormScreenState extends ConsumerState<CampaignFormScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _objective = TextEditingController();
  final _audience = TextEditingController();
  final _target = TextEditingController();
  DateTime? _start;
  DateTime? _end;
  String _status = 'draft';
  final Set<int> _productIds = {};
  List<Product> _products = const [];
  bool _loaded = false;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    ref.read(catalogRepositoryProvider).products().then((p) {
      if (mounted) setState(() => _products = p.items);
    }).catchError((Object _) {});
    if (widget.campaignId == null) {
      _loaded = true;
    } else {
      ref.read(businessRepositoryProvider).campaign(widget.campaignId!).then((d) {
        final c = d.campaign;
        if (!mounted) return;
        setState(() {
          _name.text = c.name;
          _objective.text = c.objective ?? '';
          _audience.text = c.targetAudience ?? '';
          _target.text = c.targetConversions?.toString() ?? '';
          _start = c.startsOn;
          _end = c.endsOn;
          _status = c.status?.value ?? 'draft';
          _productIds.addAll(c.products.map((p) => p.id));
          _loaded = true;
        });
      }).catchError((Object e) {
        if (mounted) showSnack(context, errorMessage(e), error: true);
      });
    }
  }

  @override
  void dispose() {
    for (final c in [_name, _objective, _audience, _target]) {
      c.dispose();
    }
    super.dispose();
  }

  String? _day(DateTime? d) => d?.toIso8601String().substring(0, 10);

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _error = null);
    try {
      final c = await ref.read(businessRepositoryProvider).saveCampaign({
        'name': _name.text.trim(),
        'objective': _objective.text.trim().isEmpty ? null : _objective.text.trim(),
        'target_audience': _audience.text.trim().isEmpty ? null : _audience.text.trim(),
        'starts_on': _day(_start),
        'ends_on': _day(_end),
        'status': _status,
        'target_conversions': int.tryParse(_target.text.trim()),
        'product_ids': _productIds.toList(),
      }, id: widget.campaignId);
      if (!mounted) return;
      showSnack(context, 'Campagne enregistrée.');
      if (widget.campaignId == null) {
        context.pushReplacement('/campaigns/${c.id}');
      } else {
        context.pop();
      }
    } on ApiException catch (e) {
      setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final statuses = ref.watch(referenceDataProvider).value?.campaignStatuses ?? const [];
    return Scaffold(
      appBar: AppBar(title: Text(widget.campaignId == null ? 'Nouvelle campagne' : 'Modifier la campagne')),
      body: !_loaded
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _form,
              child: ListView(padding: const EdgeInsets.all(16), children: [
                TextFormField(
                  controller: _name,
                  decoration: InputDecoration(labelText: 'Nom *', errorText: _error?.fieldError('name')),
                  validator: (v) => Validators.required(v, 'Le nom'),
                ),
                const SizedBox(height: 12),
                TextFormField(controller: _objective, maxLines: 2, decoration: const InputDecoration(labelText: 'Objectif')),
                const SizedBox(height: 12),
                TextFormField(controller: _audience, maxLines: 2, decoration: const InputDecoration(labelText: 'Public visé')),
                const SizedBox(height: 12),
                Row(children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      icon: const Icon(Icons.event),
                      label: Text(_start == null ? 'Début' : Fmt.date(_start)),
                      onPressed: () async {
                        final d = await pickDate(context, initial: _start);
                        if (d != null) setState(() => _start = d);
                      },
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: OutlinedButton.icon(
                      icon: const Icon(Icons.event_available),
                      label: Text(_end == null ? 'Fin' : Fmt.date(_end)),
                      onPressed: () async {
                        final d = await pickDate(context, initial: _end ?? _start);
                        if (d != null) setState(() => _end = d);
                      },
                    ),
                  ),
                ]),
                if (_error?.fieldError('ends_on') != null)
                  Padding(padding: const EdgeInsets.only(top: 4), child: Text(_error!.fieldError('ends_on')!, style: TextStyle(color: Theme.of(context).colorScheme.error))),
                const SizedBox(height: 12),
                if (statuses.isNotEmpty)
                  DropdownButtonFormField<String>(
                    initialValue: _status,
                    decoration: const InputDecoration(labelText: 'Statut'),
                    items: [for (final s in statuses) DropdownMenuItem(value: s.value, child: Text(s.label))],
                    onChanged: (v) => setState(() => _status = v ?? _status),
                  ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _target,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: 'Objectif de conversions (facultatif)'),
                ),
                if (_products.isNotEmpty) ...[
                  const SectionTitle('Produits mis en avant'),
                  Wrap(spacing: 8, runSpacing: 4, children: [
                    for (final p in _products)
                      FilterChip(
                        label: Text(p.name),
                        selected: _productIds.contains(p.id),
                        onSelected: (v) => setState(() => v ? _productIds.add(p.id) : _productIds.remove(p.id)),
                      ),
                  ]),
                ],
                if (_error != null && _error!.errors.isEmpty) ...[
                  const SizedBox(height: 12),
                  InfoBanner(text: _error!.message, icon: Icons.error_outline, color: Theme.of(context).colorScheme.error),
                ],
                const SizedBox(height: 20),
                BusyButton(label: 'Enregistrer', icon: Icons.check, onPressed: _save),
              ]),
            ),
    );
  }
}
