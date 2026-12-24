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
import 'sales_booking_detail_screen.dart';
import 'sales_enquiry_detail_screen.dart';

class SalesFollowUpsScreen extends StatefulWidget {
  const SalesFollowUpsScreen({super.key, required this.auth, this.initialBucket = 'today'});

  final AuthState auth;
  final String initialBucket;

  @override
  State<SalesFollowUpsScreen> createState() => _SalesFollowUpsScreenState();
}

class _SalesFollowUpsScreenState extends State<SalesFollowUpsScreen> {
  late final SalesApi _api;
  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _debounce;
  late String _bucket;
  String _kind = '';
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
    _bucket = widget.initialBucket;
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
      final data = await _api.followUps(widget.auth.token!, q: _search.text, kind: _kind, bucket: _bucket, page: page, perPage: 25);
      if (!mounted || request != _request) return;
      final buckets = asMap(data['data']);
      final next = asMapList(buckets[_bucket]);
      final meta = asMap(data['meta']);
      setState(() {
        _rows = more ? [..._rows, ...next] : next;
        _counts = asMap(data['counts']);
        _meta = PageMeta.from(meta[_bucket]);
        _loading = false;
        _loadingMore = false;
      });
      if (!more) _jumpTop();
    } catch (e) {
      if (!mounted || request != _request) return;
      final message = e is ApiException ? e.message : 'Could not load follow-ups.';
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

  Future<void> _open(Map<String, dynamic> row) async {
    final id = salesInt(row['id']);
    if (id == null) return;
    final kind = '${row['kind'] ?? row['type'] ?? ''}';
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => kind == 'booking'
            ? SalesBookingDetailScreen(auth: widget.auth, bookingId: id)
            : SalesEnquiryDetailScreen(auth: widget.auth, enquiryId: id),
      ),
    );
    if (changed == true) await _load();
  }

  Future<void> _done(Map<String, dynamic> row) async {
    final id = salesInt(row['id']);
    if (id == null) return;
    final ok = await confirmSalesAction(
      context,
      title: 'Follow-up done',
      message: 'Mark the follow-up for ${row['title'] ?? row['customer_name'] ?? 'this customer'} as done?',
      confirmLabel: 'Yes, done',
    );
    if (!ok) return;
    try {
      final kind = '${row['kind'] ?? ''}';
      if (kind == 'booking') {
        await _api.bookingFollowUpDone(widget.auth.token!, id);
      } else {
        await _api.enquiryFollowUpDone(widget.auth.token!, id);
      }
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e is ApiException ? e.message : 'Could not update.')));
    }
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
            children: [
              SalesSearchField(
                controller: _search,
                hint: 'Customer or mobile',
                onChanged: (_) {
                  _debounce?.cancel();
                  _debounce = Timer(const Duration(milliseconds: 350), _load);
                  setState(() {});
                },
              ),
              const SizedBox(height: 10),
              FilterChipRow(
                value: _bucket,
                onChanged: (v) {
                  setState(() => _bucket = v);
                  _load();
                },
                options: [
                  ('overdue', 'Overdue${_n('overdue')}'),
                  ('today', 'Today${_n('today')}'),
                  ('this_week', 'This week${_n('this_week')}'),
                ],
              ),
              const SizedBox(height: 8),
              FilterChipRow(
                value: _kind,
                onChanged: (v) {
                  setState(() => _kind = v);
                  _load();
                },
                options: const [('', 'All'), ('enquiry', 'Enquiries'), ('booking', 'Bookings')],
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
      return ListView(padding: const EdgeInsets.all(16), children: const [SkeletonList(count: 5, itemHeight: 84)]);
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
            StateMessage(icon: Icons.event_available_outlined, title: 'Nothing due here', message: 'Set a follow-up on an enquiry or booking and it will show here.'),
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
            return ListCountBar(shown: _rows.length, total: _meta.total > 0 ? _meta.total : _rows.length, loadingMore: _loadingMore);
          }
          final row = _rows[index - 1];
          final kind = '${row['kind'] ?? ''}';
          return SalesListRow(
            onTap: () => _open(row),
            alert: _bucket == 'overdue',
            title: '${row['title'] ?? row['customer_name'] ?? row['name'] ?? ''}',
            subtitle: [
              kind == 'booking' ? 'Booking' : 'Enquiry',
              formatWhen(row['next_follow_up_at']),
              if ('${row['next_follow_up_task'] ?? ''}'.trim().isNotEmpty) '${row['next_follow_up_task']}',
            ].join(' · '),
            trailing: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextButton(
                  onPressed: () => _done(row),
                  style: TextButton.styleFrom(visualDensity: VisualDensity.compact, padding: const EdgeInsets.symmetric(horizontal: 8)),
                  child: const Text('Done'),
                ),
                CallButton(mobile: '${row['customer_mobile'] ?? ''}'),
              ],
            ),
          );
        },
      ),
    );
  }
}
