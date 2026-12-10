import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/complaint_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/photo_strip.dart';
import '../widgets/ui.dart';

/// Most before or after photos on one fix; the server enforces the same.
const _maxProofPhotos = 8;

class MyTicketsScreen extends StatefulWidget {
  const MyTicketsScreen({super.key, required this.auth, this.embedded = false});

  final AuthState auth;

  /// When true, skip outer Scaffold/AppBar (used inside HomeShell tabs).
  final bool embedded;

  @override
  State<MyTicketsScreen> createState() => _MyTicketsScreenState();
}

class _MyTicketsScreenState extends State<MyTicketsScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabs;
  late final ComplaintApi _api;
  List<Map<String, dynamic>> _open = const [];
  List<Map<String, dynamic>> _resolved = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = ComplaintApi(projectId: widget.auth.activeProjectId);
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
      final results = await Future.wait([
        _api.list(widget.auth.token!, tab: 'open'),
        _api.list(widget.auth.token!, tab: 'resolved'),
      ]);
      if (!mounted) return;
      setState(() {
        _open = results[0];
        _resolved = results[1];
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e is ApiException ? e.message : 'Could not load tickets.';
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
    final tabBar = TabBar(
      controller: _tabs,
      tabs: [
        Tab(text: 'Open (${_open.length})'),
        Tab(text: 'Resolved (${_resolved.length})'),
      ],
    );

    final body = _loading && _open.isEmpty && _resolved.isEmpty
        ? const Padding(padding: EdgeInsets.all(16), child: SkeletonList(count: 4, itemHeight: 84))
        : _error != null && _open.isEmpty && _resolved.isEmpty
        ? ListView(
            padding: const EdgeInsets.all(16),
            children: [StateMessage.error(message: _error!, onAction: _load)],
          )
        : TabBarView(
            controller: _tabs,
            children: [
              _TicketList(rows: _open, onTap: _openTicket, onRefresh: _load),
              _TicketList(rows: _resolved, onTap: _openTicket, onRefresh: _load),
            ],
          );

    if (widget.embedded) {
      return Column(
        children: [
          Material(color: NirmaanColors.bg, child: tabBar),
          Expanded(child: body),
        ],
      );
    }

    return Scaffold(
      appBar: AppBar(title: const Text('My tickets'), bottom: tabBar),
      body: body,
    );
  }
}

class _PhotoThumb extends StatelessWidget {
  const _PhotoThumb({required this.url, required this.onTap});

  final String url;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: NirmaanColors.surface,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: NirmaanColors.border),
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(12),
          child: Image.network(
            url,
            fit: BoxFit.cover,
            cacheWidth: 400,
            loadingBuilder: (context, child, progress) =>
                progress == null ? child : const Center(child: CircularProgressIndicator(strokeWidth: 2)),
            errorBuilder: (ctx, error, stack) =>
                Center(child: Icon(Icons.broken_image_outlined, color: NirmaanColors.muted)),
          ),
        ),
      ),
    );
  }
}

class _TicketList extends StatelessWidget {
  const _TicketList({required this.rows, required this.onTap, required this.onRefresh});

  final List<Map<String, dynamic>> rows;
  final Future<void> Function(Map<String, dynamic>) onTap;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) {
      return RefreshIndicator(
        color: NirmaanColors.accent,
        onRefresh: onRefresh,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: const [
            StateMessage(icon: Icons.task_alt, title: 'No tickets here', message: 'Pull down to refresh.'),
          ],
        ),
      );
    }
    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: onRefresh,
      child: ListView.separated(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        itemCount: rows.length,
        separatorBuilder: (_, _) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final row = rows[index];
          final flat = row['flat'] as Map<String, dynamic>?;
          final overdue = row['is_overdue'] == true;
          final priority = '${row['priority'] ?? ''}';
          return Material(
            color: NirmaanColors.surface,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(NirmaanRadius.md),
              side: BorderSide(color: overdue ? NirmaanColors.danger.withValues(alpha: 0.45) : NirmaanColors.border),
            ),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: () => onTap(row),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Text(
                          '${row['number']}',
                          style: const TextStyle(fontWeight: FontWeight.w700, letterSpacing: 0.3),
                        ),
                        const Spacer(),
                        if (overdue) ...[const StatusChip('Overdue', tone: ChipTone.danger), const SizedBox(width: 6)],
                        if (priority.isNotEmpty)
                          StatusChip(
                            priority[0].toUpperCase() + priority.substring(1),
                            tone: priority == 'high' || priority == 'urgent' ? ChipTone.warning : ChipTone.muted,
                          ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Text(
                      '${row['type']} · ${flat?['label'] ?? '—'}',
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      '${row['customer_name']} · fix by ${row['fix_by']}',
                      style: TextStyle(color: NirmaanColors.muted, fontSize: 12),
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
  const TicketDetailScreen({super.key, required this.auth, required this.ticketId});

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
  final List<XFile> _pendingBefore = [];
  final List<XFile> _pendingAfter = [];

  @override
  void initState() {
    super.initState();
    _api = ComplaintApi(projectId: widget.auth.activeProjectId);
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
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e is ApiException ? e.message : 'Could not load this ticket.';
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
    final instruction = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          title: const Text('Assign labour'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                initialValue: selected,
                isExpanded: true,
                dropdownColor: NirmaanColors.surface,
                decoration: const InputDecoration(labelText: 'Contractor'),
                items: _labour
                    .map(
                      (l) => DropdownMenuItem(
                        value: l['id'] as int,
                        child: Text(
                          '${l['name']}${l['trade'] != null ? ' · ${l['trade']}' : ''}',
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    )
                    .toList(),
                onChanged: (v) => selected = v ?? selected,
              ),
              const SizedBox(height: 12),
              TextField(
                controller: instruction,
                maxLines: 3,
                minLines: 2,
                textCapitalization: TextCapitalization.sentences,
                decoration: const InputDecoration(
                  labelText: 'Instruction (optional)',
                  hintText: 'What should the labour do?',
                ),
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
    final text = instruction.text.trim();
    instruction.dispose();
    if (ok != true || !mounted) return;
    try {
      final updated = await _api.assignLabour(
        token: widget.auth.token!,
        id: widget.ticketId,
        labourContractorId: selected,
        instruction: text.isEmpty ? null : text,
      );
      if (!mounted) return;
      setState(() {
        _ticket = updated;
        _dirty = true;
      });
      showNirmaanSnack(context, 'Labour assigned');
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _addProofPhoto(List<XFile> into) async {
    if (into.length >= _maxProofPhotos) return;
    final photo = await pickPhoto(context, ImagePicker());
    if (photo == null || !mounted) return;
    setState(() {
      into.add(photo);
      _error = null;
    });
  }

  Future<void> _submitResolve() async {
    if (_resolving) return;
    if (_pendingAfter.isEmpty) {
      setState(() => _error = 'Add a proof photo before resolving.');
      return;
    }

    final notes = TextEditingController();
    String? ponding;
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setLocal) => AlertDialog(
            title: const Text('Mark as fixed'),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                TextField(
                  controller: notes,
                  maxLines: 4,
                  minLines: 2,
                  autofocus: true,
                  textCapitalization: TextCapitalization.sentences,
                  onChanged: (_) => setLocal(() {}),
                  decoration: const InputDecoration(
                    labelText: 'What was done',
                    hintText: 'Work done',
                  ),
                ),
                const SizedBox(height: 16),
                Text('Ponding test', style: TextStyle(color: NirmaanColors.muted, fontSize: 13)),
                const SizedBox(height: 8),
                SegmentedButton<String>(
                  emptySelectionAllowed: true,
                  showSelectedIcon: false,
                  segments: const [
                    ButtonSegment(value: 'passed', label: Text('Passed')),
                    ButtonSegment(value: 'failed', label: Text('Failed')),
                    ButtonSegment(value: 'n_a', label: Text('N/A')),
                  ],
                  selected: {?ponding},
                  onSelectionChanged: (s) => setLocal(() => ponding = s.isEmpty ? null : s.first),
                ),
              ],
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
              TextButton(
                onPressed: notes.text.trim().isEmpty ? null : () => Navigator.pop(context, true),
                child: const Text('Mark fixed'),
              ),
            ],
          ),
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
        pondingTest: ponding,
        beforePhotos: _pendingBefore,
        afterPhotos: _pendingAfter,
      );
      if (!mounted) return;
      setState(() {
        _ticket = updated;
        _dirty = true;
        _resolving = false;
        _pendingBefore.clear();
        _pendingAfter.clear();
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

  static const _photoKindOrder = ['customer', 'before', 'after'];
  static const _photoKindLabel = {'customer': 'Customer photos', 'before': 'Before fix', 'after': 'After fix (proof)'};

  /// Photos grouped by kind (customer, before, after), shown as tappable square thumbnails.
  Widget _photoSection() {
    final byKind = <String, List<String>>{};
    for (final a in _attachments) {
      final url = a['url']?.toString();
      if (url == null || url.isEmpty) continue;
      byKind.putIfAbsent('${a['kind'] ?? ''}', () => []).add(url);
    }
    final kinds = [
      ..._photoKindOrder.where(byKind.containsKey),
      ...byKind.keys.where((k) => !_photoKindOrder.contains(k)),
    ];
    if (kinds.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: 20),
        const Text('Photos', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
        for (final kind in kinds) ...[
          const SizedBox(height: 14),
          Text(
            '${_photoKindLabel[kind] ?? kind} · ${byKind[kind]!.length}',
            style: TextStyle(color: NirmaanColors.muted, fontSize: 13, fontWeight: FontWeight.w600),
          ),
          const SizedBox(height: 8),
          GridView.count(
            crossAxisCount: 3,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            crossAxisSpacing: 8,
            mainAxisSpacing: 8,
            children: [for (final url in byKind[kind]!) _PhotoThumb(url: url, onTap: () => _showFullPhoto(url))],
          ),
        ],
      ],
    );
  }

  void _showFullPhoto(String url) {
    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog.fullscreen(
        backgroundColor: Colors.black,
        child: Stack(
          children: [
            Center(
              child: InteractiveViewer(
                minScale: 1,
                maxScale: 4,
                child: Image.network(
                  url,
                  fit: BoxFit.contain,
                  errorBuilder: (ctx, error, stack) =>
                      const Icon(Icons.broken_image_outlined, color: Colors.white54, size: 48),
                ),
              ),
            ),
            Positioned(
              top: 8,
              right: 8,
              child: IconButton(
                icon: const Icon(Icons.close, color: Colors.white),
                tooltip: 'Close',
                onPressed: () => Navigator.pop(ctx),
              ),
            ),
          ],
        ),
      ),
    );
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
          leading: IconButton(icon: const Icon(Icons.arrow_back), onPressed: () => Navigator.pop(context, _dirty)),
        ),
        body: _loading && t == null
            ? const Padding(
                padding: EdgeInsets.all(20),
                child: Column(children: [SkeletonBox(height: 90), SizedBox(height: 16), SkeletonBox(height: 140)]),
              )
            : t == null
            ? ListView(
                padding: const EdgeInsets.all(20),
                children: [StateMessage.error(message: _error ?? 'Ticket not found.', onAction: _load)],
              )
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
                    style: TextStyle(color: NirmaanColors.muted),
                  ),
                  const SizedBox(height: 12),
                  Text(t['description']?.toString() ?? ''),
                  const SizedBox(height: 8),
                  Text(
                    'Fix by ${t['fix_by']} · priority ${t['priority']}',
                    style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
                  ),
                  if (t['labour'] != null) ...[
                    const SizedBox(height: 8),
                    Text('Labour: ${(t['labour'] as Map)['name']}', style: TextStyle(color: NirmaanColors.accent)),
                  ],
                  if (_attachments.isNotEmpty) _photoSection(),
                  const SizedBox(height: 24),
                  if (widget.auth.user?.isSupervisor == true)
                    Text(
                      'View only for site supervisors. Log in as the assigned engineer to assign labour and mark fixed.',
                      style: TextStyle(color: NirmaanColors.muted),
                    )
                  else if (canAct && openStatus) ...[
                    ElevatedButton(onPressed: _resolving ? null : _assignLabour, child: const Text('Assign labour')),
                    const SizedBox(height: 16),
                    const SectionEyebrow('Before the fix (optional)'),
                    const SizedBox(height: 8),
                    PhotoStrip(
                      photos: _pendingBefore,
                      canAdd: !_resolving && _pendingBefore.length < _maxProofPhotos,
                      addLabel: 'Add before',
                      onAdd: () => _addProofPhoto(_pendingBefore),
                      onRemove: _resolving ? null : (i) => setState(() => _pendingBefore.removeAt(i)),
                    ),
                    const SizedBox(height: 16),
                    const SectionEyebrow('After the fix (at least one)'),
                    const SizedBox(height: 8),
                    PhotoStrip(
                      photos: _pendingAfter,
                      canAdd: !_resolving && _pendingAfter.length < _maxProofPhotos,
                      addLabel: 'Add after',
                      onAdd: () => _addProofPhoto(_pendingAfter),
                      onRemove: _resolving ? null : (i) => setState(() => _pendingAfter.removeAt(i)),
                    ),
                    const SizedBox(height: 16),
                    LoadingButton(label: 'Mark as fixed', loading: _resolving, onPressed: _submitResolve),
                  ],
                ],
              ),
      ),
    );
  }
}
