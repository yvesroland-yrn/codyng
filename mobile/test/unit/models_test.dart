import 'package:codyng/data/models/ai.dart';
import 'package:codyng/data/models/common.dart';
import 'package:codyng/data/models/product.dart';
import 'package:codyng/data/models/prospect.dart';
import 'package:codyng/data/models/reference_data.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';

void main() {
  test('fiche prospect complète (réponse réelle de l\'API)', () {
    final p = Prospect.fromJson(fixture('prospect_detail')['data'] as Map<String, dynamic>);
    expect(p.id, 27);
    expect(p.fullName, isNotEmpty);
    expect(p.stage, isNotNull);
    expect(p.isContactable, isTrue);
    expect(p.interactions, isNotEmpty);
    expect(p.initials.length, inInclusiveRange(1, 2));
  });

  test('liste paginée de prospects', () {
    final page = Paginated.fromJson(fixture('prospects_page'), Prospect.fromJson);
    expect(page.items.length, 3);
    expect(page.total, greaterThanOrEqualTo(3));
    expect(page.hasMore, isTrue);
  });

  test('données de référence', () {
    final r = ReferenceData.fromJson(fixture('reference_data'));
    expect(r.stages.map((s) => s.value), containsAll(['new', 'interested', 'won', 'lost']));
    expect(r.messageTones, isNotEmpty);
    expect(r.sources, isNotEmpty);
  });

  test('produits : prix absent = non renseigné (jamais inventé)', () {
    final page = Paginated.fromJson(fixture('products_page'), Product.fromJson);
    expect(page.items, isNotEmpty);
    expect(page.items.first.price, isNull);
  });

  test('réponse de l\'agent', () {
    final json = fixture('ai_conversation_start');
    final c = AiConversation.fromJson(json['data'] as Map<String, dynamic>);
    final messages = asMapList(json['messages']).map(AiMessage.fromJson).toList();
    expect(c.title, 'Montre mes prospects');
    expect(messages.single.toolsUsed, ['search_prospects']);
    expect(messages.single.action, isNull);
  });

  test('carte d\'action en attente', () {
    final m = AiMessage.fromJson({
      'id': 9,
      'role': 'assistant',
      'content': 'Créer le prospect Yao',
      'tools_used': [],
      'action': {'tool': 'create_prospect', 'summary': 'Créer le prospect Yao', 'input': {'first_name': 'Yao'}, 'status': 'pending', 'result': null},
    });
    expect(m.action!.isPending, isTrue);
    expect(m.action!.statusLabel, contains('confirmation'));
    expect(m.action!.input['first_name'], 'Yao');
  });
}
