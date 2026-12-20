import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../app_controller.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({
    super.key,
    required this.controller,
    this.isRenewal = false,
  });

  final AppController controller;

  /// Opened on top of the scanner because the session expired.
  final bool isRenewal;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  late final _server = TextEditingController(
    text: widget.controller.serverAddress,
  );
  late final _email = TextEditingController(text: widget.controller.email);
  late final _device = TextEditingController(
    text: widget.controller.deviceName,
  );
  final _password = TextEditingController();

  bool _busy = false;
  bool _showPassword = false;
  String? _error;

  @override
  void dispose() {
    for (final field in [_server, _email, _device, _password]) {
      field.dispose();
    }

    super.dispose();
  }

  Future<void> _submit() async {
    if ([
      _server,
      _email,
      _device,
      _password,
    ].any((f) => f.text.trim().isEmpty)) {
      setState(() => _error = 'Semua kolom harus diisi.');

      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });

    try {
      await widget.controller.login(
        server: _server.text,
        email: _email.text,
        password: _password.text,
        deviceName: _device.text,
      );
      TextInput.finishAutofillContext();

      if (widget.isRenewal && mounted) {
        Navigator.of(context).pop();
      }
    } on FormatException catch (error) {
      _error = error.message;
    } on Exception catch (error) {
      _error = '$error';
    }

    if (mounted) {
      setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: widget.isRenewal
          ? AppBar(title: const Text('Login ulang'))
          : null,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            if (!widget.isRenewal) ...[
              const SizedBox(height: 24),
              Icon(
                Icons.qr_code_scanner,
                size: 64,
                color: theme.colorScheme.primary,
              ),
              const SizedBox(height: 12),
              Text(
                'Presensi Petugas',
                textAlign: TextAlign.center,
                style: theme.textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 4),
              const Text(
                'Login memerlukan jaringan. Setelah data tamu diunduh, scan bisa dilakukan tanpa jaringan.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 24),
            ],
            AutofillGroup(
              child: Column(
                children: [
                  TextField(
                    controller: _server,
                    keyboardType: TextInputType.url,
                    autocorrect: false,
                    decoration: const InputDecoration(
                      labelText: 'Alamat server',
                      hintText: 'contoh: 192.168.1.5:8000',
                      prefixIcon: Icon(Icons.dns_outlined),
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    autocorrect: false,
                    autofillHints: const [AutofillHints.username],
                    decoration: const InputDecoration(
                      labelText: 'Email',
                      prefixIcon: Icon(Icons.person_outline),
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _password,
                    obscureText: !_showPassword,
                    autofillHints: const [AutofillHints.password],
                    decoration: InputDecoration(
                      labelText: 'Password',
                      prefixIcon: const Icon(Icons.lock_outline),
                      suffixIcon: IconButton(
                        tooltip: _showPassword
                            ? 'Sembunyikan password'
                            : 'Lihat password',
                        icon: Icon(
                          _showPassword
                              ? Icons.visibility_off
                              : Icons.visibility,
                        ),
                        onPressed: () =>
                            setState(() => _showPassword = !_showPassword),
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _device,
                    maxLength: 100,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(
                      labelText: 'Nama HP ini',
                      hintText: 'contoh: HP Pintu Utama',
                      counterText: '',
                      prefixIcon: Icon(Icons.phone_android),
                    ),
                  ),
                ],
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: 16),
              Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
            ],
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: Text(_busy ? 'Menghubungi server…' : 'Login'),
            ),
          ],
        ),
      ),
    );
  }
}
