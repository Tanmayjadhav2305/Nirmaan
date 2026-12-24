import 'dart:async';

import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../api/sales_api.dart';
import '../auth/auth_state.dart';
import '../sales/sales_labels.dart';
import '../sales/sales_paging.dart';
import '../sales/sales_widgets.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/ui.dart';
import 'new_complaint_screen.dart';
import 'sales_complaint_detail_screen.dart';

class SalesComplaintsScreen extends StatefulWidget {
  const SalesComplaintsScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<SalesComplaintsScreen> createState() => _SalesComplaintsScreenState();
}

class _SalesComplaintsScreenState extends State<SalesComplaintsScreen> {
  late final SalesApi _api;
  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _debounce;
  String _tab = 'open';
  List<Map<String, dynamic>> _rows = const [];
  Map<String, dynamic> _counts = const {};
  PageMeta _meta = const PageMeta();
  int _request = 0;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = SalesApi(projectId: widget.auth.activeProjectId);
    _scroll.addListener(_onScroll);
    _load();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scroll.hasClients || _loading || _loadingMore || !_meta.hasMore) return;
    if (_scroll.position.pixels >= _scroll.position.maxScrollExtent - 280) {
      _load(more: true);
    }
  }

  Future<void> _load({bool more = false}) async {
    if (more) {
      if (_loading || _loadingMore || !_meta.hasMore) return;
      setState(() => _loadingMore = true);
    } else {
      _request++;
      setState(() {
        _loading = true;
        _loadingMore = false;
        _error = null;
      });
    }
    final request = _request;
    try {
      final page = more ? _meta.current + 1 : 1;
      final data = await _api.complaints(widget.auth.token!, tab: _tab, q: _search.text, page: page, perPage: 25);
      if (!mounted || request != _request) return;
      final next = asMapList(data['data']);
      setState(() {
        _rows = more ? [..._rows, ...next] : next;
        _counts = asMap(data['counts']);
        _meta = PageMeta.from(data['meta']);
        _loading = false;
        _loadingMore = false;
      });
      if (!more) _jumpTop();
    } catch (e) {
      if (!mounted || request != _request) return;
      final message = e is ApiException ? e.message : 'Could not load complaints.';
      setState(() {
        _loading = false;
        _loadingMore = false;
        if (!more || _rows.isEmpty) _error = message;
      });
      if (more && _rows.isNotEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      }
    }
  }

  void _jumpTop() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) _scroll.jumpTo(0);
    });
  }

  Future<void> _openNew() async {
    final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => NewComplaintScreen(auth: widget.auth)));
    if (saved == true) await _load();
  }

  Future<void> _open(Map<String, dynamic> row) async {
    final id = salesInt(row['id']);
    if (id == null) return;
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => SalesComplaintDetailScreen(auth: widget.auth, complaintId: id)),
    );
    if (changed == true) await _load();
  }

  String _n(String key) {
    final n = _counts[key];
    return n == null ? '' : ' ($n)';
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  CreateBar(label: 'New complaint', onTap: _openNew),
                  const Spacer(),
                  if (_meta.total > 0)
                    Text('${_meta.total} tickets', style: TextStyle(color: NirmaanColors.muted, fontSize: 12, fontWeight: FontWeight.w600)),
                ],
              ),
              const SizedBox(height: 10),
              SalesSearchField(
                controller: _search,
                hint: 'Ticket, customer or issue',
                onChanged: (_) {
                  _debounce?.cancel();
                  _debounce = Timer(const Duration(milliseconds: 350), _load);
                  setState(() {});
                },
              ),
              const SizedBox(height: 8),
              FilterChipRow(
                value: _tab,
                onChanged: (v) {
                  setState(() => _tab = v);
                  _load();
                },
                options: [
                  ('open', 'Open${_n('open')}'),
                  ('overdue', 'Past fix-by${_n('overdue')}'),
                  ('resolved', 'Ready to close${_n('resolved')}'),
                  ('reopened', 'Reopened${_n('reopened')}'),
                  ('closed', 'Closed${_n('closed')}'),
                  ('', 'All'),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 8),
        Expanded(child: _body()),
      ],
    );
  }

  Widget _body() {
    if (_loading && _rows.isEmpty) {
      return ListView(padding: const EdgeInsets.all(16), children: const [SkeletonList(count: 6, itemHeight: 72)]);
    }
    if (_error != null && _rows.isEmpty) {
      return ListView(padding: const EdgeInsets.all(16), children: [StateMessage.error(message: _error!, onAction: _load)]);
    }
    if (_rows.isEmpty) {
      return RefreshIndicator(
        color: NirmaanColors.accent,
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: const [
            StateMessage(icon: Icons.task_alt, title: 'No complaints here', message: 'Customer issues you log appear in this list.'),
          ],
        ),
      );
    }
    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: _load,
      child: ListView.separated(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
        itemCount: _rows.length + 1,
        separatorBuilder: (_, _) => const SizedBox(height: 8),
        itemBuilder: (context, index) {
          if (index == 0) {
            return ListCountBar(shown: _rows.length, total: _meta.total, loadingMore: _loadingMore);
          }
          final row = _rows[index - 1];
          final flat = asMap(row['flat']);
          final overdue = row['is_overdue'] == true;
          return SalesListRow(
            onTap: () => _open(row),
            alert: overdue,
            title: '${row['number'] ?? ''} · ${row['customer_name'] ?? ''}',
            subtitle: [
              '${row['type'] ?? ''}',
              if ('${flat['label'] ?? ''}'.isNotEmpty) '${flat['label']}',
              'Fix by ${formatDateOnly(row['fix_by'])}',
            ].join(' · '),
            chips: [
              StatusChip(complaintStatusLabel('${row['status']}'), tone: overdue ? ChipTone.danger : ChipTone.muted),
              if ('${row['priority']}' == 'high') const StatusChip('High', tone: ChipTone.warning),
            ],
            trailing: CallButton(mobile: '${row['customer_mobile'] ?? ''}'),
          );
        },
      ),
    );
  }
}
