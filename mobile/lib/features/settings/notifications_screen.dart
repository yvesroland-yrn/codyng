import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/common.dart';

final notificationsProvider = FutureProvider.autoDispose((ref) => ref.watch(businessRepositoryProvider).notifications());

class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(notificationsProvider);
    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          TextButton(
            onPressed: () async {
              try {
                await ref.read(businessRepositoryProvider).markAllNotificationsRead();
                ref.invalidate(notificationsProvider);
              } catch (e) {
                if (context.mounted) showSnack(context, errorMessage(e), error: true);
              }
            },
            child: const Text('Tout lire'),
          ),
        ],
      ),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(notificationsProvider),
        builder: (d) => d.items.isEmpty
            ? const EmptyState(icon: Icons.notifications_none, title: 'Aucune notification')
            : ListView.separated(
                itemCount: d.items.length,
                separatorBuilder: (_, _) => const Divider(height: 1),
                itemBuilder: (context, i) {
                  final n = d.items[i];
                  final data = asMap(n['data']);
                  final unread = n['read_at'] == null;
                  final prospectId = asInt(data['prospect_id']);
                  return ListTile(
                    leading: Icon(unread ? Icons.circle : Icons.circle_outlined, size: 12, color: Theme.of(context).colorScheme.primary),
                    title: Text(asString(data['title']) ?? 'Notification', style: TextStyle(fontWeight: unread ? FontWeight.bold : null)),
                    subtitle: Text('${asString(data['body']) ?? ''}\n${Fmt.relative(parseDate(n['created_at']))}'),
                    isThreeLine: true,
                    onTap: prospectId == null ? null : () => context.push('/prospects/$prospectId'),
                  );
                },
              ),
      ),
    );
  }
}
