import '../../core/api/api_client.dart';
import '../models/common.dart';
import '../models/message.dart';

class MessageRepository {
  MessageRepository(this._api);
  final ApiClient _api;

  Future<List<MessageTemplate>> templates() async =>
      asMapList(asMap(await _api.get('message-templates', cache: true))['data']).map(MessageTemplate.fromJson).toList();

  /// Remplit un modèle avec les données réelles du prospect et du produit.
  Future<({String body, String type, String tone})> renderTemplate(int templateId, {int? prospectId, int? productId}) async {
    final data = asMap(await _api.post('messages/render-template',
        data: {'template_id': templateId, 'prospect_id': prospectId, 'product_id': productId}));
    return (body: asString(data['body']) ?? '', type: asString(data['type']) ?? '', tone: asString(data['tone']) ?? '');
  }

  Future<Paginated<SalesMessage>> history({int? prospectId, int page = 1}) async {
    final data = await _api.get('messages', query: {'prospect_id': prospectId, 'page': page}, cache: page == 1 && prospectId == null);
    return Paginated.fromJson(data, SalesMessage.fromJson);
  }

  Future<SalesMessage> save({int? prospectId, int? productId, int? campaignId, required String type, required String tone, required String body}) async {
    final data = await _api.post('messages', data: {
      'prospect_id': prospectId,
      'product_id': productId,
      'campaign_id': campaignId,
      'type': type,
      'tone': tone,
      'body': body,
    });
    return SalesMessage.fromJson(asMap(asMap(data)['data']));
  }

  Future<SalesMessage> updateBody(int id, String body) async =>
      SalesMessage.fromJson(asMap(asMap(await _api.patch('messages/$id', data: {'body': body}))['data']));

  /// Lien WhatsApp prérempli ; l'utilisateur appuie lui-même sur Envoyer.
  Future<String> whatsappLink(int messageId) async =>
      asMap(await _api.post('messages/$messageId/whatsapp-link'))['url'] as String;

  /// status : copied ou sent_confirmed.
  Future<void> markStatus(int messageId, String status) => _api.patch('messages/$messageId/status', data: {'status': status});
}
