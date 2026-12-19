import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/models/user.dart';
import 'api/api_exception.dart';
import 'providers.dart';

enum SessionStatus { unknown, signedOut, signedIn }

class SessionState {
  const SessionState(this.status, [this.user]);
  final SessionStatus status;
  final AppUser? user;
}

/// Session de l'utilisateur : restaurée au démarrage depuis le stockage
/// sécurisé, fermée si le serveur refuse le jeton.
class SessionController extends Notifier<SessionState> {
  @override
  SessionState build() {
    ref.watch(apiClientProvider).onUnauthorized = () => _signedOut();
    return const SessionState(SessionStatus.unknown);
  }

  Future<void> restore() async {
    final api = ref.read(apiClientProvider);
    if (api.store.token == null) {
      state = const SessionState(SessionStatus.signedOut);
      return;
    }
    try {
      final user = await ref.read(authRepositoryProvider).me();
      state = SessionState(SessionStatus.signedIn, user);
    } on ApiException catch (e) {
      // Hors connexion sans données en cache : on garde la session ouverte,
      // les écrans afficheront l'erreur réseau. Jeton refusé : déconnexion.
      state = e.isUnauthorized ? const SessionState(SessionStatus.signedOut) : SessionState(SessionStatus.signedIn, state.user);
    }
  }

  Future<void> login(String email, String password) async {
    final user = await ref.read(authRepositoryProvider).login(email, password);
    state = SessionState(SessionStatus.signedIn, user);
  }

  Future<void> register({required String name, required String email, String? phone, required String password, required bool acceptTerms}) async {
    final user = await ref.read(authRepositoryProvider).register(
          name: name,
          email: email,
          phone: phone,
          password: password,
          acceptTerms: acceptTerms,
        );
    state = SessionState(SessionStatus.signedIn, user);
  }

  void updateUser(AppUser user) => state = SessionState(SessionStatus.signedIn, user);

  Future<void> logout() async {
    await ref.read(pushServiceProvider).unregister();
    await ref.read(authRepositoryProvider).logout();
    await _signedOut();
  }

  Future<void> accountDeleted() => _signedOut();

  Future<void> _signedOut() async {
    await ref.read(apiClientProvider).store.saveToken(null);
    await ref.read(offlineQueueProvider).clear();
    await ref.read(reminderNotifierProvider).cancelAll();
    state = const SessionState(SessionStatus.signedOut);
  }
}

final sessionProvider = NotifierProvider<SessionController, SessionState>(SessionController.new);

/// Utilisateur connecté (null si déconnecté ou inconnu hors ligne).
final currentUserProvider = Provider((ref) => ref.watch(sessionProvider).user);
