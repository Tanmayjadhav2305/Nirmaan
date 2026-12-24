import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/sales_api.dart';
import '../auth/auth_state.dart';
import '../sales/sales_labels.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/photo_strip.dart';
import '../widgets/ui.dart';

class NewComplaintScreen extends StatefulWidget {
  const NewComplaintScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<NewComplaintScreen> createState() => _NewComplaintScreenState();
}

class _NewComplaintScreenState extends State<NewComplaintScreen> {
  late final SalesApi _api;
  final _picker = ImagePicker();
  final _name = TextEditingController();
  final _mobile = TextEditingController();
  final _location = TextEditingController();
  final _description = TextEditingController();
  final _formKey = GlobalKey<FormState>();

  Map<String, dynamic> _masters = const {};
  int? _bookingId;
  int? _engineerId;
  String _type = '';
  String _priority = 'medium';
  String _receivedBy = 'Call';
  DateTime _fixBy = DateTime.now().add(const Duration(days: 3));
  final List<XFile> _photos = [];
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = SalesApi(projectId: widget.auth.activeProjectId);
    _load();
  }

  @override
  void dispose() {
    _name.dispose();
    _mobile.dispose();
    _location.dispose();
    _description.dispose();
    super.dispose();
  }

  List<Map<String, dynamic>> get _types {
    final raw = _masters['types'] as List<dynamic>? ?? [];
    return raw.map((e) => e is Map ? Map<String, dynamic>.from(e) : {'name': '$e'}).toList();
  }

  Future<void> _load() async {
    try {
      final masters = await _api.complaintMasters(widget.auth.token!);
      if (!mounted) return;
      final types = (masters['types'] as List<dynamic>? ?? [])
          .map((e) => e is Map ? Map<String, dynamic>.from(e) : {'name': '$e'})
          .toList();
      final first = types.isEmpty ? <String, dynamic>{} : types.first;
      final engineers = asMapList(masters['engineers']);
      setState(() {
        _masters = masters;
        _type = '${first['name'] ?? ''}';
        _priority = '${first['default_priority'] ?? 'medium'}';
        final sla = salesInt(first['default_sla_days']) ?? 3;
        _fixBy = DateTime.now().add(Duration(days: sla));
        _engineerId = engineers.isEmpty ? null : salesInt(engineers.first['id']);
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load complaint form.';
      });
    }
  }

  void _applyType(String name) {
    final match = _types.cast<Map<String, dynamic>?>().firstWhere((t) => '${t?['name']}' == name, orElse: () => null);
    setState(() {
      _type = name;
      if (match != null) {
        _priority = '${match['default_priority'] ?? _priority}';
        final sla = salesInt(match['default_sla_days']);
        if (sla != null) _fixBy = DateTime.now().add(Duration(days: sla));
      }
    });
  }

  void _applyBooking(int? id) {
    final bookings = asMapList(_masters['bookings']);
    final match = bookings.cast<Map<String, dynamic>?>().firstWhere((b) => salesInt(b?['id']) == id, orElse: () => null);
    setState(() {
      _bookingId = id;
      if (match != null) {
        _name.text = '${match['customer_name'] ?? ''}';
        _mobile.text = '${match['customer_mobile'] ?? ''}';
      }
    });
  }

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_type.isEmpty) {
      setState(() => _error = 'Choose the complaint type.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await _api.createComplaint(
        widget.auth.token!,
        fields: {
          if (_bookingId != null) 'booking_id': '$_bookingId',
          'customer_name': _name.text.trim(),
          if (_mobile.text.trim().isNotEmpty) 'customer_mobile': _mobile.text.trim(),
          'received_by': _receivedBy,
          'type': _type,
          if (_location.text.trim().isNotEmpty) 'location': _location.text.trim(),
          'priority': _priority,
          'description': _description.text.trim(),
          if (_engineerId != null) 'assigned_engineer_id': '$_engineerId',
          'fix_by': isoDate(_fixBy),
        },
        photos: _photos,
      );
      if (!mounted) return;
      showNirmaanSnack(context, 'Complaint logged');
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _saving = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not save complaint.';
        _saving = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final bookings = asMapList(_masters['bookings']);
    final engineers = asMapList(_masters['engineers']);
    final received = (_masters['received_by'] as List<dynamic>? ?? ['WhatsApp', 'Call', 'Walk-in', 'Email']).map((e) => '$e').toList();

    return Scaffold(
      appBar: AppBar(title: const Text('New complaint')),
      body: _loading
          ? const Padding(padding: EdgeInsets.all(16), child: SkeletonList(count: 6, itemHeight: 52))
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
                children: [
                  DropdownButtonFormField<int?>(
                    initialValue: _bookingId,
                    decoration: const InputDecoration(labelText: 'Booking'),
                    items: [
                      const DropdownMenuItem<int?>(value: null, child: Text('No booking')),
                      for (final b in bookings)
                        DropdownMenuItem(
                          value: salesInt(b['id']),
                          child: Text('${b['customer_name']} · ${b['flat_label'] ?? ''}'),
                        ),
                    ],
                    onChanged: _applyBooking,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _name,
                    decoration: const InputDecoration(labelText: 'Customer name'),
                    validator: (v) => (v == null || v.trim().isEmpty) ? 'Name is required' : null,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _mobile,
                    keyboardType: TextInputType.phone,
                    maxLength: 10,
                    decoration: const InputDecoration(labelText: 'Mobile', counterText: ''),
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(10)],
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    initialValue: _receivedBy,
                    decoration: const InputDecoration(labelText: 'Received by'),
                    items: [for (final r in received) DropdownMenuItem(value: r, child: Text(r))],
                    onChanged: (v) => setState(() => _receivedBy = v ?? _receivedBy),
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    initialValue: _type.isEmpty ? null : _type,
                    decoration: const InputDecoration(labelText: 'Type'),
                    items: [for (final t in _types) DropdownMenuItem(value: '${t['name']}', child: Text('${t['name']}'))],
                    onChanged: (v) {
                      if (v != null) _applyType(v);
                    },
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    initialValue: _priority,
                    decoration: const InputDecoration(labelText: 'Priority'),
                    items: const [
                      DropdownMenuItem(value: 'high', child: Text('High')),
                      DropdownMenuItem(value: 'medium', child: Text('Medium')),
                      DropdownMenuItem(value: 'low', child: Text('Low')),
                    ],
                    onChanged: (v) => setState(() => _priority = v ?? _priority),
                  ),
                  const SizedBox(height: 12),
                  if (engineers.isNotEmpty)
                    DropdownButtonFormField<int?>(
                      initialValue: _engineerId,
                      decoration: const InputDecoration(labelText: 'Engineer'),
                      items: [
                        const DropdownMenuItem<int?>(value: null, child: Text('Assign later')),
                        for (final e in engineers) DropdownMenuItem(value: salesInt(e['id']), child: Text('${e['name']}')),
                      ],
                      onChanged: (v) => setState(() => _engineerId = v),
                    ),
                  const SizedBox(height: 12),
                  TextFormField(controller: _location, decoration: const InputDecoration(labelText: 'Location')),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _description,
                    maxLines: 4,
                    decoration: const InputDecoration(labelText: 'What is the issue'),
                    validator: (v) => (v == null || v.trim().isEmpty) ? 'Describe the issue' : null,
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Fix by'),
                    subtitle: Text(formatDayLabel(_fixBy)),
                    trailing: Icon(Icons.event_outlined, color: NirmaanColors.accent),
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: _fixBy,
                        firstDate: DateTime.now(),
                        lastDate: DateTime.now().add(const Duration(days: 90)),
                      );
                      if (picked != null) setState(() => _fixBy = picked);
                    },
                  ),
                  PhotoStrip(
                    photos: _photos,
                    onAdd: () async {
                      final file = await pickPhoto(context, _picker);
                      if (file != null) setState(() => _photos.add(file));
                    },
                    onRemove: (i) => setState(() => _photos.removeAt(i)),
                  ),
                  if (_error != null) ...[
                    const SizedBox(height: 12),
                    ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
                  ],
                  const SizedBox(height: 20),
                  LoadingButton(label: 'Save complaint', loading: _saving, onPressed: _save),
                ],
              ),
            ),
    );
  }
}
