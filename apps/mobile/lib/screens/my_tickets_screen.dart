import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/complaint_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/photo_preview_tile.dart';

class MyTicketsScreen extends StatefulWidget {
  const MyTicketsScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<MyTicketsScreen> createState() => _MyTicketsScreenState();
}

class _MyTicketsScreenState extends State<MyTicketsScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs;
  late final ComplaintApi _api;
  List<Map<String, dynamic>> _open = const [];
  List<Map<String, dynamic>> _resolved = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = ComplaintApi(projectId: widget.auth.user?.primaryProjectId);
    _tabs = TabController(length: 2, vsync: this);
    _load();
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final open = await _api.list(widget.auth.token!, tab: 'open');
      final resolved = await _api.list(widget.auth.token!, tab: 'resolved');
      if (!mounted) return;
      setState(() {
        _open = open;
        _resolved = resolved;
        _loading = false;
      });
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _loading = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not load tickets.';
        _loading = false;
      });
    }
  }

  Future<void> _openTicket(Map<String, dynamic> row) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => TicketDetailScreen(auth: widget.auth, ticketId: row['id'] as int),
      ),
    );
    if (changed == true) await _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('My tickets'),
        bottom: TabBar(
          controller: _tabs,
          tabs: [
            Tab(text: 'Open (${_open.length})'),
            Tab(text: 'Resolved (${_resolved.length})'),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(strokeWidth: 2))
          : _error != null
              ? Center(child: Text(_error!, style: const TextStyle(color: NirmaanColors.danger)))
              : TabBarView(
                  controller: _tabs,
                  children: [
                    _TicketList(rows: _open, onTap: _openTicket),
                    _TicketList(rows: _resolved, onTap: _openTicket),
                  ],
                ),
    );
  }
}

class _TicketList extends StatelessWidget {
  const _TicketList({required this.rows, required this.onTap});

  final List<Map<String, dynamic>> rows;
  final Future<void> Function(Map<String, dynamic>) onTap;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) {
      return const Center(
        child: Text('No tickets', style: TextStyle(color: NirmaanColors.muted)),
      );
    }
    return RefreshIndicator(
      onRefresh: () async {},
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: rows.length,
        separatorBuilder: (_, _) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final row = rows[index];
          final flat = row['flat'] as Map<String, dynamic>?;
          final overdue = row['is_overdue'] == true;
          return Material(
            color: NirmaanColors.surface,
            borderRadius: BorderRadius.circular(12),
            child: InkWell(
              borderRadius: BorderRadius.circular(12),
              onTap: () => onTap(row),
              child: Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: NirmaanColors.border),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Text(
                          '${row['number']}',
                          style: const TextStyle(
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.3,
                          ),
                        ),
                        const Spacer(),
                        Text(
                          '${row['priority']}'.toUpperCase(),
                          style: TextStyle(
                            color: overdue ? NirmaanColors.danger : NirmaanColors.accent,
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text('${row['type']} · ${flat?['label'] ?? '—'}'),
                    const SizedBox(height: 4),
                    Text(
                      '${row['customer_name']} · fix by ${row['fix_by']}',
                      style: const TextStyle(color: NirmaanColors.muted, fontSize: 12),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

class TicketDetailScreen extends StatefulWidget {
  const TicketDetailScreen({
    super.key,
    required this.auth,
    required this.ticketId,
  });

  final AuthState auth;
  final int ticketId;

  @override
  State<TicketDetailScreen> createState() => _TicketDetailScreenState();
}

class _TicketDetailScreenState extends State<TicketDetailScreen> {
  late final ComplaintApi _api;
  Map<String, dynamic>? _ticket;
  List<Map<String, dynamic>> _labour = const [];
  bool _loading = true;
  bool _resolving = false;
  String? _error;
  bool _dirty = false;
  XFile? _pendingAfter;

  @override
  void initState() {
    super.initState();
    _api = ComplaintApi(projectId: widget.auth.user?.primaryProjectId);
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final ticket = await _api.show(widget.auth.token!, widget.ticketId);
      if (!mounted) return;
      setState(() {
        _ticket = ticket;
        _loading = false;
      });

      // Supervisors can view tickets; labour list is only needed for engineers.
      if (widget.auth.user?.isEngineer == true || widget.auth.user?.roleCode == 'mc') {
        try {
          final masters = await _api.masters(widget.auth.token!);
          if (!mounted) return;
          setState(() {
            _labour = (masters['labour'] as List<dynamic>? ?? [])
                .map((e) => Map<String, dynamic>.from(e as Map))
                .toList();
          });
        } on ApiException catch (e) {
          if (!mounted) return;
          setState(() => _error = e.message);
        }
      }
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _loading = false;
      });
    }
  }

  Future<void> _assignLabour() async {
    if (widget.auth.user?.isEngineer != true && widget.auth.user?.roleCode != 'mc') {
      setState(() => _error = 'Log in as the site engineer to assign labour.');
      return;
    }
    if (_labour.isEmpty) {
      setState(() => _error = 'No labour contractors in Settings yet.');
      return;
    }
    int selected = _labour.first['id'] as int;
    final instruction = TextEditingController(text: 'Attend and fix as briefed.');
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          backgroundColor: NirmaanColors.surface,
          title: const Text('Assign labour'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                initialValue: selected,
                dropdownColor: NirmaanColors.surface,
                items: _labour
                    .map(
                      (l) => DropdownMenuItem(
                        value: l['id'] as int,
                        child: Text('${l['name']} (${l['trade'] ?? 'trade'})'),
                      ),
                    )
                    .toList(),
                onChanged: (v) => selected = v ?? selected,
              ),
              const SizedBox(height: 12),
              TextField(
                controller: instruction,
                maxLines: 2,
                decoration: const InputDecoration(labelText: 'Instruction'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
            TextButton(onPressed: () => Navigator.pop(context, true), child: const Text('Assign')),
          ],
        );
      },
    );
    if (ok != true) return;
    try {
      final updated = await _api.assignLabour(
        token: widget.auth.token!,
        id: widget.ticketId,
        labourContractorId: selected,
        instruction: instruction.text.trim(),
        workOnAt: DateTime.now().add(const Duration(hours: 2)).toIso8601String(),
      );
      setState(() {
        _ticket = updated;
        _dirty = true;
      });
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    }
  }

  Future<void> _pickAfterPhoto() async {
    final picker = ImagePicker();
    final after = await picker.pickImage(
      source: ImageSource.gallery,
      imageQuality: 75,
      maxWidth: 1600,
    );
    if (after == null || !mounted) return;
    setState(() {
      _pendingAfter = after;
      _error = null;
    });
  }

  Future<void> _submitResolve() async {
    if (_resolving) return;
    final after = _pendingAfter;
    if (after == null) {
      setState(() => _error = 'Add a proof photo before resolving.');
      return;
    }

    final notes = TextEditingController(text: 'Seepage sealed; area dried.');
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          backgroundColor: NirmaanColors.surface,
          title: const Text('Confirm resolve'),
          content: TextField(
            controller: notes,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'What was done'),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
            TextButton(onPressed: () => Navigator.pop(context, true), child: const Text('Resolve')),
          ],
        );
      },
    );
    if (ok != true || !mounted) {
      notes.dispose();
      return;
    }

    setState(() {
      _resolving = true;
      _error = null;
    });
    try {
      final updated = await _api.resolve(
        token: widget.auth.token!,
        id: widget.ticketId,
        notes: notes.text.trim(),
        doneBy: widget.auth.user?.name,
        pondingTest: 'passed',
        afterPhoto: after,
      );
      if (!mounted) return;
      setState(() {
        _ticket = updated;
        _dirty = true;
        _resolving = false;
        _pendingAfter = null;
      });
      showNirmaanSnack(context, 'Marked resolved — waiting for verify');
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.message;
        _resolving = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not upload proof. Try again.';
        _resolving = false;
      });
    } finally {
      notes.dispose();
    }
  }

  List<Map<String, dynamic>> get _attachments {
    final raw = _ticket?['attachments'];
    if (raw is! List) return const [];
    return raw.map((e) => Map<String, dynamic>.from(e as Map)).toList();
  }

  @override
  Widget build(BuildContext context) {
    final t = _ticket;
    final canAct = widget.auth.user?.isEngineer == true || widget.auth.user?.isOwner == true;
    final openStatus = t != null && t['status'] != 'resolved_to_verify' && t['status'] != 'closed';

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Navigator.pop(context, _dirty);
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(t?['number']?.toString() ?? 'Ticket'),
          leading: IconButton(
            icon: const Icon(Icons.arrow_back),
            onPressed: () => Navigator.pop(context, _dirty),
          ),
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator(strokeWidth: 2))
            : t == null
                ? Center(child: Text(_error ?? 'Not found', style: const TextStyle(color: NirmaanColors.danger)))
                : ListView(
                    padding: const EdgeInsets.all(20),
                    children: [
                      if (_error != null) ErrorBanner(message: _error!, onDismiss: () => setState(() => _error = null)),
                      Text(
                        '${t['type']} · ${(t['flat'] as Map?)?['label'] ?? '—'}',
                        style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        '${t['customer_name']} · ${'${t['status']}'.replaceAll('_', ' ')}',
                        style: const TextStyle(color: NirmaanColors.muted),
                      ),
                      const SizedBox(height: 12),
                      Text(t['description']?.toString() ?? ''),
                      const SizedBox(height: 8),
                      Text(
                        'Fix by ${t['fix_by']} · priority ${t['priority']}',
                        style: const TextStyle(color: NirmaanColors.muted, fontSize: 13),
                      ),
                      if (t['labour'] != null) ...[
                        const SizedBox(height: 8),
                        Text(
                          'Labour: ${(t['labour'] as Map)['name']}',
                          style: const TextStyle(color: NirmaanColors.accent),
                        ),
                      ],
                      if (_attachments.isNotEmpty) ...[
                        const SizedBox(height: 20),
                        const Text('Proof photos', style: TextStyle(fontWeight: FontWeight.w600)),
                        const SizedBox(height: 10),
                        ..._attachments.map((a) {
                          final url = a['url']?.toString();
                          if (url == null || url.isEmpty) return const SizedBox.shrink();
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 12),
                            child: PhotoPreviewTile(
                              label: '${a['kind'] ?? 'photo'}'.replaceAll('_', ' '),
                              url: url,
                            ),
                          );
                        }),
                      ],
                      const SizedBox(height: 24),
                      if (widget.auth.user?.isSupervisor == true)
                        const Text(
                          'View only for site supervisors. Log in as the assigned engineer to assign labour and mark fixed.',
                          style: TextStyle(color: NirmaanColors.muted),
                        )
                      else if (canAct && openStatus) ...[
                        ElevatedButton(
                          onPressed: _resolving ? null : _assignLabour,
                          child: const Text('Assign labour'),
                        ),
                        const SizedBox(height: 16),
                        PhotoPreviewTile(
                          label: 'After photo (required)',
                          file: _pendingAfter,
                          onPick: _pickAfterPhoto,
                          onClear: _pendingAfter == null ? null : () => setState(() => _pendingAfter = null),
                        ),
                        const SizedBox(height: 16),
                        LoadingButton(
                          label: 'Mark as fixed',
                          loading: _resolving,
                          onPressed: _submitResolve,
                        ),
                      ],
                    ],
                  ),
      ),
    );
  }
}
