import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:hive_ce_flutter/hive_ce_flutter.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';

import 'app.dart';
import 'core/api/api_client.dart';
import 'core/offline/offline_queue.dart';
import 'core/providers.dart';
import 'core/storage/cache_store.dart';
import 'core/storage/secure_store.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  Intl.defaultLocale = 'fr';
  await initializeDateFormatting('fr');
  await Hive.initFlutter();

  final store = SecureStore();
  await store.load();
  final api = ApiClient(store: store, cache: await CacheStore.open());
  final queue = await OfflineQueue.open(api);

  runApp(ProviderScope(
    overrides: [
      apiClientProvider.overrideWithValue(api),
      offlineQueueProvider.overrideWithValue(queue),
    ],
    // Pas de nouvelle tentative automatique : l'écran propose « Réessayer ».
    retry: (retryCount, error) => null,
    child: const CodyngApp(),
  ));
}
