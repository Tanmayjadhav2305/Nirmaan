import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../screens/expense_widgets.dart' show ReceiptThumb;
import '../theme/nirmaan_theme.dart';

/// A row of photo thumbnails with an "Add photo" tile at the end, for places where
/// several photos can be attached (challan, material, receipts, proof of work).
///
/// [existing] are photos already on the server (read-only), [photos] are new local ones.
class PhotoStrip extends StatelessWidget {
  const PhotoStrip({
    super.key,
    required this.photos,
    required this.onAdd,
    required this.onRemove,
    this.existing = const [],
    this.canAdd = true,
    this.addLabel = 'Add photo',
  });

  final List<XFile> photos;
  final List<String> existing;
  final bool canAdd;
  final String addLabel;
  final VoidCallback? onAdd;
  final void Function(int index)? onRemove;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 92,
      child: ListView(
        scrollDirection: Axis.horizontal,
        children: [
          for (final url in existing) ReceiptThumb(child: Image.network(url, fit: BoxFit.cover, cacheWidth: 300)),
          for (var i = 0; i < photos.length; i++)
            ReceiptThumb(
              onRemove: onRemove == null ? null : () => onRemove!(i),
              child: FutureBuilder(
                future: photos[i].readAsBytes(),
                builder: (context, snap) => snap.data == null
                    ? ColoredBox(color: NirmaanColors.bgElevated)
                    : Image.memory(snap.data!, fit: BoxFit.cover, cacheWidth: 300, gaplessPlayback: true),
              ),
            ),
          if (canAdd && onAdd != null)
            InkWell(
              onTap: onAdd,
              borderRadius: BorderRadius.circular(12),
              child: Container(
                width: 92,
                height: 92,
                decoration: BoxDecoration(
                  color: NirmaanColors.surface,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: NirmaanColors.border),
                ),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(Icons.add_a_photo_outlined, color: NirmaanColors.accent),
                    const SizedBox(height: 6),
                    Text(addLabel, style: TextStyle(color: NirmaanColors.muted, fontSize: 12)),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}
