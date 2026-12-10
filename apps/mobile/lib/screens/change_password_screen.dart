import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/ui.dart';

const _passwordRule = 'At least 8 characters, with letters and numbers.';

/// [forced] is shown instead of the app when the owner set or reset the password.
class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key, required this.auth, this.forced = false});

  final AuthState auth;
  final bool forced;

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();
  bool _obscure = true;
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_saving) return;
    if (!(_formKey.currentState?.validate() ?? false)) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final message = await widget.auth.changePassword(
        current: _current.text,
        next: _next.text,
        confirm: _confirm.text,
      );
      if (!mounted) return;
      if (!widget.forced) {
        showNirmaanSnack(context, message);
        Navigator.of(context).pop();
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not change the password. Try again.');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String? _validateNew(String? v) {
    final value = v ?? '';
    if (value.length < 8) return 'Use at least 8 characters.';
    if (!value.contains(RegExp(r'[A-Za-z]')) || !value.contains(RegExp(r'\d'))) {
      return 'Use both letters and numbers.';
    }
    if (value == _current.text) return 'Choose a password different from your current one.';
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final visibility = IconButton(
      tooltip: _obscure ? 'Show passwords' : 'Hide passwords',
      icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
      onPressed: () => setState(() => _obscure = !_obscure),
    );

    return PopScope(
      canPop: !widget.forced,
      child: Scaffold(
        appBar: AppBar(
          automaticallyImplyLeading: !widget.forced,
          title: Text(widget.forced ? 'Set a new password' : 'Change password'),
          actions: [
            if (widget.forced) TextButton(onPressed: () => widget.auth.logout(), child: const Text('Sign out')),
          ],
        ),
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(NirmaanSpace.s5),
            keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 460),
                child: AutofillGroup(
                  child: Form(
                    key: _formKey,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (widget.forced) ...[
                          const BrandLogo(height: 48),
                          const SizedBox(height: 16),
                          Text(
                            'Enter the password you used to sign in, then choose a new one only you know.',
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: NirmaanColors.muted),
                          ),
                        ] else
                          Text(
                            'Changing your password signs you out of every other phone and browser.',
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: NirmaanColors.muted),
                          ),
                        const SizedBox(height: 24),
                        TextFormField(
                          controller: _current,
                          obscureText: _obscure,
                          enabled: !_saving,
                          textInputAction: TextInputAction.next,
                          autofillHints: const [AutofillHints.password],
                          decoration: InputDecoration(
                            labelText: 'Current password',
                            prefixIcon: const Icon(Icons.lock_outline, size: 20),
                            suffixIcon: visibility,
                          ),
                          validator: (v) => (v ?? '').isEmpty ? 'Enter your current password.' : null,
                        ),
                        const SizedBox(height: 14),
                        TextFormField(
                          controller: _next,
                          obscureText: _obscure,
                          enabled: !_saving,
                          textInputAction: TextInputAction.next,
                          autofillHints: const [AutofillHints.newPassword],
                          decoration: const InputDecoration(
                            labelText: 'New password',
                            helperText: _passwordRule,
                            prefixIcon: Icon(Icons.key_outlined, size: 20),
                          ),
                          validator: _validateNew,
                        ),
                        const SizedBox(height: 14),
                        TextFormField(
                          controller: _confirm,
                          obscureText: _obscure,
                          enabled: !_saving,
                          textInputAction: TextInputAction.done,
                          autofillHints: const [AutofillHints.newPassword],
                          onFieldSubmitted: (_) => _submit(),
                          decoration: const InputDecoration(
                            labelText: 'Confirm new password',
                            prefixIcon: Icon(Icons.key_outlined, size: 20),
                          ),
                          validator: (v) => v != _next.text ? 'The passwords do not match.' : null,
                        ),
                        const SizedBox(height: 20),
                        if (_error != null) ErrorBanner(message: _error!),
                        LoadingButton(
                          label: widget.forced ? 'Save and continue' : 'Change password',
                          loading: _saving,
                          onPressed: _submit,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
