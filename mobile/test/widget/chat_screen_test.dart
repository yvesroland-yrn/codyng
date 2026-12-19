import 'package:codyng/core/providers.dart';
import 'package:codyng/data/models/ai.dart';
import 'package:codyng/data/repositories/ai_repository.dart';
import 'package:codyng/features/agent/chat_screen.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

class FakeAiRepository implements AiRepository {
  final sent = <String>[];
  int confirmed = 0;
  int cancelled = 0;

  static const _pending = AiMessage(
    id: 10,
    role: 'assistant',
    content: 'Créer le prospect Yao (0707070707)',
    action: AiAction(tool: 'create_prospect', summary: 'Créer le prospect Yao (0707070707)', input: {'first_name': 'Yao', 'phone': '0707070707'}, status: 'pending'),
  );

  @override
  Future<({AiConversation conversation, List<AiMessage> messages})> start([String? message]) async {
    sent.add(message ?? '');
    return (
      conversation: const AiConversation(id: 1, title: 'Ajoute Yao'),
      messages: const [_pending, AiMessage(id: 11, role: 'assistant', content: 'Je vous propose de créer Yao. Confirmez-vous ?')],
    );
  }

  @override
  Future<({AiMessage action, AiMessage note})> confirm(int actionId, {Map<String, dynamic>? input}) async {
    confirmed++;
    return (
      action: const AiMessage(
        id: 10,
        role: 'assistant',
        content: 'Créer le prospect Yao',
        action: AiAction(tool: 'create_prospect', summary: 'Créer le prospect Yao (0707070707)', status: 'confirmed'),
      ),
      note: const AiMessage(id: 12, role: 'assistant', content: '✅ Prospect Yao créé.'),
    );
  }

  @override
  Future<({AiMessage action, AiMessage note})> cancel(int actionId) async {
    cancelled++;
    return (
      action: const AiMessage(id: 10, role: 'assistant', action: AiAction(tool: 'create_prospect', status: 'cancelled')),
      note: const AiMessage(id: 12, role: 'assistant', content: 'Action annulée, rien n\'a été modifié.'),
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Widget _app(FakeAiRepository repo, {String? initial}) => ProviderScope(
      overrides: [aiRepositoryProvider.overrideWithValue(repo)],
      child: MaterialApp(home: ChatScreen(initialMessage: initial)),
    );

void main() {
  testWidgets("l'écran d'accueil propose des questions", (tester) async {
    await tester.pumpWidget(_app(FakeAiRepository()));
    expect(find.text('Comment puis-je vous aider ?'), findsOneWidget);
    expect(find.text("Quels prospects dois-je contacter aujourd'hui ?"), findsOneWidget);
  });

  testWidgets("une action proposée n'est exécutée qu'après « Confirmer »", (tester) async {
    final repo = FakeAiRepository();
    await tester.pumpWidget(_app(repo, initial: 'Ajoute Yao 0707070707'));
    await tester.pumpAndSettle();

    expect(repo.sent, ['Ajoute Yao 0707070707']);
    expect(find.text('En attente de votre confirmation'), findsOneWidget);
    expect(find.text('Prénom : Yao'), findsOneWidget);
    expect(repo.confirmed, 0);

    await tester.tap(find.text('Confirmer'));
    await tester.pumpAndSettle();

    expect(repo.confirmed, 1);
    expect(find.text('Confirmée'), findsOneWidget);
    expect(find.text('✅ Prospect Yao créé.'), findsOneWidget);
    expect(find.text('Confirmer'), findsNothing);
  });

  testWidgets("« Annuler » n'exécute rien", (tester) async {
    final repo = FakeAiRepository();
    await tester.pumpWidget(_app(repo, initial: 'Ajoute Yao'));
    await tester.pumpAndSettle();

    await tester.tap(find.widgetWithText(OutlinedButton, 'Annuler'));
    await tester.pumpAndSettle();

    expect(repo.cancelled, 1);
    expect(repo.confirmed, 0);
    expect(find.text("Action annulée, rien n'a été modifié."), findsOneWidget);
  });
}
