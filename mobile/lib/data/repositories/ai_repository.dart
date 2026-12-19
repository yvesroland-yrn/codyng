import '../../core/api/api_client.dart';
import '../models/ai.dart';
import '../models/common.dart';
import '../models/message.dart';

class AiRepository {
  AiRepository(this._api);
  final ApiClient _api;

  Future<List<AiConversation>> conversations() async =>
      Paginated.fromJson(await _api.get('ai/conversations'), AiConversation.fromJson).items;

  Future<AiConversation> conversation(int id) async =>
      AiConversation.fromJson(asMap(asMap(await _api.get('ai/conversations/$id'))['data']));

  /// Crée une conversation, avec un premier message éventuel.
  Future<({AiConversation conversation, List<AiMessage> messages})> start([String? message]) async {
    final data = asMap(await _api.post('ai/conversations', data: {'message': message}));
    return (
      conversation: AiConversation.fromJson(asMap(data['data'])),
      messages: asMapList(data['messages']).map(AiMessage.fromJson).toList(),
    );
  }

  Future<List<AiMessage>> send(int conversationId, String message) async =>
      asMapList(asMap(await _api.post('ai/conversations/$conversationId/messages', data: {'message': message}))['data'])
          .map(AiMessage.fromJson)
          .toList();

  Future<void> deleteConversation(int id) => _api.delete('ai/conversations/$id');

  Future<({AiMessage action, AiMessage note})> confirm(int actionId, {Map<String, dynamic>? input}) async {
    final data = asMap(await _api.post('ai/actions/$actionId/confirm', data: {'input': input}));
    return (action: AiMessage.fromJson(asMap(data['action'])), note: AiMessage.fromJson(asMap(data['message'])));
  }

  Future<({AiMessage action, AiMessage note})> cancel(int actionId) async {
    final data = asMap(await _api.post('ai/actions/$actionId/cancel'));
    return (action: AiMessage.fromJson(asMap(data['action'])), note: AiMessage.fromJson(asMap(data['message'])));
  }

  Future<GeneratedMessage> generateMessage({int? prospectId, int? productId, required String type, required String tone, String? context}) async =>
      GeneratedMessage.fromJson(asMap(await _api.post('ai/messages/generate', data: {
        'prospect_id': prospectId,
        'product_id': productId,
        'type': type,
        'tone': tone,
        'context': context,
      })));

  Future<Qualification> qualify(int prospectId) async =>
      Qualification.fromJson(asMap(asMap(await _api.post('ai/prospects/$prospectId/qualify'))['data']));

  Future<({List<ProductRecommendation> items, String? note})> recommend(String needs, {int? prospectId}) async {
    final data = asMap(asMap(await _api.post('ai/products/recommend', data: {'needs': needs, 'prospect_id': prospectId}))['data']);
    return (
      items: asMapList(data['recommendations']).map(ProductRecommendation.fromJson).toList(),
      note: asString(data['note']),
    );
  }

  Future<({List<AiProviderOption> providers, int? selectedId})> providers() async {
    final data = asMap(await _api.get('ai/providers'));
    return (
      providers: asMapList(data['data']).map(AiProviderOption.fromJson).toList(),
      selectedId: asInt(data['selected_id']),
    );
  }

  Future<void> selectProvider(int? id) => _api.put('ai/provider', data: {'ai_provider_id': id});

  Future<AiUsage> usage() async => AiUsage(asMap(asMap(await _api.get('ai/usage'))['data']));
}
