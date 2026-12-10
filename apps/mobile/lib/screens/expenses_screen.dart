import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../api/expense_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/ui.dart';
import 'expense_form_screen.dart';
import 'expense_widgets.dart';

const _filters = [
  ('', 'All', 'all'),
  ('pending', 'Waiting', 'pending'),
  ('approved', 'Verified', 'approved'),
  ('rejected', 'Rejected', 'rejected'),
];

/// The signed-in supervisor's / engineer's own additional expenses for the active project.
class ExpensesScreen extends StatefulWidget {
  const ExpensesScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<ExpensesScreen> createState() => _ExpensesScreenState();
}

class _ExpensesScreenState extends State<ExpensesScreen> {
  late final ExpenseApi _api;
  String _status = '';
  List<Map<String, dynamic>> _rows = const [];
  Map<String, int> _counts = const {};
  int _page = 1;
  bool _hasMore = false;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = ExpenseApi(projectId: widget.auth.activeProjectId);
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await _api.list(widget.auth.token!, status: _status);
      if (!mounted) return;
      setState(() {
        _rows = res.rows;
        _counts = res.counts;
        _page = res.currentPage;
        _hasMore = res.hasMore;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load expenses.';
      });
    }
  }

  Future<void> _loadMore() async {
    if (_loadingMore || !_hasMore) return;
    setState(() => _loadingMore = true);
    try {
      final res = await _api.list(widget.auth.token!, status: _status, page: _page + 1);
      if (!mounted) return;
      setState(() {
        _rows = [..._rows, ...res.rows];
        _page = res.currentPage;
        _hasMore = res.hasMore;
        _loadingMore = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _loadingMore = false);
      showNirmaanSnack(context, e is ApiException ? e.message : 'Could not load more.', error: true);
    }
  }

  Future<void> _add() async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ExpenseFormScreen(auth: widget.auth, api: _api),
      ),
    );
    if (saved == true) {
      if (mounted) showNirmaanSnack(context, 'Sent to Accounts for checking.');
      await _load();
    }
  }

  Future<void> _open(Map<String, dynamic> row) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ExpenseDetailScreen(auth: widget.auth, api: _api, id: row['id'] as int),
      ),
    );
    if (changed == true) await _load();
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: _load,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
        children: [
          const Text(
            'Additional expenses',
            style: TextStyle(fontSize: 24, fontWeight: FontWeight.w700, letterSpacing: -0.3),
          ),
          const SizedBox(height: 6),
          Text(
            'Costs from site that are not supplier bills. Accounts checks each one.',
            style: TextStyle(color: NirmaanColors.muted, fontSize: 14),
          ),
          const SizedBox(height: 16),
          FilledButton.icon(onPressed: _add, icon: const Icon(Icons.add), label: const Text('Add expense')),
          const SizedBox(height: 16),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                for (final (key, label, countKey) in _filters)
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text('$label (${_counts[countKey] ?? 0})'),
                      selected: _status == key,
                      onSelected: (_) {
                        if (_status == key) return;
                        setState(() => _status = key);
                        _load();
                      },
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 14),
          if (_loading && _rows.isEmpty)
            const SkeletonList(count: 4, itemHeight: 84)
          else if (_error != null && _rows.isEmpty)
            StateMessage.error(message: _error!, onAction: _load)
          else if (_rows.isEmpty)
            StateMessage(
              icon: Icons.receipt_long_outlined,
              title: _status.isEmpty ? 'No expenses yet' : 'Nothing here',
              message: _status.isEmpty
                  ? 'Tap "Add expense" when you pay for something on site.'
                  : 'No expenses with this status.',
            )
          else ...[
            for (final row in _rows) _ExpenseCard(row: row, onTap: () => _open(row)),
            if (_hasMore)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: OutlinedButton(
                  onPressed: _loadingMore ? null : _loadMore,
                  child: Text(_loadingMore ? 'Loading…' : 'Load more'),
                ),
              ),
          ],
        ],
      ),
    );
  }
}

class _ExpenseCard extends StatelessWidget {
  const _ExpenseCard({required this.row, required this.onTap});

  final Map<String, dynamic> row;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final status = '${row['status']}';
    final category = (row['category'] as Map?)?['name'];
    final reason = '${row['rejection_reason'] ?? ''}';
    final counted = row['counted_amount'];
    final reduced = status == 'approved' && counted is num && counted != row['amount'];
    final meta = [
      '${row['number']}',
      if (category != null) '$category',
      expenseDateFromIso(row['expense_date']),
    ].join(' · ');

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: NirmaanColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: NirmaanColors.border),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        '${row['title']}',
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      inr(reduced ? counted : row['amount']),
                      style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15),
                    ),
                  ],
                ),
                const SizedBox(height: 4),
                Text(meta, style: TextStyle(color: NirmaanColors.muted, fontSize: 12.5)),
                const SizedBox(height: 8),
                Row(
                  children: [
                    expenseStatusChip(status),
                    if (reduced) ...[
                      const SizedBox(width: 8),
                      Text('claimed ${inr(row['amount'])}', style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
                    ],
                    const Spacer(),
                    if ((row['receipt_count'] as num? ?? 0) > 0)
                      Row(
                        children: [
                          Icon(Icons.photo_outlined, size: 14, color: NirmaanColors.faint),
                          const SizedBox(width: 4),
                          Text('${row['receipt_count']}', style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
                        ],
                      ),
                  ],
                ),
                if (status == 'rejected' && reason.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(
                    reason,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: NirmaanColors.danger, fontSize: 13),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class ExpenseDetailScreen extends StatefulWidget {
  const ExpenseDetailScreen({super.key, required this.auth, required this.api, required this.id});

  final AuthState auth;
  final ExpenseApi api;
  final int id;

  @override
  State<ExpenseDetailScreen> createState() => _ExpenseDetailScreenState();
}

class _ExpenseDetailScreenState extends State<ExpenseDetailScreen> {
  Map<String, dynamic>? _expense;
  bool _changed = false;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final data = await widget.api.show(widget.auth.token!, widget.id);
      if (!mounted) return;
      setState(() => _expense = data);
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e is ApiException ? e.message : 'Could not load this expense.');
    }
  }

  Future<void> _edit() async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ExpenseFormScreen(auth: widget.auth, api: widget.api, existing: _expense),
      ),
    );
    if (saved == true) {
      _changed = true;
      await _load();
      if (mounted) showNirmaanSnack(context, 'Saved. Accounts will check it.');
    }
  }

  Future<void> _withdraw() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Withdraw this expense?'),
        content: const Text('Accounts will no longer see it. You cannot undo this.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            style: TextButton.styleFrom(foregroundColor: NirmaanColors.danger),
            child: const Text('Withdraw'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.api.withdraw(widget.auth.token!, widget.id);
      _changed = true;
      if (!mounted) return;
      Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = e is ApiException ? e.message : 'Could not withdraw.';
      });
    }
  }

  void _viewPhoto(String url) {
    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog.fullscreen(
        backgroundColor: Colors.black,
        child: Stack(
          children: [
            Positioned.fill(
              child: InteractiveViewer(
                child: Center(child: Image.network(url, fit: BoxFit.contain)),
              ),
            ),
            SafeArea(
              child: Align(
                alignment: Alignment.topRight,
                child: IconButton(
                  onPressed: () => Navigator.pop(ctx),
                  icon: const Icon(Icons.close, color: Colors.white),
                  tooltip: 'Close',
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final e = _expense;
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Navigator.pop(context, _changed);
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(e == null ? 'Expense' : '${e['number']}'),
          leading: IconButton(
            icon: const Icon(Icons.arrow_back),
            tooltip: 'Back',
            onPressed: () => Navigator.pop(context, _changed),
          ),
        ),
        body: e == null
            ? ListView(
                padding: const EdgeInsets.all(20),
                children: [
                  if (_error != null)
                    StateMessage.error(message: _error!, onAction: _load)
                  else
                    const SkeletonList(count: 4, itemHeight: 64),
                ],
              )
            : _body(e),
      ),
    );
  }

  Widget _body(Map<String, dynamic> e) {
    final status = '${e['status']}';
    final receipts = [for (final r in (e['receipts'] as List<dynamic>? ?? [])) '${(r as Map)['url']}'];
    final counted = e['counted_amount'];
    final reduced = status == 'approved' && counted is num && counted != e['amount'];
    final canEdit = e['can_edit'] == true;
    final description = '${e['description'] ?? ''}';
    final adjustment = '${e['adjustment_reason'] ?? ''}';

    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                '${e['title']}',
                style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, letterSpacing: -0.2),
              ),
            ),
            const SizedBox(width: 8),
            expenseStatusChip(status),
          ],
        ),
        const SizedBox(height: 16),
        if (status == 'rejected' && '${e['rejection_reason'] ?? ''}'.isNotEmpty) ...[
          RejectionNote(reason: '${e['rejection_reason']}'),
          const SizedBox(height: 16),
        ],
        if (status == 'pending')
          Padding(
            padding: EdgeInsets.only(bottom: 16),
            child: Text(
              'Waiting for Accounts to check it.',
              style: TextStyle(color: NirmaanColors.warning, fontSize: 13),
            ),
          ),
        if (status == 'approved')
          Padding(
            padding: const EdgeInsets.only(bottom: 16),
            child: Text(
              reduced
                  ? 'Verified by ${e['reviewed_by'] ?? 'Accounts'}. ${inr(counted)} counted${adjustment.isEmpty ? '' : ' — $adjustment'}.'
                  : 'Verified by ${e['reviewed_by'] ?? 'Accounts'} and added to the project.',
              style: TextStyle(color: NirmaanColors.accent, fontSize: 13),
            ),
          ),
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: NirmaanColors.surface,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: NirmaanColors.border),
          ),
          child: Column(
            children: [
              _Info('Amount', inr(e['amount'])),
              _Info('Category', '${(e['category'] as Map?)?['name'] ?? '—'}'),
              _Info('Date', expenseDateFromIso(e['expense_date'])),
              _Info('Paid to', '${e['vendor_name'] ?? ''}'.isEmpty ? '—' : '${e['vendor_name']}'),
              _Info('Sent', expenseDateFromIso(e['submitted_at'])),
              if (description.isNotEmpty) _Info('Details', description),
            ],
          ),
        ),
        const SizedBox(height: 20),
        const SectionEyebrow('Receipt'),
        const SizedBox(height: 8),
        if (receipts.isEmpty)
          Text(
            'No receipt${'${e['no_receipt_reason'] ?? ''}'.isEmpty ? '' : ': ${e['no_receipt_reason']}'}',
            style: TextStyle(color: NirmaanColors.warning),
          )
        else
          SizedBox(
            height: 110,
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: [
                for (final url in receipts)
                  ReceiptThumb(
                    size: 110,
                    onTap: () => _viewPhoto(url),
                    child: Image.network(
                      url,
                      fit: BoxFit.cover,
                      cacheWidth: 400,
                      errorBuilder: (context, error, stack) =>
                          Center(child: Icon(Icons.broken_image_outlined, color: NirmaanColors.muted)),
                    ),
                  ),
              ],
            ),
          ),
        if (_error != null) ...[const SizedBox(height: 16), ErrorBanner(message: _error!)],
        if (canEdit) ...[
          const SizedBox(height: 24),
          FilledButton(
            onPressed: _busy ? null : _edit,
            child: Text(status == 'rejected' ? 'Correct and resubmit' : 'Edit'),
          ),
          const SizedBox(height: 10),
          OutlinedButton(
            onPressed: _busy ? null : _withdraw,
            style: OutlinedButton.styleFrom(foregroundColor: NirmaanColors.danger),
            child: const Text('Withdraw'),
          ),
        ],
      ],
    );
  }
}

class _Info extends StatelessWidget {
  const _Info(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 80,
            child: Text(label, style: TextStyle(color: NirmaanColors.muted)),
          ),
          Expanded(
            child: Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
          ),
        ],
      ),
    );
  }
}
