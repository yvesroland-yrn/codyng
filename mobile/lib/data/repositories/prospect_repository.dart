import '../../core/api/api_client.dart';
import '../../core/offline/offline_queue.dart';
import '../models/common.dart';
import '../models/prospect.dart';
import '../models/reference_data.dart';

class ProspectFilter {
  const ProspectFilter({this.search = '', this.stage, this.interestLevel, this.followUpDue = false, this.sort = 'recent'});

  final String search;
  final String? stage;
  final String? interestLevel;
  final bool followUpDue;
  final String sort;

  ProspectFilter copyWith({String? search, String? Function()? stage, String? Function()? interestLevel, bool? followUpDue, String? sort}) =>
      ProspectFilter(
        search: search ?? this.search,
        stage: stage != null ? stage() : this.stage,
        interestLevel: interestLevel != null ? interestLevel() : this.interestLevel,
        followUpDue: followUpDue ?? this.followUpDue,
        sort: sort ?? this.sort,
      );

  Map<String, dynamic> toQuery() => {
        'search': search,
        'stage': stage,
        'interest_level': interestLevel,
        'follow_up_due': followUpDue ? true : null,
        'sort': sort,
      };

  @override
  bool operator ==(Object other) =>
      other is ProspectFilter &&
      other.search == search &&
      other.stage == stage &&
      other.interestLevel == interestLevel &&
      other.followUpDue == followUpDue &&
      other.sort == sort;

  @override
  int get hashCode => Object.hash(search, stage, interestLevel, followUpDue, sort);
}

class ProspectRepository {
  ProspectRepository(this._api, this._queue);
  final ApiClient _api;
  final OfflineQueue _queue;

  Future<ReferenceData> referenceData() async =>
      ReferenceData.fromJson(asMap(await _api.get('reference-data', cache: true)));

  Future<Paginated<Prospect>> list(ProspectFilter filter, {int page = 1}) async {
    final data = await _api.get('prospects', query: {...filter.toQuery(), 'page': page, 'per_page': 25}, cache: page == 1);
    return Paginated.fromJson(data, Prospect.fromJson);
  }

  Future<Prospect> get(int id) async =>
      Prospect.fromJson(asMap(asMap(await _api.get('prospects/$id', cache: true))['data']));

  /// Crée la fiche ; hors connexion, elle est mise en attente (renvoie null).
  Future<Prospect?> create(Map<String, dynamic> fields) async {
    final label = 'Nouveau prospect ${fields['first_name'] ?? ''}'.trim();
    final data = await _queue.postOrQueue('prospects', fields, label: label);
    return data == null ? null : Prospect.fromJson(asMap(asMap(data)['data']));
  }

  Future<Prospect> update(int id, Map<String, dynamic> fields) async =>
      Prospect.fromJson(asMap(asMap(await _api.patch('prospects/$id', data: fields))['data']));

  Future<List<Prospect>> checkDuplicates({String? phone, String? email}) async {
    final data = asMap(await _api.post('prospects/check-duplicates', data: {
      if (phone != null && phone.isNotEmpty) 'phone': phone,
      if (email != null && email.isNotEmpty) 'email': email,
    }));
    return asMapList(data['duplicates']).map(Prospect.fromJson).toList();
  }

  Future<void> moveToStage(int id, String stage, {String? lostReason}) =>
      _api.patch('prospects/$id/stage', data: {'stage': stage, 'lost_reason': lostReason});

  Future<void> optOut(int id) => _api.post('prospects/$id/opt-out');

  Future<void> archive(int id) => _api.delete('prospects/$id');

  Future<void> erase(int id) => _api.delete('prospects/$id/erase');

  Future<List<PipelineColumn>> pipeline() async =>
      asMapList(asMap(await _api.get('prospects/pipeline', cache: true))['data']).map(PipelineColumn.fromJson).toList();

  Future<bool> addInteraction(int id, {required String type, String? summary, String? outcome}) async {
    final data = await _queue.postOrQueue(
      'prospects/$id/interactions',
      {'type': type, 'summary': summary, 'outcome': outcome, 'occurred_at': DateTime.now().toUtc().toIso8601String()},
      label: 'Interaction',
    );
    return data != null;
  }

  Future<bool> addNote(int id, String body) async =>
      await _queue.postOrQueue('prospects/$id/notes', {'body': body}, label: 'Note') != null;

  Future<void> deleteNote(int prospectId, int noteId) => _api.delete('prospects/$prospectId/notes/$noteId');

  /// Lien wa.me préparé par le serveur (refusé si le prospect ne veut plus être contacté).
  Future<String> whatsappLink(int id, {String? text}) async =>
      asMap(await _api.post('prospects/$id/whatsapp-link', data: {'text': text}))['url'] as String;
}
