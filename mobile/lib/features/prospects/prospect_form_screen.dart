import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_exception.dart';
import '../../core/providers.dart';
import '../../core/utils/validators.dart';
import '../../core/widgets/common.dart';
import '../../data/models/common.dart';
import '../../data/models/prospect.dart';
import 'prospect_providers.dart';

/// Création ou modification d'une fiche prospect.
class ProspectFormScreen extends ConsumerStatefulWidget {
  const ProspectFormScreen({super.key, this.prospectId});

  final int? prospectId;

  @override
  ConsumerState<ProspectFormScreen> createState() => _ProspectFormScreenState();
}

class _ProspectFormScreenState extends ConsumerState<ProspectFormScreen> {
  final _form = GlobalKey<FormState>();
  final _firstName = TextEditingController();
  final _lastName = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _city = TextEditingController();
  final _profession = TextEditingController();
  final _interests = TextEditingController();
  final _needs = TextEditingController();
  int? _sourceId;
  String _consent = 'unknown';
  bool _loaded = false;
  ApiException? _error;
  List<Prospect> _duplicates = const [];

  bool get _editing => widget.prospectId != null;

  @override
  void initState() {
    super.initState();
    if (_editing) {
      ref.read(prospectRepositoryProvider).get(widget.prospectId!).then(_fill).catchError((Object e) {
        if (mounted) showSnack(context, errorMessage(e), error: true);
      });
    } else {
      _loaded = true;
    }
  }

  void _fill(Prospect p) {
    if (!mounted) return;
    setState(() {
      _firstName.text = p.firstName;
      _lastName.text = p.lastName ?? '';
      _phone.text = p.phone ?? '';
      _email.text = p.email ?? '';
      _city.text = p.city ?? '';
      _profession.text = p.profession ?? '';
      _interests.text = p.interests.join(', ');
      _needs.text = p.needs ?? '';
      _sourceId = p.sourceId;
      _consent = p.consentStatus?.value ?? 'unknown';
      _loaded = true;
    });
  }

  @override
  void dispose() {
    for (final c in [_firstName, _lastName, _phone, _email, _city, _profession, _interests, _needs]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _checkDuplicates() async {
    if (_editing || (_phone.text.trim().isEmpty && _email.text.trim().isEmpty)) return;
    try {
      final found = await ref.read(prospectRepositoryProvider).checkDuplicates(phone: _phone.text.trim(), email: _email.text.trim());
      if (mounted) setState(() => _duplicates = found);
    } catch (_) {
      // Vérification facultative (le serveur refusera de toute façon un doublon).
    }
  }

  String? _clean(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    if (_clean(_phone) == null && _clean(_email) == null) {
      showSnack(context, 'Indiquez au moins un téléphone ou un e-mail.', error: true);
      return;
    }
    setState(() => _error = null);
    final fields = <String, dynamic>{
      'first_name': _firstName.text.trim(),
      'last_name': _clean(_lastName),
      'phone': _clean(_phone),
      'email': _clean(_email),
      'city': _clean(_city),
      'profession': _clean(_profession),
      'interests': _interests.text.split(',').map((s) => s.trim()).where((s) => s.isNotEmpty).toList(),
      'needs': _clean(_needs),
      'prospect_source_id': _sourceId,
      'consent_status': _consent,
    };
    try {
      final repo = ref.read(prospectRepositoryProvider);
      if (_editing) {
        await repo.update(widget.prospectId!, fields);
        refreshProspects(ref, widget.prospectId);
        if (mounted) {
          showSnack(context, 'Fiche mise à jour.');
          context.pop();
        }
      } else {
        final created = await repo.create(fields);
        refreshProspects(ref);
        if (!mounted) return;
        if (created == null) {
          showSnack(context, 'Hors connexion : le prospect sera ajouté dès le retour du réseau.');
          context.pop();
        } else {
          showSnack(context, 'Prospect ajouté.');
          context.pushReplacement('/prospects/${created.id}');
        }
      }
    } on ApiException catch (e) {
      setState(() {
        _error = e;
        if (e.isDuplicate) _duplicates = asMapList(e.body?['duplicates']).map(Prospect.fromJson).toList();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final refData = ref.watch(referenceDataProvider).value;
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(_editing ? 'Modifier la fiche' : 'Nouveau prospect')),
      body: !_loaded
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _form,
              child: ListView(padding: const EdgeInsets.all(16), children: [
                const InfoBanner(
                  icon: Icons.verified_user_outlined,
                  text: 'Enregistrez uniquement des personnes qui vous ont donné leurs coordonnées ou ont accepté d\'être contactées.',
                ),
                const SizedBox(height: 16),
                Row(children: [
                  Expanded(
                    child: TextFormField(
                      controller: _firstName,
                      textCapitalization: TextCapitalization.words,
                      decoration: InputDecoration(labelText: 'Prénom *', errorText: _error?.fieldError('first_name')),
                      validator: (v) => Validators.required(v, 'Le prénom'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: TextFormField(
                      controller: _lastName,
                      textCapitalization: TextCapitalization.words,
                      decoration: const InputDecoration(labelText: 'Nom'),
                    ),
                  ),
                ]),
                const SizedBox(height: 12),
                Focus(
                  onFocusChange: (f) => f ? null : _checkDuplicates(),
                  child: TextFormField(
                    controller: _phone,
                    keyboardType: TextInputType.phone,
                    decoration: InputDecoration(
                      labelText: 'Téléphone (WhatsApp)',
                      hintText: '07 07 07 07 07',
                      prefixIcon: const Icon(Icons.phone_outlined),
                      errorText: _error?.fieldError('phone'),
                    ),
                    validator: Validators.phone,
                  ),
                ),
                const SizedBox(height: 12),
                Focus(
                  onFocusChange: (f) => f ? null : _checkDuplicates(),
                  child: TextFormField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    decoration: InputDecoration(labelText: 'E-mail', prefixIcon: const Icon(Icons.mail_outline), errorText: _error?.fieldError('email')),
                    validator: (v) => Validators.email(v, optional: true),
                  ),
                ),
                if (_duplicates.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  Card(
                    color: theme.colorScheme.errorContainer,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      const Padding(
                        padding: EdgeInsets.fromLTRB(16, 12, 16, 0),
                        child: Text('Ce contact existe déjà :', style: TextStyle(fontWeight: FontWeight.bold)),
                      ),
                      for (final d in _duplicates)
                        ListTile(
                          title: Text(d.fullName),
                          subtitle: Text(d.phone ?? d.email ?? ''),
                          trailing: const Text('Ouvrir'),
                          onTap: () => context.pushReplacement('/prospects/${d.id}'),
                        ),
                    ]),
                  ),
                ],
                const SizedBox(height: 12),
                Row(children: [
                  Expanded(child: TextFormField(controller: _city, textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'Ville / commune'))),
                  const SizedBox(width: 12),
                  Expanded(child: TextFormField(controller: _profession, decoration: const InputDecoration(labelText: 'Profession'))),
                ]),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _interests,
                  decoration: const InputDecoration(labelText: "Centres d'intérêt", helperText: 'Séparés par des virgules : bien-être, sport, beauté…'),
                ),
                const SizedBox(height: 12),
                TextFormField(controller: _needs, maxLines: 3, decoration: const InputDecoration(labelText: 'Besoins exprimés par le prospect')),
                const SizedBox(height: 12),
                DropdownButtonFormField<int?>(
                  initialValue: _sourceId,
                  decoration: const InputDecoration(labelText: 'Source du contact'),
                  items: [
                    const DropdownMenuItem<int?>(value: null, child: Text('Non précisée')),
                    for (final s in refData?.sources ?? const []) DropdownMenuItem<int?>(value: s.id, child: Text(s.name)),
                  ],
                  onChanged: (v) => setState(() => _sourceId = v),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _consent,
                  decoration: const InputDecoration(labelText: 'Consentement à être contacté'),
                  items: [
                    for (final c in refData?.consentStatuses ?? const [EnumValue('unknown', 'Non renseigné')])
                      DropdownMenuItem(value: c.value, child: Text(c.label)),
                  ],
                  onChanged: (v) => setState(() => _consent = v ?? _consent),
                ),
                if (_error != null && _error!.errors.isEmpty && !_error!.isDuplicate) ...[
                  const SizedBox(height: 12),
                  InfoBanner(text: _error!.message, icon: Icons.error_outline, color: theme.colorScheme.error),
                ],
                const SizedBox(height: 20),
                BusyButton(label: _editing ? 'Enregistrer' : 'Ajouter le prospect', icon: Icons.check, onPressed: _save),
              ]),
            ),
    );
  }
}
