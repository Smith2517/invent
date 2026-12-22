import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import 'app_controller.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _user = TextEditingController();
  final _pass = TextEditingController();
  bool _hide = true;

  @override
  void dispose() {
    _user.dispose();
    _pass.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) {
      return;
    }
    await widget.controller.login(_user.text, _pass.text);
    _pass.clear(); // la contraseña no se conserva en memoria de la pantalla
  }

  @override
  Widget build(BuildContext context) {
    final connectivity = AppScope.of(context).connectivity;
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpace.xl),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: ListenableBuilder(
                listenable: Listenable.merge([widget.controller, connectivity]),
                builder: (context, _) {
                  final c = widget.controller;
                  return Form(
                    key: _form,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      const Center(child: InstitutionalLogo(height: 56)),
                      const SizedBox(height: AppSpace.lg),
                      Text('INVENT', textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineSmall),
                      const SizedBox(height: AppSpace.xs),
                      Text('Control físico de bienes', textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted)),
                      const SizedBox(height: AppSpace.xl),
                      SectionCard(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                          Text('Iniciar sesión', style: Theme.of(context).textTheme.titleMedium),
                          const SizedBox(height: AppSpace.xs),
                          Text('Use su usuario de INVENT. Se requiere conexión con el servidor.', style: Theme.of(context).textTheme.bodySmall),
                          const SizedBox(height: AppSpace.lg),
                          if (!connectivity.online) ...[
                            const NoticeCard(
                              key: Key('login-offline'),
                              tone: AppTone.warning,
                              icon: Icons.wifi_off_rounded,
                              message: 'Sin conexión: el inicio de sesión requiere conexión con el servidor.',
                            ),
                            const SizedBox(height: AppSpace.md),
                          ],
                          TextFormField(
                            key: const Key('login-username'),
                            controller: _user,
                            enabled: !c.busy,
                            autocorrect: false,
                            textInputAction: TextInputAction.next,
                            decoration: const InputDecoration(labelText: 'Usuario', prefixIcon: Icon(Icons.person_outline_rounded)),
                            validator: (v) => (v == null || v.trim().isEmpty) ? 'Ingrese su usuario' : null,
                          ),
                          const SizedBox(height: AppSpace.md),
                          TextFormField(
                            key: const Key('login-password'),
                            controller: _pass,
                            enabled: !c.busy,
                            obscureText: _hide,
                            enableSuggestions: false,
                            autocorrect: false,
                            onFieldSubmitted: (_) => _submit(),
                            decoration: InputDecoration(
                              labelText: 'Contraseña',
                              prefixIcon: const Icon(Icons.lock_outline_rounded),
                              suffixIcon: IconButton(
                                tooltip: _hide ? 'Mostrar contraseña' : 'Ocultar contraseña',
                                icon: Icon(_hide ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                                onPressed: () => setState(() => _hide = !_hide),
                              ),
                            ),
                            validator: (v) => (v == null || v.isEmpty) ? 'Ingrese su contraseña' : null,
                          ),
                          if (c.message != null) ...[
                            const SizedBox(height: AppSpace.md),
                            NoticeCard(tone: AppTone.danger, message: c.message!, icon: Icons.error_outline, key: const Key('login-error')),
                          ],
                          const SizedBox(height: AppSpace.lg),
                          FilledButton(
                            key: const Key('login-submit'),
                            onPressed: c.busy || !connectivity.online ? null : _submit,
                            child: c.busy
                                ? const SizedBox(height: 22, width: 22, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
                                : const Text('Ingresar'),
                          ),
                        ]),
                      ),
                      const SizedBox(height: AppSpace.lg),
                      Text('EPS RIOJA S.A. · Sistema de control patrimonial', textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodySmall),
                    ]),
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
  }
}
