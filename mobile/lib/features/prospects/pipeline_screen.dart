import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/common.dart';
import '../../data/models/prospect.dart';
import 'prospect_providers.dart';

/// Pipeline Kanban : appui long sur une carte puis glisser vers une autre colonne.
class PipelineScreen extends ConsumerWidget {
  const PipelineScreen({super.key});

  Future<void> _move(BuildContext context, WidgetRef ref, Prospect p, PipelineColumn target) async {
    if (p.stage?.value == target.stage.value) return;
    String? reason;
    if (target.stage.value == 'lost') {
      final c = TextEditingController();
      reason = await showDialog<String>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Raison de la perte'),
          content: TextField(controller: c, autofocus: true),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Annuler')),
            FilledButton(onPressed: () => Navigator.pop(context, c.text.trim().isEmpty ? null : c.text.trim()), child: const Text('OK')),
          ],
        ),
      );
      if (reason == null) return;
    }
    try {
      await ref.read(prospectRepositoryProvider).moveToStage(p.id, target.stage.value, lostReason: reason);
      refreshProspects(ref, p.id);
      if (context.mounted) showSnack(context, '${p.fullName} → ${target.stage.label}');
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(pipelineProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Pipeline commercial')),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(pipelineProvider),
        builder: (columns) => ListView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.all(12),
          children: [
            for (final col in columns)
              DragTarget<Prospect>(
                onWillAcceptWithDetails: (d) => d.data.stage?.value != col.stage.value,
                onAcceptWithDetails: (d) => _move(context, ref, d.data, col),
                builder: (context, candidates, _) => Container(
                  width: 260,
                  margin: const EdgeInsets.only(right: 12),
                  decoration: BoxDecoration(
                    color: candidates.isNotEmpty
                        ? AppTheme.stageColor(col.stage.value).withValues(alpha: 0.15)
                        : Theme.of(context).colorScheme.surfaceContainerHighest.withValues(alpha: 0.5),
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: Column(children: [
                    Padding(
                      padding: const EdgeInsets.all(12),
                      child: Row(children: [
                        Container(width: 10, height: 10, decoration: BoxDecoration(color: AppTheme.stageColor(col.stage.value), shape: BoxShape.circle)),
                        const SizedBox(width: 8),
                        Expanded(child: Text(col.stage.label, style: const TextStyle(fontWeight: FontWeight.w600))),
                        Text('${col.total}'),
                      ]),
                    ),
                    Expanded(
                      child: col.prospects.isEmpty
                          ? const Center(child: Text('—'))
                          : ListView(padding: const EdgeInsets.fromLTRB(8, 0, 8, 8), children: [
                              for (final p in col.prospects)
                                LongPressDraggable<Prospect>(
                                  data: p,
                                  feedback: Material(
                                    elevation: 6,
                                    borderRadius: BorderRadius.circular(12),
                                    child: SizedBox(width: 240, child: _Card(prospect: p)),
                                  ),
                                  childWhenDragging: Opacity(opacity: 0.3, child: _Card(prospect: p)),
                                  child: GestureDetector(onTap: () => context.push('/prospects/${p.id}'), child: _Card(prospect: p)),
                                ),
                              if (col.total > col.prospects.length)
                                Padding(
                                  padding: const EdgeInsets.all(8),
                                  child: Text('+ ${col.total - col.prospects.length} autres (voir la liste)', textAlign: TextAlign.center),
                                ),
                            ]),
                    ),
                  ]),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.prospect});
  final Prospect prospect;

  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.only(bottom: 8),
        child: Padding(
          padding: const EdgeInsets.all(10),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(prospect.fullName, style: const TextStyle(fontWeight: FontWeight.w600)),
            if (prospect.city != null) Text(prospect.city!, style: Theme.of(context).textTheme.bodySmall),
            if (prospect.interestLevel != null) ...[const SizedBox(height: 6), ValueChip.interest(prospect.interestLevel!)],
          ]),
        ),
      );
}
