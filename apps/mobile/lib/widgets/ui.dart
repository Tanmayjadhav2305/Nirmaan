import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../theme/nirmaan_theme.dart';

/// Company name and logo. To change the logo, replace assets/brand/logo.png with the new file.
class Brand {
  static const name = 'Sohanlal Bhandari Realty';
  static const logo = 'assets/brand/logo.png';
}

/// Transparent company logo. On dark backgrounds uses the same treatment as the
/// web CSS `filter: invert(1) hue-rotate(180deg)` — dark lettering becomes light,
/// the teal mark stays teal. The PNG file is never changed.
class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, this.height = 56, this.onDark});

  final double height;

  /// When set, forces the light-lettering filter on/off. When null, follows the theme.
  final bool? onDark;

  // CSS invert(1)
  static const _invert = ColorFilter.matrix(<double>[
    -1,
    0,
    0,
    0,
    255,
    0,
    -1,
    0,
    0,
    255,
    0,
    0,
    -1,
    0,
    255,
    0,
    0,
    0,
    1,
    0,
  ]);

  // CSS hue-rotate(180deg)
  static const _hue180 = ColorFilter.matrix(<double>[
    -0.574,
    1.430,
    0.144,
    0,
    0,
    0.426,
    0.430,
    0.144,
    0,
    0,
    0.426,
    1.430,
    -0.856,
    0,
    0,
    0,
    0,
    0,
    1,
    0,
  ]);

  @override
  Widget build(BuildContext context) {
    final image = Image.asset(
      Brand.logo,
      height: height,
      semanticLabel: Brand.name,
      filterQuality: FilterQuality.medium,
    );
    final lighten = onDark ?? NirmaanColors.isDark;
    if (!lighten) return image;
    // Inner filter runs first (invert), then outer (hue-rotate) — same order as CSS.
    return ColorFiltered(
      colorFilter: _hue180,
      child: ColorFiltered(colorFilter: _invert, child: image),
    );
  }
}

/// Small uppercase heading above a group of content.
class SectionEyebrow extends StatelessWidget {
  const SectionEyebrow(this.text, {super.key, this.trailing});

  final String text;
  final String? trailing;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Text(
            text.toUpperCase(),
            style: TextStyle(color: NirmaanColors.faint, fontSize: 11, fontWeight: FontWeight.w700, letterSpacing: 0.9),
          ),
        ),
        if (trailing != null) Text(trailing!, style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
      ],
    );
  }
}

/// Static placeholder block shown while content loads (no animation, no repaint cost).
class SkeletonBox extends StatelessWidget {
  const SkeletonBox({super.key, this.height = 64, this.width = double.infinity, this.radius = 12});

  final double height;
  final double width;
  final double radius;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: height,
      width: width,
      decoration: BoxDecoration(
        color: NirmaanColors.surface,
        borderRadius: BorderRadius.circular(radius),
        border: Border.all(color: NirmaanColors.border.withValues(alpha: 0.6)),
      ),
    );
  }
}

class SkeletonList extends StatelessWidget {
  const SkeletonList({super.key, this.count = 4, this.itemHeight = 64});

  final int count;
  final double itemHeight;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        for (var i = 0; i < count; i++) ...[
          SkeletonBox(height: itemHeight),
          if (i < count - 1) const SizedBox(height: 8),
        ],
      ],
    );
  }
}

/// Empty or error state with an optional retry action.
class StateMessage extends StatelessWidget {
  const StateMessage({
    super.key,
    required this.icon,
    required this.title,
    this.message,
    this.actionLabel,
    this.onAction,
    this.error = false,
  });

  const StateMessage.error({super.key, required String this.message, this.onAction, this.actionLabel = 'Try again'})
    : icon = Icons.cloud_off_outlined,
      title = 'Could not load',
      error = true;

  final IconData icon;
  final String title;
  final String? message;
  final String? actionLabel;
  final VoidCallback? onAction;
  final bool error;

  @override
  Widget build(BuildContext context) {
    final color = error ? NirmaanColors.danger : NirmaanColors.muted;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 24),
      decoration: BoxDecoration(
        color: NirmaanColors.bgElevated,
        borderRadius: BorderRadius.circular(NirmaanRadius.md),
        border: Border.all(color: error ? NirmaanColors.danger.withValues(alpha: 0.35) : NirmaanColors.border),
      ),
      child: Column(
        children: [
          Icon(icon, color: color, size: 28),
          const SizedBox(height: 10),
          Text(
            title,
            textAlign: TextAlign.center,
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
          ),
          if (message != null) ...[
            const SizedBox(height: 4),
            Text(
              message!,
              textAlign: TextAlign.center,
              style: TextStyle(color: NirmaanColors.muted, fontSize: 13, height: 1.4),
            ),
          ],
          if (onAction != null && actionLabel != null) ...[
            const SizedBox(height: 12),
            TextButton.icon(onPressed: onAction, icon: const Icon(Icons.refresh, size: 18), label: Text(actionLabel!)),
          ],
        ],
      ),
    );
  }
}

enum ChipTone { accent, muted, warning, danger }

class StatusChip extends StatelessWidget {
  const StatusChip(this.label, {super.key, this.tone = ChipTone.muted});

  final String label;
  final ChipTone tone;

  @override
  Widget build(BuildContext context) {
    final color = switch (tone) {
      ChipTone.accent => NirmaanColors.accent,
      ChipTone.muted => NirmaanColors.muted,
      ChipTone.warning => NirmaanColors.warning,
      ChipTone.danger => NirmaanColors.danger,
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: NirmaanColors.isDark ? 0.14 : 0.09),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: color.withValues(alpha: 0.3)),
      ),
      child: Text(
        label,
        style: TextStyle(color: color, fontSize: 11, fontWeight: FontWeight.w700),
      ),
    );
  }
}

/// Asks camera or gallery, then picks a compressed photo. Returns null if cancelled.
Future<XFile?> pickPhoto(BuildContext context, ImagePicker picker) async {
  final source = await showModalBottomSheet<ImageSource>(
    context: context,
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(8, 0, 8, 12),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: Icon(Icons.photo_camera_outlined, color: NirmaanColors.accent),
              title: const Text('Take photo'),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              onTap: () => Navigator.pop(ctx, ImageSource.camera),
            ),
            ListTile(
              leading: Icon(Icons.photo_library_outlined, color: NirmaanColors.accent),
              title: const Text('Choose from gallery'),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              onTap: () => Navigator.pop(ctx, ImageSource.gallery),
            ),
          ],
        ),
      ),
    ),
  );
  if (source == null) return null;
  return picker.pickImage(source: source, maxWidth: 1600, maxHeight: 1600, imageQuality: 72);
}

/// Formats an ISO timestamp as a short local time ("2:45 PM").
String formatTime(DateTime t) {
  final h = t.hour % 12 == 0 ? 12 : t.hour % 12;
  final m = t.minute.toString().padLeft(2, '0');
  return '$h:$m ${t.hour < 12 ? 'AM' : 'PM'}';
}

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const _weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/// "Today", "Yesterday", or "Mon, 1 Dec".
String formatDayLabel(DateTime day) {
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final d = DateTime(day.year, day.month, day.day);
  final diff = today.difference(d).inDays;
  if (diff == 0) return 'Today';
  if (diff == 1) return 'Yesterday';
  return '${_weekdays[d.weekday - 1]}, ${d.day} ${_months[d.month - 1]}';
}
