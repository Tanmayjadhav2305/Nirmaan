import 'package:flutter/material.dart';

import '../sales/sales_labels.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/loading_button.dart';
import '../widgets/ui.dart';

class FollowUpDraft {
  const FollowUpDraft({required this.at, this.task});

  final DateTime at;
  final String? task;
}

Future<FollowUpDraft?> pickFollowUp(
  BuildContext context, {
  DateTime? initial,
  String? initialTask,
  String title = 'Next follow-up',
}) {
  return showModalBottomSheet<FollowUpDraft>(
    context: context,
    isScrollControlled: true,
    builder: (ctx) => _FollowUpSheet(title: title, initial: initial, initialTask: initialTask),
  );
}

class _FollowUpSheet extends StatefulWidget {
  const _FollowUpSheet({required this.title, this.initial, this.initialTask});

  final String title;
  final DateTime? initial;
  final String? initialTask;

  @override
  State<_FollowUpSheet> createState() => _FollowUpSheetState();
}

class _FollowUpSheetState extends State<_FollowUpSheet> {
  late DateTime _day;
  late final TextEditingController _task;

  @override
  void initState() {
    super.initState();
    _day = widget.initial ?? DateTime.now().add(const Duration(days: 1));
    _task = TextEditingController(text: widget.initialTask ?? '');
  }

  @override
  void dispose() {
    _task.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.viewInsetsOf(context).bottom;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 8, 20, 20 + bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          const SizedBox(height: 14),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(formatDayLabel(_day), style: const TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text(isoDate(_day), style: TextStyle(color: NirmaanColors.muted)),
            trailing: Icon(Icons.event_outlined, color: NirmaanColors.accent),
            onTap: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: _day,
                firstDate: DateTime.now().subtract(const Duration(days: 1)),
                lastDate: DateTime.now().add(const Duration(days: 365 * 2)),
              );
              if (picked != null) setState(() => _day = picked);
            },
          ),
          TextField(
            controller: _task,
            decoration: const InputDecoration(labelText: 'What to do', hintText: 'Call about the site visit'),
          ),
          const SizedBox(height: 16),
          LoadingButton(
            label: 'Save follow-up',
            onPressed: () => Navigator.pop(context, FollowUpDraft(at: _day, task: _task.text.trim())),
          ),
        ],
      ),
    );
  }
}
