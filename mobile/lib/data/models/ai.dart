import 'common.dart';

class AiAction {
  const AiAction({required this.tool, this.summary, this.input = const {}, required this.status, this.result});

  final String tool;
  final String? summary;
  final Map<String, dynamic> input;
  final String status; // pending | confirmed | cancelled | failed
  final Map<String, dynamic>? result;

  bool get isPending => status == 'pending';

  String get statusLabel => switch (status) {
        'pending' => 'En attente de votre confirmation',
        'confirmed' => 'Confirmée',
        'cancelled' => 'Annulée',
        'failed' => 'Échec',
        _ => status,
      };

  factory AiAction.fromJson(Map<String, dynamic> j) => AiAction(
        tool: asString(j['tool']) ?? '',
        summary: asString(j['summary']),
        input: asMap(j['input']),
        status: asString(j['status']) ?? 'pending',
        result: j['result'] is Map ? asMap(j['result']) : null,
      );
}

class AiMessage {
  const AiMessage({required this.id, required this.role, this.content, this.toolsUsed = const [], this.action, this.createdAt});

  final int id;
  final String role;
  final String? content;
  final List<String> toolsUsed;
  final AiAction? action;
  final DateTime? createdAt;

  bool get isUser => role == 'user';

  factory AiMessage.fromJson(Map<String, dynamic> j) => AiMessage(
        id: asInt(j['id'])!,
        role: asString(j['role']) ?? 'assistant',
        content: asString(j['content']),
        toolsUsed: asStringList(j['tools_used']),
        action: j['action'] is Map ? AiAction.fromJson(asMap(j['action'])) : null,
        createdAt: parseDate(j['created_at']),
      );
}

class AiConversation {
  const AiConversation({required this.id, required this.title, this.lastMessageAt, this.messages = const []});

  final int id;
  final String title;
  final DateTime? lastMessageAt;
  final List<AiMessage> messages;

  factory AiConversation.fromJson(Map<String, dynamic> j) => AiConversation(
        id: asInt(j['id'])!,
        title: asString(j['title']) ?? 'Nouvelle conversation',
        lastMessageAt: parseDate(j['last_message_at']),
        messages: asMapList(j['messages']).map(AiMessage.fromJson).toList(),
      );
}

class AiProviderOption {
  const AiProviderOption({required this.id, required this.name, required this.driver, required this.model, this.isDefault = false, this.hasApiKey = false});

  final int id;
  final String name;
  final String driver;
  final String model;
  final bool isDefault;
  final bool hasApiKey;

  factory AiProviderOption.fromJson(Map<String, dynamic> j) => AiProviderOption(
        id: asInt(j['id'])!,
        name: asString(j['name']) ?? '',
        driver: asString(j['driver']) ?? '',
        model: asString(j['model']) ?? '',
        isDefault: j['is_default'] == true,
        hasApiKey: j['has_api_key'] == true,
      );
}

class AiUsage {
  const AiUsage(this.raw);
  final Map<String, dynamic> raw;

  int get requestsToday => asInt(raw['requests_today']) ?? 0;
  int get dailyLimit => asInt(raw['daily_limit']) ?? 0;
  int get requestsMonth => asInt(raw['requests_month']) ?? 0;
  double get costMonthUsd => asDouble(raw['cost_month_usd']) ?? 0;
  double get monthlyBudgetUsd => asDouble(raw['monthly_budget_usd']) ?? 0;
}

/// Suggestion de qualification : jamais appliquée sans action de l'utilisateur.
class Qualification {
  const Qualification({this.interestLevel, this.suggestedStage, this.reasons = const [], this.inferences = const [], this.unknowns = const [], this.nextAction});

  final EnumValue? interestLevel;
  final EnumValue? suggestedStage;
  final List<String> reasons;
  final List<String> inferences;
  final List<String> unknowns;
  final String? nextAction;

  factory Qualification.fromJson(Map<String, dynamic> j) => Qualification(
        interestLevel: EnumValue.fromJson(j['interest_level']),
        suggestedStage: EnumValue.fromJson(j['suggested_stage']),
        reasons: asStringList(j['reasons']),
        inferences: asStringList(j['inferences']),
        unknowns: asStringList(j['unknowns']),
        nextAction: asString(j['next_action']),
      );
}

class ProductRecommendation {
  const ProductRecommendation({required this.productId, required this.name, this.price, this.currency = 'XOF', required this.reason, this.warnings = const []});

  final int productId;
  final String name;
  final double? price;
  final String currency;
  final String reason;
  final List<String> warnings;

  factory ProductRecommendation.fromJson(Map<String, dynamic> j) {
    final p = asMap(j['product']);
    return ProductRecommendation(
      productId: asInt(p['id'])!,
      name: asString(p['name']) ?? '',
      price: asDouble(p['price']),
      currency: asString(p['currency']) ?? 'XOF',
      reason: asString(j['reason']) ?? '',
      warnings: asStringList(j['compliance_warnings']),
    );
  }
}
