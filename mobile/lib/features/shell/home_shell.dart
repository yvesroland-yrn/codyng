import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';

/// Barre de navigation principale + bandeau hors ligne / synchronisation.
class HomeShell extends ConsumerWidget {
  const HomeShell({super.key, required this.shell});

  final StatefulNavigationShell shell;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final online = ref.watch(connectivityProvider).value ?? true;
    final api = ref.watch(apiClientProvider);
    final queue = ref.watch(offlineQueueProvider);

    return Scaffold(
      body: Column(children: [
        ValueListenableBuilder<DateTime?>(
          valueListenable: api.offlineSince,
          builder: (context, since, _) => ValueListenableBuilder<int>(
            valueListenable: queue.pending,
            builder: (context, pending, _) {
              if (online && since == null && pending == 0) return const SizedBox.shrink();
              final parts = <String>[
                if (!online) 'Hors connexion',
                if (since != null) 'données du ${Fmt.dateTime(since)}',
                if (pending > 0) '$pending enregistrement(s) en attente d\'envoi',
              ];
              return Material(
                color: Theme.of(context).colorScheme.tertiaryContainer,
                child: SafeArea(
                  bottom: false,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                    child: Row(children: [
                      Icon(online ? Icons.sync : Icons.cloud_off, size: 18),
                      const SizedBox(width: 8),
                      Expanded(child: Text(parts.join(' · '), style: const TextStyle(fontSize: 13))),
                      if (online && pending > 0)
                        TextButton(onPressed: () => queue.flush(), child: const Text('Envoyer')),
                    ]),
                  ),
                ),
              );
            },
          ),
        ),
        ValueListenableBuilder<List<String>>(
          valueListenable: queue.failures,
          builder: (context, failures, _) => failures.isEmpty
              ? const SizedBox.shrink()
              : MaterialBanner(
                  content: Text('Non synchronisé : ${failures.join(' ; ')}'),
                  actions: [TextButton(onPressed: queue.clearFailures, child: const Text('OK'))],
                ),
        ),
        Expanded(child: shell),
      ]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: shell.currentIndex,
        onDestinationSelected: (i) => shell.goBranch(i, initialLocation: i == shell.currentIndex),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.dashboard_outlined), selectedIcon: Icon(Icons.dashboard), label: 'Accueil'),
          NavigationDestination(icon: Icon(Icons.people_outline), selectedIcon: Icon(Icons.people), label: 'Prospects'),
          NavigationDestination(icon: Icon(Icons.auto_awesome_outlined), selectedIcon: Icon(Icons.auto_awesome), label: 'Agent IA'),
          NavigationDestination(icon: Icon(Icons.alarm_outlined), selectedIcon: Icon(Icons.alarm), label: 'Relances'),
          NavigationDestination(icon: Icon(Icons.menu), label: 'Plus'),
        ],
      ),
    );
  }
}
