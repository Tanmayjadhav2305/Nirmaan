import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../widgets/ui.dart';

int? salesInt(Object? v) => v is int ? v : (v is num ? v.toInt() : int.tryParse('$v'));

/// System lines written by booking actions, kept quieter than a typed note.
bool bookingActivityNote(String body) {
  final text = body.trim();
  return text.startsWith('Booking created') ||
      text.startsWith('Booking approved') ||
      text.startsWith('Booking rejected') ||
      text.startsWith('Booking cancelled') ||
      text.startsWith('Follow-up ') ||
      text.startsWith('Stage ');
}

String enquiryStatusLabel(String? key) {
  return switch (key) {
    'new' => 'New',
    'in_talks' => 'In talks',
    'visit_scheduled' => 'Visit scheduled',
    'visited' => 'Visited',
    'on_hold' => 'On hold',
    'lost' => 'Lost',
    'booked' => 'Booked',
    _ => key == null || key.isEmpty ? '—' : key.replaceAll('_', ' '),
  };
}

String bookingStageLabel(String? key) {
  return switch (key) {
    'booked' => 'Booked',
    'agreement_pending' => 'Agreement pending',
    'agreement_registered' => 'Agreement registered',
    'possession' => 'Possession',
    'cancelled' => 'Cancelled',
    _ => key == null || key.isEmpty ? '—' : key.replaceAll('_', ' '),
  };
}

String approvalLabel(String? key) {
  return switch (key) {
    'pending' => 'Waiting for approval',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
    _ => key == null || key.isEmpty ? '—' : key.replaceAll('_', ' '),
  };
}

String complaintStatusLabel(String? key) {
  return switch (key) {
    'new' => 'New',
    'assigned' => 'Assigned',
    'in_progress' => 'In progress',
    'resolved_to_verify' => 'Ready to close',
    'closed' => 'Closed',
    'reopened' => 'Reopened',
    _ => key == null || key.isEmpty ? '—' : key.replaceAll('_', ' '),
  };
}

String formatMoney(Object? value) {
  final n = num.tryParse('$value');
  if (n == null) return '₹ 0';
  final whole = n.round();
  final sign = whole < 0 ? '-' : '';
  final digits = whole.abs().toString();
  if (digits.length <= 3) return '₹ $sign$digits';
  final last3 = digits.substring(digits.length - 3);
  var rest = digits.substring(0, digits.length - 3);
  final parts = <String>[];
  while (rest.length > 2) {
    parts.insert(0, rest.substring(rest.length - 2));
    rest = rest.substring(0, rest.length - 2);
  }
  if (rest.isNotEmpty) parts.insert(0, rest);
  return '₹ $sign${parts.join(',')},$last3';
}

String formatWhen(Object? iso) {
  final t = DateTime.tryParse('$iso')?.toLocal();
  if (t == null) return '';
  return '${formatDayLabel(t)} · ${formatTime(t)}';
}

String formatDateOnly(Object? raw) {
  final text = '$raw';
  if (text.isEmpty || text == 'null') return '';
  final t = DateTime.tryParse(text);
  if (t == null) return text;
  return formatDayLabel(t);
}

String isoDate(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

ChipTone enquiryTone(String? status) {
  return switch (status) {
    'lost' => ChipTone.danger,
    'booked' => ChipTone.accent,
    'on_hold' => ChipTone.warning,
    'new' => ChipTone.accent,
    _ => ChipTone.muted,
  };
}

ChipTone followUpTone(String? badge) {
  return switch (badge) {
    'overdue' => ChipTone.danger,
    'due' => ChipTone.warning,
    'upcoming' => ChipTone.accent,
    _ => ChipTone.muted,
  };
}

String followUpLabel(String? badge) {
  return switch (badge) {
    'overdue' => 'Overdue',
    'due' => 'Due today',
    'upcoming' => 'Upcoming',
    'done' => 'No follow-up',
    _ => 'Follow-up',
  };
}

Future<void> callNumber(String? mobile) async {
  final digits = (mobile ?? '').replaceAll(RegExp(r'\D'), '');
  if (digits.isEmpty) return;
  await launchUrl(Uri.parse('tel:$digits'));
}

Future<bool> confirmSalesAction(
  BuildContext context, {
  required String title,
  required String message,
  String confirmLabel = 'Yes, continue',
  bool danger = false,
}) async {
  final ok = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(title),
      content: Text(message),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('No, go back')),
        TextButton(
          onPressed: () => Navigator.pop(ctx, true),
          child: Text(confirmLabel, style: TextStyle(color: danger ? Theme.of(ctx).colorScheme.error : null)),
        ),
      ],
    ),
  );
  return ok == true;
}

Future<String?> askSalesReason(
  BuildContext context, {
  required String title,
  required String hint,
  String confirmLabel = 'Save',
}) async {
  final controller = TextEditingController();
  final reason = await showDialog<String>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text(title),
      content: TextField(
        controller: controller,
        maxLines: 3,
        autofocus: true,
        decoration: InputDecoration(hintText: hint),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('No, go back')),
        TextButton(
          onPressed: () {
            final text = controller.text.trim();
            if (text.isEmpty) return;
            Navigator.pop(ctx, text);
          },
          child: Text(confirmLabel),
        ),
      ],
    ),
  );
  controller.dispose();
  return reason;
}
