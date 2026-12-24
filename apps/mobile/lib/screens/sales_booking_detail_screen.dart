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
import 'sales_follow_up_sheet.dart';

class SalesBookingDetailScreen extends StatefulWidget {
  const SalesBookingDetailScreen({super.key, required this.auth, required this.bookingId});

  final AuthState auth;
  final int bookingId;

  @override
  State<SalesBookingDetailScreen> createState() => _SalesBookingDetailScreenState();
}

class _SalesBookingDetailScreenState extends State<SalesBookingDetailScreen> {
  late final SalesApi _api;
  Map<String, dynamic>? _row;
  List<Map<String, dynamic>> _modes = const [];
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
      final row = await _api.booking(widget.auth.token!, widget.bookingId);
      final modes = await _api.paymentModes(widget.auth.token!);
      if (!mounted) return;
      setState(() {
        _row = row;
        _modes = modes;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load this booking.';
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
        _row = row.isEmpty ? _row : row;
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

  Future<void> _addNote() async {
    final body = _note.text.trim();
    if (body.isEmpty) return;
    await _run(() => _api.addBookingNote(widget.auth.token!, widget.bookingId, body: body), 'Note saved');
    if (_error == null) _note.clear();
  }

  Future<void> _schedule() async {
    final draft = await pickFollowUp(context, initialTask: '${_row?['next_follow_up_task'] ?? ''}');
    if (draft == null) return;
    await _run(
      () => _api.scheduleBookingFollowUp(
        widget.auth.token!,
        widget.bookingId,
        nextFollowUpAt: isoDate(draft.at),
        task: draft.task,
      ),
      'Follow-up saved',
    );
  }

  Future<void> _done() async {
    final ok = await confirmSalesAction(context, title: 'Follow-up done', message: 'Mark this follow-up as done?', confirmLabel: 'Yes, done');
    if (!ok) return;
    await _run(() => _api.bookingFollowUpDone(widget.auth.token!, widget.bookingId), 'Follow-up marked done');
  }

  Future<void> _advance() async {
    final next = '${_row?['next_stage'] ?? ''}';
    if (next.isEmpty) return;
    final details = await _stageDetails(next);
    if (details == null || !mounted) return;
    final ok = await confirmSalesAction(
      context,
      title: 'Move stage',
      message: 'Move this booking to ${bookingStageLabel(next)}?',
      confirmLabel: 'Yes, move',
    );
    if (!ok) return;
    await _run(
      () => _api.updateBookingStage(widget.auth.token!, widget.bookingId, {'stage': next, ...details}),
      'Stage updated',
    );
  }

  Future<Map<String, dynamic>?> _stageDetails(String next) async {
    if (next == 'agreement_registered') {
      final no = TextEditingController();
      DateTime day = DateTime.now();
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Agreement registered'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: no, decoration: const InputDecoration(labelText: 'Registration number')),
              const SizedBox(height: 8),
              TextButton(
                onPressed: () async {
                  final picked = await showDatePicker(
                    context: ctx,
                    initialDate: day,
                    firstDate: DateTime(2020),
                    lastDate: DateTime.now().add(const Duration(days: 30)),
                  );
                  if (picked != null) day = picked;
                },
                child: const Text('Pick registration date'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('No, go back')),
            TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Continue')),
          ],
        ),
      );
      final number = no.text.trim();
      no.dispose();
      if (ok != true) return null;
      if (number.isEmpty) {
        setState(() => _error = 'Enter the agreement registration number.');
        return null;
      }
      return {'agreement_registration_no': number, 'agreement_registered_on': isoDate(day)};
    }
    if (next == 'possession') {
      final picked = await showDatePicker(
        context: context,
        initialDate: DateTime.now(),
        firstDate: DateTime(2020),
        lastDate: DateTime.now().add(const Duration(days: 365)),
      );
      if (picked == null) return null;
      return {'possession_on': isoDate(picked)};
    }
    return {};
  }

  Future<void> _pay() async {
    if (_modes.isEmpty) {
      setState(() => _error = 'No payment modes are set for this project.');
      return;
    }
    int modeId = salesInt(_modes.first['id']) ?? 0;
    final amount = TextEditingController();
    final reference = TextEditingController();
    DateTime paidOn = DateTime.now();
    final ok = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (ctx, setSheet) {
            final bottom = MediaQuery.viewInsetsOf(ctx).bottom;
            return Padding(
              padding: EdgeInsets.fromLTRB(20, 8, 20, 20 + bottom),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('Record payment', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<int>(
                    initialValue: modeId,
                    decoration: const InputDecoration(labelText: 'Mode'),
                    items: [
                      for (final mode in _modes)
                        DropdownMenuItem(value: salesInt(mode['id']), child: Text('${mode['name']}')),
                    ],
                    onChanged: (v) => setSheet(() => modeId = v ?? modeId),
                  ),
                  const SizedBox(height: 10),
                  TextField(controller: amount, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Amount')),
                  const SizedBox(height: 10),
                  TextField(controller: reference, decoration: const InputDecoration(labelText: 'Reference')),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Paid on'),
                    subtitle: Text(formatDayLabel(paidOn)),
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: ctx,
                        initialDate: paidOn,
                        firstDate: DateTime(2020),
                        lastDate: DateTime.now(),
                      );
                      if (picked != null) setSheet(() => paidOn = picked);
                    },
                  ),
                  LoadingButton(label: 'Send for approval', onPressed: () => Navigator.pop(ctx, true)),
                ],
              ),
            );
          },
        );
      },
    );
    final value = num.tryParse(amount.text.trim());
    final ref = reference.text.trim();
    amount.dispose();
    reference.dispose();
    if (ok != true) return;
    if (value == null || value <= 0) {
      setState(() => _error = 'Enter the amount received.');
      return;
    }
    if (!mounted) return;
    final confirm = await confirmSalesAction(
      context,
      title: 'Record payment',
      message: 'Send ${formatMoney(value)} for accounts approval?',
      confirmLabel: 'Yes, send',
    );
    if (!confirm) return;
    await _run(() async {
      await _api.addBookingPayment(widget.auth.token!, widget.bookingId, {
        'payment_mode_id': modeId,
        'amount': value,
        'paid_on': isoDate(paidOn),
        'reference': ref.isEmpty ? null : ref,
      });
      return _api.booking(widget.auth.token!, widget.bookingId);
    }, 'Payment sent for approval');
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
          title: Text(row == null ? 'Booking' : '${row['customer_name']}'),
          actions: [if (row != null) CallButton(mobile: '${row['customer_mobile'] ?? ''}')],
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
    final flat = asMap(row['flat']);
    final pending = '${row['approval_status']}' == 'pending';
    final approved = '${row['approval_status']}' == 'approved';
    final cancelled = '${row['stage']}' == 'cancelled';
    final payments = asMapList(row['payments']);
    final notes = asMapList(row['notes']);
    final next = '${row['next_stage'] ?? ''}';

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
                  StatusChip(bookingStageLabel('${row['stage']}'), tone: cancelled ? ChipTone.danger : ChipTone.accent),
                  StatusChip(approvalLabel('${row['approval_status']}'), tone: pending ? ChipTone.warning : ChipTone.muted),
                ],
              ),
              const SizedBox(height: 12),
              DetailRow(label: 'Flat', value: '${flat['label'] ?? ''}'),
              DetailRow(label: 'Mobile', value: '${row['customer_mobile'] ?? ''}'),
              DetailRow(label: 'Agreement', value: formatMoney(row['agreement_value'])),
              DetailRow(label: 'Received', value: '${formatMoney(row['received_approved'])} · ${row['received_pct'] ?? 0}%'),
              DetailRow(label: 'Booking date', value: formatDateOnly(row['booking_date'])),
              DetailRow(label: 'Parking', value: '${row['parking'] ?? ''}'),
              if (pending)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    'Accounts will approve this booking before payments and stages can move.',
                    style: TextStyle(color: NirmaanColors.muted, height: 1.35),
                  ),
                ),
            ],
          ),
        ),
        if (!cancelled && approved && next.isNotEmpty) ...[
          const SizedBox(height: 14),
          LoadingButton(label: 'Move to ${bookingStageLabel(next)}', loading: _busy, onPressed: _advance),
        ],
        if (!cancelled) ...[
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
              ],
            ),
          ),
        ],
        if (!cancelled && approved) ...[
          const SizedBox(height: 18),
          const SectionEyebrow('Payments'),
          const SizedBox(height: 8),
          LoadingButton(label: 'Record payment', loading: _busy, onPressed: _pay),
          const SizedBox(height: 10),
          if (payments.isEmpty)
            SalesCard(
              child: Text('No payments recorded yet.', style: TextStyle(color: NirmaanColors.muted)),
            )
          else
            for (final pay in payments) ...[
              SalesCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${formatMoney(pay['amount'])} · ${pay['mode'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 4),
                    Text(
                      '${formatDateOnly(pay['paid_on'])} · ${approvalLabel('${pay['approval_status']}')}',
                      style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
            ],
        ],
        const SizedBox(height: 18),
        const SectionEyebrow('Add a note'),
        const SizedBox(height: 8),
        SalesCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextField(
                controller: _note,
                maxLines: 3,
                enabled: !cancelled && !_busy,
                decoration: const InputDecoration(hintText: 'Call, visit or payment reminder'),
              ),
              const SizedBox(height: 10),
              Align(
                alignment: Alignment.centerRight,
                child: OutlinedButton(
                  style: compactOutlinedStyle(),
                  onPressed: cancelled || _busy || _note.text.trim().isEmpty ? null : _addNote,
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
          rows: notes,
          titleOf: (n) => '${n['user'] ?? 'Sales'}',
          bodyOf: (n) => '${n['body'] ?? ''}',
          whenOf: (n) => formatWhen(n['created_at']),
          quietOf: (n) => bookingActivityNote('${n['body'] ?? ''}'),
        ),
      ],
    );
  }
}
