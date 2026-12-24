import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../api/sales_api.dart';
import '../auth/auth_state.dart';
import '../sales/sales_labels.dart';
import '../sales/sales_widgets.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/ui.dart';

class SalesComplaintDetailScreen extends StatefulWidget {
  const SalesComplaintDetailScreen({super.key, required this.auth, required this.complaintId});

  final AuthState auth;
  final int complaintId;

  @override
  State<SalesComplaintDetailScreen> createState() => _SalesComplaintDetailScreenState();
}

class _SalesComplaintDetailScreenState extends State<SalesComplaintDetailScreen> {
  late final SalesApi _api;
  Map<String, dynamic>? _row;
  bool _loading = true;
  bool _busy = false;
  bool _changed = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = SalesApi(projectId: widget.auth.activeProjectId);
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final row = await _api.complaint(widget.auth.token!, widget.complaintId);
      if (!mounted) return;
      setState(() {
        _row = row;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load this complaint.';
      });
    }
  }

  Future<void> _close() async {
    final ok = await confirmSalesAction(
      context,
      title: 'Close complaint',
      message: 'Has the customer confirmed this is fixed?',
      confirmLabel: 'Yes, close',
    );
    if (!ok) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final row = await _api.closeComplaint(widget.auth.token!, widget.complaintId);
      if (!mounted) return;
      setState(() {
        _row = row;
        _busy = false;
        _changed = true;
      });
      showNirmaanSnack(context, 'Complaint closed');
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = e is ApiException ? e.message : 'Could not close.';
      });
    }
  }

  Future<void> _reopen() async {
    final reason = await askSalesReason(
      context,
      title: 'Reopen complaint',
      hint: 'What is still pending?',
      confirmLabel: 'Reopen',
    );
    if (reason == null) return;
    if (!mounted) return;
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.now().add(const Duration(days: 3)),
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 90)),
    );
    if (picked == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final row = await _api.reopenComplaint(
        widget.auth.token!,
        widget.complaintId,
        reason: reason,
        fixBy: isoDate(picked),
      );
      if (!mounted) return;
      setState(() {
        _row = row;
        _busy = false;
        _changed = true;
      });
      showNirmaanSnack(context, 'Complaint reopened');
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = e is ApiException ? e.message : 'Could not reopen.';
      });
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
          title: Text(row == null ? 'Complaint' : '${row['number']}'),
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
    final engineer = asMap(row['engineer']);
    final events = asMapList(row['events']);
    final attachments = asMapList(row['attachments']);
    final status = '${row['status']}';
    final canClose = status == 'resolved_to_verify';
    final canReopen = status == 'closed' || status == 'resolved_to_verify';

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
      children: [
        if (_error != null) ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
        SalesCard(
          alert: row['is_overdue'] == true,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [
                  StatusChip(complaintStatusLabel(status), tone: row['is_overdue'] == true ? ChipTone.danger : ChipTone.accent),
                  StatusChip('${row['priority'] ?? ''}', tone: '${row['priority']}' == 'high' ? ChipTone.warning : ChipTone.muted),
                ],
              ),
              const SizedBox(height: 12),
              DetailRow(label: 'Customer', value: '${row['customer_name'] ?? ''}'),
              DetailRow(label: 'Mobile', value: '${row['customer_mobile'] ?? ''}'),
              DetailRow(label: 'Flat', value: '${flat['label'] ?? ''}'),
              DetailRow(label: 'Type', value: '${row['type'] ?? ''}'),
              DetailRow(label: 'Location', value: '${row['location'] ?? ''}'),
              DetailRow(label: 'Engineer', value: '${engineer['name'] ?? 'Not assigned'}'),
              DetailRow(label: 'Fix by', value: formatDateOnly(row['fix_by'])),
              DetailRow(label: 'Issue', value: '${row['description'] ?? ''}'),
              DetailRow(label: 'Work done', value: '${row['resolution_notes'] ?? ''}'),
            ],
          ),
        ),
        if (attachments.isNotEmpty) ...[
          const SizedBox(height: 16),
          const SectionEyebrow('Photos'),
          const SizedBox(height: 8),
          SizedBox(
            height: 92,
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: [
                for (final photo in attachments)
                  if ('${photo['url'] ?? ''}'.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(12),
                        child: Image.network('${photo['url']}', width: 92, height: 92, fit: BoxFit.cover),
                      ),
                    ),
              ],
            ),
          ),
        ],
        if (canClose) ...[
          const SizedBox(height: 16),
          LoadingButton(label: 'Close after customer confirm', loading: _busy, onPressed: _close),
        ],
        if (canReopen) ...[
          const SizedBox(height: 10),
          OutlinedButton(onPressed: _busy ? null : _reopen, child: const Text('Reopen')),
        ],
        const SizedBox(height: 22),
        const SectionEyebrow('History'),
        const SizedBox(height: 8),
        TimelineList(
          rows: events,
          titleOf: (e) => '${e['user'] ?? 'Team'}',
          bodyOf: (e) {
            final body = '${e['body'] ?? ''}'.trim();
            if (body.isNotEmpty) return body;
            return '${e['type'] ?? ''}'.replaceAll('_', ' ');
          },
          whenOf: (e) {
            final type = '${e['type'] ?? ''}'.replaceAll('_', ' ');
            final when = formatWhen(e['created_at']);
            return type.isEmpty ? when : '$type · $when';
          },
          quietOf: (_) => true,
        ),
      ],
    );
  }
}
