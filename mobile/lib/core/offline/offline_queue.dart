import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:hive_ce/hive_ce.dart';

import '../api/api_client.dart';
import '../api/api_exception.dart';

/// File d'attente des enregistrements faits sans connexion (nouveau prospect,
/// note, interaction, relance terminée). Ils sont envoyés au serveur dès que
/// le réseau revient, dans l'ordre de saisie.
class OfflineQueue {
  OfflineQueue(this._box, this._api);

  final Box<String> _box;
  final ApiClient _api;

  static const boxName = 'codyng_offline_queue';

  /// Nombre d'opérations en attente (pour l'affichage).
  final ValueNotifier<int> pending = ValueNotifier(0);

  /// Opérations refusées par le serveur lors de la synchronisation.
  final ValueNotifier<List<String>> failures = ValueNotifier(const []);

  bool _flushing = false;

  static Future<OfflineQueue> open(ApiClient api) async {
    final queue = OfflineQueue(await Hive.openBox<String>(boxName), api);
    queue.pending.value = queue._box.length;
    return queue;
  }

  List<QueuedOperation> get operations => _box.values
      .map((raw) => QueuedOperation.fromJson(jsonDecode(raw) as Map<String, dynamic>))
      .toList();

  /// Envoie la requête ; si le réseau est indisponible, la met en file.
  /// Renvoie la réponse du serveur, ou null si l'opération a été mise en attente.
  Future<dynamic> postOrQueue(String path, Map<String, dynamic> data, {required String label}) async {
    try {
      return await _api.post(path, data: data);
    } on ApiException catch (e) {
      if (!e.isNetwork) rethrow;
      await _box.add(jsonEncode(QueuedOperation(path, data, label, DateTime.now()).toJson()));
      pending.value = _box.length;
      return null;
    }
  }

  /// Rejoue les opérations en attente. S'arrête au premier problème réseau.
  Future<int> flush() async {
    if (_flushing || _box.isEmpty) return 0;
    _flushing = true;
    var sent = 0;
    final errors = <String>[];
    try {
      for (final key in _box.keys.toList()) {
        final raw = _box.get(key);
        if (raw == null) continue;
        final op = QueuedOperation.fromJson(jsonDecode(raw) as Map<String, dynamic>);
        try {
          await _api.post(op.path, data: op.data);
          sent++;
        } on ApiException catch (e) {
          if (e.isNetwork) break;
          // Refus du serveur (doublon, données invalides) : on n'insiste pas.
          errors.add('${op.label} : ${e.message}');
        }
        await _box.delete(key);
      }
    } finally {
      _flushing = false;
      pending.value = _box.length;
      if (errors.isNotEmpty) failures.value = [...failures.value, ...errors];
    }
    return sent;
  }

  void clearFailures() => failures.value = const [];

  Future<void> clear() async {
    await _box.clear();
    pending.value = 0;
  }
}

class QueuedOperation {
  const QueuedOperation(this.path, this.data, this.label, this.createdAt);

  final String path;
  final Map<String, dynamic> data;
  final String label;
  final DateTime createdAt;

  factory QueuedOperation.fromJson(Map<String, dynamic> json) => QueuedOperation(
        json['path'] as String,
        Map<String, dynamic>.from(json['data'] as Map),
        json['label'] as String,
        DateTime.parse(json['created_at'] as String),
      );

  Map<String, dynamic> toJson() => {
        'path': path,
        'data': data,
        'label': label,
        'created_at': createdAt.toIso8601String(),
      };
}
