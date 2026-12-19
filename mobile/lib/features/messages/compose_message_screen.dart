import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_exception.dart';
import '../../core/providers.dart';
import '../../core/widgets/common.dart';
import '../../data/models/message.dart';
import '../../data/models/product.dart';
import '../../data/models/prospect.dart';
import '../prospects/prospect_picker.dart';
import '../prospects/prospect_providers.dart';
import 'messages_screen.dart';

/// Rédaction d'un message commercial : par l'IA ou depuis un modèle, puis
/// copie ou ouverture dans WhatsApp. CODYNG n'envoie jamais le message lui-même.
class ComposeMessageScreen extends ConsumerStatefulWidget {
  const ComposeMessageScreen({super.key, this.prospectId, this.productId, this.campaignId});

  final int? prospectId;
  final int? productId;
  final int? campaignId;

  @override
  ConsumerState<ComposeMessageScreen> createState() => _ComposeMessageScreenState();
}

class _ComposeMessageScreenState extends ConsumerState<ComposeMessageScreen> {
  final _body = TextEditingController();
  final _context = TextEditingController();
  Prospect? _prospect;
  int? _productId;
  List<Product> _products = const [];
  String _type = 'follow_up_no_reply';
  String _tone = 'friendly';
  SalesMessage? _saved;
  String _savedBody = '';
  List<String> _warnings = const [];
  bool _generating = false;

  @override
  void initState() {
    super.initState();
    _productId = widget.productId;
    if (widget.prospectId != null) {
      ref.read(prospectRepositoryProvider).get(widget.prospectId!).then((p) {
        if (mounted) setState(() => _prospect = p);
      }).catchError((Object _) {});
    }
    ref.read(catalogRepositoryProvider).products().then((page) {
      if (mounted) setState(() => _products = page.items);
    }).catchError((Object _) {});
  }

  @override
  void dispose() {
    _body.dispose();
    _context.dispose();
    super.dispose();
  }

  bool get _blocked => _prospect != null && !_prospect!.isContactable;

  Future<void> _generate() async {
    setState(() => _generating = true);
    try {
      final g = await ref.read(aiRepositoryProvider).generateMessage(
            prospectId: _prospect?.id,
            productId: _productId,
            type: _type,
            tone: _tone,
            context: _context.text.trim().isEmpty ? null : _context.text.trim(),
          );
      setState(() {
        _body.text = g.body;
        _warnings = g.warnings;
        _saved = g.message;
        _savedBody = g.body;
      });
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _generating = false);
    }
  }

  Future<void> _fromTemplate() async {
    try {
      final templates = await ref.read(messageRepositoryProvider).templates();
      if (!mounted) return;
      final t = await showModalBottomSheet<MessageTemplate>(
        context: context,
        showDragHandle: true,
        isScrollControlled: true,
        builder: (context) => FractionallySizedBox(
          heightFactor: 0.8,
          child: ListView(children: [
            for (final t in templates)
              ListTile(
                title: Text(t.name),
                subtitle: Text(t.body, maxLines: 2, overflow: TextOverflow.ellipsis),
                trailing: t.isGlobal ? null : const Icon(Icons.person_outline),
                onTap: () => Navigator.pop(context, t),
              ),
          ]),
        ),
      );
      if (t == null) return;
      final r = await ref.read(messageRepositoryProvider).renderTemplate(t.id, prospectId: _prospect?.id, productId: _productId);
      setState(() {
        _body.text = r.body;
        if (r.type.isNotEmpty) _type = r.type;
        if (r.tone.isNotEmpty) _tone = r.tone;
        _saved = null;
        _warnings = const [];
      });
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  /// Enregistre le brouillon (ou ses modifications) avant de l'utiliser.
  Future<SalesMessage?> _ensureSaved() async {
    final body = _body.text.trim();
    if (body.isEmpty) {
      showSnack(context, 'Le message est vide.', error: true);
      return null;
    }
    final repo = ref.read(messageRepositoryProvider);
    if (_saved == null) {
      _saved = await repo.save(prospectId: _prospect?.id, productId: _productId, campaignId: widget.campaignId, type: _type, tone: _tone, body: body);
    } else if (body != _savedBody) {
      _saved = await repo.updateBody(_saved!.id, body);
    }
    _savedBody = body;
    ref.invalidate(messageHistoryProvider);
    return _saved;
  }

  Future<void> _copy() async {
    try {
      final m = await _ensureSaved();
      if (m == null) return;
      await Clipboard.setData(ClipboardData(text: m.body));
      await ref.read(messageRepositoryProvider).markStatus(m.id, 'copied');
      if (mounted) showSnack(context, 'Message copié.');
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _openWhatsApp() async {
    try {
      final m = await _ensureSaved();
      if (m == null) return;
      final url = await ref.read(messageRepositoryProvider).whatsappLink(m.id);
      final opened = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
      if (!mounted) return;
      if (!opened) {
        showSnack(context, "WhatsApp n'a pas pu être ouvert.", error: true);
        return;
      }
      refreshProspects(ref, _prospect?.id);
      await Future<void>.delayed(const Duration(milliseconds: 800));
      if (!mounted) return;
      final sent = await confirmDialog(context,
          title: 'Message envoyé ?',
          message: 'Avez-vous appuyé sur Envoyer dans WhatsApp ? Cela met à jour la date du dernier contact.',
          confirmLabel: 'Oui, envoyé');
      if (sent) {
        await ref.read(messageRepositoryProvider).markStatus(m.id, 'sent_confirmed');
        refreshProspects(ref, _prospect?.id);
        ref.invalidate(messageHistoryProvider);
        if (mounted) showSnack(context, 'Envoi enregistré.');
      }
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final refData = ref.watch(referenceDataProvider).value;
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: const Text('Préparer un message')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Card(
          child: ListTile(
            leading: const Icon(Icons.person_outline),
            title: Text(_prospect?.fullName ?? 'Aucun prospect (message général)'),
            subtitle: Text(_prospect?.phone ?? 'Touchez pour choisir un destinataire'),
            trailing: const Icon(Icons.edit_outlined),
            onTap: () async {
              final picked = await pickProspects(context, contactableOnly: true);
              if (picked != null && picked.isNotEmpty) setState(() => _prospect = picked.first);
            },
          ),
        ),
        if (_blocked) ...[
          const SizedBox(height: 12),
          InfoBanner(icon: Icons.block, color: theme.colorScheme.error, text: 'Ce prospect a demandé à ne plus être contacté : aucun message possible.'),
        ],
        const SizedBox(height: 12),
        Row(children: [
          Expanded(
            child: DropdownButtonFormField<String>(
              initialValue: _type,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'Type de message'),
              items: [for (final t in refData?.messageTypes ?? const []) DropdownMenuItem(value: t.value, child: Text(t.label, overflow: TextOverflow.ellipsis))],
              onChanged: (v) => setState(() => _type = v ?? _type),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: DropdownButtonFormField<String>(
              initialValue: _tone,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'Ton'),
              items: [for (final t in refData?.messageTones ?? const []) DropdownMenuItem(value: t.value, child: Text(t.label))],
              onChanged: (v) => setState(() => _tone = v ?? _tone),
            ),
          ),
        ]),
        const SizedBox(height: 12),
        DropdownButtonFormField<int?>(
          initialValue: _products.any((p) => p.id == _productId) ? _productId : null,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'Produit (facultatif)'),
          items: [
            const DropdownMenuItem<int?>(value: null, child: Text('Aucun')),
            for (final p in _products) DropdownMenuItem<int?>(value: p.id, child: Text(p.name, overflow: TextOverflow.ellipsis)),
          ],
          onChanged: (v) => setState(() => _productId = v),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _context,
          decoration: const InputDecoration(labelText: "Précisions pour l'IA (facultatif)", hintText: 'Ex. elle a demandé le prix la semaine dernière'),
        ),
        const SizedBox(height: 12),
        Row(children: [
          Expanded(
            child: FilledButton.icon(
              onPressed: _blocked || _generating ? null : _generate,
              icon: _generating
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Icon(Icons.auto_awesome),
              label: const Text("Rédiger avec l'IA"),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: OutlinedButton.icon(onPressed: _blocked ? null : _fromTemplate, icon: const Icon(Icons.description_outlined), label: const Text('Modèle')),
          ),
        ]),
        const SizedBox(height: 16),
        TextField(
          controller: _body,
          minLines: 6,
          maxLines: 14,
          maxLength: 4000,
          enabled: !_blocked,
          decoration: const InputDecoration(labelText: 'Message', alignLabelWithHint: true),
          onChanged: (_) => setState(() {}),
        ),
        for (final w in _warnings)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: InfoBanner(text: '$w Modifiez le texte : les produits FOREVER ne sont pas des médicaments.', icon: Icons.warning_amber, color: Colors.orange),
          ),
        const SizedBox(height: 8),
        Row(children: [
          Expanded(child: BusyButton(label: 'Copier', icon: Icons.copy, outlined: true, onPressed: _blocked || _body.text.trim().isEmpty ? null : _copy)),
          const SizedBox(width: 10),
          Expanded(
            child: BusyButton(
              label: 'Ouvrir WhatsApp',
              icon: Icons.open_in_new,
              onPressed: _blocked || _prospect?.phone == null || _body.text.trim().isEmpty ? null : _openWhatsApp,
            ),
          ),
        ]),
        const SizedBox(height: 8),
        Text("WhatsApp s'ouvre avec le message prérempli : c'est vous qui appuyez sur Envoyer.", style: theme.textTheme.bodySmall, textAlign: TextAlign.center),
      ]),
    );
  }
}
