import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/api_client.dart';
import '../api/delivery_api.dart';
import '../auth/auth_state.dart';
import '../config/web_portal.dart';
import '../theme/nirmaan_theme.dart';
import 'log_delivery_screen.dart';
import 'my_tickets_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.auth});

  final AuthState auth;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  late final DeliveryApi _deliveryApi;
  List<Map<String, dynamic>> _today = const [];
  bool _loadingToday = false;

  @override
  void initState() {
    super.initState();
    _deliveryApi = DeliveryApi(projectId: widget.auth.user?.primaryProjectId);
    if (widget.auth.user?.isSupervisor == true) {
      _loadToday();
    }
  }

  Future<void> _loadToday() async {
    setState(() => _loadingToday = true);
    try {
      final rows = await _deliveryApi.today(widget.auth.token!);
      if (!mounted) return;
      setState(() {
        _today = rows;
        _loadingToday = false;
      });
    } on ApiException {
      if (!mounted) return;
      setState(() => _loadingToday = false);
    } catch (_) {
      if (!mounted) return;
      setState(() => _loadingToday = false);
    }
  }

  Future<void> _openLogDelivery() async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => LogDeliveryScreen(auth: widget.auth),
      ),
    );
    if (saved == true) {
      await _loadToday();
    }
  }

  Future<void> _openMyTickets() async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => MyTicketsScreen(auth: widget.auth),
      ),
    );
  }

  Future<void> _openWebPortal() async {
    final uri = Uri.parse(kWebPortalUrl);
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Could not open $kWebPortalUrl')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.auth.user!;
    final project =
        user.projects.isNotEmpty ? user.projects.first['name'] : 'No project';
    final firstName = user.name.split(' ').first;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Nirmaan', overflow: TextOverflow.ellipsis),
        actions: [
          IconButton(
            onPressed: widget.auth.logout,
            icon: const Icon(Icons.logout),
            tooltip: 'Log out',
          ),
        ],
      ),
      body: RefreshIndicator(
        color: NirmaanColors.accent,
        onRefresh: user.isSupervisor ? _loadToday : () async {},
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 28),
          children: [
            Text(
              _greeting(firstName),
              style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w700, letterSpacing: -0.4),
            ),
            const SizedBox(height: 6),
            Text(
              '$project · ${user.roleName}',
              style: const TextStyle(color: NirmaanColors.muted),
            ),
            const SizedBox(height: 22),
            if (user.isSupervisor) ...[
              _ActionCard(
                title: 'Log delivery',
                subtitle: 'Material arrived at site',
                highlighted: true,
                delayMs: 0,
                onTap: _openLogDelivery,
              ),
              _ActionCard(
                title: 'Tickets',
                subtitle: 'Open at the site',
                delayMs: 40,
                onTap: _openMyTickets,
              ),
              const SizedBox(height: 20),
              const Text(
                'Logged recently',
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 10),
              if (_loadingToday)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 24),
                  child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
                )
              else if (_today.isEmpty)
                const Text(
                  'No deliveries yet this week.',
                  style: TextStyle(color: NirmaanColors.muted),
                )
              else
                ..._today.take(5).map((row) {
                  final material = row['material'] as Map<String, dynamic>?;
                  final supplier = row['supplier'] as Map<String, dynamic>?;
                  return Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Container(
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        color: NirmaanColors.surface,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: NirmaanColors.border),
                      ),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${material?['name'] ?? 'Material'} · ${row['quantity']} ${row['unit']}',
                                  style: const TextStyle(fontWeight: FontWeight.w600),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  '${supplier?['name'] ?? ''} · ${row['number']}',
                                  style: const TextStyle(color: NirmaanColors.muted, fontSize: 12),
                                ),
                              ],
                            ),
                          ),
                          Text(
                            '${row['status']}',
                            style: const TextStyle(color: NirmaanColors.accent, fontSize: 12),
                          ),
                        ],
                      ),
                    ),
                  );
                }),
            ] else if (user.isEngineer) ...[
              _ActionCard(
                title: 'My tickets',
                subtitle: 'Open / resolved complaints',
                highlighted: true,
                delayMs: 0,
                onTap: _openMyTickets,
              ),
            ] else ...[
              Text(
                user.isOfficeRole
                    ? 'Office work runs in the Nirmaan web portal on your phone browser.'
                    : 'This role is meant for the office web app. Use supervisor or engineer for field work.',
                style: const TextStyle(color: NirmaanColors.muted),
              ),
              if (user.isOfficeRole) ...[
                const SizedBox(height: 16),
                _ActionCard(
                  title: 'Open web portal',
                  subtitle: kWebPortalUrl,
                  highlighted: true,
                  delayMs: 0,
                  onTap: _openWebPortal,
                ),
                Text(
                  'Tip: on a physical phone use --dart-define=WEB_PORTAL_URL=http://<your-LAN-IP>:5173',
                  style: TextStyle(
                    color: NirmaanColors.muted.withValues(alpha: 0.85),
                    fontSize: 12,
                  ),
                ),
              ],
            ],
          ],
        ),
      ),
      bottomNavigationBar: user.isSupervisor || user.isEngineer
          ? NavigationBar(
              backgroundColor: NirmaanColors.surface,
              indicatorColor: NirmaanColors.accent.withValues(alpha: 0.18),
              destinations: user.isSupervisor
                  ? const [
                      NavigationDestination(icon: Icon(Icons.home_outlined), label: 'Home'),
                      NavigationDestination(icon: Icon(Icons.inventory_2_outlined), label: 'Material'),
                      NavigationDestination(icon: Icon(Icons.timeline), label: 'Activity'),
                      NavigationDestination(icon: Icon(Icons.confirmation_number_outlined), label: 'Tickets'),
                    ]
                  : const [
                      NavigationDestination(icon: Icon(Icons.home_outlined), label: 'Home'),
                      NavigationDestination(icon: Icon(Icons.local_shipping_outlined), label: 'Deliveries'),
                      NavigationDestination(icon: Icon(Icons.apartment_outlined), label: 'Property'),
                      NavigationDestination(icon: Icon(Icons.confirmation_number_outlined), label: 'Tickets'),
                    ],
              selectedIndex: 0,
              onDestinationSelected: (index) {
                if (user.isSupervisor && index == 1) {
                  _openLogDelivery();
                }
                if ((user.isSupervisor || user.isEngineer) && index == 3) {
                  _openMyTickets();
                }
              },
            )
          : null,
    );
  }
}

String _greeting(String firstName) {
  final h = DateTime.now().hour;
  final hello = h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
  return '$hello, $firstName';
}

class _ActionCard extends StatefulWidget {
  const _ActionCard({
    required this.title,
    required this.subtitle,
    required this.onTap,
    this.highlighted = false,
    this.delayMs = 0,
  });

  final String title;
  final String subtitle;
  final VoidCallback? onTap;
  final bool highlighted;
  final int delayMs;

  @override
  State<_ActionCard> createState() => _ActionCardState();
}

class _ActionCardState extends State<_ActionCard> with SingleTickerProviderStateMixin {
  late final AnimationController _controller;
  late final Animation<double> _fade;
  late final Animation<Offset> _slide;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 320),
    );
    _fade = CurvedAnimation(parent: _controller, curve: Curves.easeOut);
    _slide = Tween<Offset>(begin: const Offset(0, 0.08), end: Offset.zero).animate(
      CurvedAnimation(parent: _controller, curve: Curves.easeOutCubic),
    );
    Future<void>.delayed(Duration(milliseconds: widget.delayMs), () {
      if (mounted) _controller.forward();
    });
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return FadeTransition(
      opacity: _fade,
      child: SlideTransition(
        position: _slide,
        child: Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Material(
            color: NirmaanColors.surface,
            borderRadius: BorderRadius.circular(14),
            child: InkWell(
              onTap: widget.onTap,
              borderRadius: BorderRadius.circular(14),
              child: Ink(
                width: double.infinity,
                padding: const EdgeInsets.all(18),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(
                    color: widget.highlighted ? NirmaanColors.accent : NirmaanColors.border,
                    width: widget.highlighted ? 1.4 : 1,
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 4),
                    Text(widget.subtitle, style: const TextStyle(color: NirmaanColors.muted)),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
