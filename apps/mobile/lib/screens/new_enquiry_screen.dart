import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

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
  final _followUpTask = TextEditingController();
  final _formKey = GlobalKey<FormState>();

  List<String> _configs = const [];
  bool _configsLoading = true;
  String? _lookingFor;
  String _budget = '';
  String _interest = 'Warm';
  DateTime? _followUpAt;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = ApiClient(projectId: widget.auth.activeProjectId ?? widget.auth.user?.primaryProjectId);
    _loadConfigurations();
  }

  Future<void> _loadConfigurations() async {
    try {
      final data = await _api.get('/flats', token: widget.auth.token);
      final raw = (data['configurations'] as List<dynamic>? ?? [])
          .map((e) => '$e'.trim())
          .where((e) => e.isNotEmpty)
          .toList();
      raw.sort((a, b) {
        final na = int.tryParse(a);
        final nb = int.tryParse(b);
        if (na != null && nb != null && na != nb) return na.compareTo(nb);
        return a.compareTo(b);
      });
      if (!mounted) return;
      setState(() {
        _configs = raw;
        _lookingFor =
            raw.cast<String?>().firstWhere(
              (c) => RegExp(r'^2\s*bhk$', caseSensitive: false).hasMatch(c!),
              orElse: () => null,
            ) ??
            (raw.isEmpty ? null : raw[raw.length > 1 ? 1 : 0]);
        _configsLoading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _configs = const [];
        _configsLoading = false;
      });
    }
  }

  @override
  void dispose() {
    _name.dispose();
    _mobile.dispose();
    _cameThrough.dispose();
    _notes.dispose();
    _followUpTask.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_lookingFor == null || _lookingFor!.isEmpty) {
      setState(() => _error = 'Select what they are looking for.');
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
          'looking_for': [_lookingFor],
          'budget': _budget.trim().isEmpty ? null : _budget.trim(),
          'interest': _interest,
          'came_through': _cameThrough.text.trim().isEmpty ? null : _cameThrough.text.trim(),
          'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
          'next_follow_up_at': _followUpAt?.toIso8601String().split('T').first,
          'next_follow_up_task': _followUpAt == null || _followUpTask.text.trim().isEmpty
              ? null
              : _followUpTask.text.trim(),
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
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
          children: [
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
              maxLength: 10,
              decoration: const InputDecoration(labelText: 'Mobile', counterText: ''),
              inputFormatters: [
                FilteringTextInputFormatter.digitsOnly,
                LengthLimitingTextInputFormatter(10),
              ],
              validator: (v) {
                final value = v?.trim() ?? '';
                if (value.isEmpty) return 'Mobile is required';
                if (value.length != 10) return 'Enter a 10-digit mobile number';
                return null;
              },
            ),
            const SizedBox(height: 18),
            Text(
              'Looking for',
              style: TextStyle(color: NirmaanColors.muted, fontSize: 13, fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 8),
            if (_configsLoading)
              Text('Loading flat types…', style: TextStyle(color: NirmaanColors.faint, fontSize: 13))
            else if (_configs.isEmpty)
              Text(
                'No flat types available.',
                style: TextStyle(color: NirmaanColors.faint, fontSize: 13),
              )
            else
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final c in _configs)
                    ChoiceChip(
                      label: Text(c),
                      selected: _lookingFor == c,
                      selectedColor: NirmaanColors.accentDim,
                      checkmarkColor: NirmaanColors.accent,
                      labelStyle: TextStyle(
                        fontWeight: FontWeight.w600,
                        color: _lookingFor == c ? NirmaanColors.accent : NirmaanColors.text,
                      ),
                      onSelected: (_) => setState(() => _lookingFor = c),
                    ),
                ],
              ),
            const SizedBox(height: 14),
            TextFormField(
              initialValue: _budget,
              decoration: const InputDecoration(labelText: 'Budget'),
              onChanged: (v) => _budget = v,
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
            const SizedBox(height: 22),
            Container(
              padding: const EdgeInsets.fromLTRB(14, 14, 14, 14),
              decoration: BoxDecoration(
                color: NirmaanColors.bgElevated,
                borderRadius: BorderRadius.circular(NirmaanRadius.md),
                border: Border.all(color: NirmaanColors.border),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Follow-up',
                    style: TextStyle(fontWeight: FontWeight.w700, color: NirmaanColors.text),
                  ),
                  const SizedBox(height: 12),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(
                      _followUpAt == null
                          ? 'Next follow-up date'
                          : '${_followUpAt!.day.toString().padLeft(2, '0')}-${_followUpAt!.month.toString().padLeft(2, '0')}-${_followUpAt!.year}',
                      style: TextStyle(
                        fontWeight: FontWeight.w600,
                        color: _followUpAt == null ? NirmaanColors.muted : NirmaanColors.text,
                      ),
                    ),
                    trailing: Icon(
                      _followUpAt == null ? Icons.event_outlined : Icons.event_available,
                      color: NirmaanColors.accent,
                    ),
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: _followUpAt ?? DateTime.now().add(const Duration(days: 1)),
                        firstDate: DateTime.now(),
                        lastDate: DateTime.now().add(const Duration(days: 365 * 2)),
                      );
                      if (picked != null) setState(() => _followUpAt = picked);
                    },
                  ),
                  if (_followUpAt != null) ...[
                    Align(
                      alignment: Alignment.centerLeft,
                      child: TextButton(
                        onPressed: () => setState(() {
                          _followUpAt = null;
                          _followUpTask.clear();
                        }),
                        child: const Text('Clear date'),
                      ),
                    ),
                    TextField(
                      controller: _followUpTask,
                      decoration: const InputDecoration(labelText: 'Follow-up task', hintText: 'Call about site visit'),
                    ),
                  ],
                ],
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
            ],
            const SizedBox(height: 24),
            LoadingButton(
              label: 'Save enquiry',
              loading: _saving,
              onPressed: _configsLoading || (_configs.isNotEmpty && _lookingFor == null) ? null : _save,
            ),
          ],
        ),
      ),
    );
  }
}
