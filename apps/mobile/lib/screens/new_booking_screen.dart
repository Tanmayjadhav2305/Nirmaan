import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api/api_client.dart';
import '../api/sales_api.dart';
import '../auth/auth_state.dart';
import '../sales/sales_labels.dart';
import '../sales/sales_widgets.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/ui.dart';

class NewBookingScreen extends StatefulWidget {
  const NewBookingScreen({
    super.key,
    required this.auth,
    this.enquiryId,
    this.customerName,
    this.customerMobile,
  });

  final AuthState auth;
  final int? enquiryId;
  final String? customerName;
  final String? customerMobile;

  @override
  State<NewBookingScreen> createState() => _NewBookingScreenState();
}

class _NewBookingScreenState extends State<NewBookingScreen> {
  late final SalesApi _api;
  final _name = TextEditingController();
  final _mobile = TextEditingController();
  final _value = TextEditingController();
  final _parking = TextEditingController();
  final _amount = TextEditingController();
  final _paidBy = TextEditingController();
  final _task = TextEditingController();
  final _flatSearch = TextEditingController();
  final _formKey = GlobalKey<FormState>();

  List<Map<String, dynamic>> _flats = const [];
  List<String> _wings = const [];
  List<String> _configs = const [];
  String _wing = '';
  String _config = '';
  String _status = '';
  int? _flatId;
  DateTime _bookingDate = DateTime.now();
  DateTime? _followUp;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = SalesApi(projectId: widget.auth.activeProjectId);
    _name.text = widget.customerName ?? '';
    _mobile.text = widget.customerMobile ?? '';
    _loadFlats();
  }

  @override
  void dispose() {
    _name.dispose();
    _mobile.dispose();
    _value.dispose();
    _parking.dispose();
    _amount.dispose();
    _paidBy.dispose();
    _task.dispose();
    _flatSearch.dispose();
    super.dispose();
  }

  Future<void> _loadFlats() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await _api.flats(widget.auth.token!);
      if (!mounted) return;
      final flats = asMapList(data['data']);
      final configs = (data['configurations'] as List<dynamic>? ?? []).map((e) => '$e').where((e) => e.trim().isNotEmpty).toList();
      setState(() {
        _wings = (data['wings'] as List<dynamic>? ?? []).map((e) => '$e').toList();
        _configs = configs;
        _flats = flats;
        if (_flatId != null && flats.every((f) => salesInt(f['id']) != _flatId)) _flatId = null;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load flats.';
      });
    }
  }

  List<Map<String, dynamic>> get _scopedFlats {
    final q = _flatSearch.text.trim().toLowerCase();
    return _flats.where((flat) {
      if (_wing.isNotEmpty && '${flat['wing']}' != _wing) return false;
      if (_config.isNotEmpty && '${flat['configuration']}' != _config) return false;
      if (q.isEmpty) return true;
      final label = '${flat['wing']}-${flat['number']}'.toLowerCase();
      return label.contains(q) || '${flat['number']}'.toLowerCase().contains(q);
    }).toList();
  }

  List<Map<String, dynamic>> get _visibleFlats {
    if (_status.isEmpty) return _scopedFlats;
    return _scopedFlats.where((flat) => '${flat['status']}' == _status).toList();
  }

  int _scopedCount(String status) => _scopedFlats.where((flat) => '${flat['status']}' == status).length;

  Map<String, dynamic>? get _selected {
    for (final flat in _flats) {
      if (salesInt(flat['id']) == _flatId) return flat;
    }
    return null;
  }

  int _countStatus(String status) => _flats.where((f) => '${f['status']}' == status).length;

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_flatId == null) {
      setState(() => _error = 'Choose an available flat.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await _api.createBooking(widget.auth.token!, {
        if (widget.enquiryId != null) 'enquiry_id': widget.enquiryId,
        'flat_id': _flatId,
        'customer_name': _name.text.trim(),
        'customer_mobile': _mobile.text.trim(),
        'agreement_value': num.parse(_value.text.trim()),
        'parking': _parking.text.trim().isEmpty ? null : _parking.text.trim(),
        'booking_amount': _amount.text.trim().isEmpty ? null : num.parse(_amount.text.trim()),
        'paid_by': _paidBy.text.trim().isEmpty ? null : _paidBy.text.trim(),
        'booking_date': isoDate(_bookingDate),
        'next_follow_up_at': _followUp == null ? null : isoDate(_followUp!),
        'next_follow_up_task': _followUp == null || _task.text.trim().isEmpty ? null : _task.text.trim(),
      });
      if (!mounted) return;
      showNirmaanSnack(context, 'Booking sent for approval');
      Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _saving = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not save booking.';
        _saving = false;
      });
    }
  }

  void _pickFlat(Map<String, dynamic> flat) {
    final status = '${flat['status']}';
    final label = '${flat['wing']}-${flat['number']}';
    if (status == 'booked') {
      showNirmaanSnack(context, '$label is already booked.', error: true);
      return;
    }
    if (status == 'reserved') {
      showNirmaanSnack(context, '$label is reserved until accounts decide.', error: true);
      return;
    }
    final id = salesInt(flat['id']);
    if (id == null) return;
    setState(() => _flatId = _flatId == id ? null : id);
  }

  @override
  Widget build(BuildContext context) {
    final selected = _selected;
    return Scaffold(
      appBar: AppBar(title: const Text('New booking')),
      body: Form(
        key: _formKey,
        child: Column(
          children: [
            Expanded(
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
                children: [
                  TextFormField(
                    controller: _name,
                    textCapitalization: TextCapitalization.words,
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
                    validator: (v) {
                      final value = v?.trim() ?? '';
                      if (value.length != 10) return 'Enter a 10-digit mobile number';
                      return null;
                    },
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _value,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(labelText: 'Agreement value'),
                    validator: (v) {
                      final n = num.tryParse(v?.trim() ?? '');
                      if (n == null || n <= 0) return 'Enter the agreement value';
                      return null;
                    },
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(child: TextFormField(controller: _parking, decoration: const InputDecoration(labelText: 'Parking'))),
                      const SizedBox(width: 10),
                      Expanded(
                        child: TextFormField(
                          controller: _amount,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'Booking amount'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(controller: _paidBy, decoration: const InputDecoration(labelText: 'Paid by')),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Booking date'),
                    subtitle: Text(formatDayLabel(_bookingDate)),
                    trailing: Icon(Icons.event_outlined, color: NirmaanColors.accent),
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: _bookingDate,
                        firstDate: DateTime.now().subtract(const Duration(days: 30)),
                        lastDate: DateTime.now().add(const Duration(days: 30)),
                      );
                      if (picked != null) setState(() => _bookingDate = picked);
                    },
                  ),
                  const SizedBox(height: 8),
                  const SectionEyebrow('Choose flat'),
                  const SizedBox(height: 8),
                  Text(
                    '${_countStatus('available')} available · ${_countStatus('reserved')} reserved · ${_countStatus('booked')} booked',
                    style: TextStyle(color: NirmaanColors.muted, fontSize: 12.5, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 8),
                  const _FlatLegend(),
                  const SizedBox(height: 10),
                  SalesSearchField(
                    controller: _flatSearch,
                    hint: 'Search flat number',
                    onChanged: (_) => setState(() {}),
                  ),
                  const SizedBox(height: 8),
                  if (_wings.isNotEmpty)
                    FilterChipRow(
                      value: _wing,
                      onChanged: (v) => setState(() => _wing = v),
                      options: [('', 'All wings'), for (final wing in _wings) (wing, 'Wing $wing')],
                    ),
                  if (_configs.isNotEmpty) ...[
                    const SizedBox(height: 8),
                    FilterChipRow(
                      value: _config,
                      onChanged: (v) => setState(() => _config = v),
                      options: [('', 'All types'), for (final config in _configs) (config, config)],
                    ),
                  ],
                  const SizedBox(height: 8),
                  FilterChipRow(
                    value: _status,
                    onChanged: (v) => setState(() => _status = v),
                    options: [
                      ('', 'All (${_scopedFlats.length})'),
                      ('available', 'Available (${_scopedCount('available')})'),
                      ('reserved', 'Reserved (${_scopedCount('reserved')})'),
                      ('booked', 'Booked (${_scopedCount('booked')})'),
                    ],
                  ),
                  const SizedBox(height: 12),
                  if (_loading)
                    const SkeletonList(count: 3, itemHeight: 88)
                  else if (_flats.isEmpty)
                    const StateMessage(icon: Icons.apartment_outlined, title: 'No flats yet', message: 'Add flats in project settings before creating a booking.')
                  else if (_visibleFlats.isEmpty)
                    const StateMessage(icon: Icons.apartment_outlined, title: 'No flats match', message: 'Try another wing, type, status or flat number.')
                  else
                    _FlatBoard(flats: _visibleFlats, selectedId: _flatId, onPick: _pickFlat),
                  const SizedBox(height: 12),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(_followUp == null ? 'Next follow-up date' : formatDayLabel(_followUp!)),
                    trailing: Icon(Icons.event_available, color: NirmaanColors.accent),
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: _followUp ?? DateTime.now().add(const Duration(days: 2)),
                        firstDate: DateTime.now(),
                        lastDate: DateTime.now().add(const Duration(days: 365)),
                      );
                      if (picked != null) setState(() => _followUp = picked);
                    },
                  ),
                  if (_followUp != null) TextField(controller: _task, decoration: const InputDecoration(labelText: 'Follow-up task')),
                  if (_error != null) ...[
                    const SizedBox(height: 12),
                    ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
                  ],
                ],
              ),
            ),
            Material(
              color: NirmaanColors.surface,
              child: DecoratedBox(
                decoration: BoxDecoration(border: Border(top: BorderSide(color: NirmaanColors.border))),
                child: SafeArea(
                  top: false,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          selected == null
                              ? 'Choose an available flat'
                              : 'Selected ${selected['wing']}-${selected['number']}'
                                  '${'${selected['configuration'] ?? ''}'.isEmpty ? '' : ' · ${selected['configuration']}'}'
                                  '${selected['carpet_area'] == null ? '' : ' · ${selected['carpet_area']} sq ft'}',
                          style: TextStyle(
                            fontWeight: FontWeight.w700,
                            color: selected == null ? NirmaanColors.muted : NirmaanColors.text,
                          ),
                        ),
                        const SizedBox(height: 8),
                        LoadingButton(label: 'Send for approval', loading: _saving, onPressed: _save),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _FlatLegend extends StatelessWidget {
  const _FlatLegend();

  @override
  Widget build(BuildContext context) {
    Widget item(Color color, String label) {
      return Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(width: 10, height: 10, decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(3))),
          const SizedBox(width: 6),
          Text(label, style: TextStyle(color: NirmaanColors.muted, fontSize: 12, fontWeight: FontWeight.w600)),
        ],
      );
    }

    return Wrap(
      spacing: 14,
      runSpacing: 6,
      children: [
        item(NirmaanColors.success, 'Available'),
        item(NirmaanColors.warning, 'Reserved'),
        item(NirmaanColors.danger, 'Booked'),
      ],
    );
  }
}

class _FlatBoard extends StatelessWidget {
  const _FlatBoard({required this.flats, required this.selectedId, required this.onPick});

  final List<Map<String, dynamic>> flats;
  final int? selectedId;
  final ValueChanged<Map<String, dynamic>> onPick;

  @override
  Widget build(BuildContext context) {
    final byWing = <String, List<Map<String, dynamic>>>{};
    for (final flat in flats) {
      byWing.putIfAbsent('${flat['wing'] ?? ''}', () => []).add(flat);
    }
    final wings = byWing.keys.toList()..sort();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final wing in wings) ...[
          Padding(
            padding: const EdgeInsets.only(bottom: 8, top: 4),
            child: Text('Wing $wing', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
          ),
          ..._floors(byWing[wing]!),
          const SizedBox(height: 8),
        ],
      ],
    );
  }

  List<Widget> _floors(List<Map<String, dynamic>> wingFlats) {
    final byFloor = <int, List<Map<String, dynamic>>>{};
    for (final flat in wingFlats) {
      final floor = salesInt(flat['floor']) ?? 0;
      byFloor.putIfAbsent(floor, () => []).add(flat);
    }
    for (final flats in byFloor.values) {
      flats.sort(_compareFlats);
    }
    final floors = byFloor.keys.toList()..sort((a, b) => b.compareTo(a));
    return [
      for (final floor in floors) ...[
        Padding(
          padding: const EdgeInsets.only(bottom: 6),
          child: Text(
            floor == 0 ? 'Other flats' : 'Floor $floor',
            style: TextStyle(color: NirmaanColors.faint, fontSize: 12, fontWeight: FontWeight.w700),
          ),
        ),
        LayoutBuilder(
          builder: (context, constraints) {
            final cols = constraints.maxWidth >= 520 ? 4 : (constraints.maxWidth < 300 ? 2 : 3);
            return GridView.builder(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: byFloor[floor]!.length,
              gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: cols,
                mainAxisSpacing: 8,
                crossAxisSpacing: 8,
                childAspectRatio: cols == 2 ? 1.7 : 1.28,
              ),
              itemBuilder: (context, index) {
                final flat = byFloor[floor]![index];
                return _FlatTile(flat: flat, selected: salesInt(flat['id']) == selectedId, onTap: () => onPick(flat));
              },
            );
          },
        ),
        const SizedBox(height: 10),
      ],
    ];
  }
}

int _compareFlats(Map<String, dynamic> a, Map<String, dynamic> b) {
  final an = '${a['number'] ?? ''}';
  final bn = '${b['number'] ?? ''}';
  final ai = int.tryParse(an.replaceAll(RegExp(r'[^0-9]'), ''));
  final bi = int.tryParse(bn.replaceAll(RegExp(r'[^0-9]'), ''));
  if (ai != null && bi != null && ai != bi) return ai.compareTo(bi);
  return an.compareTo(bn);
}

class _FlatTile extends StatelessWidget {
  const _FlatTile({required this.flat, required this.selected, required this.onTap});

  final Map<String, dynamic> flat;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final status = '${flat['status']}';
    final booked = status == 'booked';
    final reserved = status == 'reserved';
    final tone = booked
        ? NirmaanColors.danger
        : reserved
        ? NirmaanColors.warning
        : NirmaanColors.success;
    final bg = selected ? NirmaanColors.accentDim : tone.withValues(alpha: NirmaanColors.isDark ? 0.16 : 0.10);
    final border = selected ? NirmaanColors.accent : tone.withValues(alpha: 0.45);
    final config = '${flat['configuration'] ?? ''}'.trim();

    return Opacity(
      opacity: booked || reserved ? 0.82 : 1,
      child: Material(
        color: bg,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: BorderSide(color: border, width: selected ? 1.6 : 1)),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(8, 8, 8, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        '${flat['wing']}-${flat['number']}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                      ),
                    ),
                    if (selected) Icon(Icons.check_circle, size: 14, color: NirmaanColors.accent),
                  ],
                ),
                const SizedBox(height: 3),
                Text(
                  booked
                      ? 'BOOKED'
                      : reserved
                      ? 'RESERVED'
                      : (config.isEmpty ? 'Available' : config),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: selected ? NirmaanColors.accent : tone,
                    fontSize: 10,
                    fontWeight: FontWeight.w800,
                    letterSpacing: booked || reserved ? 0.4 : 0,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
