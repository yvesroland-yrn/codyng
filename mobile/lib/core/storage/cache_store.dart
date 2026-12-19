import 'dart:convert';

import 'package:hive_ce/hive_ce.dart';

/// Cache local des dernières réponses du serveur, pour consulter
/// prospects, relances, catalogue et tableau de bord hors connexion.
class CacheStore {
  CacheStore(this._box);

  final Box<String> _box;

  static const boxName = 'codyng_cache';

  static Future<CacheStore> open() async => CacheStore(await Hive.openBox<String>(boxName));

  Future<void> put(String key, Object? data) =>
      _box.put(key, jsonEncode({'at': DateTime.now().toIso8601String(), 'data': data}));

  CachedEntry? get(String key) {
    final raw = _box.get(key);
    if (raw == null) return null;
    final map = jsonDecode(raw) as Map<String, dynamic>;
    return CachedEntry(map['data'], DateTime.parse(map['at'] as String));
  }

  Future<void> clear() => _box.clear();
}

class CachedEntry {
  const CachedEntry(this.data, this.savedAt);
  final Object? data;
  final DateTime savedAt;
}
