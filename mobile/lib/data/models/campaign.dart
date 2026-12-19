import 'common.dart';
import 'product.dart';

class Campaign {
  const Campaign({
    required this.id,
    required this.name,
    this.objective,
    this.targetAudience,
    this.startsOn,
    this.endsOn,
    this.status,
    this.targetConversions,
    this.products = const [],
    this.prospectsCount,
  });

  final int id;
  final String name;
  final String? objective;
  final String? targetAudience;
  final DateTime? startsOn;
  final DateTime? endsOn;
  final EnumValue? status;
  final int? targetConversions;
  final List<Product> products;
  final int? prospectsCount;

  factory Campaign.fromJson(Map<String, dynamic> j) => Campaign(
        id: asInt(j['id'])!,
        name: asString(j['name']) ?? '',
        objective: asString(j['objective']),
        targetAudience: asString(j['target_audience']),
        startsOn: parseDate(j['starts_on']),
        endsOn: parseDate(j['ends_on']),
        status: EnumValue.fromJson(j['status']),
        targetConversions: asInt(j['target_conversions']),
        products: asMapList(j['products']).map(Product.fromJson).toList(),
        prospectsCount: asInt(j['prospects_count']),
      );
}

/// Résultats réels d'une campagne, calculés par le serveur.
class CampaignResults {
  const CampaignResults(this.raw);

  final Map<String, dynamic> raw;

  int get targeted => asInt(raw['targeted']) ?? 0;
  int get contacted => asInt(raw['contacted']) ?? 0;
  int get interested => asInt(raw['interested']) ?? 0;
  int get converted => asInt(raw['converted']) ?? 0;
  int get declined => asInt(raw['declined']) ?? 0;
  double? get conversionRate => asDouble(raw['conversion_rate']);
  int get salesCount => asInt(raw['sales_count']) ?? 0;
  double get revenue => asDouble(raw['revenue']) ?? 0;
  int get messagesPrepared => asInt(raw['messages_prepared']) ?? 0;
}

/// Statuts d'un prospect dans une campagne (valeurs de l'API).
const campaignProspectStatuses = {
  'targeted': 'Ciblé',
  'contacted': 'Contacté',
  'interested': 'Intéressé',
  'converted': 'Converti',
  'declined': 'A décliné',
};
