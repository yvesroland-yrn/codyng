import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/providers.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../data/models/common.dart';
import '../../data/models/message.dart';

final messageHistoryProvider = FutureProvider.autoDispose<Paginated<SalesMessage>>((ref) => ref.watch(messageRepositoryProvider).history());

class MessagesScreen extends ConsumerWidget {
  const MessagesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(messageHistoryProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Messages')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => context.push('/compose'),
        icon: const Icon(Icons.edit_outlined),
        label: const Text('Rédiger'),
      ),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(messageHistoryProvider),
        builder: (page) => page.items.isEmpty
            ? const EmptyState(
                icon: Icons.chat_outlined,
                title: 'Aucun message préparé',
                message: "Rédigez un message avec l'IA ou à partir d'un modèle, puis ouvrez-le dans WhatsApp.",
              )
            : RefreshIndicator(
                onRefresh: () => ref.refresh(messageHistoryProvider.future),
                child: ListView.separated(
                  padding: const EdgeInsets.only(bottom: 88),
                  itemCount: page.items.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    final m = page.items[i];
                    return ListTile(
                      leading: Icon(m.generatedByAi ? Icons.auto_awesome : Icons.description_outlined),
                      title: Text(m.body, maxLines: 2, overflow: TextOverflow.ellipsis),
                      subtitle: Text([m.type?.label, m.status?.label, Fmt.relative(m.createdAt)].whereType<String>().join(' · ')),
                      trailing: IconButton(
                        tooltip: 'Copier',
                        icon: const Icon(Icons.copy),
                        onPressed: () {
                          Clipboard.setData(ClipboardData(text: m.body));
                          showSnack(context, 'Message copié.');
                        },
                      ),
                      onTap: m.prospectId == null ? null : () => context.push('/prospects/${m.prospectId}'),
                    );
                  },
                ),
              ),
      ),
    );
  }
}
