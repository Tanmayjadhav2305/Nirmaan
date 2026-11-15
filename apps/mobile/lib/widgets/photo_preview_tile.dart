import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../theme/nirmaan_theme.dart';

class PhotoPreviewTile extends StatefulWidget {
  const PhotoPreviewTile({
    super.key,
    required this.label,
    this.file,
    this.url,
    this.onPick,
    this.onClear,
    this.height = 148,
  });

  final String label;
  final XFile? file;
  final String? url;
  final VoidCallback? onPick;
  final VoidCallback? onClear;
  final double height;

  @override
  State<PhotoPreviewTile> createState() => _PhotoPreviewTileState();
}

class _PhotoPreviewTileState extends State<PhotoPreviewTile> {
  Uint8List? _bytes;

  @override
  void initState() {
    super.initState();
    _loadBytes();
  }

  @override
  void didUpdateWidget(covariant PhotoPreviewTile oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.file?.path != widget.file?.path) {
      _loadBytes();
    }
  }

  Future<void> _loadBytes() async {
    if (widget.file == null) {
      setState(() => _bytes = null);
      return;
    }
    final bytes = await widget.file!.readAsBytes();
    if (!mounted) return;
    setState(() => _bytes = bytes);
  }

  bool get _hasImage => _bytes != null || (widget.url != null && widget.url!.isNotEmpty);

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(widget.label, style: const TextStyle(color: NirmaanColors.muted, fontSize: 13)),
        const SizedBox(height: 8),
        Material(
          color: NirmaanColors.surface,
          borderRadius: BorderRadius.circular(12),
          child: InkWell(
            onTap: widget.onPick,
            borderRadius: BorderRadius.circular(12),
            child: Ink(
              height: widget.height,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: NirmaanColors.border),
              ),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    if (_bytes != null)
                      Image.memory(_bytes!, fit: BoxFit.cover)
                    else if (widget.url != null && widget.url!.isNotEmpty)
                      Image.network(
                        widget.url!,
                        fit: BoxFit.cover,
                        errorBuilder: (context, error, stackTrace) => const _EmptyPhoto(),
                      )
                    else
                      const _EmptyPhoto(),
                    if (_hasImage && widget.onClear != null)
                      Positioned(
                        top: 8,
                        right: 8,
                        child: Material(
                          color: Colors.black54,
                          borderRadius: BorderRadius.circular(20),
                          child: InkWell(
                            onTap: widget.onClear,
                            borderRadius: BorderRadius.circular(20),
                            child: const Padding(
                              padding: EdgeInsets.all(6),
                              child: Icon(Icons.close, size: 16, color: Colors.white),
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _EmptyPhoto extends StatelessWidget {
  const _EmptyPhoto();

  @override
  Widget build(BuildContext context) {
    return const ColoredBox(
      color: NirmaanColors.bgElevated,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(Icons.add_a_photo_outlined, color: NirmaanColors.muted),
          SizedBox(height: 8),
          Text('Tap to add photo', style: TextStyle(color: NirmaanColors.muted, fontSize: 13)),
        ],
      ),
    );
  }
}
