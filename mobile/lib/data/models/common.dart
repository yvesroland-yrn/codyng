/// Outils de lecture JSON tolérants (le serveur peut renvoyer null).
library;

DateTime? parseDate(Object? v) => v is String && v.isNotEmpty ? DateTime.tryParse(v)?.toLocal() : null;

int? asInt(Object? v) => v is int ? v : (v is num ? v.toInt() : (v is String ? int.tryParse(v) : null));

double? asDouble(Object? v) => v is num ? v.toDouble() : (v is String ? double.tryParse(v) : null);

String? asString(Object? v) => v?.toString();

List<String> asStringList(Object? v) => v is List ? v.map((e) => '$e').toList() : const [];

Map<String, dynamic> asMap(Object? v) => v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};

List<Map<String, dynamic>> asMapList(Object? v) =>
    v is List ? v.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList() : const [];

/// Énumération renvoyée par l'API : {"value": "...", "label": "..."}.
class EnumValue {
  const EnumValue(this.value, this.label);

  final String value;
  final String label;

  static EnumValue? fromJson(Object? json) {
    if (json is Map && json['value'] != null) {
      return EnumValue('${json['value']}', '${json['label'] ?? json['value']}');
    }
    return null;
  }

  static List<EnumValue> list(Object? json) =>
      json is List ? json.map(EnumValue.fromJson).whereType<EnumValue>().toList() : const [];

  @override
  bool operator ==(Object other) => other is EnumValue && other.value == value;

  @override
  int get hashCode => value.hashCode;
}

/// Page de résultats d'une liste paginée Laravel.
class Paginated<T> {
  const Paginated({required this.items, required this.currentPage, required this.lastPage, required this.total});

  final List<T> items;
  final int currentPage;
  final int lastPage;
  final int total;

  bool get hasMore => currentPage < lastPage;

  factory Paginated.fromJson(Object? json, T Function(Map<String, dynamic>) parse) {
    final map = asMap(json);
    final meta = asMap(map['meta']);
    final items = asMapList(map['data']).map(parse).toList();
    return Paginated(
      items: items,
      currentPage: asInt(meta['current_page']) ?? 1,
      lastPage: asInt(meta['last_page']) ?? 1,
      total: asInt(meta['total']) ?? items.length,
    );
  }
}
