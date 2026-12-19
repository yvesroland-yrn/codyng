import 'common.dart';

class ProspectSourceRef {
  const ProspectSourceRef(this.id, this.name);
  final int id;
  final String name;
}

/// Listes de référence (étapes, niveaux d'intérêt, types...) fournies par l'API.
class ReferenceData {
  const ReferenceData({
    this.stages = const [],
    this.interestLevels = const [],
    this.consentStatuses = const [],
    this.interactionTypes = const [],
    this.reminderTypes = const [],
    this.messageTypes = const [],
    this.messageTones = const [],
    this.campaignStatuses = const [],
    this.sources = const [],
  });

  final List<EnumValue> stages;
  final List<EnumValue> interestLevels;
  final List<EnumValue> consentStatuses;
  final List<EnumValue> interactionTypes;
  final List<EnumValue> reminderTypes;
  final List<EnumValue> messageTypes;
  final List<EnumValue> messageTones;
  final List<EnumValue> campaignStatuses;
  final List<ProspectSourceRef> sources;

  factory ReferenceData.fromJson(Map<String, dynamic> j) => ReferenceData(
        stages: EnumValue.list(j['stages']),
        interestLevels: EnumValue.list(j['interest_levels']),
        consentStatuses: EnumValue.list(j['consent_statuses']),
        interactionTypes: EnumValue.list(j['interaction_types']),
        reminderTypes: EnumValue.list(j['reminder_types']),
        messageTypes: EnumValue.list(j['message_types']),
        messageTones: EnumValue.list(j['message_tones']),
        campaignStatuses: EnumValue.list(j['campaign_statuses']),
        sources: asMapList(j['sources'])
            .map((s) => ProspectSourceRef(asInt(s['id'])!, asString(s['name']) ?? ''))
            .toList(),
      );
}
