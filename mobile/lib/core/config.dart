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

  /// Notifications push Firebase (facultatif). Valeurs de l'application
  /// Android déclarée dans la console Firebase, passées à la compilation :
  ///   --dart-define=FIREBASE_API_KEY=... --dart-define=FIREBASE_APP_ID=...
  ///   --dart-define=FIREBASE_SENDER_ID=... --dart-define=FIREBASE_PROJECT_ID=...
  /// Sans elles, l'application fonctionne avec les rappels locaux seulement.
  static const String firebaseApiKey = String.fromEnvironment('FIREBASE_API_KEY');
  static const String firebaseAppId = String.fromEnvironment('FIREBASE_APP_ID');
  static const String firebaseSenderId = String.fromEnvironment('FIREBASE_SENDER_ID');
  static const String firebaseProjectId = String.fromEnvironment('FIREBASE_PROJECT_ID');

  static bool get pushConfigured =>
      firebaseApiKey.isNotEmpty && firebaseAppId.isNotEmpty && firebaseSenderId.isNotEmpty && firebaseProjectId.isNotEmpty;

  static const String appName = 'CODYNG';
  static const String slogan = 'Votre intelligence commerciale, toujours à vos côtés.';
  static const String deviceName = 'Android CODYNG';

  /// Délai réseau : les appels à l'IA peuvent prendre du temps.
  static const Duration connectTimeout = Duration(seconds: 15);
  static const Duration receiveTimeout = Duration(seconds: 120);
}
