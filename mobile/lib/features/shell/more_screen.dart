import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/session.dart';

class MoreScreen extends ConsumerWidget {
  const MoreScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider);
    Widget tile(IconData icon, String title, String subtitle, String route) => ListTile(
          leading: Icon(icon),
          title: Text(title),
          subtitle: Text(subtitle),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => context.push(route),
        );

    return Scaffold(
      appBar: AppBar(title: const Text('Plus')),
      body: ListView(children: [
        if (user != null)
          ListTile(
            leading: CircleAvatar(child: Text(user.name.isEmpty ? '?' : user.name[0].toUpperCase())),
            title: Text(user.name),
            subtitle: Text('${user.roleLabel} · ${user.email}'),
          ),
        const Divider(),
        tile(Icons.view_kanban_outlined, 'Pipeline commercial', 'Vue Kanban de vos prospects', '/pipeline'),
        tile(Icons.chat_outlined, 'Messages', 'Rédiger, historique, WhatsApp', '/messages'),
        tile(Icons.spa_outlined, 'Catalogue FOREVER', 'Fiches produits officielles', '/catalog'),
        tile(Icons.campaign_outlined, 'Campagnes', 'Ciblage et résultats', '/campaigns'),
        tile(Icons.point_of_sale_outlined, 'Ventes et clients', 'Enregistrer une vente, suivi clients', '/sales'),
        tile(Icons.insights_outlined, 'Rapports', 'Performances et évolution', '/reports'),
        tile(Icons.notifications_outlined, 'Notifications', 'Relances échues et alertes', '/notifications'),
        tile(Icons.settings_outlined, 'Paramètres', 'Profil, IA, données personnelles', '/settings'),
      ]),
    );
  }
}
