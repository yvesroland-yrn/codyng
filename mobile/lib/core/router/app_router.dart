import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../features/agent/chat_screen.dart';
import '../../features/agent/conversations_screen.dart';
import '../../features/auth/login_screen.dart';
import '../../features/auth/register_screen.dart';
import '../../features/auth/splash_screen.dart';
import '../../features/campaigns/campaign_detail_screen.dart';
import '../../features/campaigns/campaign_form_screen.dart';
import '../../features/campaigns/campaigns_screen.dart';
import '../../features/catalog/catalog_screen.dart';
import '../../features/catalog/product_detail_screen.dart';
import '../../features/catalog/recommend_screen.dart';
import '../../features/dashboard/dashboard_screen.dart';
import '../../features/messages/compose_message_screen.dart';
import '../../features/messages/messages_screen.dart';
import '../../features/prospects/pipeline_screen.dart';
import '../../features/prospects/prospect_detail_screen.dart';
import '../../features/prospects/prospect_form_screen.dart';
import '../../features/prospects/prospect_list_screen.dart';
import '../../features/reminders/reminders_screen.dart';
import '../../features/reports/reports_screen.dart';
import '../../features/sales/sale_form_screen.dart';
import '../../features/sales/sales_screen.dart';
import '../../features/settings/notifications_screen.dart';
import '../../features/settings/settings_screen.dart';
import '../../features/shell/home_shell.dart';
import '../../features/shell/more_screen.dart';
import '../session.dart';

final _rootKey = GlobalKey<NavigatorState>();

int? _int(String? v) => v == null ? null : int.tryParse(v);

final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier(0);
  ref.listen(sessionProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    navigatorKey: _rootKey,
    initialLocation: '/splash',
    refreshListenable: refresh,
    redirect: (context, state) {
      final status = ref.read(sessionProvider).status;
      final loc = state.matchedLocation;
      final onAuthPage = loc == '/login' || loc == '/register';
      if (status == SessionStatus.unknown) return loc == '/splash' ? null : '/splash';
      if (status == SessionStatus.signedOut) return onAuthPage ? null : '/login';
      if (onAuthPage || loc == '/splash') return '/home';
      return null;
    },
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const SplashScreen()),
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, _) => const RegisterScreen()),
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => HomeShell(shell: shell),
        branches: [
          StatefulShellBranch(routes: [GoRoute(path: '/home', builder: (_, _) => const DashboardScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/prospects', builder: (_, _) => const ProspectListScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/agent', builder: (_, _) => const ConversationsScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/reminders', builder: (_, _) => const RemindersScreen())]),
          StatefulShellBranch(routes: [GoRoute(path: '/more', builder: (_, _) => const MoreScreen())]),
        ],
      ),
      // Écrans plein écran (sans barre de navigation).
      GoRoute(path: '/prospects/new', parentNavigatorKey: _rootKey, builder: (_, _) => const ProspectFormScreen()),
      GoRoute(path: '/pipeline', parentNavigatorKey: _rootKey, builder: (_, _) => const PipelineScreen()),
      GoRoute(
        path: '/prospects/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => ProspectDetailScreen(prospectId: int.parse(s.pathParameters['id']!)),
        routes: [
          GoRoute(path: 'edit', parentNavigatorKey: _rootKey, builder: (_, s) => ProspectFormScreen(prospectId: int.parse(s.pathParameters['id']!))),
        ],
      ),
      GoRoute(
        path: '/chat',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => ChatScreen(conversationId: _int(s.uri.queryParameters['id']), initialMessage: s.uri.queryParameters['q']),
      ),
      GoRoute(
        path: '/compose',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => ComposeMessageScreen(
          prospectId: _int(s.uri.queryParameters['prospect']),
          productId: _int(s.uri.queryParameters['product']),
          campaignId: _int(s.uri.queryParameters['campaign']),
        ),
      ),
      GoRoute(path: '/messages', parentNavigatorKey: _rootKey, builder: (_, _) => const MessagesScreen()),
      GoRoute(path: '/catalog', parentNavigatorKey: _rootKey, builder: (_, _) => const CatalogScreen()),
      GoRoute(
        path: '/catalog/recommend',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => RecommendScreen(prospectId: _int(s.uri.queryParameters['prospect'])),
      ),
      GoRoute(path: '/catalog/:id', parentNavigatorKey: _rootKey, builder: (_, s) => ProductDetailScreen(productId: int.parse(s.pathParameters['id']!))),
      GoRoute(path: '/campaigns', parentNavigatorKey: _rootKey, builder: (_, _) => const CampaignsScreen()),
      GoRoute(path: '/campaigns/new', parentNavigatorKey: _rootKey, builder: (_, _) => const CampaignFormScreen()),
      GoRoute(
        path: '/campaigns/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => CampaignDetailScreen(campaignId: int.parse(s.pathParameters['id']!)),
        routes: [
          GoRoute(path: 'edit', parentNavigatorKey: _rootKey, builder: (_, s) => CampaignFormScreen(campaignId: int.parse(s.pathParameters['id']!))),
        ],
      ),
      GoRoute(path: '/sales', parentNavigatorKey: _rootKey, builder: (_, _) => const SalesScreen()),
      GoRoute(path: '/sales/new', parentNavigatorKey: _rootKey, builder: (_, s) => SaleFormScreen(prospectId: _int(s.uri.queryParameters['prospect']))),
      GoRoute(path: '/reports', parentNavigatorKey: _rootKey, builder: (_, _) => const ReportsScreen()),
      GoRoute(path: '/settings', parentNavigatorKey: _rootKey, builder: (_, _) => const SettingsScreen()),
      GoRoute(path: '/notifications', parentNavigatorKey: _rootKey, builder: (_, _) => const NotificationsScreen()),
    ],
  );
});
