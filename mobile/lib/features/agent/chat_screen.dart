import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_exception.dart';
import '../../core/providers.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/common.dart';
import '../../data/models/ai.dart';
import '../prospects/prospect_providers.dart';

const _suggestions = [
  "Quels prospects dois-je contacter aujourd'hui ?",
  'Résume mes résultats du mois',
  'Quels sont mes prospects très intéressés ?',
  'Prépare un message de relance amical pour un prospect intéressé',
  'Quels produits du catalogue parlent de soin de la peau ?',
];

const _toolLabels = {
  'search_prospects': 'vos prospects',
  'get_prospect': 'une fiche prospect',
  'get_followups_due': 'vos relances',
  'search_products': 'le catalogue',
  'get_dashboard_stats': 'vos statistiques',
  'list_campaigns': 'vos campagnes',
  'draft_message': 'brouillon enregistré',
};

const _fieldLabels = {
  'first_name': 'Prénom',
  'last_name': 'Nom',
  'phone': 'Téléphone',
  'email': 'E-mail',
  'city': 'Ville',
  'profession': 'Profession',
  'needs': 'Besoins',
  'interests': "Centres d'intérêt",
  'stage': 'Étape',
  'interest_level': "Niveau d'intérêt",
  'due_at': 'Échéance',
  'note': 'Note',
  'name': 'Nom',
  'objective': 'Objectif',
  'target_audience': 'Public visé',
  'prospect_id': 'Prospect n°',
};

class ChatScreen extends ConsumerStatefulWidget {
  const ChatScreen({super.key, this.conversationId, this.initialMessage});

  final int? conversationId;
  final String? initialMessage;

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  final _input = TextEditingController();
  final _scroll = ScrollController();
  int? _conversationId;
  String _title = 'Agent Codyng IA';
  final List<AiMessage> _messages = [];
  bool _loading = false;
  bool _sending = false;
  int _localId = -1;

  @override
  void initState() {
    super.initState();
    _conversationId = widget.conversationId;
    if (_conversationId != null) _load();
    if (widget.initialMessage?.isNotEmpty == true) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _send(widget.initialMessage!));
    }
  }

  @override
  void dispose() {
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final c = await ref.read(aiRepositoryProvider).conversation(_conversationId!);
      setState(() {
        _title = c.title;
        _messages
          ..clear()
          ..addAll(c.messages);
      });
      _scrollDown();
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _scrollDown() => WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scroll.hasClients) {
          _scroll.animateTo(_scroll.position.maxScrollExtent + 200, duration: const Duration(milliseconds: 250), curve: Curves.easeOut);
        }
      });

  Future<void> _send([String? preset]) async {
    final text = (preset ?? _input.text).trim();
    if (text.isEmpty || _sending) return;
    final local = AiMessage(id: _localId--, role: 'user', content: text, createdAt: DateTime.now());
    setState(() {
      _messages.add(local);
      _sending = true;
      if (preset == null) _input.clear();
    });
    _scrollDown();
    try {
      final repo = ref.read(aiRepositoryProvider);
      List<AiMessage> replies;
      if (_conversationId == null) {
        final started = await repo.start(text);
        _conversationId = started.conversation.id;
        _title = started.conversation.title;
        replies = started.messages;
      } else {
        replies = await repo.send(_conversationId!, text);
      }
      setState(() => _messages.addAll(replies));
      if (replies.any((m) => m.toolsUsed.contains('draft_message'))) ref.invalidate(prospectListProvider);
    } on ApiException catch (e) {
      setState(() {
        _messages.remove(local);
        if (preset == null && _input.text.isEmpty) _input.text = text;
      });
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _sending = false);
      _scrollDown();
    }
  }

  Future<void> _resolve(AiMessage message, {required bool confirm, Map<String, dynamic>? input}) async {
    try {
      final repo = ref.read(aiRepositoryProvider);
      final result = confirm ? await repo.confirm(message.id, input: input) : await repo.cancel(message.id);
      setState(() {
        final i = _messages.indexWhere((m) => m.id == message.id);
        if (i >= 0) _messages[i] = result.action;
        _messages.add(result.note);
      });
      if (confirm) refreshProspects(ref);
      _scrollDown();
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _edit(AiMessage message) async {
    final input = Map<String, dynamic>.from(message.action!.input);
    final editable = input.entries.where((e) => e.value is String || e.value is num || e.value == null).map((e) => e.key).toList();
    final controllers = {for (final k in editable) k: TextEditingController(text: input[k]?.toString() ?? '')};
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text("Corriger avant d'appliquer"),
        content: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            for (final k in editable)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: TextField(controller: controllers[k], decoration: InputDecoration(labelText: _fieldLabels[k] ?? k)),
              ),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Annuler')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Confirmer')),
        ],
      ),
    );
    if (ok != true) return;
    for (final k in editable) {
      final v = controllers[k]!.text.trim();
      final original = input[k];
      input[k] = v.isEmpty ? null : (original is int ? int.tryParse(v) ?? v : v);
    }
    await _resolve(message, confirm: true, input: input);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_title, maxLines: 1, overflow: TextOverflow.ellipsis)),
      body: Column(children: [
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _messages.isEmpty
                  ? _Welcome(onPick: _send)
                  : ListView.builder(
                      controller: _scroll,
                      padding: const EdgeInsets.fromLTRB(12, 12, 12, 12),
                      itemCount: _messages.length + (_sending ? 1 : 0),
                      itemBuilder: (context, i) {
                        if (i >= _messages.length) return const _Typing();
                        final m = _messages[i];
                        if (m.action != null) {
                          return _ActionCard(
                            message: m,
                            onConfirm: () => _resolve(m, confirm: true),
                            onCancel: () => _resolve(m, confirm: false),
                            onEdit: () => _edit(m),
                          );
                        }
                        return _Bubble(message: m);
                      },
                    ),
        ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 4, 12, 8),
            child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Expanded(
                child: TextField(
                  controller: _input,
                  minLines: 1,
                  maxLines: 5,
                  maxLength: 4000,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: const InputDecoration(hintText: 'Écrivez à votre assistant…', counterText: ''),
                  onSubmitted: (_) => _send(),
                ),
              ),
              const SizedBox(width: 8),
              IconButton.filled(
                tooltip: 'Envoyer',
                onPressed: _sending ? null : () => _send(),
                icon: _sending
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.send),
              ),
            ]),
          ),
        ),
      ]),
    );
  }
}

class _Welcome extends StatelessWidget {
  const _Welcome({required this.onPick});
  final void Function(String) onPick;

  @override
  Widget build(BuildContext context) => ListView(padding: const EdgeInsets.all(20), children: [
        const Icon(Icons.auto_awesome, size: 48, color: AppTheme.gold),
        const SizedBox(height: 12),
        Text('Comment puis-je vous aider ?', textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 6),
        const Text(
          "Je consulte vos vraies données (prospects, relances, catalogue, ventes). "
          "Je n'invente rien, je n'envoie aucun message et je vous demande confirmation avant toute modification.",
          textAlign: TextAlign.center,
        ),
        const SizedBox(height: 20),
        for (final s in _suggestions)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: OutlinedButton(
              onPressed: () => onPick(s),
              style: OutlinedButton.styleFrom(alignment: Alignment.centerLeft, padding: const EdgeInsets.all(14)),
              child: Text(s),
            ),
          ),
      ]);
}

class _Bubble extends StatelessWidget {
  const _Bubble({required this.message});
  final AiMessage message;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final mine = message.isUser;
    final tools = message.toolsUsed.map((t) => _toolLabels[t] ?? t).toSet().toList();
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.85),
        child: Container(
          margin: const EdgeInsets.only(bottom: 10),
          padding: const EdgeInsets.fromLTRB(14, 10, 14, 6),
          decoration: BoxDecoration(
            color: mine ? theme.colorScheme.primary : theme.colorScheme.surfaceContainerHighest,
            borderRadius: BorderRadius.only(
              topLeft: const Radius.circular(16),
              topRight: const Radius.circular(16),
              bottomLeft: Radius.circular(mine ? 16 : 4),
              bottomRight: Radius.circular(mine ? 4 : 16),
            ),
          ),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            SelectableText(message.content ?? '', style: TextStyle(color: mine ? theme.colorScheme.onPrimary : null)),
            if (!mine)
              Row(children: [
                if (tools.isNotEmpty)
                  Expanded(
                    child: Text('Données consultées : ${tools.join(', ')}', style: theme.textTheme.labelSmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                  )
                else
                  const Spacer(),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  tooltip: 'Copier',
                  iconSize: 16,
                  icon: const Icon(Icons.copy),
                  onPressed: () {
                    Clipboard.setData(ClipboardData(text: message.content ?? ''));
                    showSnack(context, 'Texte copié.');
                  },
                ),
              ]),
          ]),
        ),
      ),
    );
  }
}

class _ActionCard extends StatelessWidget {
  const _ActionCard({required this.message, required this.onConfirm, required this.onCancel, required this.onEdit});

  final AiMessage message;
  final Future<void> Function() onConfirm;
  final Future<void> Function() onCancel;
  final VoidCallback onEdit;

  @override
  Widget build(BuildContext context) {
    final a = message.action!;
    final theme = Theme.of(context);
    final color = switch (a.status) {
      'confirmed' => AppTheme.green,
      'cancelled' => theme.disabledColor,
      'failed' => theme.colorScheme.error,
      _ => AppTheme.gold,
    };
    final details = a.input.entries.where((e) => e.value != null && '${e.value}'.isNotEmpty).toList();
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: BorderSide(color: color, width: 1.5)),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Icon(Icons.task_alt, color: color, size: 20),
            const SizedBox(width: 8),
            Expanded(child: Text(a.statusLabel, style: TextStyle(color: color, fontWeight: FontWeight.w600))),
          ]),
          const SizedBox(height: 8),
          Text(a.summary ?? message.content ?? '', style: theme.textTheme.titleSmall),
          if (details.isNotEmpty) ...[
            const SizedBox(height: 6),
            for (final e in details)
              Text('${_fieldLabels[e.key] ?? e.key} : ${e.value is List ? (e.value as List).join(', ') : e.value}', style: theme.textTheme.bodySmall),
          ],
          if (a.isPending) ...[
            const SizedBox(height: 12),
            Wrap(spacing: 8, runSpacing: 8, children: [
              BusyButton(label: 'Confirmer', icon: Icons.check, onPressed: onConfirm),
              OutlinedButton(onPressed: onEdit, child: const Text('Corriger')),
              BusyButton(label: 'Annuler', outlined: true, onPressed: onCancel),
            ]),
          ],
        ]),
      ),
    );
  }
}

class _Typing extends StatelessWidget {
  const _Typing();

  @override
  Widget build(BuildContext context) => const Align(
        alignment: Alignment.centerLeft,
        child: Padding(
          padding: EdgeInsets.all(8),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)),
            SizedBox(width: 10),
            Text("L'agent consulte vos données…"),
          ]),
        ),
      );
}
