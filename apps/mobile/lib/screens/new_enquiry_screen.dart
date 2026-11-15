import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';

class NewEnquiryScreen extends StatefulWidget {
  const NewEnquiryScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<NewEnquiryScreen> createState() => _NewEnquiryScreenState();
}

class _NewEnquiryScreenState extends State<NewEnquiryScreen> {
  late final ApiClient _api;
  final _name = TextEditingController();
  final _mobile = TextEditingController();
  final _cameThrough = TextEditingController();
  final _notes = TextEditingController();
  final _formKey = GlobalKey<FormState>();

  final _configs = ['1 BHK', '2 BHK', '3 BHK'];
  final Set<String> _lookingFor = {'2 BHK'};
  String _budget = '₹75-80 L';
  String _interest = 'Hot';
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = ApiClient(projectId: widget.auth.user?.primaryProjectId);
  }

  @override
  void dispose() {
    _name.dispose();
    _mobile.dispose();
    _cameThrough.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_lookingFor.isEmpty) {
      setState(() => _error = 'Select at least one configuration.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await _api.post(
        '/enquiries',
        token: widget.auth.token,
        body: {
          'name': _name.text.trim(),
          'mobile': _mobile.text.trim(),
          'looking_for': _lookingFor.toList(),
          'budget': _budget,
          'interest': _interest,
          'came_through': _cameThrough.text.trim().isEmpty ? null : _cameThrough.text.trim(),
          'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
        },
      );
      if (!mounted) return;
      showNirmaanSnack(context, 'Enquiry saved');
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _saving = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not save enquiry.';
        _saving = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('New enquiry')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            const Text(
              'Logged at site when someone visits.',
              style: TextStyle(color: NirmaanColors.muted),
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _name,
              decoration: const InputDecoration(labelText: 'Name'),
              textCapitalization: TextCapitalization.words,
              validator: (v) => (v == null || v.trim().isEmpty) ? 'Name is required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _mobile,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Mobile'),
              validator: (v) {
                final value = v?.trim() ?? '';
                if (value.isEmpty) return 'Mobile is required';
                if (value.length < 10) return 'Enter a valid mobile number';
                return null;
              },
            ),
            const SizedBox(height: 16),
            const Text('Looking for', style: TextStyle(color: NirmaanColors.muted)),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              children: _configs.map((c) {
                final selected = _lookingFor.contains(c);
                return FilterChip(
                  label: Text(c),
                  selected: selected,
                  selectedColor: NirmaanColors.accent.withValues(alpha: 0.25),
                  checkmarkColor: NirmaanColors.accent,
                  onSelected: (v) {
                    setState(() {
                      if (v) {
                        _lookingFor.add(c);
                      } else {
                        _lookingFor.remove(c);
                      }
                    });
                  },
                );
              }).toList(),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: _budget,
              decoration: const InputDecoration(labelText: 'Budget'),
              dropdownColor: NirmaanColors.surface,
              items: const [
                DropdownMenuItem(value: '₹40-50 L', child: Text('₹40-50 L')),
                DropdownMenuItem(value: '₹75-80 L', child: Text('₹75-80 L')),
                DropdownMenuItem(value: '₹1 Cr+', child: Text('₹1 Cr+')),
              ],
              onChanged: (v) => setState(() => _budget = v ?? _budget),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: _interest,
              decoration: const InputDecoration(labelText: 'Interest'),
              dropdownColor: NirmaanColors.surface,
              items: const [
                DropdownMenuItem(value: 'Hot', child: Text('Hot')),
                DropdownMenuItem(value: 'Warm', child: Text('Warm')),
                DropdownMenuItem(value: 'Cold', child: Text('Cold')),
              ],
              onChanged: (v) => setState(() => _interest = v ?? _interest),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _cameThrough,
              decoration: const InputDecoration(labelText: 'Came through'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _notes,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Notes'),
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
            ],
            const SizedBox(height: 24),
            LoadingButton(label: 'Save enquiry', loading: _saving, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
