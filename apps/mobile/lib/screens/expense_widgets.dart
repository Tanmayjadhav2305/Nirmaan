import 'package:flutter/material.dart';

import '../theme/nirmaan_theme.dart';
import '../widgets/ui.dart';

/// "₹1,23,456" with Indian digit grouping, no decimals unless the amount has paise.
String inr(dynamic value) {
  final n = value is num ? value.toDouble() : double.tryParse('$value') ?? 0;
  final hasPaise = (n - n.truncate()).abs() > 0.004;
  final fixed = n.abs().toStringAsFixed(hasPaise ? 2 : 0);
  final parts = fixed.split('.');
  final digits = parts[0];
  String grouped;
  if (digits.length <= 3) {
    grouped = digits;
  } else {
    final tail = digits.substring(digits.length - 3);
    var head = digits.substring(0, digits.length - 3);
    final chunks = <String>[];
    while (head.length > 2) {
      chunks.insert(0, head.substring(head.length - 2));
      head = head.substring(0, head.length - 2);
    }
    if (head.isNotEmpty) chunks.insert(0, head);
    grouped = '${chunks.join(',')},$tail';
  }
  return '${n < 0 ? '-' : ''}₹$grouped${parts.length > 1 ? '.${parts[1]}' : ''}';
}

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

String expenseDateLabel(DateTime d) => '${d.day} ${_months[d.month - 1]} ${d.year}';

String expenseDateFromIso(dynamic iso) {
  final d = DateTime.tryParse('$iso');
  return d == null ? '—' : expenseDateLabel(d.toLocal());
}

StatusChip expenseStatusChip(String status) {
  switch (status) {
    case 'approved':
      return const StatusChip('Verified', tone: ChipTone.accent);
    case 'rejected':
      return const StatusChip('Rejected', tone: ChipTone.danger);
    case 'withdrawn':
      return const StatusChip('Withdrawn', tone: ChipTone.muted);
    default:
      return const StatusChip('Waiting', tone: ChipTone.warning);
  }
}

class RejectionNote extends StatelessWidget {
  const RejectionNote({super.key, required this.reason});

  final String reason;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: NirmaanColors.danger.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(NirmaanRadius.md),
        border: Border.all(color: NirmaanColors.danger.withValues(alpha: 0.4)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Accounts sent this back',
            style: TextStyle(color: NirmaanColors.danger, fontWeight: FontWeight.w700, fontSize: 13),
          ),
          const SizedBox(height: 4),
          Text(reason, style: const TextStyle(fontSize: 14)),
        ],
      ),
    );
  }
}

/// Square thumbnail with an optional remove button.
class ReceiptThumb extends StatelessWidget {
  const ReceiptThumb({super.key, required this.child, this.onRemove, this.onTap, this.size = 92});

  final Widget child;
  final VoidCallback? onRemove;
  final VoidCallback? onTap;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: SizedBox(
        width: size,
        height: size,
        child: Stack(
          fit: StackFit.expand,
          children: [
            GestureDetector(
              onTap: onTap,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    border: Border.all(color: NirmaanColors.border),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: child,
                ),
              ),
            ),
            if (onRemove != null)
              Positioned(
                top: 4,
                right: 4,
                child: Material(
                  color: Colors.black54,
                  shape: const CircleBorder(),
                  child: InkWell(
                    onTap: onRemove,
                    customBorder: const CircleBorder(),
                    child: const Padding(
                      padding: EdgeInsets.all(5),
                      child: Icon(Icons.close, size: 14, color: Colors.white),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
