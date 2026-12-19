import 'common.dart';

class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    this.roles = const [],
    this.permissions = const [],
    this.aiProviderId,
    this.timezone,
  });

  final int id;
  final String name;
  final String email;
  final String? phone;
  final List<String> roles;
  final List<String> permissions;
  final int? aiProviderId;
  final String? timezone;

  String get firstName => name.split(' ').first;

  bool can(String permission) => roles.contains('super_admin') || permissions.contains(permission);

  String get roleLabel => switch (roles.isEmpty ? 'user' : roles.first) {
        'super_admin' => 'Super administrateur',
        'admin' => 'Administrateur',
        'sales_manager' => 'Responsable commercial',
        'sales_rep' => 'Commercial',
        _ => 'Distributeur',
      };

  factory AppUser.fromJson(Map<String, dynamic> j) => AppUser(
        id: asInt(j['id'])!,
        name: asString(j['name']) ?? '',
        email: asString(j['email']) ?? '',
        phone: asString(j['phone']),
        roles: asStringList(j['roles']),
        permissions: asStringList(j['permissions']),
        aiProviderId: asInt(j['ai_provider_id']),
        timezone: asString(j['timezone']),
      );
}
