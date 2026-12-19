import 'package:material_ui/material_ui.dart';

/// Identité visuelle CODYNG : vert (bien-être, confiance) et or (réussite).
class AppTheme {
  AppTheme._();

  static const Color green = Color(0xFF14804A);
  static const Color gold = Color(0xFFE0A100);
  static const Color danger = Color(0xFFC62828);

  static ThemeData light() => _build(Brightness.light);
  static ThemeData dark() => _build(Brightness.dark);

  static ThemeData _build(Brightness brightness) {
    final scheme = ColorScheme.fromSeed(
      seedColor: green,
      brightness: brightness,
      secondary: gold,
    );
    return ThemeData(
      colorScheme: scheme,
      brightness: brightness,
      appBarTheme: AppBarTheme(
        centerTitle: false,
        backgroundColor: scheme.surface,
        foregroundColor: scheme.onSurface,
        elevation: 0,
        scrolledUnderElevation: 1,
      ),
      cardTheme: CardThemeData(
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: scheme.outlineVariant),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
        filled: true,
        fillColor: scheme.surfaceContainerHighest.withValues(alpha: 0.35),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      ),
      chipTheme: ChipThemeData(shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20))),
    );
  }

  /// Couleur associée à une étape du pipeline.
  static Color stageColor(String? stage) => switch (stage) {
        'new' => const Color(0xFF607D8B),
        'identified' => const Color(0xFF5C6BC0),
        'first_contact' => const Color(0xFF0288D1),
        'interested' => const Color(0xFF00897B),
        'presentation' => const Color(0xFF7CB342),
        'negotiation' => const Color(0xFFF9A825),
        'won' => green,
        'loyal' => const Color(0xFF2E7D32),
        'lost' => const Color(0xFF9E9E9E),
        _ => const Color(0xFF90A4AE),
      };

  /// Couleur associée au niveau d'intérêt.
  static Color interestColor(String? level) => switch (level) {
        'very_interested' => const Color(0xFFD84315),
        'interested' => const Color(0xFFF57C00),
        'to_convince' => const Color(0xFFFBC02D),
        'to_recontact' => const Color(0xFF0288D1),
        'not_interested' => const Color(0xFF9E9E9E),
        _ => const Color(0xFFB0BEC5),
      };
}
