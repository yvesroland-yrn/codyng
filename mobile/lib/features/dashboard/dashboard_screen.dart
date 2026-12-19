import 'package:fl_chart/fl_chart.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/session.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/common.dart';

final dashboardPeriodProvider = NotifierProvider<_Period, String>(_Period.new);

class _Period extends Notifier<String> {
  @override
  String build() => 'month';
  void set(String v) => state = v;
}

final dashboardProvider = FutureProvider.autoDispose<Map<String, dynamic>>((ref) {
  return ref.watch(businessRepositoryProvider).dashboard(ref.watch(dashboardPeriodProvider));
});

class DashboardScreen extends ConsumerWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider);
    final period = ref.watch(dashboardPeriodProvider);
    final data = ref.watch(dashboardProvider);

    return Scaffold(
      appBar: AppBar(
        title: Text('Bonjour ${user?.firstName ?? ''}'.trim()),
        actions: [
          IconButton(tooltip: 'Notifications', icon: const Icon(Icons.notifications_outlined), onPressed: () => context.push('/notifications')),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => context.push('/prospects/new'),
        icon: const Icon(Icons.person_add_alt_1),
        label: const Text('Prospect'),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(dashboardProvider.future),
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 96), children: [
          Text(Fmt.weekday(DateTime.now()), style: Theme.of(context).textTheme.bodyMedium),
          const SizedBox(height: 12),
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'day', label: Text("Aujourd'hui")),
              ButtonSegment(value: 'week', label: Text('Semaine')),
              ButtonSegment(value: 'month', label: Text('Mois')),
            ],
            selected: {period},
            onSelectionChanged: (s) => ref.read(dashboardPeriodProvider.notifier).set(s.first),
          ),
          const SizedBox(height: 12),
          AsyncView(
            value: data,
            onRetry: () => ref.invalidate(dashboardProvider),
            builder: (d) => _DashboardBody(data: d),
          ),
        ]),
      ),
    );
  }
}

class _DashboardBody extends StatelessWidget {
  const _DashboardBody({required this.data});

  final Map<String, dynamic> data;

  @override
  Widget build(BuildContext context) {
    final briefing = asMap(data['briefing']);
    final actions = asMapList(briefing['priority_actions']);
    final k = asMap(data['kpis']);
    final charts = asMap(data['charts']);
    final theme = Theme.of(context);
    final currency = asString(k['currency']) ?? 'XOF';

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Card(
        color: theme.colorScheme.primaryContainer,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              const Icon(Icons.auto_awesome, color: AppTheme.gold),
              const SizedBox(width: 8),
              Text('Briefing du jour', style: theme.textTheme.titleMedium),
            ]),
            const SizedBox(height: 8),
            Text(asString(briefing['text']) ?? ''),
            const SizedBox(height: 12),
            Wrap(spacing: 8, runSpacing: 8, children: [
              FilledButton.tonalIcon(
                onPressed: () => context.push('/chat?q=${Uri.encodeComponent("Quels prospects dois-je contacter aujourd'hui ?")}'),
                icon: const Icon(Icons.chat_bubble_outline),
                label: const Text("Demander à l'agent"),
              ),
              OutlinedButton.icon(
                onPressed: () => context.go('/reminders'),
                icon: const Icon(Icons.alarm),
                label: const Text('Mes relances'),
              ),
            ]),
          ]),
        ),
      ),
      if (actions.isNotEmpty) ...[
        const SectionTitle('Actions prioritaires'),
        Card(
          child: Column(children: [
            for (final a in actions)
              ListTile(
                leading: Icon(_actionIcon(asString(a['kind'])), color: theme.colorScheme.primary),
                title: Text(asString(a['label']) ?? ''),
                trailing: const Icon(Icons.chevron_right),
                onTap: asInt(a['prospect_id']) == null ? null : () => context.push('/prospects/${asInt(a['prospect_id'])}'),
              ),
          ]),
        ),
      ],
      const SectionTitle('Indicateurs'),
      GridView.count(
        crossAxisCount: 2,
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        childAspectRatio: 1.9,
        children: [
          _Kpi('Prospects', '${asInt(k['prospects_total']) ?? 0}', Icons.people_outline, sub: '+${asInt(k['prospects_new']) ?? 0} sur la période'),
          _Kpi('À contacter', '${asInt(k['to_contact']) ?? 0}', Icons.phone_forwarded_outlined),
          _Kpi('Intéressés', '${asInt(k['interested']) ?? 0}', Icons.thumb_up_alt_outlined, sub: '${asInt(k['very_interested']) ?? 0} très intéressés'),
          _Kpi('Relances dues', '${asInt(k['follow_ups_due']) ?? 0}', Icons.alarm),
          _Kpi('Ventes', '${asInt(k['sales_count']) ?? 0}', Icons.shopping_bag_outlined, sub: Fmt.money(asDouble(k['revenue']) ?? 0, currency)),
          _Kpi('Conversion', Fmt.percent(asDouble(k['conversion_rate'])), Icons.trending_up, sub: '${asInt(k['converted']) ?? 0} clients'),
        ],
      ),
      const SectionTitle('Nouveaux prospects'),
      _LineCard(points: asMapList(charts['prospects_by_day'])),
      const SectionTitle('Pipeline'),
      _PipelineBars(items: asMapList(charts['pipeline'])),
      if (asMapList(charts['prospects_by_source']).isNotEmpty) ...[
        const SectionTitle('Sources des prospects'),
        Card(
          child: Column(children: [
            for (final s in asMapList(charts['prospects_by_source']))
              ListTile(dense: true, title: Text(asString(s['label']) ?? ''), trailing: Text('${asInt(s['value']) ?? 0}')),
          ]),
        ),
      ],
    ]);
  }

  static IconData _actionIcon(String? kind) => switch (kind) {
        'hot_prospect' => Icons.local_fire_department_outlined,
        'overdue_reminder' || 'reminder' => Icons.alarm,
        'new_prospect' => Icons.person_add_alt,
        _ => Icons.flag_outlined,
      };
}

class _Kpi extends StatelessWidget {
  const _Kpi(this.label, this.value, this.icon, {this.sub});

  final String label;
  final String value;
  final IconData icon;
  final String? sub;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.center, children: [
          Row(children: [
            Icon(icon, size: 16, color: theme.colorScheme.primary),
            const SizedBox(width: 6),
            Expanded(child: Text(label, style: theme.textTheme.labelMedium, overflow: TextOverflow.ellipsis)),
          ]),
          const SizedBox(height: 4),
          Text(value, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
          if (sub != null) Text(sub!, style: theme.textTheme.bodySmall, overflow: TextOverflow.ellipsis),
        ]),
      ),
    );
  }
}

class _LineCard extends StatelessWidget {
  const _LineCard({required this.points});

  final List<Map<String, dynamic>> points;

  @override
  Widget build(BuildContext context) {
    final color = Theme.of(context).colorScheme.primary;
    final spots = [for (var i = 0; i < points.length; i++) FlSpot(i.toDouble(), (asDouble(points[i]['value']) ?? 0))];
    if (spots.isEmpty || spots.every((s) => s.y == 0)) {
      return const Card(child: Padding(padding: EdgeInsets.all(20), child: Text('Aucun nouveau prospect sur la période.')));
    }
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(8, 20, 16, 8),
        child: SizedBox(
          height: 170,
          child: LineChart(LineChartData(
            minY: 0,
            gridData: const FlGridData(drawVerticalLine: false),
            borderData: FlBorderData(show: false),
            titlesData: FlTitlesData(
              topTitles: const AxisTitles(),
              rightTitles: const AxisTitles(),
              leftTitles: const AxisTitles(sideTitles: SideTitles(showTitles: true, reservedSize: 28)),
              bottomTitles: AxisTitles(
                sideTitles: SideTitles(
                  showTitles: true,
                  reservedSize: 22,
                  interval: (spots.length / 4).ceilToDouble().clamp(1, 100),
                  getTitlesWidget: (v, meta) {
                    final i = v.toInt();
                    final date = i >= 0 && i < points.length ? parseDate(points[i]['date']) : null;
                    return date == null ? const SizedBox.shrink() : Text(Fmt.dayMonth(date), style: const TextStyle(fontSize: 10));
                  },
                ),
              ),
            ),
            lineBarsData: [
              LineChartBarData(
                spots: spots,
                isCurved: true,
                color: color,
                barWidth: 3,
                dotData: const FlDotData(show: false),
                belowBarData: BarAreaData(show: true, color: color.withValues(alpha: 0.12)),
              ),
            ],
          )),
        ),
      ),
    );
  }
}

class _PipelineBars extends StatelessWidget {
  const _PipelineBars({required this.items});

  final List<Map<String, dynamic>> items;

  @override
  Widget build(BuildContext context) {
    final max = items.fold<int>(1, (m, i) => (asInt(i['value']) ?? 0) > m ? asInt(i['value'])! : m);
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => context.push('/pipeline'),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(children: [
            for (final i in items)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(children: [
                  SizedBox(width: 130, child: Text(asString(i['label']) ?? '', style: const TextStyle(fontSize: 12))),
                  Expanded(
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(4),
                      child: LinearProgressIndicator(
                        value: (asInt(i['value']) ?? 0) / max,
                        minHeight: 10,
                        color: AppTheme.stageColor(asString(i['key'])),
                        backgroundColor: Theme.of(context).colorScheme.surfaceContainerHighest,
                      ),
                    ),
                  ),
                  SizedBox(width: 32, child: Text('${asInt(i['value']) ?? 0}', textAlign: TextAlign.end)),
                ]),
              ),
          ]),
        ),
      ),
    );
  }
}
