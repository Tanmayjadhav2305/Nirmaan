import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/expense_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/photo_strip.dart';
import '../widgets/ui.dart';
import 'expense_widgets.dart';

const _maxPhotos = 5;

/// Adds an additional site expense, or corrects a waiting / rejected one.
/// Pops `true` when something was saved.
class ExpenseFormScreen extends StatefulWidget {
  const ExpenseFormScreen({super.key, required this.auth, required this.api, this.existing});

  final AuthState auth;
  final ExpenseApi api;

  /// Detail payload of the expense being corrected; null when adding.
  final Map<String, dynamic>? existing;

  @override
  State<ExpenseFormScreen> createState() => _ExpenseFormScreenState();
}

class _ExpenseFormScreenState extends State<ExpenseFormScreen> {
  final _picker = ImagePicker();
  final _title = TextEditingController();
  final _amount = TextEditingController();
  final _vendor = TextEditingController();
  final _description = TextEditingController();
  final _noReceiptReason = TextEditingController();

  List<Map<String, dynamic>> _categories = const [];
  int? _categoryId;
  DateTime _date = DateTime.now();
  final List<XFile> _photos = [];
  bool _noReceipt = false;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  bool get _editing => widget.existing != null;
  List<dynamic> get _existingReceipts => (widget.existing?['receipts'] as List<dynamic>?) ?? const [];
  int get _photoCount => _existingReceipts.length + _photos.length;

  @override
  void initState() {
    super.initState();
    final e = widget.existing;
    if (e != null) {
      _title.text = '${e['title'] ?? ''}';
      _amount.text = _plainAmount(e['amount']);
      _vendor.text = '${e['vendor_name'] ?? ''}';
      _description.text = '${e['description'] ?? ''}';
      _noReceipt = e['no_receipt'] == true;
      _noReceiptReason.text = '${e['no_receipt_reason'] ?? ''}';
      _categoryId = (e['category'] as Map?)?['id'] as int?;
      _date = DateTime.tryParse('${e['expense_date'] ?? ''}') ?? DateTime.now();
    }
    _loadCategories();
  }

  @override
  void dispose() {
    _title.dispose();
    _amount.dispose();
    _vendor.dispose();
    _description.dispose();
    _noReceiptReason.dispose();
    super.dispose();
  }

  static String _plainAmount(dynamic value) {
    final n = value is num ? value.toDouble() : double.tryParse('$value') ?? 0;
    return n == n.roundToDouble() ? n.toStringAsFixed(0) : n.toStringAsFixed(2);
  }

  Future<void> _loadCategories() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final rows = await widget.api.categories(widget.auth.token!);
      if (!mounted) return;
      setState(() {
        _categories = rows;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load categories.';
      });
    }
  }

  Future<void> _addPhoto() async {
    if (_photoCount >= _maxPhotos) return;
    final file = await pickPhoto(context, _picker);
    if (file == null || !mounted) return;
    setState(() {
      _photos.add(file);
      _noReceipt = false;
      _error = null;
    });
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _date.isAfter(now) ? now : _date,
      firstDate: DateTime(now.year - 1),
      lastDate: now,
    );
    if (picked != null) setState(() => _date = picked);
  }

  String? _validate() {
    if (_categoryId == null) return 'Choose a category.';
    if (_title.text.trim().isEmpty) return 'Give the expense a title.';
    final amount = double.tryParse(_amount.text.trim());
    if (amount == null || amount <= 0) return 'Enter an amount above 0.';
    if (_photoCount == 0) {
      if (!_noReceipt) return 'Add a receipt photo, or switch on "No receipt available".';
      if (_noReceiptReason.text.trim().isEmpty) return 'Say why there is no receipt.';
    }
    return null;
  }

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    final problem = _validate();
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    final noReceipt = _photoCount == 0 && _noReceipt;
    final fields = <String, String>{
      'expense_category_id': '$_categoryId',
      'title': _title.text.trim(),
      'amount': _amount.text.trim(),
      'expense_date': _isoDate(_date),
      'vendor_name': _vendor.text.trim(),
      'description': _description.text.trim(),
      'no_receipt': noReceipt ? '1' : '0',
      if (noReceipt) 'no_receipt_reason': _noReceiptReason.text.trim(),
    };
    try {
      final token = widget.auth.token!;
      if (_editing) {
        await widget.api.update(token: token, id: widget.existing!['id'] as int, fields: fields, photos: _photos);
      } else {
        await widget.api.create(token: token, fields: fields, photos: _photos);
      }
      if (!mounted) return;
      Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = e is ApiException ? e.message : 'Could not save. Try again.';
      });
    }
  }

  Future<bool> _confirmDiscard() async {
    final discard = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Discard this expense?'),
        content: const Text('What you entered will be lost.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep editing')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            style: TextButton.styleFrom(foregroundColor: NirmaanColors.danger),
            child: const Text('Discard'),
          ),
        ],
      ),
    );
    return discard ?? false;
  }

  Future<void> _onBack() async {
    if (_saving) return;
    if (_editing || !_dirty || await _confirmDiscard()) {
      if (mounted) Navigator.pop(context, false);
    }
  }

  bool get _dirty => _title.text.trim().isNotEmpty || _amount.text.trim().isNotEmpty || _photos.isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final rejected = widget.existing?['status'] == 'rejected';
    final reason = '${widget.existing?['rejection_reason'] ?? ''}';

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _onBack();
      },
      child: Scaffold(
        appBar: AppBar(title: Text(_editing ? 'Edit expense' : 'Add expense')),
        body: _loading
            ? const Padding(padding: EdgeInsets.all(20), child: SkeletonList(count: 4, itemHeight: 56))
            : _categories.isEmpty
            ? ListView(
                padding: const EdgeInsets.all(20),
                children: [
                  StateMessage.error(
                    message: _error ?? 'No expense categories available.',
                    onAction: _loadCategories,
                  ),
                ],
              )
            : ListView(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
                keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
                children: [
                  if (rejected && reason.isNotEmpty) ...[
                    RejectionNote(reason: reason),
                    const SizedBox(height: 8),
                    Text(
                      'Fix what was wrong and save. It goes back to Accounts for checking.',
                      style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
                    ),
                    const SizedBox(height: 16),
                  ],
                  const SectionEyebrow('What was it for'),
                  const SizedBox(height: 8),
                  DropdownButtonFormField<int>(
                    initialValue: _categories.any((c) => c['id'] == _categoryId) ? _categoryId : null,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Category'),
                    hint: Text('Select', style: TextStyle(color: NirmaanColors.muted)),
                    dropdownColor: NirmaanColors.surface,
                    items: [
                      for (final c in _categories)
                        DropdownMenuItem<int>(value: c['id'] as int, child: Text('${c['name']}')),
                    ],
                    onChanged: _saving ? null : (v) => setState(() => _categoryId = v),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _title,
                    maxLength: 160,
                    textCapitalization: TextCapitalization.sentences,
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(labelText: 'Title', counterText: ''),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _description,
                    minLines: 2,
                    maxLines: 5,
                    maxLength: 5000,
                    textCapitalization: TextCapitalization.sentences,
                    decoration: const InputDecoration(
                      labelText: 'Details (optional)',
                      hintText: 'What was bought or paid for, and why',
                      counterText: '',
                    ),
                  ),
                  const SizedBox(height: 22),
                  const SectionEyebrow('Amount'),
                  const SizedBox(height: 8),
                  TextField(
                    controller: _amount,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(labelText: 'Amount paid', prefixText: '₹ '),
                  ),
                  const SizedBox(height: 12),
                  InkWell(
                    onTap: _saving ? null : _pickDate,
                    borderRadius: BorderRadius.circular(NirmaanRadius.md),
                    child: InputDecorator(
                      decoration: const InputDecoration(
                        labelText: 'Date of expense',
                        suffixIcon: Icon(Icons.calendar_today_outlined, size: 18),
                      ),
                      child: Text(expenseDateLabel(_date)),
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _vendor,
                    maxLength: 160,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(labelText: 'Paid to (optional)', counterText: ''),
                  ),
                  const SizedBox(height: 22),
                  const SectionEyebrow('Receipt'),
                  const SizedBox(height: 8),
                  PhotoStrip(
                    existing: [for (final r in _existingReceipts) '${(r as Map)['url']}'],
                    photos: _photos,
                    canAdd: _photoCount < _maxPhotos && !_saving,
                    onAdd: _addPhoto,
                    onRemove: _saving ? null : (i) => setState(() => _photos.removeAt(i)),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    _editing
                        ? 'Photos already sent stay on the record. You can add more (up to $_maxPhotos).'
                        : 'Up to $_maxPhotos photos of the bill, slip or the item.',
                    style: TextStyle(color: NirmaanColors.faint, fontSize: 12),
                  ),
                  if (_photoCount == 0) ...[
                    const SizedBox(height: 10),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      value: _noReceipt,
                      onChanged: _saving ? null : (v) => setState(() => _noReceipt = v),
                      title: const Text('No receipt available'),
                      subtitle: const Text('For cash paid where nobody gave a bill'),
                      activeThumbColor: NirmaanColors.accent,
                    ),
                    if (_noReceipt)
                      TextField(
                        controller: _noReceiptReason,
                        maxLength: 255,
                        textCapitalization: TextCapitalization.sentences,
                        decoration: const InputDecoration(labelText: 'Why is there no receipt?', counterText: ''),
                      ),
                  ],
                ],
              ),
        bottomNavigationBar: _loading || _categories.isEmpty
            ? null
            : DecoratedBox(
                decoration: BoxDecoration(
                  color: NirmaanColors.bg,
                  border: Border(top: BorderSide(color: NirmaanColors.border)),
                ),
                child: SafeArea(
                  top: false,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 12, 20, 12),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (_error != null) ErrorBanner(message: _error!),
                        LoadingButton(
                          label: rejected
                              ? 'Save and resubmit'
                              : _editing
                              ? 'Save changes'
                              : 'Send to Accounts',
                          loading: _saving,
                          onPressed: _save,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
      ),
    );
  }
}

String _isoDate(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
