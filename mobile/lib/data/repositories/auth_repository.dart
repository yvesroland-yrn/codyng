import '../../core/api/api_client.dart';
import '../../core/config.dart';
import '../models/common.dart';
import '../models/user.dart';

class AuthRepository {
  AuthRepository(this._api);
  final ApiClient _api;

  Future<AppUser> login(String email, String password) async {
    final data = asMap(await _api.post('auth/login', data: {
      'email': email.trim(),
      'password': password,
      'device_name': AppConfig.deviceName,
    }));
    await _api.store.saveToken(data['token'] as String);
    return AppUser.fromJson(asMap(data['user']));
  }

  Future<AppUser> register({
    required String name,
    required String email,
    String? phone,
    required String password,
    required bool acceptTerms,
  }) async {
    final data = asMap(await _api.post('auth/register', data: {
      'name': name.trim(),
      'email': email.trim(),
      if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
      'password': password,
      'password_confirmation': password,
      'device_name': AppConfig.deviceName,
      'accept_terms': acceptTerms,
    }));
    await _api.store.saveToken(data['token'] as String);
    return AppUser.fromJson(asMap(data['user']));
  }

  Future<AppUser> me() async {
    final data = asMap(await _api.get('auth/me', cache: true));
    return AppUser.fromJson(asMap(data['data'] ?? data));
  }

  Future<AppUser> updateProfile(Map<String, dynamic> fields) async {
    final data = asMap(await _api.patch('auth/me', data: fields));
    return AppUser.fromJson(asMap(data['data'] ?? data));
  }

  Future<void> logout() async {
    try {
      await _api.post('auth/logout');
    } catch (_) {
      // Déconnexion locale même si le serveur est injoignable.
    }
    await _api.store.saveToken(null);
    await _api.cache.clear();
  }

  Future<Map<String, dynamic>> exportData() async => asMap(await _api.get('privacy/export'));

  Future<void> deleteAccount(String password) async {
    await _api.delete('auth/me', data: {'password': password, 'confirm': true});
    await _api.store.saveToken(null);
    await _api.cache.clear();
  }
}
