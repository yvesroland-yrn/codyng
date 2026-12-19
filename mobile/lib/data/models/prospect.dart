import 'common.dart';
import 'reminder.dart';

class Prospect {
  const Prospect({
    required this.id,
    required this.firstName,
    this.lastName,
    required this.fullName,
    this.phone,
    this.email,
    this.city,
    this.country,
    this.profession,
    this.interests = const [],
    this.needs,
    this.stage,
    this.interestLevel,
    this.interestReason,
    this.consentStatus,
    this.doNotContact = false,
    this.isContactable = true,
    this.sourceId,
    this.sourceName,
    this.customerId,
    this.lastContactedAt,
    this.nextFollowUpAt,
    this.lostReason,
    this.isArchived = false,
    this.createdAt,
    this.interactions = const [],
    this.notes = const [],
    this.reminders = const [],
  });

  final int id;
  final String firstName;
  final String? lastName;
  final String fullName;
  final String? phone;
  final String? email;
  final String? city;
  final String? country;
  final String? profession;
  final List<String> interests;
  final String? needs;
  final EnumValue? stage;
  final EnumValue? interestLevel;
  final String? interestReason;
  final EnumValue? consentStatus;
  final bool doNotContact;
  final bool isContactable;
  final int? sourceId;
  final String? sourceName;
  final int? customerId;
  final DateTime? lastContactedAt;
  final DateTime? nextFollowUpAt;
  final String? lostReason;
  final bool isArchived;
  final DateTime? createdAt;
  final List<Interaction> interactions;
  final List<ProspectNote> notes;
  final List<Reminder> reminders;

  String get initials {
    final parts = fullName.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (parts.isEmpty) return '?';
    return parts.take(2).map((p) => p[0].toUpperCase()).join();
  }

  factory Prospect.fromJson(Map<String, dynamic> j) {
    final source = asMap(j['source']);
    return Prospect(
      id: asInt(j['id'])!,
      firstName: asString(j['first_name']) ?? '',
      lastName: asString(j['last_name']),
      fullName: asString(j['full_name']) ?? asString(j['first_name']) ?? '',
      phone: asString(j['phone']),
      email: asString(j['email']),
      city: asString(j['city']),
      country: asString(j['country']),
      profession: asString(j['profession']),
      interests: asStringList(j['interests']),
      needs: asString(j['needs']),
      stage: EnumValue.fromJson(j['stage']),
      interestLevel: EnumValue.fromJson(j['interest_level']),
      interestReason: asString(j['interest_reason']),
      consentStatus: EnumValue.fromJson(j['consent_status']),
      doNotContact: j['do_not_contact'] == true,
      isContactable: j['is_contactable'] != false,
      sourceId: asInt(source['id']),
      sourceName: asString(source['name']),
      customerId: asInt(j['customer_id']),
      lastContactedAt: parseDate(j['last_contacted_at']),
      nextFollowUpAt: parseDate(j['next_follow_up_at']),
      lostReason: asString(j['lost_reason']),
      isArchived: j['is_archived'] == true,
      createdAt: parseDate(j['created_at']),
      interactions: asMapList(j['interactions']).map(Interaction.fromJson).toList(),
      notes: asMapList(j['notes']).map(ProspectNote.fromJson).toList(),
      reminders: asMapList(j['reminders']).map(Reminder.fromJson).toList(),
    );
  }
}

class Interaction {
  const Interaction({required this.id, this.type, this.summary, this.outcome, this.occurredAt});

  final int id;
  final EnumValue? type;
  final String? summary;
  final String? outcome;
  final DateTime? occurredAt;

  factory Interaction.fromJson(Map<String, dynamic> j) => Interaction(
        id: asInt(j['id'])!,
        type: EnumValue.fromJson(j['type']),
        summary: asString(j['summary']),
        outcome: asString(j['outcome']),
        occurredAt: parseDate(j['occurred_at']),
      );
}

class ProspectNote {
  const ProspectNote({required this.id, required this.body, this.createdAt});

  final int id;
  final String body;
  final DateTime? createdAt;

  factory ProspectNote.fromJson(Map<String, dynamic> j) => ProspectNote(
        id: asInt(j['id'])!,
        body: asString(j['body']) ?? '',
        createdAt: parseDate(j['created_at']),
      );
}

/// Colonne du pipeline Kanban.
class PipelineColumn {
  const PipelineColumn(this.stage, this.total, this.prospects);

  final EnumValue stage;
  final int total;
  final List<Prospect> prospects;

  factory PipelineColumn.fromJson(Map<String, dynamic> j) => PipelineColumn(
        EnumValue.fromJson(j['stage'])!,
        asInt(j['total']) ?? 0,
        asMapList(j['prospects']).map(Prospect.fromJson).toList(),
      );
}

/// Prospect suggéré pour une relance, avec la raison factuelle.
class FollowUpSuggestion {
  const FollowUpSuggestion(this.prospect, this.reason, this.daysSinceContact);

  final Prospect prospect;
  final String reason;
  final int? daysSinceContact;

  factory FollowUpSuggestion.fromJson(Map<String, dynamic> j) => FollowUpSuggestion(
        Prospect.fromJson(asMap(j['prospect'])),
        asString(j['reason']) ?? '',
        asInt(j['days_since_contact']),
      );
}
