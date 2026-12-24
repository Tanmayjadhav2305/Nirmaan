import 'package:flutter/material.dart';

import '../theme/nirmaan_theme.dart';
import 'sales_labels.dart';

class SalesCard extends StatelessWidget {
  const SalesCard({super.key, required this.child, this.onTap, this.alert = false, this.padding});

  final Widget child;
  final VoidCallback? onTap;
  final bool alert;
  final EdgeInsetsGeometry? padding;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: NirmaanColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(NirmaanRadius.md),
        side: BorderSide(color: alert ? NirmaanColors.danger.withValues(alpha: 0.45) : NirmaanColors.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(padding: padding ?? const EdgeInsets.fromLTRB(14, 12, 12, 12), child: child),
      ),
    );
  }
}

/// Dense row for long lead, booking and ticket lists.
class SalesListRow extends StatelessWidget {
  const SalesListRow({
    super.key,
    required this.title,
    required this.subtitle,
    required this.onTap,
    this.chips = const [],
    this.trailing,
    this.alert = false,
  });

  final String title;
  final String subtitle;
  final VoidCallback onTap;
  final List<Widget> chips;
  final Widget? trailing;
  final bool alert;

  @override
  Widget build(BuildContext context) {
    return SalesCard(
      onTap: onTap,
      alert: alert,
      padding: const EdgeInsets.fromLTRB(12, 10, 4, 10),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                if (subtitle.trim().isNotEmpty) ...[
                  const SizedBox(height: 2),
                  Text(
                    subtitle,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: NirmaanColors.muted, fontSize: 12.5),
                  ),
                ],
                if (chips.isNotEmpty) ...[
                  const SizedBox(height: 6),
                  Wrap(spacing: 6, runSpacing: 4, children: chips),
                ],
              ],
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

class ListCountBar extends StatelessWidget {
  const ListCountBar({super.key, required this.shown, required this.total, this.loadingMore = false});

  final int shown;
  final int total;
  final bool loadingMore;

  @override
  Widget build(BuildContext context) {
    final label = total <= 0 ? '$shown shown' : 'Showing $shown of $total';
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 4, 4, 8),
      child: Row(
        children: [
          Expanded(child: Text(label, style: TextStyle(color: NirmaanColors.faint, fontSize: 12, fontWeight: FontWeight.w600))),
          if (loadingMore) const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)),
        ],
      ),
    );
  }
}

class CreateBar extends StatelessWidget {
  const CreateBar({super.key, required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.centerLeft,
      child: FilledButton.icon(
        onPressed: onTap,
        icon: const Icon(Icons.add, size: 18),
        label: Text(label),
      ),
    );
  }
}

class SalesSearchField extends StatelessWidget {
  const SalesSearchField({super.key, required this.controller, required this.hint, required this.onChanged});

  final TextEditingController controller;
  final String hint;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: controller,
      onChanged: onChanged,
      textInputAction: TextInputAction.search,
      decoration: InputDecoration(
        hintText: hint,
        prefixIcon: const Icon(Icons.search, size: 20),
        suffixIcon: controller.text.isEmpty
            ? null
            : IconButton(
                onPressed: () {
                  controller.clear();
                  onChanged('');
                },
                icon: const Icon(Icons.close, size: 18),
              ),
      ),
    );
  }
}

class FilterChipRow extends StatelessWidget {
  const FilterChipRow({super.key, required this.options, required this.value, required this.onChanged});

  final List<(String key, String label)> options;
  final String value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final option in options) ...[
            ChoiceChip(
              label: Text(option.$2),
              selected: value == option.$1,
              selectedColor: NirmaanColors.accentDim,
              checkmarkColor: NirmaanColors.accent,
              labelStyle: TextStyle(
                fontWeight: FontWeight.w600,
                color: value == option.$1 ? NirmaanColors.accent : NirmaanColors.text,
              ),
              onSelected: (_) => onChanged(option.$1),
            ),
            const SizedBox(width: 8),
          ],
        ],
      ),
    );
  }
}

class CallButton extends StatelessWidget {
  const CallButton({super.key, required this.mobile});

  final String? mobile;

  @override
  Widget build(BuildContext context) {
    if ((mobile ?? '').trim().isEmpty) return const SizedBox.shrink();
    return IconButton(
      tooltip: 'Call',
      onPressed: () => callNumber(mobile),
      icon: Icon(Icons.call_outlined, color: NirmaanColors.accent),
    );
  }
}

class DetailRow extends StatelessWidget {
  const DetailRow({super.key, required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    if (value.trim().isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 108,
            child: Text(label, style: TextStyle(color: NirmaanColors.muted, fontSize: 13, fontWeight: FontWeight.w600)),
          ),
          Expanded(child: Text(value, style: const TextStyle(fontWeight: FontWeight.w600, height: 1.3))),
        ],
      ),
    );
  }
}

ButtonStyle compactOutlinedStyle() {
  return OutlinedButton.styleFrom(
    minimumSize: const Size(0, 40),
    padding: const EdgeInsets.symmetric(horizontal: 14),
    visualDensity: VisualDensity.compact,
    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
  );
}

class TimelineList extends StatelessWidget {
  const TimelineList({
    super.key,
    required this.rows,
    required this.titleOf,
    required this.bodyOf,
    required this.whenOf,
    this.quietOf,
  });

  final List<Map<String, dynamic>> rows;
  final String Function(Map<String, dynamic>) titleOf;
  final String Function(Map<String, dynamic>) bodyOf;
  final String Function(Map<String, dynamic>) whenOf;
  final bool Function(Map<String, dynamic>)? quietOf;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) {
      return Text('Nothing recorded yet.', style: TextStyle(color: NirmaanColors.muted, fontSize: 13));
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (var i = 0; i < rows.length; i++) ...[
          if (quietOf?.call(rows[i]) ?? false)
            _ActivityRow(
              title: bodyOf(rows[i]).trim().isEmpty ? titleOf(rows[i]) : bodyOf(rows[i]),
              meta: [titleOf(rows[i]), whenOf(rows[i])].where((part) => part.trim().isNotEmpty).join(' · '),
            )
          else
            SalesCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(titleOf(rows[i]), style: const TextStyle(fontWeight: FontWeight.w700)),
                  if (bodyOf(rows[i]).trim().isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(bodyOf(rows[i]), style: TextStyle(color: NirmaanColors.text, height: 1.4)),
                  ],
                  const SizedBox(height: 6),
                  Text(whenOf(rows[i]), style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
                ],
              ),
            ),
          if (i < rows.length - 1) const SizedBox(height: 8),
        ],
      ],
    );
  }
}

class _ActivityRow extends StatelessWidget {
  const _ActivityRow({required this.title, required this.meta});

  final String title;
  final String meta;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(2, 4, 2, 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Container(
              width: 8,
              height: 8,
              decoration: BoxDecoration(color: NirmaanColors.accent, borderRadius: BorderRadius.circular(99)),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: TextStyle(color: NirmaanColors.muted, height: 1.35, fontWeight: FontWeight.w600)),
                if (meta.trim().isNotEmpty) ...[
                  const SizedBox(height: 2),
                  Text(meta, style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
