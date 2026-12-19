import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/models/reference_data.dart';
import '../data/repositories/ai_repository.dart';
import '../data/repositories/auth_repository.dart';
import '../data/repositories/business_repository.dart';
import '../data/repositories/catalog_repository.dart';
import '../data/repositories/message_repository.dart';
import '../data/repositories/prospect_repository.dart';
import '../data/repositories/reminder_repository.dart';
import 'api/api_client.dart';
import 'notifications/push_service.dart';
import 'notifications/reminder_notifier.dart';
import 'offline/offline_queue.dart';

/// Services initialisés au démarrage (voir main.dart) puis injectés.
final apiClientProvider = Provider<ApiClient>((ref) => throw UnimplementedError('ApiClient non initialisé'));
final offlineQueueProvider = Provider<OfflineQueue>((ref) => throw UnimplementedError('OfflineQueue non initialisée'));
final reminderNotifierProvider = Provider<ReminderNotifier>((ref) => ReminderNotifier());

final pushServiceProvider = Provider<PushService>((ref) => PushService(ref.watch(apiClientProvider)));

final authRepositoryProvider = Provider((ref) => AuthRepository(ref.watch(apiClientProvider)));
final prospectRepositoryProvider =
    Provider((ref) => ProspectRepository(ref.watch(apiClientProvider), ref.watch(offlineQueueProvider)));
final reminderRepositoryProvider =
    Provider((ref) => ReminderRepository(ref.watch(apiClientProvider), ref.watch(offlineQueueProvider)));
final catalogRepositoryProvider = Provider((ref) => CatalogRepository(ref.watch(apiClientProvider)));
final messageRepositoryProvider = Provider((ref) => MessageRepository(ref.watch(apiClientProvider)));
final aiRepositoryProvider = Provider((ref) => AiRepository(ref.watch(apiClientProvider)));
final businessRepositoryProvider = Provider((ref) => BusinessRepository(ref.watch(apiClientProvider)));

/// Listes de référence (étapes, types...), mises en cache pour le hors-ligne.
final referenceDataProvider = FutureProvider<ReferenceData>((ref) => ref.watch(prospectRepositoryProvider).referenceData());

/// true si le téléphone a une connexion réseau.
final connectivityProvider = StreamProvider<bool>((ref) async* {
  final connectivity = Connectivity();
  bool online(List<ConnectivityResult> r) => r.any((c) => c != ConnectivityResult.none);
  yield online(await connectivity.checkConnectivity());
  yield* connectivity.onConnectivityChanged.map(online);
});
