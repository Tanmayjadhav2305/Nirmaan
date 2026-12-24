import 'package:flutter/material.dart';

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
import 'new_booking_screen.dart';
import 'sales_booking_detail_screen.dart';
import 'sales_follow_up_sheet.dart';

class SalesEnquiryDetailScreen extends StatefulWidget {
  const SalesEnquiryDetailScreen({super.key, required this.auth, required this.enquiryId});

  final AuthState auth;
  final int enquiryId;

  @override
  State<SalesEnquiryDetailScreen> createState() => _SalesEnquiryDetailScreenState();
}

class _SalesEnquiryDetailScreenState extends State<SalesEnquiryDetailScreen> {
  late final SalesApi _api;
  Map<String, dynamic>? _row;
  bool _loading = true;
  bool _busy = false;
  bool _changed = false;
  String? _error;
  final _note = TextEditingController();

  @override
  void initState() {
    super.initState();
    _api = SalesApi(projectId: widget.auth.activeProjectId);
    _note.addListener(_onNote);
    _load();
  }

  void _onNote() {
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final row = await _api.enquiry(widget.auth.token!, widget.enquiryId);
      if (!mounted) return;
      setState(() {
        _row = row;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load this enquiry.';
      });
    }
  }

  Future<void> _run(Future<Map<String, dynamic>> Function() action, String ok) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final row = await action();
      if (!mounted) return;
      setState(() {
        _row = row;
        _busy = false;
        _changed = true;
      });
      showNirmaanSnack(context, ok);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = e is ApiException ? e.message : 'Could not save.';
      });
    }
  }

  Future<void> _setStatus(String status) async {
    if (status == 'lost') {
      final reason = await askSalesReason(
        context,
        title: 'Mark as lost',
        hint: 'Why did this enquiry not convert?',
        confirmLabel: 'Mark lost',
      );
      if (reason == null) return;
      await _run(
        () => _api.updateEnquiryStatus(widget.auth.token!, widget.enquiryId, status: status, lostReason: reason),
        'Marked as lost',
      );
      return;
    }
    final ok = await confirmSalesAction(
      context,
      title: 'Change status',
      message: 'Move this enquiry to ${enquiryStatusLabel(status)}?',
      confirmLabel: 'Yes, update',
    );
    if (!ok) return;
    await _run(
      () => _api.updateEnquiryStatus(widget.auth.token!, widget.enquiryId, status: status),
      'Status updated',
    );
  }

  Future<void> _addNote() async {
    final body = _note.text.trim();
    if (body.isEmpty) return;
    await _run(
      () => _api.addEnquiryNote(widget.auth.token!, widget.enquiryId, body: body),
      'Note saved',
    );
    if (_error == null) _note.clear();
  }

  Future<void> _schedule() async {
    final draft = await pickFollowUp(context, initialTask: '${_row?['next_follow_up_task'] ?? ''}');
    if (draft == null) return;
    await _run(
      () => _api.scheduleEnquiryFollowUp(
        widget.auth.token!,
        widget.enquiryId,
        nextFollowUpAt: isoDate(draft.at),
        task: draft.task,
      ),
      'Follow-up saved',
    );
  }

  Future<void> _done() async {
    final ok = await confirmSalesAction(
      context,
      title: 'Follow-up done',
      message: 'Mark this follow-up as done?',
      confirmLabel: 'Yes, done',
    );
    if (!ok) return;
    await _run(() => _api.enquiryFollowUpDone(widget.auth.token!, widget.enquiryId), 'Follow-up marked done');
  }

  Future<void> _clear() async {
    final ok = await confirmSalesAction(
      context,
      title: 'Clear follow-up',
      message: 'Remove the next follow-up date from this enquiry?',
      confirmLabel: 'Yes, clear',
      danger: true,
    );
    if (!ok) return;
    await _run(() => _api.clearEnquiryFollowUp(widget.auth.token!, widget.enquiryId), 'Follow-up cleared');
  }

  Future<void> _book() async {
    final row = _row;
    if (row == null) return;
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => NewBookingScreen(
          auth: widget.auth,
          enquiryId: widget.enquiryId,
          customerName: '${row['name'] ?? ''}',
          customerMobile: '${row['mobile'] ?? ''}',
        ),
      ),
    );
    if (saved == true) {
      _changed = true;
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final row = _row;
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Navigator.pop(context, _changed);
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(row == null ? 'Enquiry' : '${row['name']}'),
          actions: [if (row != null) CallButton(mobile: '${row['mobile'] ?? ''}')],
        ),
        body: _loading && row == null
            ? const Padding(padding: EdgeInsets.all(16), child: SkeletonList(count: 5, itemHeight: 72))
            : _error != null && row == null
            ? ListView(padding: const EdgeInsets.all(16), children: [StateMessage.error(message: _error!, onAction: _load)])
            : _content(row!),
      ),
    );
  }

  Widget _content(Map<String, dynamic> row) {
    final looking = (row['looking_for'] as List<dynamic>? ?? []).join(', ');
    final allowed = (row['allowed_statuses'] as List<dynamic>? ?? []).map((e) => '$e').toList();
    final activities = asMapList(row['activities']);
    final open = EnquiryOpen.isOpen('${row['status']}');
    final bookingId = salesInt(row['booking_id']);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
      children: [
        if (_error != null) ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
        SalesCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [
                  StatusChip(enquiryStatusLabel('${row['status']}'), tone: enquiryTone('${row['status']}')),
                  if ('${row['follow_up_badge'] ?? ''}'.isNotEmpty && row['follow_up_badge'] != 'done')
                    StatusChip(followUpLabel('${row['follow_up_badge']}'), tone: followUpTone('${row['follow_up_badge']}')),
                ],
              ),
              const SizedBox(height: 12),
              DetailRow(label: 'Mobile', value: '${row['mobile'] ?? ''}'),
              DetailRow(label: 'Looking for', value: looking),
              DetailRow(label: 'Budget', value: '${row['budget'] ?? ''}'),
              DetailRow(label: 'Interest', value: '${row['interest'] ?? ''}'),
              DetailRow(label: 'Came through', value: '${row['came_through'] ?? ''}'),
              DetailRow(label: 'Notes', value: '${row['notes'] ?? ''}'),
              if ('${row['lost_reason'] ?? ''}'.trim().isNotEmpty) DetailRow(label: 'Lost reason', value: '${row['lost_reason']}'),
            ],
          ),
        ),
        if (open) ...[
          const SizedBox(height: 18),
          const SectionEyebrow('Follow-up'),
          const SizedBox(height: 8),
          SalesCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  row['next_follow_up_at'] == null ? 'No follow-up set' : formatWhen(row['next_follow_up_at']),
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                if ('${row['next_follow_up_task'] ?? ''}'.trim().isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text('${row['next_follow_up_task']}', style: TextStyle(color: NirmaanColors.muted)),
                ],
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        style: compactOutlinedStyle(),
                        onPressed: _busy ? null : _schedule,
                        child: Text(row['next_follow_up_at'] == null ? 'Set follow-up' : 'Change date'),
                      ),
                    ),
                    if (row['next_follow_up_at'] != null) ...[
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton(
                          style: compactOutlinedStyle(),
                          onPressed: _busy ? null : _done,
                          child: const Text('Mark done'),
                        ),
                      ),
                    ],
                  ],
                ),
                if (row['next_follow_up_at'] != null)
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton(onPressed: _busy ? null : _clear, child: const Text('Clear follow-up')),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          const SectionEyebrow('Status'),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final status in allowed)
                ActionChip(
                  label: Text(enquiryStatusLabel(status)),
                  onPressed: _busy ? null : () => _setStatus(status),
                ),
            ],
          ),
          const SizedBox(height: 18),
          LoadingButton(label: 'Create booking', loading: _busy, onPressed: _book),
        ],
        if (bookingId != null) ...[
          const SizedBox(height: 12),
          OutlinedButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => SalesBookingDetailScreen(auth: widget.auth, bookingId: bookingId)),
            ),
            child: const Text('Open booking'),
          ),
        ],
        const SizedBox(height: 22),
        const SectionEyebrow('Add a note'),
        const SizedBox(height: 8),
        SalesCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextField(
                controller: _note,
                maxLines: 3,
                enabled: !_busy,
                decoration: const InputDecoration(hintText: 'What happened on the call'),
              ),
              const SizedBox(height: 10),
              Align(
                alignment: Alignment.centerRight,
                child: OutlinedButton(
                  style: compactOutlinedStyle(),
                  onPressed: _busy || _note.text.trim().isEmpty ? null : _addNote,
                  child: Text(_busy ? 'Saving…' : 'Save note'),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 22),
        const SectionEyebrow('History'),
        const SizedBox(height: 8),
        TimelineList(
          rows: activities,
          titleOf: (a) => '${a['user'] ?? 'Sales'}',
          bodyOf: (a) => '${a['body'] ?? ''}',
          whenOf: (a) {
            final type = '${a['type'] ?? ''}'.replaceAll('_', ' ');
            final when = formatWhen(a['created_at']);
            if ('${a['type']}' == 'note' || type.isEmpty) return when;
            return '$type · $when';
          },
          quietOf: (a) => '${a['type']}' != 'note',
        ),
      ],
    );
  }
}

class EnquiryOpen {
  static bool isOpen(String status) =>
      status == 'new' || status == 'in_talks' || status == 'visit_scheduled' || status == 'visited' || status == 'on_hold';
}
