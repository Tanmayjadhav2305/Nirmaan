import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api/api_client.dart';
import '../api/attendance_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/ui.dart';

class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  late final AttendanceApi _api;
  DateTime _date = DateTime.now();
  bool _loading = true;
  bool _saving = false;
  String? _error;
  List<_Row> _rows = const [];
  int _totalHeadcount = 0;
  int _marked = 0;

  String get _dateIso =>
      '${_date.year.toString().padLeft(4, '0')}-${_date.month.toString().padLeft(2, '0')}-${_date.day.toString().padLeft(2, '0')}';
  String get _dateLabel => formatDayLabel(_date);
  bool get _canEdit => widget.auth.user?.isSupervisor == true || widget.auth.user?.isOwner == true;

  @override
  void initState() {
    super.initState();
    _api = AttendanceApi(projectId: widget.auth.activeProjectId);
    _load();
  }

  @override
  void dispose() {
    for (final row in _rows) {
      row.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    final token = widget.auth.token;
    if (token == null) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await _api.day(token, date: _dateIso);
      final list = (data['data'] as List<dynamic>? ?? const [])
          .map((e) => _Row.fromJson(Map<String, dynamic>.from(e as Map)))
          .toList();
      if (!mounted) return;
      for (final old in _rows) {
        old.dispose();
      }
      setState(() {
        _rows = list;
        _totalHeadcount = (data['total_headcount'] as num?)?.toInt() ?? 0;
        _marked = (data['contractors_marked'] as num?)?.toInt() ?? 0;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _error = 'Could not load attendance.';
          _loading = false;
        });
      }
    }
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime.now().subtract(const Duration(days: 60)),
      lastDate: DateTime.now(),
    );
    if (picked == null) return;
    setState(() => _date = picked);
    await _load();
  }

  Future<void> _saveAll() async {
    if (_saving || !_canEdit) return;
    final token = widget.auth.token;
    if (token == null) return;

    final toSave = <_Row>[];
    for (final row in _rows) {
      final text = row.controller.text.trim();
      if (text.isEmpty) continue;
      final n = int.tryParse(text);
      if (n == null || n < 0) {
        setState(() => _error = 'Enter a valid headcount for ${row.name}.');
        return;
      }
      if (row.headcount != n || row.attendanceId == null) {
        toSave.add(row);
      }
    }
    if (toSave.isEmpty) {
      showNirmaanSnack(context, 'Nothing new to save.');
      return;
    }

    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      for (final row in toSave) {
        final n = int.parse(row.controller.text.trim());
        await _api.save(
          token,
          labourContractorId: row.contractorId,
          date: _dateIso,
          headcount: n,
        );
        row.headcount = n;
      }
      if (!mounted) return;
      showNirmaanSnack(context, 'Attendance saved for ${toSave.length} ${toSave.length == 1 ? 'gang' : 'gangs'}.');
      await _load();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not save attendance. Try again.');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: NirmaanColors.bg,
      appBar: AppBar(
        title: const Text('Labour attendance'),
        actions: [
          TextButton.icon(
            onPressed: _loading ? null : _pickDate,
            icon: const Icon(Icons.calendar_today_outlined, size: 18),
            label: Text(_dateLabel),
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
                children: [
                  if (_error != null) ...[ErrorBanner(message: _error!), const SizedBox(height: 12)],
                  Container(
                    padding: const EdgeInsets.all(14),
                    decoration: BoxDecoration(
                      color: NirmaanColors.surface,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: NirmaanColors.border),
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: _Stat(label: 'Workers today', value: '$_totalHeadcount'),
                        ),
                        Expanded(
                          child: _Stat(label: 'Gangs marked', value: '$_marked / ${_rows.length}'),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    _canEdit
                        ? 'Enter how many workers from each gang are on site.'
                        : 'View only. Ask the site supervisor to mark attendance.',
                    style: TextStyle(color: NirmaanColors.muted, fontSize: 13, height: 1.4),
                  ),
                  const SizedBox(height: 16),
                  if (_rows.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 40),
                      child: Text(
                        'No labour contractors in Settings yet. Ask the owner to add them.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: NirmaanColors.muted),
                      ),
                    )
                  else
                    ..._rows.map((row) => _ContractorCard(row: row, enabled: _canEdit && !_saving)),
                  if (_canEdit && _rows.isNotEmpty) ...[
                    const SizedBox(height: 8),
                    LoadingButton(label: 'Save attendance', loading: _saving, onPressed: _saveAll),
                  ],
                ],
              ),
            ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(value, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, letterSpacing: -0.3)),
        const SizedBox(height: 2),
        Text(label, style: TextStyle(color: NirmaanColors.muted, fontSize: 12)),
      ],
    );
  }
}

class _ContractorCard extends StatelessWidget {
  const _ContractorCard({required this.row, required this.enabled});

  final _Row row;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      decoration: BoxDecoration(
        color: NirmaanColors.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: NirmaanColors.border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(row.name, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
                if (row.trade != null && row.trade!.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 2),
                    child: Text(row.trade!, style: TextStyle(color: NirmaanColors.muted, fontSize: 12.5)),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          SizedBox(
            width: 88,
            child: TextField(
              controller: row.controller,
              enabled: enabled,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              textAlign: TextAlign.center,
              decoration: const InputDecoration(
                labelText: 'Present',
                isDense: true,
                contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 10),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Row {
  _Row({
    required this.contractorId,
    required this.name,
    this.trade,
    this.attendanceId,
    this.headcount,
    required this.controller,
  });

  final int contractorId;
  final String name;
  final String? trade;
  int? attendanceId;
  int? headcount;
  final TextEditingController controller;

  factory _Row.fromJson(Map<String, dynamic> json) {
    final headcount = (json['headcount'] as num?)?.toInt();
    return _Row(
      contractorId: (json['labour_contractor_id'] as num).toInt(),
      name: '${json['name'] ?? ''}',
      trade: json['trade'] as String?,
      attendanceId: (json['attendance_id'] as num?)?.toInt(),
      headcount: headcount,
      controller: TextEditingController(text: headcount == null ? '' : '$headcount'),
    );
  }

  void dispose() => controller.dispose();
}
