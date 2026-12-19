/// Erreur d'appel au serveur, avec un message lisible en français.
class ApiException implements Exception {
  ApiException(
    this.message, {
    this.status,
    this.code,
    this.errors = const {},
    this.body,
  });

  /// Code HTTP ; null en cas de problème réseau (pas de connexion, délai dépassé).
  final int? status;
  final String message;

  /// Code métier renvoyé par l'API (ex. duplicate_prospect, ai_quota_exceeded).
  final String? code;

  /// Erreurs de validation par champ (422).
  final Map<String, List<String>> errors;
  final Map<String, dynamic>? body;

  bool get isNetwork => status == null;
  bool get isUnauthorized => status == 401;
  bool get isDuplicate => status == 409;

  String? fieldError(String field) {
    final list = errors[field];
    return (list == null || list.isEmpty) ? null : list.first;
  }

  @override
  String toString() => message;
}
