import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/widgets/common.dart';
import '../../data/repositories/prospect_repository.dart';
import 'prospect_providers.dart';
import 'prospect_tile.dart';

class ProspectListScreen extends ConsumerStatefulWidget {
  const ProspectListScreen({super.key});

  @override
  ConsumerState<ProspectListScreen> createState() => _ProspectListScreenState();
}

class _ProspectListScreenState extends ConsumerState<ProspectListScreen> {
  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _search.text = ref.read(prospectFilterProvider).search;
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 300) {
        ref.read(prospectListProvider.notifier).loadMore();
      }
    });
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _onSearch(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      final f = ref.read(prospectFilterProvider);
      ref.read(prospectFilterProvider.notifier).update(f.copyWith(search: value));
    });
  }

  @override
  Widget build(BuildContext context) {
    final filter = ref.watch(prospectFilterProvider);
    final list = ref.watch(prospectListProvider);
    final ref0 = ref.watch(referenceDataProvider).value;

    return Scaffold(
      appBar: AppBar(
        title: Text(list.value == null ? 'Prospects' : 'Prospects (${list.value!.total})'),
        actions: [
          IconButton(tooltip: 'Pipeline', icon: const Icon(Icons.view_kanban_outlined), onPressed: () => context.push('/pipeline')),
          PopupMenuButton<String>(
            tooltip: 'Trier',
            icon: const Icon(Icons.sort),
            initialValue: filter.sort,
            onSelected: (v) => ref.read(prospectFilterProvider.notifier).update(filter.copyWith(sort: v)),
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'recent', child: Text('Plus récents')),
              PopupMenuItem(value: 'name', child: Text('Nom')),
              PopupMenuItem(value: 'follow_up', child: Text('Prochaine relance')),
              PopupMenuItem(value: 'last_contact', child: Text('Dernier contact')),
            ],
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton(
        tooltip: 'Nouveau prospect',
        onPressed: () => context.push('/prospects/new'),
        child: const Icon(Icons.person_add_alt_1),
      ),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
          child: TextField(
            controller: _search,
            onChanged: _onSearch,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              hintText: 'Nom, téléphone, ville…',
              prefixIcon: const Icon(Icons.search),
              suffixIcon: _search.text.isEmpty
                  ? null
                  : IconButton(icon: const Icon(Icons.clear), onPressed: () {
                      _search.clear();
                      _onSearch('');
                    }),
              isDense: true,
            ),
          ),
        ),
        SizedBox(
          height: 44,
          child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12), children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4),
              child: FilterChip(
                label: const Text('À relancer'),
                selected: filter.followUpDue,
                onSelected: (v) => ref.read(prospectFilterProvider.notifier).update(filter.copyWith(followUpDue: v)),
              ),
            ),
            for (final level in ref0?.interestLevels ?? const [])
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: FilterChip(
                  label: Text(level.label),
                  selected: filter.interestLevel == level.value,
                  onSelected: (v) => ref.read(prospectFilterProvider.notifier).update(filter.copyWith(interestLevel: () => v ? level.value : null)),
                ),
              ),
            for (final stage in ref0?.stages ?? const [])
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: FilterChip(
                  label: Text(stage.label),
                  selected: filter.stage == stage.value,
                  onSelected: (v) => ref.read(prospectFilterProvider.notifier).update(filter.copyWith(stage: () => v ? stage.value : null)),
                ),
              ),
          ]),
        ),
        Expanded(
          child: AsyncView(
            value: list,
            onRetry: () => ref.invalidate(prospectListProvider),
            builder: (state) {
              if (state.items.isEmpty) {
                return EmptyState(
                  icon: Icons.people_outline,
                  title: filter == const ProspectFilter() ? 'Aucun prospect pour le moment' : 'Aucun résultat',
                  message: 'Ajoutez vos contacts intéressés par les produits FOREVER, avec leur accord.',
                  action: FilledButton.icon(
                    onPressed: () => context.push('/prospects/new'),
                    icon: const Icon(Icons.person_add_alt_1),
                    label: const Text('Ajouter un prospect'),
                  ),
                );
              }
              return RefreshIndicator(
                onRefresh: () => ref.refresh(prospectListProvider.future),
                child: ListView.separated(
                  controller: _scroll,
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.only(bottom: 88),
                  itemCount: state.items.length + (state.hasMore ? 1 : 0),
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    if (i >= state.items.length) {
                      return const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()));
                    }
                    final p = state.items[i];
                    return ProspectTile(prospect: p, onTap: () => context.push('/prospects/${p.id}'));
                  },
                ),
              );
            },
          ),
        ),
      ]),
    );
  }
}
