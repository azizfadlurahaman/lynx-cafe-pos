import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/theme/app_theme.dart';
import '../../state/app_providers.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _emailCtrl = TextEditingController(text: 'kasir@lynx.id');
  final _passwordCtrl = TextEditingController(text: 'LynxKasir#2026');
  bool _obscure = true;

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    await ref.read(authProvider.notifier).login(_emailCtrl.text, _passwordCtrl.text);
  }

  void _openServerDialog() {
    final settings = ref.read(appSettingsProvider);
    final apiCtrl = TextEditingController(text: settings.baseUrl);
    final wsCtrl = TextEditingController(text: settings.reverbWsUrl);

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Konfigurasi Server Backend'),
        content: SizedBox(
          width: 440,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: apiCtrl,
                decoration: const InputDecoration(
                  labelText: 'URL API Laravel (REST)',
                  hintText: 'http://192.168.1.10:8000/api/v1',
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: wsCtrl,
                decoration: const InputDecoration(
                  labelText: 'URL WebSocket Laravel Reverb',
                  hintText: 'ws://192.168.1.10:8080/app/lynx_reverb_key_dev',
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () async {
              await ref
                  .read(appSettingsProvider.notifier)
                  .updateServerUrls(apiCtrl.text.trim(), wsCtrl.text.trim());
              if (ctx.mounted) Navigator.pop(ctx);
            },
            child: const Text('Simpan'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);

    return Scaffold(
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 920),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(32),
                child: LayoutBuilder(
                  builder: (context, constraints) {
                    final isWide = constraints.maxWidth >= 680;
                    final brandSide = Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                          decoration: BoxDecoration(
                            color: AppTheme.accentAmber.withOpacity(0.15),
                            borderRadius: BorderRadius.circular(24),
                          ),
                          child: const Text(
                            'LYNX.id Cafe Ecosystem',
                            style: TextStyle(
                              color: AppTheme.accentAmber,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        const SizedBox(height: 18),
                        Text(
                          'Sistem Kasir & Manajemen Kafe Terpadu',
                          style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                                fontWeight: FontWeight.w800,
                              ),
                        ),
                        const SizedBox(height: 10),
                        Text(
                          'Mendukung transaksi offline-first, QR Self-Order per meja, Kitchen Display realtime, QRIS Midtrans, dan printer termal 58mm/80mm.',
                          style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                                color: Theme.of(context).colorScheme.onSurfaceVariant,
                              ),
                        ),
                        const SizedBox(height: 20),
                        OutlinedButton.icon(
                          onPressed: _openServerDialog,
                          icon: const Icon(Icons.dns_outlined),
                          label: const Text('Atur Alamat Server'),
                        ),
                      ],
                    );

                    final formSide = Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          'Masuk ke Aplikasi',
                          style: Theme.of(context).textTheme.titleLarge?.copyWith(
                                fontWeight: FontWeight.w700,
                              ),
                        ),
                        const SizedBox(height: 18),
                        TextField(
                          controller: _emailCtrl,
                          keyboardType: TextInputType.emailAddress,
                          decoration: const InputDecoration(
                            labelText: 'Email Staf',
                            prefixIcon: Icon(Icons.email_outlined),
                          ),
                        ),
                        const SizedBox(height: 14),
                        TextField(
                          controller: _passwordCtrl,
                          obscureText: _obscure,
                          decoration: InputDecoration(
                            labelText: 'Kata Sandi',
                            prefixIcon: const Icon(Icons.lock_outline),
                            suffixIcon: IconButton(
                              onPressed: () => setState(() => _obscure = !_obscure),
                              icon: Icon(_obscure ? Icons.visibility : Icons.visibility_off),
                            ),
                          ),
                          onSubmitted: (_) => _submit(),
                        ),
                        if (auth.error != null) ...[
                          const SizedBox(height: 12),
                          Text(
                            auth.error!,
                            style: const TextStyle(color: AppTheme.roseDanger, fontWeight: FontWeight.w600),
                          ),
                        ],
                        const SizedBox(height: 20),
                        FilledButton(
                          onPressed: auth.isLoading ? null : _submit,
                          child: auth.isLoading
                              ? const SizedBox(
                                  height: 20,
                                  width: 20,
                                  child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                )
                              : const Text('Masuk'),
                        ),
                        const SizedBox(height: 18),
                        Text(
                          'Pilih Cepat Peran Pengujian:',
                          style: Theme.of(context).textTheme.labelMedium,
                        ),
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            _roleChip('Super Admin', 'superadmin@lynx.id', 'LynxAdmin#2026'),
                            _roleChip('Admin', 'admin@lynx.id', 'LynxAdmin#2026'),
                            _roleChip('Kasir', 'kasir@lynx.id', 'LynxKasir#2026'),
                            _roleChip('Barista', 'barista@lynx.id', 'LynxBarista#2026'),
                          ],
                        ),
                      ],
                    );

                    if (isWide) {
                      return Row(
                        children: [
                          Expanded(child: brandSide),
                          const SizedBox(width: 36),
                          Expanded(child: formSide),
                        ],
                      );
                    }
                    return Column(
                      children: [
                        brandSide,
                        const Divider(height: 36),
                        formSide,
                      ],
                    );
                  },
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _roleChip(String label, String email, String pass) {
    return ActionChip(
      label: Text(label),
      onPressed: () {
        _emailCtrl.text = email;
        _passwordCtrl.text = pass;
      },
    );
  }
}
