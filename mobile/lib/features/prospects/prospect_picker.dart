import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/widgets/common.dart';
import '../../data/models/prospect.dart';
import '../../data/repositories/prospect_repository.dart';

/// Sélection d'un ou plusieurs prospects par recherche.
Future<List<Prospect>?> pickProspects(BuildContext context, {bool multiple = false, bool contactableOnly = false, String title = 'Choisir un prospect'}) {
  return showModalBottomSheet<List<Prospect>>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => FractionallySizedBox(
      heightFactor: 0.9,
      child: _Picker(multiple: multiple, contactableOnly: contactableOnly, title: title),
    ),
  );
}

class _Picker extends ConsumerStatefulWidget {
  const _Picker({required this.multiple, required this.contactableOnly, required this.title});

  final bool multiple;
  final bool contactableOnly;
  final String title;

  @override
  ConsumerState<_Picker> createState() => _PickerState();
}

class _PickerState extends ConsumerState<_Picker> {
  final _selected = <int, Prospect>{};
  List<Prospect> _items = const [];
  bool _loading = true;
  String? _error;
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _load('');
  }

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  Future<void> _load(String search) async {
    setState(() => _loading = true);
    try {
      final page = await ref.read(prospectRepositoryProvider).list(ProspectFilter(search: search, sort: 'name'));
      setState(() {
        _items = widget.contactableOnly ? page.items.where((p) => p.isContactable).toList() : page.items;
        _error = null;
      });
    } catch (e) {
      setState(() => _error = errorMessage(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) => Column(children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(children: [
            Expanded(child: Text(widget.title, style: Theme.of(context).textTheme.titleLarge)),
            if (widget.multiple)
              FilledButton(
                onPressed: _selected.isEmpty ? null : () => Navigator.pop(context, _selected.values.toList()),
                child: Text('Valider (${_selected.length})'),
              ),
          ]),
        ),
        Padding(
          padding: const EdgeInsets.all(16),
          child: TextField(
            autofocus: !widget.multiple,
            decoration: const InputDecoration(hintText: 'Rechercher…', prefixIcon: Icon(Icons.search), isDense: true),
            onChanged: (v) {
              _debounce?.cancel();
              _debounce = Timer(const Duration(milliseconds: 350), () => _load(v));
            },
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _error != null
                  ? ErrorView(message: _error!)
                  : _items.isEmpty
                      ? const EmptyState(icon: Icons.search_off, title: 'Aucun prospect trouvé')
                      : ListView(children: [
                          for (final p in _items)
                            widget.multiple
                                ? CheckboxListTile(
                                    value: _selected.containsKey(p.id),
                                    title: Text(p.fullName),
                                    subtitle: Text([p.phone, p.city].whereType<String>().join(' · ')),
                                    onChanged: (v) => setState(() => v == true ? _selected[p.id] = p : _selected.remove(p.id)),
                                  )
                                : ListTile(
                                    title: Text(p.fullName),
                                    subtitle: Text([p.phone, p.city].whereType<String>().join(' · ')),
                                    onTap: () => Navigator.pop(context, [p]),
                                  ),
                        ]),
        ),
      ]);
}
