import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../auth/auth_state.dart';
import '../theme/nirmaan_theme.dart';
import '../theme/theme_controller.dart';
import '../widgets/nirmaan_feedback.dart';
import '../widgets/ui.dart';
import 'change_password_screen.dart';

class AccountScreen extends StatefulWidget {
  const AccountScreen({super.key, required this.auth});

  final AuthState auth;

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  List<DeviceSession>? _sessions;
  String? _error;
  String? _busyId;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final sessions = await widget.auth.fetchSessions();
      if (mounted) setState(() => _sessions = sessions);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _run(String busyId, Future<String> Function() action) async {
    setState(() => _busyId = busyId);
    try {
      final message = await action();
      if (!mounted) return;
      showNirmaanSnack(context, message);
      await _load();
    } on ApiException catch (e) {
      if (mounted) showNirmaanSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busyId = null);
    }
  }

  Future<void> _confirmSignOutOthers() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Sign out other devices?'),
        content: const Text('Every other phone and browser signed in to your account will be signed out.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Sign out')),
        ],
      ),
    );
    if (ok == true) await _run('others', widget.auth.revokeOtherSessions);
  }

  Future<void> _logout() async {
    Navigator.of(context).popUntil((route) => route.isFirst);
    await widget.auth.logout();
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.auth.user;
    final others = _sessions?.where((s) => !s.current).length ?? 0;

    return Scaffold(
      appBar: AppBar(title: const Text('My account')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(NirmaanSpace.s4, NirmaanSpace.s3, NirmaanSpace.s4, NirmaanSpace.s6),
          children: [
            Text(
              user?.name ?? '',
              style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, letterSpacing: -0.3),
            ),
            const SizedBox(height: 4),
            Text('${user?.email ?? ''} · ${user?.roleName ?? ''}', style: TextStyle(color: NirmaanColors.muted)),
            const SizedBox(height: NirmaanSpace.s5),
            Card(
              child: ListTile(
                leading: Icon(Icons.key_outlined, color: NirmaanColors.accent),
                title: const Text('Change password'),
                subtitle: const Text('Signs you out everywhere else'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () async {
                  await Navigator.of(context)
                      .push(MaterialPageRoute<void>(builder: (_) => ChangePasswordScreen(auth: widget.auth)));
                  if (mounted) _load();
                },
              ),
            ),
            const SizedBox(height: NirmaanSpace.s3),
            Card(
              child: Builder(
                builder: (context) {
                  final theme = NirmaanThemeScope.of(context);
                  return SwitchListTile(
                    secondary: Icon(
                      theme.isDark ? Icons.dark_mode_outlined : Icons.light_mode_outlined,
                      color: NirmaanColors.accent,
                    ),
                    title: const Text('Dark theme'),
                    subtitle: const Text('Light is easier to read outdoors'),
                    value: theme.isDark,
                    onChanged: theme.setDark,
                  );
                },
              ),
            ),
            const SizedBox(height: NirmaanSpace.s5),
            Row(
              children: [
                const Expanded(child: SectionEyebrow('Signed-in devices')),
                if (others > 0)
                  TextButton(
                    onPressed: _busyId == null ? _confirmSignOutOthers : null,
                    child: const Text('Sign out others'),
                  ),
              ],
            ),
            const SizedBox(height: 8),
            if (_error != null)
              StateMessage.error(message: _error!, onAction: _load)
            else if (_sessions == null)
              const SkeletonList(count: 3)
            else
              ..._sessions!.map(
                (s) => Card(
                  child: ListTile(
                    leading: Icon(
                      s.isApp ? Icons.phone_android_outlined : Icons.laptop_outlined,
                      color: s.current ? NirmaanColors.accent : NirmaanColors.muted,
                    ),
                    title: Row(
                      children: [
                        Flexible(child: Text(s.device, overflow: TextOverflow.ellipsis)),
                        if (s.current) ...[
                          const SizedBox(width: 8),
                          const StatusChip('This device', tone: ChipTone.accent),
                        ],
                      ],
                    ),
                    subtitle: Text(
                      [
                        if (s.lastActiveAt != null)
                          'Active ${formatDayLabel(s.lastActiveAt!)} ${formatTime(s.lastActiveAt!)}',
                        if (s.ipAddress != null) s.ipAddress!,
                      ].join(' · '),
                    ),
                    trailing: s.current
                        ? null
                        : _busyId == s.id
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                        : IconButton(
                            tooltip: 'Sign out this device',
                            icon: const Icon(Icons.logout, size: 20),
                            onPressed: _busyId == null ? () => _run(s.id, () => widget.auth.revokeSession(s.id)) : null,
                          ),
                  ),
                ),
              ),
            const SizedBox(height: NirmaanSpace.s5),
            OutlinedButton.icon(onPressed: _logout, icon: const Icon(Icons.logout), label: const Text('Log out')),
          ],
        ),
      ),
    );
  }
}
