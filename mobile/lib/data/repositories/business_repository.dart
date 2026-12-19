import '../../core/api/api_client.dart';
import '../models/campaign.dart';
import '../models/common.dart';
import '../models/prospect.dart';
import '../models/sale.dart';

/// Tableau de bord, rapports, campagnes, clients, ventes et notifications.
class BusinessRepository {
  BusinessRepository(this._api);
  final ApiClient _api;

  // ---- Tableau de bord et rapports ----------------------------------------

  Future<Map<String, dynamic>> dashboard(String period) async =>
      asMap(await _api.get('dashboard', query: {'period': period}, cache: true));

  Future<Map<String, dynamic>> periodReport(String period) async =>
      asMap(await _api.get('reports/period', query: {'period': period}, cache: true));

  Future<List<Map<String, dynamic>>> productsReport({DateTime? from, DateTime? to}) async =>
      asMapList(asMap(await _api.get('reports/products', query: {'from': _d(from), 'to': _d(to)}, cache: true))['data']);

  Future<List<Map<String, dynamic>>> teamReport() async =>
      asMapList(asMap(await _api.get('reports/team', cache: true))['data']);

  // ---- Campagnes -----------------------------------------------------------

  Future<List<Campaign>> campaigns() async =>
      Paginated.fromJson(await _api.get('campaigns', query: {'per_page': 100}, cache: true), Campaign.fromJson).items;

  Future<({Campaign campaign, CampaignResults results})> campaign(int id) async {
    final data = asMap(await _api.get('campaigns/$id', cache: true));
    return (campaign: Campaign.fromJson(asMap(data['data'])), results: CampaignResults(asMap(data['results'])));
  }

  Future<Campaign> saveCampaign(Map<String, dynamic> fields, {int? id}) async {
    final data = id == null ? await _api.post('campaigns', data: fields) : await _api.patch('campaigns/$id', data: fields);
    return Campaign.fromJson(asMap(asMap(data)['data']));
  }

  Future<void> deleteCampaign(int id) => _api.delete('campaigns/$id');

  Future<List<({Prospect prospect, String? status})>> campaignProspects(int id) async {
    final data = asMap(await _api.get('campaigns/$id/prospects'));
    return asMapList(data['data'])
        .map((j) => (prospect: Prospect.fromJson(j), status: asString(j['campaign_status'])))
        .toList();
  }

  /// Ajoute des prospects ; les non-contactables sont ignorés par le serveur.
  Future<({int added, int skipped})> addCampaignProspects(int id, List<int> prospectIds) async {
    final data = asMap(await _api.post('campaigns/$id/prospects', data: {'prospect_ids': prospectIds}));
    int count(Object? v) => v is List ? v.length : (asInt(v) ?? 0);
    return (added: count(data['added']), skipped: count(data['skipped']));
  }

  Future<void> setCampaignProspectStatus(int campaignId, int prospectId, String status) =>
      _api.patch('campaigns/$campaignId/prospects/$prospectId', data: {'status': status});

  Future<void> removeCampaignProspect(int campaignId, int prospectId) => _api.delete('campaigns/$campaignId/prospects/$prospectId');

  // ---- Clients et ventes ---------------------------------------------------

  Future<List<Customer>> customers({String search = ''}) async =>
      Paginated.fromJson(await _api.get('customers', query: {'search': search, 'per_page': 100}, cache: search.isEmpty), Customer.fromJson).items;

  Future<List<Sale>> sales({DateTime? from, DateTime? to}) async =>
      Paginated.fromJson(await _api.get('sales', query: {'from': _d(from), 'to': _d(to), 'per_page': 100}, cache: true), Sale.fromJson).items;

  /// items : [{product_id, quantity, unit_price?}]. Le prix vient de la saisie, sinon du catalogue.
  Future<Sale> recordSale({int? prospectId, int? customerId, int? campaignId, required List<Map<String, dynamic>> items, String? notes}) async {
    final data = await _api.post('sales', data: {
      'prospect_id': prospectId,
      'customer_id': customerId,
      'campaign_id': campaignId,
      'items': items,
      'notes': notes,
    });
    return Sale.fromJson(asMap(asMap(data)['data']));
  }

  Future<void> cancelSale(int id) => _api.post('sales/$id/cancel');

  // ---- Notifications -------------------------------------------------------

  Future<({int unread, List<Map<String, dynamic>> items})> notifications() async {
    final data = asMap(await _api.get('notifications'));
    return (unread: asInt(data['unread_count']) ?? 0, items: asMapList(data['data']));
  }

  Future<void> markAllNotificationsRead() => _api.post('notifications/read-all');

  static String? _d(DateTime? d) =>
      d == null ? null : '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}
