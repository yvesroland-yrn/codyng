import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/session.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/ai.dart';

final conversationsProvider = FutureProvider.autoDispose<List<AiConversation>>((ref) => ref.watch(aiRepositoryProvider).conversations());

class ConversationsScreen extends ConsumerWidget {
  const ConversationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider);
    if (user != null && !user.can('ai.use')) {
      return Scaffold(
        appBar: AppBar(title: const Text('Agent Codyng IA')),
        body: const EmptyState(icon: Icons.lock_outline, title: "L'agent IA n'est pas activé pour votre compte."),
      );
    }
    final value = ref.watch(conversationsProvider);

    Future<void> open(String route) async {
      await context.push(route);
      ref.invalidate(conversationsProvider);
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Agent Codyng IA')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => open('/chat'),
        icon: const Icon(Icons.add_comment_outlined),
        label: const Text('Nouvelle discussion'),
      ),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(conversationsProvider),
        builder: (items) => items.isEmpty
            ? EmptyState(
                icon: Icons.auto_awesome,
                title: 'Votre assistant commercial',
                message: 'Demandez-lui qui relancer, un résumé de vos résultats, un message à préparer ou d\'ajouter un prospect. '
                    'Il ne fait rien sans votre confirmation.',
                action: FilledButton.icon(onPressed: () => open('/chat'), icon: const Icon(Icons.chat_bubble_outline), label: const Text('Commencer')),
              )
            : RefreshIndicator(
                onRefresh: () => ref.refresh(conversationsProvider.future),
                child: ListView.separated(
                  padding: const EdgeInsets.only(bottom: 88),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    final c = items[i];
                    return Dismissible(
                      key: ValueKey(c.id),
                      direction: DismissDirection.endToStart,
                      background: Container(
                        color: Theme.of(context).colorScheme.error,
                        alignment: Alignment.centerRight,
                        padding: const EdgeInsets.only(right: 20),
                        child: const Icon(Icons.delete_outline, color: Colors.white),
                      ),
                      confirmDismiss: (_) => confirmDialog(context,
                          title: 'Supprimer la discussion ?', message: c.title, confirmLabel: 'Supprimer', destructive: true),
                      onDismissed: (_) async {
                        try {
                          await ref.read(aiRepositoryProvider).deleteConversation(c.id);
                        } catch (e) {
                          if (context.mounted) showSnack(context, errorMessage(e), error: true);
                        }
                        ref.invalidate(conversationsProvider);
                      },
                      child: ListTile(
                        leading: const CircleAvatar(child: Icon(Icons.auto_awesome, size: 20)),
                        title: Text(c.title, maxLines: 1, overflow: TextOverflow.ellipsis),
                        subtitle: Text(Fmt.relative(c.lastMessageAt)),
                        onTap: () => open('/chat?id=${c.id}'),
                      ),
                    );
                  },
                ),
              ),
      ),
    );
  }
}
