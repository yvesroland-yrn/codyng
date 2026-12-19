import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/session.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/common.dart';

final reportPeriodProvider = NotifierProvider<_Period, String>(_Period.new);

class _Period extends Notifier<String> {
  @override
  String build() => 'month';
  void set(String v) => state = v;
}

final periodReportProvider =
    FutureProvider.autoDispose<Map<String, dynamic>>((ref) => ref.watch(businessRepositoryProvider).periodReport(ref.watch(reportPeriodProvider)));
final teamReportProvider = FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) => ref.watch(businessRepositoryProvider).teamReport());

const _metrics = {
  'new_prospects': 'Nouveaux prospects',
  'interactions': 'Échanges',
  'sales_count': 'Ventes',
  'revenue': "Chiffre d'affaires",
  'new_customers': 'Nouveaux clients',
};

class ReportsScreen extends ConsumerWidget {
  const ReportsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final period = ref.watch(reportPeriodProvider);
    final user = ref.watch(currentUserProvider);
    final canTeam = user != null && (user.can('reports.view_team') || user.can('reports.view_global'));

    return Scaffold(
      appBar: AppBar(title: const Text('Rapports')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        SegmentedButton<String>(
          segments: const [
            ButtonSegment(value: 'day', label: Text('Jour')),
            ButtonSegment(value: 'week', label: Text('Semaine')),
            ButtonSegment(value: 'month', label: Text('Mois')),
          ],
          selected: {period},
          onSelectionChanged: (s) => ref.read(reportPeriodProvider.notifier).set(s.first),
        ),
        const SizedBox(height: 12),
        AsyncView(
          value: ref.watch(periodReportProvider),
          onRetry: () => ref.invalidate(periodReportProvider),
          builder: (r) {
            final current = asMap(r['current']);
            final evolution = asMap(r['evolution_percent']);
            final top = asMapList(r['top_products']);
            return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text('Du ${Fmt.date(parseDate(r['from']))} au ${Fmt.date(parseDate(r['to']))}', style: Theme.of(context).textTheme.bodySmall),
              const SizedBox(height: 8),
              Card(
                child: Column(children: [
                  for (final m in _metrics.entries)
                    ListTile(
                      title: Text(m.value),
                      subtitle: Text(_evolution(asDouble(evolution[m.key]))),
                      trailing: Text(
                        m.key == 'revenue' ? Fmt.money(asDouble(current[m.key]) ?? 0) : '${asInt(current[m.key]) ?? 0}',
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                    ),
                ]),
              ),
              const SectionTitle('Meilleurs produits'),
              if (top.isEmpty)
                const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('Aucune vente sur la période.')))
              else
                Card(
                  child: Column(children: [
                    for (final p in top)
                      ListTile(
                        title: Text(asString(p['name']) ?? ''),
                        subtitle: Text('${asInt(p['quantity']) ?? 0} vendu(s)'),
                        trailing: Text(Fmt.money(asDouble(p['revenue']) ?? 0)),
                      ),
                  ]),
                ),
            ]);
          },
        ),
        if (canTeam) ...[
          const SectionTitle('Mon équipe (mois en cours)'),
          AsyncView(
            value: ref.watch(teamReportProvider),
            onRetry: () => ref.invalidate(teamReportProvider),
            builder: (team) => team.isEmpty
                ? const Card(child: Padding(padding: EdgeInsets.all(16), child: Text('Aucun membre dans votre équipe.')))
                : Card(
                    child: Column(children: [
                      for (final m in team)
                        ListTile(
                          title: Text(asString(m['name']) ?? ''),
                          subtitle: Text('${asInt(m['prospects']) ?? 0} prospects · ${asInt(m['interactions']) ?? 0} échanges · '
                              'conversion ${Fmt.percent(asDouble(m['conversion_rate']))}'),
                          trailing: Text(Fmt.money(asDouble(m['revenue']) ?? 0)),
                        ),
                    ]),
                  ),
          ),
        ],
      ]),
    );
  }

  static String _evolution(double? v) {
    if (v == null) return 'Pas de comparaison possible';
    if (v == 0) return 'Stable par rapport à la période précédente';
    return '${v > 0 ? '+' : ''}${Fmt.percent(v)} par rapport à la période précédente';
  }
}
