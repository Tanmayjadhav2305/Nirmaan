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
import 'new_enquiry_screen.dart';
import 'sales_enquiry_detail_screen.dart';

class SalesEnquiriesScreen extends StatefulWidget {
  const SalesEnquiriesScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<SalesEnquiriesScreen> createState() => _SalesEnquiriesScreenState();
}

class _SalesEnquiriesScreenState extends State<SalesEnquiriesScreen> {
  late final SalesApi _api;
  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _debounce;
  String _status = '';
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
      final data = await _api.enquiries(widget.auth.token!, status: _status, q: _search.text, page: page, perPage: 25);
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
      final message = e is ApiException ? e.message : 'Could not load enquiries.';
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

  void _onSearch(String _) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), _load);
    setState(() {});
  }

  Future<void> _openNew() async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => NewEnquiryScreen(auth: widget.auth)),
    );
    if (saved == true) await _load();
  }

  Future<void> _open(Map<String, dynamic> row) async {
    final id = salesInt(row['id']);
    if (id == null) return;
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => SalesEnquiryDetailScreen(auth: widget.auth, enquiryId: id)),
    );
    if (changed == true) await _load();
  }

  String _count(String key) {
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
                  CreateBar(label: 'New enquiry', onTap: _openNew),
                  const Spacer(),
                  if (_meta.total > 0)
                    Text('${_meta.total} leads', style: TextStyle(color: NirmaanColors.muted, fontSize: 12, fontWeight: FontWeight.w600)),
                ],
              ),
              const SizedBox(height: 10),
              SalesSearchField(controller: _search, hint: 'Name, mobile or source', onChanged: _onSearch),
              const SizedBox(height: 8),
              FilterChipRow(
                value: _status,
                onChanged: (v) {
                  setState(() => _status = v);
                  _load();
                },
                options: [
                  ('', 'All${_count('all')}'),
                  ('new', 'New${_count('new')}'),
                  ('in_talks', 'In talks${_count('in_talks')}'),
                  ('visit_scheduled', 'Visit${_count('visit_scheduled')}'),
                  ('visited', 'Visited${_count('visited')}'),
                  ('on_hold', 'On hold${_count('on_hold')}'),
                  ('lost', 'Lost${_count('lost')}'),
                  ('booked', 'Booked${_count('booked')}'),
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
      return ListView(
        padding: const EdgeInsets.all(16),
        children: [StateMessage.error(message: _error!, onAction: _load)],
      );
    }
    if (_rows.isEmpty) {
      return RefreshIndicator(
        color: NirmaanColors.accent,
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: const [
            StateMessage(icon: Icons.person_search_outlined, title: 'No enquiries here', message: 'New leads you add appear in this list.'),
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
          final looking = (row['looking_for'] as List<dynamic>? ?? []).join(', ');
          final badge = '${row['follow_up_badge'] ?? ''}';
          return SalesListRow(
            onTap: () => _open(row),
            alert: badge == 'overdue',
            title: '${row['name'] ?? ''}',
            subtitle: [
              '${row['mobile'] ?? ''}',
              if (looking.isNotEmpty) looking,
              if ('${row['interest'] ?? ''}'.isNotEmpty) '${row['interest']}',
            ].join(' · '),
            chips: [
              StatusChip(enquiryStatusLabel('${row['status']}'), tone: enquiryTone('${row['status']}')),
              if (badge.isNotEmpty && badge != 'done') StatusChip(followUpLabel(badge), tone: followUpTone(badge)),
            ],
            trailing: CallButton(mobile: '${row['mobile'] ?? ''}'),
          );
        },
      ),
    );
  }
}
