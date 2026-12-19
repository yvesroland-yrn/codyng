import 'package:flutter_localizations/flutter_localizations.dart' show GlobalWidgetsLocalizations;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'core/config.dart';
import 'core/providers.dart';
import 'core/router/app_router.dart';
import 'core/session.dart';
import 'core/theme/app_theme.dart';

class CodyngApp extends ConsumerStatefulWidget {
  const CodyngApp({super.key});

  @override
  ConsumerState<CodyngApp> createState() => _CodyngAppState();
}

class _CodyngAppState extends ConsumerState<CodyngApp> {
  @override
  void initState() {
    super.initState();
    final notifier = ref.read(reminderNotifierProvider);
    notifier.onOpenProspect = (id) => ref.read(routerProvider).push('/prospects/$id');
    notifier.init().catchError((_) {});

    final push = ref.read(pushServiceProvider);
    push.onOpenProspect = notifier.onOpenProspect;
    push.onForeground = (m) => notifier.showNow(
          id: DateTime.now().millisecondsSinceEpoch ~/ 1000,
          title: m.title ?? 'CODYNG',
          body: m.body ?? '',
          prospectId: m.prospectId,
        );
    ref.read(sessionProvider.notifier).restore();
  }

  @override
  Widget build(BuildContext context) {
    // Une fois connecté : enregistre l'appareil pour les notifications push.
    ref.listen(sessionProvider, (previous, next) {
      if (next.status == SessionStatus.signedIn && previous?.status != SessionStatus.signedIn) {
        ref.read(pushServiceProvider).register();
      }
    });

    // Au retour du réseau, envoie les enregistrements faits hors ligne.
    ref.listen(connectivityProvider, (previous, next) {
      if (next.value == true && previous?.value != true) {
        ref.read(offlineQueueProvider).flush();
      }
    });

    return MaterialApp.router(
      title: AppConfig.appName,
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      darkTheme: AppTheme.dark(),
      routerConfig: ref.watch(routerProvider),
      locale: const Locale('fr'),
      supportedLocales: const [Locale('fr')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
      ],
    );
  }
}
