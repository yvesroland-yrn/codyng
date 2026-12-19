import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:timezone/data/latest_all.dart' as tzdata;
import 'package:timezone/timezone.dart' as tz;

import '../../data/models/reminder.dart';

/// Rappels de relance sur le téléphone : chaque relance en attente devient
/// une notification locale programmée à son échéance (fonctionne hors ligne
/// et sans service de push). Toucher la notification ouvre la fiche prospect.
class ReminderNotifier {
  ReminderNotifier([FlutterLocalNotificationsPlugin? plugin]) : _plugin = plugin ?? FlutterLocalNotificationsPlugin();

  final FlutterLocalNotificationsPlugin _plugin;
  bool _ready = false;

  /// Appelé quand l'utilisateur touche une notification (payload = id du prospect).
  void Function(int prospectId)? onOpenProspect;

  static const _channel = AndroidNotificationDetails(
    'codyng_reminders',
    'Relances',
    channelDescription: 'Rappels des prospects à recontacter',
    importance: Importance.high,
    priority: Priority.high,
  );

  Future<void> init() async {
    // Rappels programmés : Android uniquement.
    if (_ready || kIsWeb || defaultTargetPlatform != TargetPlatform.android) return;
    tzdata.initializeTimeZones();
    tz.setLocalLocation(tz.getLocation('Africa/Abidjan'));
    await _plugin.initialize(
      settings: const InitializationSettings(android: AndroidInitializationSettings('@mipmap/ic_launcher')),
      onDidReceiveNotificationResponse: (response) {
        final id = int.tryParse(response.payload ?? '');
        if (id != null) onOpenProspect?.call(id);
      },
    );
    // Canal créé d'emblée : les notifications push du serveur l'utilisent aussi.
    await _plugin
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
        ?.createNotificationChannel(const AndroidNotificationChannel(
          'codyng_reminders',
          'Relances',
          description: 'Rappels des prospects à recontacter',
          importance: Importance.high,
        ));
    _ready = true;
  }

  Future<bool> requestPermission() async {
    if (!_ready) return false;
    final android = _plugin.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    return await android?.requestNotificationsPermission() ?? true;
  }

  /// Remplace les rappels programmés par ceux des relances en attente.
  /// Une erreur ici ne doit jamais empêcher l'affichage des relances.
  Future<void> sync(List<Reminder> reminders) async {
    if (!_ready) return;
    try {
      await _schedule(reminders);
    } catch (e) {
      debugPrint('Rappels non programmés : $e');
    }
  }

  Future<void> _schedule(List<Reminder> reminders) async {
    await _plugin.cancelAll();
    final now = DateTime.now();
    for (final r in reminders.where((r) => r.isPending && r.dueAt.isAfter(now)).take(60)) {
      await _plugin.zonedSchedule(
        id: r.id,
        scheduledDate: tz.TZDateTime.from(r.dueAt, tz.local),
        notificationDetails: const NotificationDetails(android: _channel),
        androidScheduleMode: AndroidScheduleMode.inexactAllowWhileIdle,
        title: '${r.type?.label ?? 'Relance'} : ${r.prospectName ?? 'prospect'}',
        body: r.note?.isNotEmpty == true ? r.note : 'Il est temps de recontacter ce prospect.',
        payload: '${r.prospectId}',
      );
    }
  }

  /// Affiche immédiatement une notification (push reçu application ouverte).
  Future<void> showNow({required int id, required String title, required String body, int? prospectId}) async {
    if (!_ready) return;
    try {
      await _plugin.show(
        id: id,
        title: title,
        body: body,
        notificationDetails: const NotificationDetails(android: _channel),
        payload: prospectId?.toString(),
      );
    } catch (e) {
      debugPrint('Notification non affichée : $e');
    }
  }

  Future<void> cancelAll() async {
    if (_ready) await _plugin.cancelAll();
  }
}
