import 'package:material_ui/material_ui.dart';

import '../../core/config.dart';
import '../../core/theme/app_theme.dart';

/// Logo texte et slogan CODYNG.
class BrandHeader extends StatelessWidget {
  const BrandHeader({super.key});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(children: [
      Container(
        width: 72,
        height: 72,
        decoration: BoxDecoration(
          gradient: const LinearGradient(colors: [AppTheme.green, Color(0xFF0B5D35)]),
          borderRadius: BorderRadius.circular(20),
        ),
        child: const Icon(Icons.auto_awesome, color: AppTheme.gold, size: 38),
      ),
      const SizedBox(height: 14),
      Text(AppConfig.appName, style: theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w800, letterSpacing: 2)),
      Text('AI SALES AGENT', style: theme.textTheme.labelLarge?.copyWith(color: AppTheme.gold, letterSpacing: 3)),
      const SizedBox(height: 8),
      Text(AppConfig.slogan, textAlign: TextAlign.center, style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
    ]);
  }
}
