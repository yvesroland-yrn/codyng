import 'common.dart';

class Reminder {
  const Reminder({
    required this.id,
    required this.prospectId,
    this.prospectName,
    this.prospectPhone,
    required this.dueAt,
    this.type,
    this.note,
    this.status,
    this.completedAt,
  });

  final int id;
  final int prospectId;
  final String? prospectName;
  final String? prospectPhone;
  final DateTime dueAt;
  final EnumValue? type;
  final String? note;
  final EnumValue? status;
  final DateTime? completedAt;

  bool get isPending => status?.value == 'pending';
  bool get isOverdue => isPending && dueAt.isBefore(DateTime.now());

  factory Reminder.fromJson(Map<String, dynamic> j) {
    final p = asMap(j['prospect']);
    return Reminder(
      id: asInt(j['id'])!,
      prospectId: asInt(j['prospect_id']) ?? asInt(p['id']) ?? 0,
      prospectName: asString(p['full_name']),
      prospectPhone: asString(p['phone']),
      dueAt: parseDate(j['due_at']) ?? DateTime.now(),
      type: EnumValue.fromJson(j['type']),
      note: asString(j['note']),
      status: EnumValue.fromJson(j['status']),
      completedAt: parseDate(j['completed_at']),
    );
  }
}
