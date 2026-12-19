import '../../core/api/api_client.dart';
import '../../core/offline/offline_queue.dart';
import '../models/common.dart';
import '../models/prospect.dart';
import '../models/reminder.dart';

class ReminderRepository {
  ReminderRepository(this._api, this._queue);
  final ApiClient _api;
  final OfflineQueue _queue;

  /// Relances en attente (toutes, triées par échéance).
  Future<List<Reminder>> pending() async {
    final data = await _api.get('reminders', query: {'status': 'pending', 'per_page': 200}, cache: true);
    return Paginated.fromJson(data, Reminder.fromJson).items..sort((a, b) => a.dueAt.compareTo(b.dueAt));
  }

  Future<List<Reminder>> forProspect(int prospectId) async {
    final data = await _api.get('reminders', query: {'prospect_id': prospectId, 'status': 'pending'});
    return Paginated.fromJson(data, Reminder.fromJson).items;
  }

  Future<List<FollowUpSuggestion>> suggestions() async =>
      asMapList(asMap(await _api.get('reminders/suggestions', cache: true))['data']).map(FollowUpSuggestion.fromJson).toList();

  Future<Reminder> schedule({required int prospectId, required DateTime dueAt, String? type, String? note}) async {
    final data = await _api.post('reminders', data: {
      'prospect_id': prospectId,
      'due_at': dueAt.toUtc().toIso8601String(),
      'type': type,
      'note': note,
    });
    return Reminder.fromJson(asMap(asMap(data)['data']));
  }

  Future<void> reschedule(int id, DateTime dueAt) => _api.patch('reminders/$id', data: {'due_at': dueAt.toUtc().toIso8601String()});

  /// Termine la relance (trace l'interaction, programme éventuellement la suivante).
  Future<bool> complete(int id, {String? interactionType, String? summary, String? outcome, DateTime? nextDueAt, String? nextNote}) async {
    final data = await _queue.postOrQueue('reminders/$id/complete', {
      'interaction_type': interactionType,
      'summary': summary,
      'outcome': outcome,
      'next_due_at': nextDueAt?.toUtc().toIso8601String(),
      'next_note': nextNote,
    }, label: 'Relance terminée');
    return data != null;
  }

  Future<void> cancel(int id) => _api.post('reminders/$id/cancel');
}
