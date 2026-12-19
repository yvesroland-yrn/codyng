/// Validations de formulaire (messages en français).
class Validators {
  Validators._();

  static String? required(String? v, [String label = 'Ce champ']) =>
      (v == null || v.trim().isEmpty) ? '$label est obligatoire.' : null;

  static String? email(String? v, {bool optional = false}) {
    if (v == null || v.trim().isEmpty) return optional ? null : "L'e-mail est obligatoire.";
    return RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(v.trim()) ? null : 'Adresse e-mail invalide.';
  }

  /// Numéro ivoirien (10 chiffres) ou international (+…). Le serveur normalise.
  static String? phone(String? v, {bool optional = true}) {
    if (v == null || v.trim().isEmpty) return optional ? null : 'Le téléphone est obligatoire.';
    final digits = v.replaceAll(RegExp(r'[^\d+]'), '');
    if (digits.startsWith('+')) return digits.length >= 9 ? null : 'Numéro invalide.';
    return digits.length == 10 || (digits.startsWith('225') && digits.length == 13) ? null : 'Numéro ivoirien à 10 chiffres attendu.';
  }

  static String? password(String? v) {
    if (v == null || v.length < 8) return 'Au moins 8 caractères.';
    if (!RegExp(r'[A-Za-z]').hasMatch(v) || !RegExp(r'\d').hasMatch(v)) return 'Utilisez des lettres et des chiffres.';
    return null;
  }

  static String? url(String? v) {
    final uri = Uri.tryParse(v?.trim() ?? '');
    if (uri == null || !(uri.isScheme('http') || uri.isScheme('https')) || uri.host.isEmpty) {
      return 'Adresse invalide (ex. https://api.mondomaine.ci/api/v1).';
    }
    return null;
  }
}
