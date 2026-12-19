import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_exception.dart';
import '../../core/config.dart';
import '../../core/providers.dart';
import '../../core/session.dart';
import '../../core/utils/validators.dart';
import '../../core/widgets/common.dart';
import '../../data/models/ai.dart';

final aiSettingsProvider = FutureProvider.autoDispose<({List<AiProviderOption> providers, int? selectedId, AiUsage usage})>((ref) async {
  final repo = ref.watch(aiRepositoryProvider);
  final p = await repo.providers();
  final usage = await repo.usage();
  return (providers: p.providers, selectedId: p.selectedId, usage: usage);
});

class SettingsScreen extends ConsumerWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider);
    final api = ref.watch(apiClientProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Paramètres')),
      body: ListView(children: [
        const _SectionHeader('Profil'),
        if (user != null) ...[
          ListTile(
            leading: const Icon(Icons.person_outline),
            title: Text(user.name),
            subtitle: Text('${user.email}${user.phone != null ? ' · ${user.phone}' : ''}'),
            trailing: const Icon(Icons.edit_outlined),
            onTap: () => _editProfile(context, ref),
          ),
          ListTile(leading: const Icon(Icons.badge_outlined), title: const Text('Rôle'), subtitle: Text(user.roleLabel)),
          ListTile(
            leading: const Icon(Icons.password),
            title: const Text('Changer le mot de passe'),
            onTap: () => _changePassword(context, ref),
          ),
        ],
        if (user?.can('ai.use') ?? false) ...[
          const _SectionHeader('Intelligence artificielle'),
          const _AiSettings(),
        ],
        const _SectionHeader('Application'),
        ListTile(
          leading: const Icon(Icons.notifications_active_outlined),
          title: const Text('Autoriser les rappels de relance'),
          subtitle: const Text('Une notification sur ce téléphone à chaque échéance'),
          onTap: () async {
            final ok = await ref.read(reminderNotifierProvider).requestPermission();
            if (context.mounted) showSnack(context, ok ? 'Rappels autorisés.' : 'Autorisation refusée : activez-la dans les réglages Android.');
          },
        ),
        ListTile(leading: const Icon(Icons.dns_outlined), title: const Text('Serveur'), subtitle: Text(api.store.baseUrl)),
        const _SectionHeader('Mes données personnelles'),
        ListTile(
          leading: const Icon(Icons.download_outlined),
          title: const Text('Exporter mes données'),
          subtitle: const Text('Copie de toutes vos données au format JSON'),
          onTap: () => _export(context, ref),
        ),
        ListTile(
          leading: Icon(Icons.delete_forever_outlined, color: Theme.of(context).colorScheme.error),
          title: Text('Supprimer mon compte', style: TextStyle(color: Theme.of(context).colorScheme.error)),
          subtitle: const Text('Supprime définitivement votre compte et vos données commerciales'),
          onTap: () => _deleteAccount(context, ref),
        ),
        const Divider(),
        ListTile(
          leading: const Icon(Icons.logout),
          title: const Text('Se déconnecter'),
          onTap: () async {
            if (await confirmDialog(context, title: 'Se déconnecter ?', message: 'Les données en cache sur ce téléphone seront effacées.', confirmLabel: 'Déconnexion')) {
              await ref.read(sessionProvider.notifier).logout();
            }
          },
        ),
        const Padding(
          padding: EdgeInsets.all(24),
          child: Text('${AppConfig.appName} – AI Sales Agent\n${AppConfig.slogan}', textAlign: TextAlign.center),
        ),
      ]),
    );
  }

  Future<void> _editProfile(BuildContext context, WidgetRef ref) async {
    final user = ref.read(currentUserProvider)!;
    final name = TextEditingController(text: user.name);
    final phone = TextEditingController(text: user.phone ?? '');
    final form = GlobalKey<FormState>();
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Mon profil'),
        content: Form(
          key: form,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            TextFormField(controller: name, decoration: const InputDecoration(labelText: 'Nom'), validator: (v) => Validators.required(v, 'Le nom')),
            const SizedBox(height: 12),
            TextFormField(controller: phone, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Téléphone'), validator: Validators.phone),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Annuler')),
          FilledButton(onPressed: () => form.currentState!.validate() ? Navigator.pop(context, true) : null, child: const Text('Enregistrer')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final updated = await ref.read(authRepositoryProvider).updateProfile({'name': name.text.trim(), 'phone': phone.text.trim().isEmpty ? null : phone.text.trim()});
      ref.read(sessionProvider.notifier).updateUser(updated);
      if (context.mounted) showSnack(context, 'Profil mis à jour.');
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _changePassword(BuildContext context, WidgetRef ref) async {
    final current = TextEditingController();
    final next = TextEditingController();
    final form = GlobalKey<FormState>();
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Mot de passe'),
        content: Form(
          key: form,
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            TextFormField(controller: current, obscureText: true, decoration: const InputDecoration(labelText: 'Mot de passe actuel'), validator: (v) => Validators.required(v, 'Le mot de passe actuel')),
            const SizedBox(height: 12),
            TextFormField(controller: next, obscureText: true, decoration: const InputDecoration(labelText: 'Nouveau mot de passe'), validator: Validators.password),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Annuler')),
          FilledButton(onPressed: () => form.currentState!.validate() ? Navigator.pop(context, true) : null, child: const Text('Changer')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref.read(authRepositoryProvider).updateProfile({
        'current_password': current.text,
        'password': next.text,
        'password_confirmation': next.text,
      });
      if (context.mounted) showSnack(context, 'Mot de passe modifié.');
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _export(BuildContext context, WidgetRef ref) async {
    try {
      final data = await ref.read(authRepositoryProvider).exportData();
      final json = const JsonEncoder.withIndent('  ').convert(data);
      if (!context.mounted) return;
      await showDialog<void>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Mes données'),
          content: SizedBox(
            width: double.maxFinite,
            height: 360,
            child: SingleChildScrollView(child: SelectableText(json, style: const TextStyle(fontFamily: 'monospace', fontSize: 11))),
          ),
          actions: [
            TextButton(
              onPressed: () {
                Clipboard.setData(ClipboardData(text: json));
                Navigator.pop(context);
                showSnack(context, 'Données copiées : collez-les dans un e-mail ou un fichier.');
              },
              child: const Text('Copier'),
            ),
            FilledButton(onPressed: () => Navigator.pop(context), child: const Text('Fermer')),
          ],
        ),
      );
    } catch (e) {
      if (context.mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _deleteAccount(BuildContext context, WidgetRef ref) async {
    final password = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Supprimer mon compte ?'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          const Text('Votre compte, vos prospects, messages et conversations seront supprimés. Cette action est irréversible.'),
          const SizedBox(height: 12),
          TextField(controller: password, obscureText: true, decoration: const InputDecoration(labelText: 'Mot de passe pour confirmer')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Annuler')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Theme.of(context).colorScheme.error),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Supprimer définitivement'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref.read(authRepositoryProvider).deleteAccount(password.text);
      await ref.read(sessionProvider.notifier).accountDeleted();
    } on ApiException catch (e) {
      if (context.mounted) showSnack(context, e.message, error: true);
    }
  }
}

class _SectionHeader extends StatelessWidget {
  const _SectionHeader(this.title);
  final String title;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(16, 20, 16, 4),
        child: Text(title, style: Theme.of(context).textTheme.labelLarge?.copyWith(color: Theme.of(context).colorScheme.primary)),
      );
}

class _AiSettings extends ConsumerWidget {
  const _AiSettings();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(aiSettingsProvider);
    return AsyncView(
      value: value,
      onRetry: () => ref.invalidate(aiSettingsProvider),
      builder: (d) {
        final u = d.usage;
        return Column(children: [
          if (d.providers.isEmpty)
            const ListTile(leading: Icon(Icons.info_outline), title: Text("Aucun fournisseur IA activé par l'administrateur."))
          else
            ListTile(
              leading: const Icon(Icons.auto_awesome_outlined),
              title: const Text('Moteur IA'),
              subtitle: DropdownButton<int?>(
                isExpanded: true,
                value: d.providers.any((p) => p.id == d.selectedId) ? d.selectedId : null,
                items: [
                  const DropdownMenuItem<int?>(value: null, child: Text('Par défaut (choisi par l\'administrateur)')),
                  for (final p in d.providers)
                    DropdownMenuItem<int?>(value: p.id, child: Text('${p.name} · ${p.model}', overflow: TextOverflow.ellipsis)),
                ],
                onChanged: (id) async {
                  try {
                    await ref.read(aiRepositoryProvider).selectProvider(id);
                    ref.invalidate(aiSettingsProvider);
                  } catch (e) {
                    if (context.mounted) showSnack(context, errorMessage(e), error: true);
                  }
                },
              ),
            ),
          ListTile(
            leading: const Icon(Icons.data_usage),
            title: Text("Demandes aujourd'hui : ${u.requestsToday}${u.dailyLimit > 0 ? ' / ${u.dailyLimit}' : ''}"),
            subtitle: Text('Ce mois : ${u.requestsMonth} demandes · ${u.costMonthUsd.toStringAsFixed(2)} \$'
                '${u.monthlyBudgetUsd > 0 ? ' sur ${u.monthlyBudgetUsd.toStringAsFixed(0)} \$ de budget' : ''}'),
          ),
          const ListTile(
            leading: Icon(Icons.lock_outline),
            dense: true,
            title: Text('Les clés API restent sur le serveur : elles ne sont jamais stockées sur ce téléphone.'),
          ),
        ]);
      },
    );
  }
}
