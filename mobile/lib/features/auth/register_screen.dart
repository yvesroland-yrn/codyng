import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api/api_exception.dart';
import '../../core/session.dart';
import '../../core/utils/validators.dart';
import '../../core/widgets/common.dart';

class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key});

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  bool _accept = false;
  ApiException? _error;

  @override
  void dispose() {
    for (final c in [_name, _email, _phone, _password]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    if (!_accept) {
      showSnack(context, 'Vous devez accepter les conditions pour créer un compte.', error: true);
      return;
    }
    setState(() => _error = null);
    try {
      await ref.read(sessionProvider.notifier).register(
            name: _name.text,
            email: _email.text,
            phone: _phone.text,
            password: _password.text,
            acceptTerms: _accept,
          );
    } on ApiException catch (e) {
      setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(
          title: const Text('Créer un compte'),
          leading: BackButton(onPressed: () => context.go('/login')),
        ),
        body: SafeArea(
          child: Form(
            key: _form,
            child: ListView(padding: const EdgeInsets.all(20), children: [
              TextFormField(
                controller: _name,
                textCapitalization: TextCapitalization.words,
                decoration: InputDecoration(labelText: 'Nom complet', errorText: _error?.fieldError('name')),
                validator: (v) => Validators.required(v, 'Le nom'),
              ),
              const SizedBox(height: 14),
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                decoration: InputDecoration(labelText: 'E-mail', errorText: _error?.fieldError('email')),
                validator: Validators.email,
              ),
              const SizedBox(height: 14),
              TextFormField(
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(labelText: 'Téléphone (facultatif)', hintText: '07 07 07 07 07', errorText: _error?.fieldError('phone')),
                validator: Validators.phone,
              ),
              const SizedBox(height: 14),
              TextFormField(
                controller: _password,
                obscureText: true,
                decoration: InputDecoration(
                  labelText: 'Mot de passe',
                  helperText: '8 caractères minimum, lettres et chiffres',
                  errorText: _error?.fieldError('password'),
                ),
                validator: Validators.password,
              ),
              const SizedBox(height: 16),
              const InfoBanner(
                text: 'Vos données et celles de vos prospects sont stockées de façon sécurisée et ne sont jamais revendues. '
                    'Vous pouvez les exporter ou supprimer votre compte à tout moment depuis les Paramètres '
                    '(loi ivoirienne n° 2013-450 relative à la protection des données personnelles).',
                icon: Icons.privacy_tip_outlined,
              ),
              CheckboxListTile(
                value: _accept,
                onChanged: (v) => setState(() => _accept = v ?? false),
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
                title: const Text("J'accepte les conditions d'utilisation et la politique de confidentialité."),
              ),
              if (_error != null && _error!.errors.isEmpty) ...[
                InfoBanner(text: _error!.message, icon: Icons.error_outline, color: Theme.of(context).colorScheme.error),
                const SizedBox(height: 12),
              ],
              const SizedBox(height: 8),
              BusyButton(label: 'Créer mon compte', onPressed: _submit),
            ]),
          ),
        ),
      );
}
