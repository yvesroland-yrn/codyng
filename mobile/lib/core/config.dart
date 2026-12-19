/// Configuration de compilation.
///
/// L'adresse du serveur se définit au moment de la compilation :
///   flutter build apk --dart-define=API_BASE_URL=https://api.mondomaine.ci/api/v1
/// Elle peut aussi être modifiée dans l'écran de connexion (« Serveur »).
class AppConfig {
  AppConfig._();

  static const String defaultApiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  static const String appName = 'CODYNG';
  static const String slogan = 'Votre intelligence commerciale, toujours à vos côtés.';
  static const String deviceName = 'Android CODYNG';

  /// Délai réseau : les appels à l'IA peuvent prendre du temps.
  static const Duration connectTimeout = Duration(seconds: 15);
  static const Duration receiveTimeout = Duration(seconds: 120);
}
