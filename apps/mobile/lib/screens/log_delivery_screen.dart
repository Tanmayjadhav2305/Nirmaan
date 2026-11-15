import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/delivery_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/photo_preview_tile.dart';

class LogDeliveryScreen extends StatefulWidget {
  const LogDeliveryScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<LogDeliveryScreen> createState() => _LogDeliveryScreenState();
}

class _LogDeliveryScreenState extends State<LogDeliveryScreen> {
  late final DeliveryApi _api;
  final _picker = ImagePicker();
  final _qty = TextEditingController();
  final _vehicle = TextEditingController();
  final _challan = TextEditingController();

  DeliveryMasters? _masters;
  bool _loadingMasters = true;
  bool _submitting = false;
  String? _error;

  int? _supplierId;
  int? _materialId;
  int? _unloadId;
  String _unit = 'brass';
  XFile? _materialPhoto;
  XFile? _challanPhoto;
  int _step = 0; // 0 form, 1 photos, 2 success
  Map<String, dynamic>? _result;

  @override
  void initState() {
    super.initState();
    _api = DeliveryApi(projectId: widget.auth.user?.primaryProjectId);
    _loadMasters();
  }

  @override
  void dispose() {
    _qty.dispose();
    _vehicle.dispose();
    _challan.dispose();
    super.dispose();
  }

  Future<void> _loadMasters() async {
    setState(() {
      _loadingMasters = true;
      _error = null;
    });
    try {
      final masters = await _api.masters(widget.auth.token!);
      setState(() {
        _masters = masters;
        _loadingMasters = false;
      });
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _loadingMasters = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not load suppliers/materials.';
        _loadingMasters = false;
      });
    }
  }

  Future<void> _pick(bool material) async {
    final file = await _picker.pickImage(
      source: ImageSource.gallery,
      maxWidth: 1600,
      maxHeight: 1600,
      imageQuality: 72,
    );
    if (file == null) return;
    setState(() {
      if (material) {
        _materialPhoto = file;
      } else {
        _challanPhoto = file;
      }
    });
  }

  String? _remainingHint() {
    if (_masters == null || _materialId == null) return null;
    Map<String, dynamic>? plan;
    for (final p in _masters!.plans) {
      if (p['material_id'] == _materialId) {
        plan = p;
        break;
      }
    }
    if (plan == null) return null;
    final planned = (plan['planned_qty'] as num).toDouble();
    final received = (plan['received_qty'] as num).toDouble();
    final left = planned - received;
    if (left <= 0) return 'Order quantity already met or exceeded.';
    final qtyLabel = left == left.roundToDouble() ? left.toStringAsFixed(0) : left.toStringAsFixed(1);
    return '$qtyLabel $_unit still to come on this order.';
  }

  Future<void> _submit() async {
    if (_supplierId == null || _materialId == null || _qty.text.trim().isEmpty) {
      setState(() => _error = 'Supplier, material and quantity are required.');
      return;
    }
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      final data = await _api.create(
        token: widget.auth.token!,
        fields: {
          'supplier_id': '$_supplierId',
          'material_id': '$_materialId',
          'quantity': _qty.text.trim(),
          'unit': _unit,
          if (_vehicle.text.trim().isNotEmpty) 'vehicle_no': _vehicle.text.trim(),
          if (_challan.text.trim().isNotEmpty) 'challan_no': _challan.text.trim(),
          if (_unloadId != null) 'unload_location_id': '$_unloadId',
          'gps_inside_boundary': '1',
        },
        materialPhoto: _materialPhoto,
        challanPhoto: _challanPhoto,
      );
      setState(() {
        _result = data;
        _step = 2;
        _submitting = false;
      });
    } on ApiException catch (e) {
      setState(() {
        _error = e.message;
        _submitting = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Upload failed. Check API and try again.';
        _submitting = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_step == 2 ? 'Delivery logged' : _step == 1 ? 'Photos' : 'Log delivery'),
      ),
      body: _loadingMasters
          ? const Center(child: CircularProgressIndicator())
          : _step == 2
              ? _SuccessView(result: _result!, onDone: () => Navigator.pop(context, true))
              : _step == 1
                  ? _PhotosStep(
                      materialPhoto: _materialPhoto,
                      challanPhoto: _challanPhoto,
                      submitting: _submitting,
                      error: _error,
                      onPickMaterial: () => _pick(true),
                      onPickChallan: () => _pick(false),
                      onClearMaterial: () => setState(() => _materialPhoto = null),
                      onClearChallan: () => setState(() => _challanPhoto = null),
                      onBack: () => setState(() => _step = 0),
                      onSubmit: _submit,
                    )
                  : _FormStep(
                      masters: _masters!,
                      supplierId: _supplierId,
                      materialId: _materialId,
                      unloadId: _unloadId,
                      unit: _unit,
                      qty: _qty,
                      vehicle: _vehicle,
                      challan: _challan,
                      hint: _remainingHint(),
                      error: _error,
                      onSupplier: (v) => setState(() => _supplierId = v),
                      onMaterial: (v, unit) => setState(() {
                        _materialId = v;
                        _unit = unit;
                      }),
                      onUnload: (v) => setState(() => _unloadId = v),
                      onNext: () {
                        if (_supplierId == null || _materialId == null || _qty.text.trim().isEmpty) {
                          setState(() => _error = 'Fill supplier, material and quantity.');
                          return;
                        }
                        setState(() {
                          _error = null;
                          _step = 1;
                        });
                      },
                    ),
    );
  }
}

class _FormStep extends StatelessWidget {
  const _FormStep({
    required this.masters,
    required this.supplierId,
    required this.materialId,
    required this.unloadId,
    required this.unit,
    required this.qty,
    required this.vehicle,
    required this.challan,
    required this.hint,
    required this.error,
    required this.onSupplier,
    required this.onMaterial,
    required this.onUnload,
    required this.onNext,
  });

  final DeliveryMasters masters;
  final int? supplierId;
  final int? materialId;
  final int? unloadId;
  final String unit;
  final TextEditingController qty;
  final TextEditingController vehicle;
  final TextEditingController challan;
  final String? hint;
  final String? error;
  final ValueChanged<int?> onSupplier;
  final void Function(int?, String) onMaterial;
  final ValueChanged<int?> onUnload;
  final VoidCallback onNext;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        const Text('Step 1 of 2 · What came in', style: TextStyle(color: NirmaanColors.muted)),
        const SizedBox(height: 16),
        _Dropdown(
          label: 'Supplier',
          value: supplierId,
          items: masters.suppliers,
          onChanged: onSupplier,
        ),
        const SizedBox(height: 12),
        _Dropdown(
          label: 'Material',
          value: materialId,
          items: masters.materials,
          onChanged: (id) {
            String nextUnit = unit;
            for (final e in masters.materials) {
              if (e['id'] == id) {
                nextUnit = (e['default_unit'] as String?) ?? unit;
                break;
              }
            }
            onMaterial(id, nextUnit);
          },
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: qty,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: 'Quantity ($unit)'),
              ),
            ),
          ],
        ),
        if (hint != null) ...[
          const SizedBox(height: 8),
          Text(hint!, style: const TextStyle(color: NirmaanColors.accent, fontSize: 13)),
        ],
        const SizedBox(height: 12),
        TextField(controller: vehicle, decoration: const InputDecoration(labelText: 'Vehicle no.')),
        const SizedBox(height: 12),
        TextField(controller: challan, decoration: const InputDecoration(labelText: 'Challan / slip no.')),
        const SizedBox(height: 12),
        _Dropdown(
          label: 'Unloaded at',
          value: unloadId,
          items: masters.unloadLocations,
          onChanged: onUnload,
        ),
        if (error != null) ErrorBanner(message: error!),
        const SizedBox(height: 24),
        ElevatedButton(onPressed: onNext, child: const Text('Next: photos')),
      ],
    );
  }
}

class _PhotosStep extends StatelessWidget {
  const _PhotosStep({
    required this.materialPhoto,
    required this.challanPhoto,
    required this.submitting,
    required this.error,
    required this.onPickMaterial,
    required this.onPickChallan,
    required this.onClearMaterial,
    required this.onClearChallan,
    required this.onBack,
    required this.onSubmit,
  });

  final XFile? materialPhoto;
  final XFile? challanPhoto;
  final bool submitting;
  final String? error;
  final VoidCallback onPickMaterial;
  final VoidCallback onPickChallan;
  final VoidCallback onClearMaterial;
  final VoidCallback onClearChallan;
  final VoidCallback onBack;
  final VoidCallback onSubmit;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        const Text('Step 2 of 2 · Proof photos', style: TextStyle(color: NirmaanColors.muted)),
        const SizedBox(height: 8),
        const Text(
          'Add clear photos. You will see a preview before submit.',
          style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
        ),
        const SizedBox(height: 16),
        PhotoPreviewTile(
          label: 'Material photo',
          file: materialPhoto,
          onPick: onPickMaterial,
          onClear: materialPhoto == null ? null : onClearMaterial,
        ),
        const SizedBox(height: 16),
        PhotoPreviewTile(
          label: 'Signed receipt slip',
          file: challanPhoto,
          onPick: onPickChallan,
          onClear: challanPhoto == null ? null : onClearChallan,
        ),
        if (error != null) ...[
          const SizedBox(height: 12),
          ErrorBanner(message: error!),
        ],
        const SizedBox(height: 24),
        LoadingButton(
          label: 'Submit delivery',
          loading: submitting,
          onPressed: onSubmit,
        ),
        TextButton(onPressed: submitting ? null : onBack, child: const Text('Back')),
      ],
    );
  }
}

class _SuccessView extends StatelessWidget {
  const _SuccessView({required this.result, required this.onDone});

  final Map<String, dynamic> result;
  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    final data = Map<String, dynamic>.from(result['data'] as Map);
    final progress = result['progress'] as Map<String, dynamic>?;
    return Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SizedBox(height: 24),
          const Icon(Icons.check_circle, color: NirmaanColors.accent, size: 64),
          const SizedBox(height: 16),
          Text(
            '${data['number']} saved',
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 8),
          const Text(
            'Accounts can see it now.',
            textAlign: TextAlign.center,
            style: TextStyle(color: NirmaanColors.muted),
          ),
          const SizedBox(height: 24),
          _Info('Material', '${data['material']?['name'] ?? ''} · ${data['quantity']} ${data['unit']}'),
          _Info('Supplier', '${data['supplier']?['name'] ?? ''}'),
          _Info('Vehicle', '${data['vehicle_no'] ?? '—'}'),
          if (progress != null)
            _Info(
              'Progress',
              '${progress['received']} / ${progress['planned'] ?? '—'} ${progress['unit']}',
            ),
          const Spacer(),
          ElevatedButton(onPressed: onDone, child: const Text('Done')),
        ],
      ),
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
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        children: [
          SizedBox(width: 90, child: Text(label, style: const TextStyle(color: NirmaanColors.muted))),
          Expanded(child: Text(value, style: const TextStyle(fontWeight: FontWeight.w600))),
        ],
      ),
    );
  }
}

class _Dropdown extends StatelessWidget {
  const _Dropdown({
    required this.label,
    required this.value,
    required this.items,
    required this.onChanged,
  });

  final String label;
  final int? value;
  final List<Map<String, dynamic>> items;
  final ValueChanged<int?> onChanged;

  @override
  Widget build(BuildContext context) {
    return InputDecorator(
      decoration: InputDecoration(labelText: label),
      child: DropdownButtonHideUnderline(
        child: DropdownButton<int>(
          isExpanded: true,
          value: value,
          hint: const Text('Select', style: TextStyle(color: NirmaanColors.muted)),
          dropdownColor: NirmaanColors.surface,
          items: items
              .map(
                (e) => DropdownMenuItem<int>(
                  value: e['id'] as int,
                  child: Text(e['name'] as String),
                ),
              )
              .toList(),
          onChanged: onChanged,
        ),
      ),
    );
  }
}
