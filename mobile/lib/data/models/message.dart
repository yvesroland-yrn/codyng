import 'common.dart';

class MessageTemplate {
  const MessageTemplate({required this.id, required this.name, required this.body, this.type, this.tone, this.isGlobal = false});

  final int id;
  final String name;
  final String body;
  final EnumValue? type;
  final EnumValue? tone;
  final bool isGlobal;

  factory MessageTemplate.fromJson(Map<String, dynamic> j) => MessageTemplate(
        id: asInt(j['id'])!,
        name: asString(j['name']) ?? '',
        body: asString(j['body']) ?? '',
        type: EnumValue.fromJson(j['type']),
        tone: EnumValue.fromJson(j['tone']),
        isGlobal: j['is_global'] == true,
      );
}

/// Message commercial préparé (jamais envoyé automatiquement).
class SalesMessage {
  const SalesMessage({
    required this.id,
    required this.body,
    this.prospectId,
    this.productId,
    this.campaignId,
    this.type,
    this.tone,
    this.status,
    this.generatedByAi = false,
    this.createdAt,
  });

  final int id;
  final String body;
  final int? prospectId;
  final int? productId;
  final int? campaignId;
  final EnumValue? type;
  final EnumValue? tone;
  final EnumValue? status;
  final bool generatedByAi;
  final DateTime? createdAt;

  factory SalesMessage.fromJson(Map<String, dynamic> j) => SalesMessage(
        id: asInt(j['id'])!,
        body: asString(j['body']) ?? '',
        prospectId: asInt(j['prospect_id']),
        productId: asInt(j['product_id']),
        campaignId: asInt(j['campaign_id']),
        type: EnumValue.fromJson(j['type']),
        tone: EnumValue.fromJson(j['tone']),
        status: EnumValue.fromJson(j['status']),
        generatedByAi: j['generated_by_ai'] == true,
        createdAt: parseDate(j['created_at']),
      );
}

/// Résultat du générateur IA.
class GeneratedMessage {
  const GeneratedMessage(this.body, this.warnings, this.message);

  final String body;
  final List<String> warnings;
  final SalesMessage? message;

  factory GeneratedMessage.fromJson(Map<String, dynamic> j) => GeneratedMessage(
        asString(j['body']) ?? '',
        asStringList(j['compliance_warnings']),
        j['message'] is Map ? SalesMessage.fromJson(asMap(j['message'])) : null,
      );
}
