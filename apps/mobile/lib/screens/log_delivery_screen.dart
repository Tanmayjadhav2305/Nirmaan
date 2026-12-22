import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../api/api_client.dart';
import '../api/delivery_api.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/error_banner.dart';
import '../widgets/loading_button.dart';
import '../widgets/photo_strip.dart';
import '../widgets/ui.dart';

int? _asInt(dynamic value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse('$value');
}

class _MaterialLine {
  _MaterialLine() : qty = TextEditingController();

  int? materialId;
  String unit = 'brass';
  final TextEditingController qty;

  void dispose() => qty.dispose();
}

/// Most photos of one kind (challan or material) on a delivery; the server enforces the same.
const _maxPhotos = 8;

class LogDeliveryScreen extends StatefulWidget {
  const LogDeliveryScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<LogDeliveryScreen> createState() => _LogDeliveryScreenState();
}

class _LogDeliveryScreenState extends State<LogDeliveryScreen> {
  late final DeliveryApi _api;
  final _picker = ImagePicker();
  final _vehicle = TextEditingController();
  final _challan = TextEditingController();
  final _remarks = TextEditingController();

  DeliveryMasters? _masters;
  bool _loadingMasters = true;
  bool _submitting = false;
  String? _error;

  late int? _projectId;
  int? _supplierId;
  int? _unloadId;
  final List<_MaterialLine> _lines = [_MaterialLine()];
  final List<XFile> _materialPhotos = [];
  final List<XFile> _challanPhotos = [];
  int _step = 0; // 0 form, 1 photos, 2 success

  /// Set after a successful save so a retry does not create a second delivery.
  Map<String, dynamic>? _saved;

  List<Map<String, dynamic>> get _projects => widget.auth.user?.projects ?? const [];

  String get _projectName {
    for (final p in _projects) {
      if (_asInt(p['id']) == _projectId) {
        final name = '${p['name'] ?? 'Project'}';
        final building = '${p['building_number'] ?? ''}'.trim();
        final address = '${p['address'] ?? ''}'.trim();
        final meta = [
          if (building.isNotEmpty) 'Bldg $building',
          if (address.isNotEmpty) address,
        ].join(' · ');
        return meta.isEmpty ? name : '$name · $meta';
      }
    }
    return 'No project';
  }

  bool get _isDirty =>
      _supplierId != null ||
      _materialPhotos.isNotEmpty ||
      _challanPhotos.isNotEmpty ||
      _vehicle.text.trim().isNotEmpty ||
      _challan.text.trim().isNotEmpty ||
      _lines.any((l) => l.materialId != null || l.qty.text.trim().isNotEmpty);

  @override
  void initState() {
    super.initState();
    _projectId = widget.auth.activeProjectId ?? widget.auth.user?.primaryProjectId;
    _api = DeliveryApi(projectId: _projectId);
    _loadMasters();
  }

  @override
  void dispose() {
    _vehicle.dispose();
    _challan.dispose();
    _remarks.dispose();
    for (final line in _lines) {
      line.dispose();
    }
    super.dispose();
  }

  Future<void> _onProjectChanged(int? id) async {
    if (id == null || id == _projectId) return;
    setState(() {
      _projectId = id;
      _unloadId = null;
      _supplierId = null;
      for (final line in _lines) {
        line.materialId = null;
        line.qty.clear();
      }
      _masters = null;
      _error = null;
    });
    _api.setProject(id);
    await widget.auth.setActiveProject(id);
    await _loadMasters(force: true);
  }

  Future<void> _loadMasters({bool force = false}) async {
    if (_projectId == null) {
      setState(() {
        _loadingMasters = false;
        _error = 'No project assigned.';
      });
      return;
    }
    setState(() {
      _loadingMasters = true;
      _error = null;
    });
    try {
      final masters = await _api.masters(widget.auth.token!, force: force);
      if (!mounted) return;
      setState(() {
        _masters = masters;
        _loadingMasters = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.message;
        _loadingMasters = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not load suppliers and materials for this project.';
        _loadingMasters = false;
      });
    }
  }

  Future<void> _pick(bool material) async {
    final list = material ? _materialPhotos : _challanPhotos;
    if (list.length >= _maxPhotos) return;
    final file = await pickPhoto(context, _picker);
    if (file == null || !mounted) return;
    setState(() {
      list.add(file);
    });
  }

  String? _remainingHint(_MaterialLine line) {
    if (_masters == null || line.materialId == null) return null;
    Map<String, dynamic>? plan;
    for (final p in _masters!.plans) {
      if (_asInt(p['material_id']) == line.materialId) {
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
    return '$qtyLabel ${line.unit} still to come on this order.';
  }

  String? _validateForm() {
    if (_projectId == null) return 'Select a project.';
    if (_supplierId == null) return 'Select a supplier.';
    if (_lines.isEmpty) return 'Add at least one material.';
    final seen = <int>{};
    for (var i = 0; i < _lines.length; i++) {
      final line = _lines[i];
      if (line.materialId == null || line.qty.text.trim().isEmpty) {
        return 'Fill material and quantity on line ${i + 1}.';
      }
      final qty = double.tryParse(line.qty.text.trim());
      if (qty == null || qty <= 0) {
        return 'Quantity on line ${i + 1} must be greater than 0.';
      }
      if (!seen.add(line.materialId!)) {
        return 'Same material appears twice — combine quantities or remove a line.';
      }
    }
    return null;
  }

  void _addLine() {
    setState(() {
      _lines.add(_MaterialLine());
      _error = null;
    });
  }

  void _removeLine(int index) {
    if (_lines.length <= 1) return;
    setState(() {
      _lines.removeAt(index).dispose();
      _error = null;
    });
  }

  void _goToPhotos() {
    FocusScope.of(context).unfocus();
    final err = _validateForm();
    setState(() {
      _error = err;
      if (err == null) _step = 1;
    });
  }

  Future<void> _submit() async {
    final formError = _validateForm();
    if (formError != null) {
      setState(() => _error = formError);
      return;
    }
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      if (_saved == null) {
        final fields = <String, String>{
          'supplier_id': '$_supplierId',
          if (_vehicle.text.trim().isNotEmpty) 'vehicle_no': _vehicle.text.trim(),
          if (_challan.text.trim().isNotEmpty) 'challan_no': _challan.text.trim(),
          if (_remarks.text.trim().isNotEmpty) 'remarks': _remarks.text.trim(),
          if (_unloadId != null) 'unload_location_id': '$_unloadId',
          'gps_inside_boundary': '1',
        };
        for (var i = 0; i < _lines.length; i++) {
          final line = _lines[i];
          fields['lines[$i][material_id]'] = '${line.materialId}';
          fields['lines[$i][quantity]'] = line.qty.text.trim();
          fields['lines[$i][unit]'] = line.unit;
        }
        _saved = await _api.create(
          token: widget.auth.token!,
          fields: fields,
          materialPhotos: _materialPhotos,
          challanPhotos: _challanPhotos,
        );
      }
      if (!mounted) return;
      setState(() {
        _step = 2;
        _submitting = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e is ApiException ? e.message : 'Upload failed. Try again.';
        _submitting = false;
      });
    }
  }

  Future<bool> _confirmDiscard() async {
    final discard = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Discard this delivery?'),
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
    if (_submitting) return;
    if (_step == 2) {
      Navigator.pop(context, true);
      return;
    }
    if (_step == 1 && _saved == null) {
      setState(() {
        _step = 0;
        _error = null;
      });
      return;
    }
    if (_saved != null) {
      // Something is already on the server; leaving must refresh the home lists.
      Navigator.pop(context, true);
      return;
    }
    if (!_isDirty || await _confirmDiscard()) {
      if (mounted) Navigator.pop(context, false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final title = _step == 2
        ? 'Delivery logged'
        : _step == 1
        ? 'Photos'
        : 'Log delivery';

    final Widget body;
    if (_loadingMasters && _masters == null) {
      body = const Padding(
        padding: EdgeInsets.all(20),
        child: Column(
          children: [
            SkeletonBox(height: 110),
            SizedBox(height: 16),
            SkeletonBox(height: 56),
            SizedBox(height: 16),
            SkeletonBox(height: 150),
          ],
        ),
      );
    } else if (_step == 2) {
      body = _SuccessView(
        result: _saved!,
        projectName: _projectName,
      );
    } else if (_step == 1) {
      body = _PhotosStep(
        projectName: _projectName,
        lineCount: _lines.length,
        materialPhotos: _materialPhotos,
        challanPhotos: _challanPhotos,
        maxPhotos: _maxPhotos,
        onPickMaterial: _submitting ? null : () => _pick(true),
        onPickChallan: _submitting ? null : () => _pick(false),
        onRemoveMaterial: _submitting ? null : (i) => setState(() => _materialPhotos.removeAt(i)),
        onRemoveChallan: _submitting ? null : (i) => setState(() => _challanPhotos.removeAt(i)),
      );
    } else {
      body = _FormStep(
        projects: _projects,
        projectId: _projectId,
        projectName: _projectName,
        masters: _masters,
        loadingMasters: _loadingMasters,
        supplierId: _supplierId,
        unloadId: _unloadId,
        lines: _lines,
        vehicle: _vehicle,
        challan: _challan,
        remarks: _remarks,
        remainingHint: _remainingHint,
        onRetryMasters: () => _loadMasters(force: true),
        onProject: (id) => _onProjectChanged(id),
        onSupplier: (v) => setState(() => _supplierId = v),
        onUnload: (v) => setState(() => _unloadId = v),
        onLineChanged: () => setState(() {}),
        onAddLine: _addLine,
        onRemoveLine: _removeLine,
      );
    }

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _onBack();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(title),
          leading: IconButton(icon: const Icon(Icons.arrow_back), tooltip: 'Back', onPressed: _onBack),
        ),
        body: body,
        bottomNavigationBar: _bottomBar(),
      ),
    );
  }

  Widget? _bottomBar() {
    if (_loadingMasters && _masters == null) return null;
    final Widget action;
    if (_step == 2) {
      action = ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Done'));
    } else if (_step == 1) {
      action = Row(
        children: [
          if (_saved == null) ...[
            Expanded(
              child: OutlinedButton(onPressed: _submitting ? null : _onBack, child: const Text('Back')),
            ),
            const SizedBox(width: 12),
          ],
          Expanded(
            flex: 2,
            child: LoadingButton(
              label: 'Submit delivery',
              loading: _submitting,
              onPressed: _submit,
            ),
          ),
        ],
      );
    } else {
      action = ElevatedButton(
        onPressed: (_masters == null || _loadingMasters) ? null : _goToPhotos,
        child: const Text('Next: photos'),
      );
    }
    return _BottomBar(error: _step == 2 ? null : _error, child: action);
  }
}

class _BottomBar extends StatelessWidget {
  const _BottomBar({required this.child, this.error});

  final Widget child;
  final String? error;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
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
              if (error != null) ErrorBanner(message: error!),
              child,
            ],
          ),
        ),
      ),
    );
  }
}

class _FormStep extends StatelessWidget {
  const _FormStep({
    required this.projects,
    required this.projectId,
    required this.projectName,
    required this.masters,
    required this.loadingMasters,
    required this.supplierId,
    required this.unloadId,
    required this.lines,
    required this.vehicle,
    required this.challan,
    required this.remarks,
    required this.remainingHint,
    required this.onRetryMasters,
    required this.onProject,
    required this.onSupplier,
    required this.onUnload,
    required this.onLineChanged,
    required this.onAddLine,
    required this.onRemoveLine,
  });

  final List<Map<String, dynamic>> projects;
  final int? projectId;
  final String projectName;
  final DeliveryMasters? masters;
  final bool loadingMasters;
  final int? supplierId;
  final int? unloadId;
  final List<_MaterialLine> lines;
  final TextEditingController vehicle;
  final TextEditingController challan;
  final TextEditingController remarks;
  final String? Function(_MaterialLine line) remainingHint;
  final VoidCallback onRetryMasters;
  final ValueChanged<int?> onProject;
  final ValueChanged<int?> onSupplier;
  final ValueChanged<int?> onUnload;
  final VoidCallback onLineChanged;
  final VoidCallback onAddLine;
  final ValueChanged<int> onRemoveLine;

  @override
  Widget build(BuildContext context) {
    final multiProject = projects.length > 1;
    final unloadItems = masters?.unloadLocations ?? const <Map<String, dynamic>>[];

    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      children: [
        const _StepHeader(step: 1, title: 'What came in'),
        const SizedBox(height: 16),

        _SectionCard(
          accent: true,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(color: NirmaanColors.accentDim, borderRadius: BorderRadius.circular(10)),
                    child: Icon(Icons.apartment_outlined, color: NirmaanColors.accent, size: 20),
                  ),
                  const SizedBox(width: 12),
                  const Expanded(
                    child: Text('Project', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              if (multiProject)
                _Dropdown(
                  label: 'Select project',
                  value: projectId,
                  items: projects
                      .map((p) => {'id': _asInt(p['id']), 'name': '${p['name'] ?? 'Project'}'})
                      .where((p) => p['id'] != null)
                      .toList(),
                  onChanged: onProject,
                )
              else
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
                  decoration: BoxDecoration(
                    color: NirmaanColors.bgElevated,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: NirmaanColors.border),
                  ),
                  child: Text(projectName, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
                ),
            ],
          ),
        ),
        const SizedBox(height: 20),

        if (loadingMasters)
          const SkeletonList(count: 3, itemHeight: 56)
        else if (masters == null)
          StateMessage.error(message: 'Suppliers and materials did not load.', onAction: onRetryMasters)
        else ...[
          const SectionEyebrow('Supplier'),
          const SizedBox(height: 8),
          _Dropdown(label: 'Supplier', value: supplierId, items: masters!.suppliers, onChanged: onSupplier),
          const SizedBox(height: 22),

          const SectionEyebrow('Materials on this challan'),
          const SizedBox(height: 10),
          ...List.generate(lines.length, (index) {
            final line = lines[index];
            final hint = remainingHint(line);
            return Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _SectionCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      children: [
                        Text(
                          'Material ${index + 1}',
                          style: TextStyle(color: NirmaanColors.muted, fontSize: 13, fontWeight: FontWeight.w600),
                        ),
                        const Spacer(),
                        if (lines.length > 1)
                          IconButton(
                            tooltip: 'Remove material',
                            visualDensity: VisualDensity.compact,
                            onPressed: () => onRemoveLine(index),
                            icon: const Icon(Icons.close, size: 20),
                            color: NirmaanColors.muted,
                          ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    _Dropdown(
                      label: 'Material',
                      value: line.materialId,
                      items: masters!.materials,
                      onChanged: (id) {
                        var nextUnit = line.unit;
                        for (final e in masters!.materials) {
                          if (_asInt(e['id']) == id) {
                            nextUnit = (e['default_unit'] as String?) ?? line.unit;
                            break;
                          }
                        }
                        line.materialId = id;
                        line.unit = nextUnit;
                        onLineChanged();
                      },
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: line.qty,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      textInputAction: TextInputAction.next,
                      decoration: InputDecoration(labelText: 'Quantity', suffixText: line.unit),
                    ),
                    if (hint != null) ...[
                      const SizedBox(height: 8),
                      Text(hint, style: TextStyle(color: NirmaanColors.accent, fontSize: 13)),
                    ],
                  ],
                ),
              ),
            );
          }),
          OutlinedButton.icon(
            onPressed: onAddLine,
            icon: const Icon(Icons.add, size: 20),
            label: const Text('Add another material'),
          ),
          const SizedBox(height: 22),

          const SectionEyebrow('Vehicle & challan'),
          const SizedBox(height: 8),
          TextField(
            controller: vehicle,
            textCapitalization: TextCapitalization.characters,
            textInputAction: TextInputAction.next,
            decoration: const InputDecoration(labelText: 'Vehicle no.'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: challan,
            textInputAction: TextInputAction.next,
            decoration: const InputDecoration(labelText: 'Challan / slip no.'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: remarks,
            maxLength: 500,
            minLines: 1,
            maxLines: 3,
            textCapitalization: TextCapitalization.sentences,
            decoration: const InputDecoration(labelText: 'Remarks (optional)', counterText: ''),
          ),

          if (unloadItems.isNotEmpty) ...[
            const SizedBox(height: 22),
            const SectionEyebrow('Unload spot (optional)'),
            const SizedBox(height: 8),
            _Dropdown(label: 'Unloaded at', value: unloadId, items: unloadItems, onChanged: onUnload),
          ],
        ],
      ],
    );
  }
}

class _StepHeader extends StatelessWidget {
  const _StepHeader({required this.step, required this.title});

  final int step;
  final String title;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        for (var i = 1; i <= 2; i++) ...[
          Expanded(
            child: Container(
              height: 4,
              decoration: BoxDecoration(
                color: i <= step ? NirmaanColors.accent : NirmaanColors.border,
                borderRadius: BorderRadius.circular(4),
              ),
            ),
          ),
          if (i < 2) const SizedBox(width: 6),
        ],
        const SizedBox(width: 12),
        Text('Step $step of 2 · $title', style: TextStyle(color: NirmaanColors.muted, fontSize: 13)),
      ],
    );
  }
}

class _SectionCard extends StatelessWidget {
  const _SectionCard({required this.child, this.accent = false});

  final Widget child;
  final bool accent;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: NirmaanColors.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: accent ? NirmaanColors.accent.withValues(alpha: 0.4) : NirmaanColors.border,
          width: accent ? 1.4 : 1,
        ),
      ),
      child: child,
    );
  }
}

class _PhotosStep extends StatelessWidget {
  const _PhotosStep({
    required this.projectName,
    required this.lineCount,
    required this.materialPhotos,
    required this.challanPhotos,
    required this.maxPhotos,
    required this.onPickMaterial,
    required this.onPickChallan,
    required this.onRemoveMaterial,
    required this.onRemoveChallan,
  });

  final String projectName;
  final int lineCount;
  final List<XFile> materialPhotos;
  final List<XFile> challanPhotos;
  final int maxPhotos;
  final VoidCallback? onPickMaterial;
  final VoidCallback? onPickChallan;
  final void Function(int index)? onRemoveMaterial;
  final void Function(int index)? onRemoveChallan;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
      children: [
        const _StepHeader(step: 2, title: 'Proof photos'),
        const SizedBox(height: 16),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          decoration: BoxDecoration(
            color: NirmaanColors.accentDim,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: NirmaanColors.accent.withValues(alpha: 0.3)),
          ),
          child: Row(
            children: [
              Icon(Icons.apartment_outlined, color: NirmaanColors.accent, size: 18),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Logging to $projectName',
                  style: TextStyle(color: NirmaanColors.accent, fontWeight: FontWeight.w600),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        Text(
          lineCount > 1
              ? 'Photos apply to all $lineCount materials on this challan.'
              : 'Take clear photos of the material and the signed slip. Add as many as you need.',
          style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
        ),
        const SizedBox(height: 18),
        _PhotoGroup(
          title: 'Challan / signed slip',
          hint: 'A long challan or several slips? Add a photo of each page.',
          photos: challanPhotos,
          maxPhotos: maxPhotos,
          onAdd: onPickChallan,
          onRemove: onRemoveChallan,
        ),
        const SizedBox(height: 22),
        _PhotoGroup(
          title: 'Material photos',
          hint: 'Show the load, the stack or the vehicle.',
          photos: materialPhotos,
          maxPhotos: maxPhotos,
          onAdd: onPickMaterial,
          onRemove: onRemoveMaterial,
        ),
      ],
    );
  }
}

class _PhotoGroup extends StatelessWidget {
  const _PhotoGroup({
    required this.title,
    required this.hint,
    required this.photos,
    required this.maxPhotos,
    required this.onAdd,
    required this.onRemove,
  });

  final String title;
  final String hint;
  final List<XFile> photos;
  final int maxPhotos;
  final VoidCallback? onAdd;
  final void Function(int index)? onRemove;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(child: SectionEyebrow(title)),
            Text('${photos.length} / $maxPhotos', style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
          ],
        ),
        const SizedBox(height: 8),
        PhotoStrip(photos: photos, canAdd: photos.length < maxPhotos, onAdd: onAdd, onRemove: onRemove),
        const SizedBox(height: 6),
        Text(hint, style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
      ],
    );
  }
}

class _SuccessView extends StatelessWidget {
  const _SuccessView({required this.result, required this.projectName});

  final Map<String, dynamic> result;
  final String projectName;

  @override
  Widget build(BuildContext context) {
    final data = Map<String, dynamic>.from(result['data'] as Map);
    final lines = (data['lines'] as List<dynamic>? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    return ListView(
      padding: const EdgeInsets.fromLTRB(24, 32, 24, 24),
      children: [
        Center(
          child: Container(
            width: 72,
            height: 72,
            decoration: BoxDecoration(color: NirmaanColors.accentDim, shape: BoxShape.circle),
            child: Icon(Icons.check_rounded, color: NirmaanColors.accent, size: 40),
          ),
        ),
        const SizedBox(height: 16),
        Text(
          '${data['number']} saved',
          textAlign: TextAlign.center,
          style: Theme.of(context).textTheme.headlineSmall,
        ),
        const SizedBox(height: 6),
        Text(
          'On $projectName · Accounts can see it now.',
          textAlign: TextAlign.center,
          style: TextStyle(color: NirmaanColors.muted),
        ),
        const SizedBox(height: 24),
        _SectionCard(
          child: Column(
            children: [
              _Info('Supplier', '${data['supplier']?['name'] ?? '—'}'),
              _Info('Vehicle', '${data['vehicle_no'] ?? '—'}'),
              _Info('Challan', '${data['challan_no'] ?? '—'}'),
              const Divider(height: 20),
              if (lines.isEmpty)
                _Info(
                  '${data['material']?['name'] ?? 'Material'}',
                  '${data['quantity']} ${data['unit']}',
                )
              else
                ...lines.map((line) {
                  final material = line['material'] as Map?;
                  return _Info(
                    '${material?['name'] ?? 'Material'}',
                    '${line['quantity']} ${line['unit']}',
                  );
                }),
            ],
          ),
        ),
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
            width: 90,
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

class _Dropdown extends StatelessWidget {
  const _Dropdown({required this.label, required this.value, required this.items, required this.onChanged});

  final String label;
  final int? value;
  final List<Map<String, dynamic>> items;
  final ValueChanged<int?> onChanged;

  @override
  Widget build(BuildContext context) {
    final options = <DropdownMenuItem<int>>[];
    final ids = <int>{};
    for (final e in items) {
      final id = _asInt(e['id']);
      if (id == null || !ids.add(id)) continue;
      options.add(
        DropdownMenuItem<int>(
          value: id,
          child: Text('${e['name'] ?? ''}', overflow: TextOverflow.ellipsis),
        ),
      );
    }
    final safeValue = value != null && ids.contains(value) ? value : null;

    return DropdownButtonFormField<int>(
      // Re-key on external changes (e.g. project switch clears the selection).
      key: ValueKey('$label-$safeValue-${ids.length}'),
      initialValue: safeValue,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: label,
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      ),
      hint: Text('Select', style: TextStyle(color: NirmaanColors.muted)),
      dropdownColor: NirmaanColors.surface,
      borderRadius: BorderRadius.circular(NirmaanRadius.md),
      menuMaxHeight: 360,
      items: options,
      onChanged: onChanged,
    );
  }
}
