import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../data/models/prospect.dart';
import '../../data/repositories/prospect_repository.dart';

final prospectFilterProvider = NotifierProvider<ProspectFilterController, ProspectFilter>(ProspectFilterController.new);

class ProspectFilterController extends Notifier<ProspectFilter> {
  @override
  ProspectFilter build() => const ProspectFilter();
  void update(ProspectFilter f) => state = f;
}

/// Liste paginée des prospects (chargement progressif).
class ProspectListState {
  const ProspectListState({this.items = const [], this.page = 0, this.hasMore = true, this.total = 0, this.loadingMore = false});

  final List<Prospect> items;
  final int page;
  final bool hasMore;
  final int total;
  final bool loadingMore;
}

class ProspectListController extends AsyncNotifier<ProspectListState> {
  @override
  Future<ProspectListState> build() async {
    final filter = ref.watch(prospectFilterProvider);
    final page = await ref.read(prospectRepositoryProvider).list(filter);
    return ProspectListState(items: page.items, page: 1, hasMore: page.hasMore, total: page.total);
  }

  Future<void> loadMore() async {
    final current = state.value;
    if (current == null || !current.hasMore || current.loadingMore) return;
    state = AsyncData(ProspectListState(items: current.items, page: current.page, hasMore: true, total: current.total, loadingMore: true));
    try {
      final next = await ref.read(prospectRepositoryProvider).list(ref.read(prospectFilterProvider), page: current.page + 1);
      state = AsyncData(ProspectListState(
        items: [...current.items, ...next.items],
        page: next.currentPage,
        hasMore: next.hasMore,
        total: next.total,
      ));
    } catch (_) {
      state = AsyncData(ProspectListState(items: current.items, page: current.page, hasMore: false, total: current.total));
    }
  }
}

final prospectListProvider = AsyncNotifierProvider<ProspectListController, ProspectListState>(ProspectListController.new);

final prospectDetailProvider = FutureProvider.autoDispose.family<Prospect, int>(
  (ref, id) => ref.watch(prospectRepositoryProvider).get(id),
);

final pipelineProvider = FutureProvider.autoDispose<List<PipelineColumn>>((ref) => ref.watch(prospectRepositoryProvider).pipeline());

/// À appeler après toute modification d'un prospect.
void refreshProspects(WidgetRef ref, [int? id]) {
  ref.invalidate(prospectListProvider);
  ref.invalidate(pipelineProvider);
  if (id != null) ref.invalidate(prospectDetailProvider(id));
}
