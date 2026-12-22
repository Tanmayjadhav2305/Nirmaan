import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/api_client.dart';
import '../api/complaint_api.dart';
import '../api/delivery_api.dart';
import '../auth/auth_state.dart';
import '../config/web_portal.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/ui.dart';
import 'account_screen.dart';
import 'expenses_screen.dart';
import 'log_delivery_screen.dart';
import 'my_tickets_screen.dart';

// Tab positions for each role; Home is always 0.
const _gjMaterial = 1, _gjActivity = 2, _gjTickets = 3, _gjExpenses = 4;
const _rmDeliveries = 1, _rmTickets = 2, _rmExpenses = 3;

class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.auth});

  final AuthState auth;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  late final DeliveryApi _deliveryApi;
  late final ComplaintApi _complaintApi;
  List<Map<String, dynamic>> _today = const [];
  List<Map<String, dynamic>> _activity = const [];
  List<Map<String, dynamic>> _attention = const [];
  int _totalOpen = 0;
  int _totalOverdue = 0;
  bool _loadingToday = false;
  bool _loadingActivity = false;
  bool _activityLoaded = false;
  String? _todayError;
  String? _activityError;
  int _navIndex = 0;
  int? _boundProjectId;

  /// Tabs are built the first time they are opened, then kept alive.
  final Set<int> _visited = {0};

  @override
  void initState() {
    super.initState();
    _deliveryApi = DeliveryApi(projectId: widget.auth.activeProjectId);
    _complaintApi = ComplaintApi(projectId: widget.auth.activeProjectId);
    _boundProjectId = widget.auth.activeProjectId;
    widget.auth.addListener(_onAuthChanged);
    _bootstrapForRole();
  }

  @override
  void dispose() {
    widget.auth.removeListener(_onAuthChanged);
    super.dispose();
  }

  void _onAuthChanged() {
    final next = widget.auth.activeProjectId;
    if (next == _boundProjectId) {
      if (mounted) setState(() {});
      return;
    }
    _boundProjectId = next;
    _deliveryApi.setProject(next);
    _complaintApi.setProject(next);
    _activityLoaded = false;
    _bootstrapForRole();
  }

  bool get _isSupervisor => widget.auth.user?.isSupervisor == true;
  bool get _isEngineer => widget.auth.user?.isEngineer == true;

  bool _needsActivity(int index) =>
      _isSupervisor ? (index == _gjMaterial || index == _gjActivity) : (_isEngineer && index == _rmDeliveries);

  void _bootstrapForRole() {
    final user = widget.auth.user;
    if (user == null) return;
    _loadAttention();
    if (user.isSupervisor) _loadToday();
    if (_needsActivity(_navIndex)) _loadActivity();
  }

  Future<void> _loadAttention() async {
    if (!_isEngineer && !_isSupervisor) return;
    try {
      final data = await _complaintApi.attention(widget.auth.token!);
      if (!mounted) return;
      final rows = (data['data'] as List<dynamic>? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      final meta = data['meta'] as Map<String, dynamic>? ?? {};
      setState(() {
        _attention = rows;
        _totalOpen = (meta['total_open'] as num?)?.toInt() ?? 0;
        _totalOverdue = (meta['total_overdue'] as num?)?.toInt() ?? 0;
      });
    } catch (_) {
      // Attention is non-blocking — home still works without it.
    }
  }

  Future<void> _loadToday() async {
    setState(() {
      _loadingToday = true;
      _todayError = null;
    });
    try {
      final rows = await _deliveryApi.today(widget.auth.token!);
      if (!mounted) return;
      setState(() {
        _today = rows;
        _loadingToday = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loadingToday = false;
        _todayError = e is ApiException ? e.message : 'Could not load deliveries.';
      });
    }
  }

  Future<void> _loadActivity() async {
    setState(() {
      _loadingActivity = true;
      _activityError = null;
    });
    try {
      final rows = await _deliveryApi.list(widget.auth.token!, filter: 'this_week', perPage: 50);
      if (!mounted) return;
      setState(() {
        _activity = rows;
        _activityLoaded = true;
        _loadingActivity = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loadingActivity = false;
        _activityError = e is ApiException ? e.message : 'Could not load deliveries.';
      });
    }
  }

  Future<void> _switchProject(int projectId) async {
    await widget.auth.setActiveProject(projectId);
  }

  Future<void> _openLogDelivery() async {
    final saved = await Navigator.of(context)
        .push<bool>(MaterialPageRoute(builder: (_) => LogDeliveryScreen(auth: widget.auth)));
    if (saved == true) {
      await Future.wait([_loadToday(), if (_activityLoaded) _loadActivity()]);
    }
  }

  Future<void> _openWebPortal() async {
    final uri = Uri.parse(kWebPortalUrl);
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Could not open $kWebPortalUrl')));
    }
  }

  void _goTo(int index) {
    if (index == _navIndex) return;
    setState(() {
      _navIndex = index;
      _visited.add(index);
    });
    // Revisits show what is already loaded; pull-to-refresh fetches again.
    if (_needsActivity(index) && !_activityLoaded && !_loadingActivity) _loadActivity();
    if (index == (_isSupervisor ? _gjTickets : _rmTickets)) _loadAttention();
  }

  Future<void> _refreshHome() async {
    await Future.wait([_loadAttention(), if (_isSupervisor) _loadToday()]);
  }

  Widget _lazy(int index, Widget Function() build) => _visited.contains(index) ? build() : const SizedBox.shrink();

  @override
  Widget build(BuildContext context) {
    final user = widget.auth.user!;
    final projectName = widget.auth.activeProjectName;
    final projectSiteMeta = widget.auth.activeProjectSiteMeta;
    final displayName = user.name.trim().isEmpty ? user.roleName : user.name.trim();
    final onHome = _navIndex == 0 && (user.isSupervisor || user.isEngineer);

    final switcher = _ProjectSwitcher(
      projectName: projectName,
      projectSiteMeta: projectSiteMeta,
      projects: user.projects,
      activeProjectId: widget.auth.activeProjectId,
      attention: _attention,
      onSwitch: _switchProject,
    );
    final otherSites = _otherSitesWithTickets(_attention, widget.auth.activeProjectId);

    return Scaffold(
      // Keep the body above the tab bar; never paint under it.
      extendBody: false,
      appBar: AppBar(
        // Keep the default bar height; fill it with a larger logo on Home.
        titleSpacing: onHome ? 12 : null,
        title: onHome
            ? const Align(alignment: Alignment.centerLeft, child: BrandLogo(height: 40))
            : Text(_appBarTitle(user), overflow: TextOverflow.ellipsis),
        actions: [
          IconButton(
            onPressed: () =>
                Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => AccountScreen(auth: widget.auth))),
            icon: const Icon(Icons.account_circle_outlined),
            tooltip: 'My account',
          ),
          const SizedBox(width: 4),
        ],
      ),
      body: user.isSupervisor
          ? IndexedStack(
              index: _navIndex,
              sizing: StackFit.expand,
              clipBehavior: Clip.hardEdge,
              children: [
                _HomeTab(
                  hero: _HomeHero(
                    displayName: displayName,
                    roleName: user.roleName,
                    switcher: switcher,
                    stats: [
                      _HeroStat(
                        value: _loadingToday && _today.isEmpty ? '–' : '${_countToday(_today)}',
                        label: 'Logged today',
                        onTap: () => _goTo(_gjActivity),
                      ),
                      _HeroStat(value: '$_totalOpen', label: 'Open tickets', onTap: () => _goTo(_gjTickets)),
                      _HeroStat(
                        value: '$_totalOverdue',
                        label: 'Overdue',
                        alert: _totalOverdue > 0,
                        onTap: () => _goTo(_gjTickets),
                      ),
                    ],
                  ),
                  otherSites: otherSites,
                  onOpenOtherSite: (id) async {
                    await _switchProject(id);
                    _goTo(_gjTickets);
                  },
                  primaryAction: _ActionTile(
                    icon: Icons.local_shipping_outlined,
                    title: 'Log delivery',
                    subtitle: 'Challan, quantity and photos',
                    primary: true,
                    onTap: _openLogDelivery,
                  ),
                  quickActions: [
                    _QuickTile(
                      icon: Icons.confirmation_number_outlined,
                      label: 'Tickets',
                      caption: _totalOpen > 0 ? '$_totalOpen open' : 'All clear',
                      badge: _openForActive,
                      onTap: () => _goTo(_gjTickets),
                    ),
                    _QuickTile(
                      icon: Icons.receipt_long_outlined,
                      label: 'Expenses',
                      caption: 'Site spends',
                      onTap: () => _goTo(_gjExpenses),
                    ),
                    _QuickTile(
                      icon: Icons.timeline,
                      label: 'Activity',
                      caption: "This week's deliveries",
                      onTap: () => _goTo(_gjActivity),
                    ),
                  ],
                  recentTitle: 'Logged recently',
                  loadingRecent: _loadingToday,
                  recentError: _todayError,
                  recent: _today,
                  onRetryRecent: _loadToday,
                  onSeeAll: () => _goTo(_gjActivity),
                  onRefresh: _refreshHome,
                ),
                _lazy(
                  _gjMaterial,
                  () => _MaterialTab(
                    loading: _loadingActivity,
                    error: _activityError,
                    rows: _activity,
                    onRefresh: _loadActivity,
                    onLogDelivery: _openLogDelivery,
                  ),
                ),
                _lazy(
                  _gjActivity,
                  () => _ActivityTab(
                    title: 'This week',
                    loading: _loadingActivity,
                    error: _activityError,
                    rows: _activity,
                    onRefresh: _loadActivity,
                  ),
                ),
                _lazy(
                  _gjTickets,
                  () => MyTicketsScreen(
                    key: ValueKey('gj-tickets-${widget.auth.activeProjectId}'),
                    auth: widget.auth,
                    embedded: true,
                  ),
                ),
                _lazy(
                  _gjExpenses,
                  () => ExpensesScreen(key: ValueKey('gj-expenses-${widget.auth.activeProjectId}'), auth: widget.auth),
                ),
              ],
            )
          : user.isEngineer
          ? IndexedStack(
              index: _navIndex,
              sizing: StackFit.expand,
              clipBehavior: Clip.hardEdge,
              children: [
                _HomeTab(
                  hero: _HomeHero(
                    displayName: displayName,
                    roleName: user.roleName,
                    switcher: switcher,
                    stats: [
                      _HeroStat(value: '$_totalOpen', label: 'Need you', onTap: () => _goTo(_rmTickets)),
                      _HeroStat(
                        value: '$_totalOverdue',
                        label: 'Overdue',
                        alert: _totalOverdue > 0,
                        onTap: () => _goTo(_rmTickets),
                      ),
                      _HeroStat(value: '${user.projects.length}', label: 'Sites'),
                    ],
                  ),
                  otherSites: otherSites,
                  onOpenOtherSite: (id) async {
                    await _switchProject(id);
                    _goTo(_rmTickets);
                  },
                  primaryAction: _ActionTile(
                    icon: Icons.handyman_outlined,
                    title: 'My tickets',
                    subtitle: _totalOpen > 0 ? '$_totalOpen need attention' : 'Assign labour and mark fixed',
                    primary: true,
                    badge: _totalOpen > 0 ? '$_totalOpen' : null,
                    onTap: () => _goTo(_rmTickets),
                  ),
                  quickActions: [
                    _QuickTile(
                      icon: Icons.local_shipping_outlined,
                      label: 'Deliveries',
                      caption: 'This week',
                      onTap: () => _goTo(_rmDeliveries),
                    ),
                    _QuickTile(
                      icon: Icons.receipt_long_outlined,
                      label: 'Expenses',
                      caption: 'Site spends',
                      onTap: () => _goTo(_rmExpenses),
                    ),
                  ],
                  onRefresh: _refreshHome,
                ),
                _lazy(
                  _rmDeliveries,
                  () => _ActivityTab(
                    title: 'Site deliveries',
                    loading: _loadingActivity,
                    error: _activityError,
                    rows: _activity,
                    onRefresh: _loadActivity,
                  ),
                ),
                _lazy(
                  _rmTickets,
                  () => MyTicketsScreen(
                    key: ValueKey('rm-tickets-${widget.auth.activeProjectId}'),
                    auth: widget.auth,
                    embedded: true,
                  ),
                ),
                _lazy(
                  _rmExpenses,
                  () => ExpensesScreen(key: ValueKey('rm-expenses-${widget.auth.activeProjectId}'), auth: widget.auth),
                ),
              ],
            )
          : ListView(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 28),
              children: [
                _HomeHeader(displayName: displayName, roleName: user.roleName),
                const SizedBox(height: 22),
                Text(
                  user.isOfficeRole
                      ? 'Office work runs in the ${Brand.name} web portal on your phone browser.'
                      : 'This role is meant for the office web app. Use supervisor or engineer for field work.',
                  style: TextStyle(color: NirmaanColors.muted),
                ),
                if (user.isOfficeRole) ...[
                  const SizedBox(height: 16),
                  _ActionTile(
                    icon: Icons.open_in_browser,
                    title: 'Open web portal',
                    subtitle: kWebPortalUrl,
                    primary: true,
                    onTap: _openWebPortal,
                  ),
                ],
              ],
            ),
      bottomNavigationBar: user.isSupervisor || user.isEngineer
          ? Material(
              color: NirmaanColors.surface,
              elevation: 0,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  border: Border(top: BorderSide(color: NirmaanColors.border)),
                ),
                child: SafeArea(
                  top: false,
                  child: NavigationBar(
                    destinations: user.isSupervisor
                        ? [
                            const NavigationDestination(
                              icon: Icon(Icons.home_outlined),
                              selectedIcon: Icon(Icons.home_rounded),
                              label: 'Home',
                            ),
                            const NavigationDestination(
                              icon: Icon(Icons.inventory_2_outlined),
                              selectedIcon: Icon(Icons.inventory_2_rounded),
                              label: 'Material',
                            ),
                            const NavigationDestination(icon: Icon(Icons.timeline), label: 'Activity'),
                            NavigationDestination(
                              icon: _badged(const Icon(Icons.confirmation_number_outlined)),
                              selectedIcon: _badged(const Icon(Icons.confirmation_number_rounded)),
                              label: 'Tickets',
                            ),
                            const NavigationDestination(
                              icon: Icon(Icons.receipt_long_outlined),
                              selectedIcon: Icon(Icons.receipt_long_rounded),
                              label: 'Expenses',
                            ),
                          ]
                        : [
                            const NavigationDestination(
                              icon: Icon(Icons.home_outlined),
                              selectedIcon: Icon(Icons.home_rounded),
                              label: 'Home',
                            ),
                            const NavigationDestination(
                              icon: Icon(Icons.local_shipping_outlined),
                              selectedIcon: Icon(Icons.local_shipping_rounded),
                              label: 'Deliveries',
                            ),
                            NavigationDestination(
                              icon: _badged(const Icon(Icons.confirmation_number_outlined)),
                              selectedIcon: _badged(const Icon(Icons.confirmation_number_rounded)),
                              label: 'Tickets',
                            ),
                            const NavigationDestination(
                              icon: Icon(Icons.receipt_long_outlined),
                              selectedIcon: Icon(Icons.receipt_long_rounded),
                              label: 'Expenses',
                            ),
                          ],
                    selectedIndex: _navIndex,
                    onDestinationSelected: _goTo,
                  ),
                ),
              ),
            )
          : null,
    );
  }

  Widget _badged(Widget icon) => Badge(isLabelVisible: _openForActive > 0, label: Text('$_openForActive'), child: icon);

  int get _openForActive {
    final id = widget.auth.activeProjectId;
    for (final row in _attention) {
      if (_asInt(row['project_id']) == id) return (row['open_count'] as num?)?.toInt() ?? 0;
    }
    return 0;
  }

  String _appBarTitle(AuthUser user) {
    if (user.isSupervisor) {
      return switch (_navIndex) {
        _gjMaterial => 'Material',
        _gjActivity => 'Activity',
        _gjTickets => 'Tickets',
        _gjExpenses => 'Expenses',
        _ => 'Home',
      };
    }
    if (user.isEngineer) {
      return switch (_navIndex) {
        _rmDeliveries => 'Deliveries',
        _rmTickets => 'My tickets',
        _rmExpenses => 'Expenses',
        _ => 'Home',
      };
    }
    return 'Home';
  }
}

int? _asInt(Object? v) => v is int ? v : (v is num ? v.toInt() : int.tryParse('$v'));

int _countToday(List<Map<String, dynamic>> rows) {
  final now = DateTime.now();
  return rows.where((r) {
    final at = DateTime.tryParse('${r['received_at'] ?? ''}')?.toLocal();
    return at != null && at.year == now.year && at.month == now.month && at.day == now.day;
  }).length;
}

/// Projects other than the active one that still have open tickets.
List<Map<String, dynamic>> _otherSitesWithTickets(List<Map<String, dynamic>> attention, int? activeId) {
  return attention.where((row) {
    final open = (row['open_count'] as num?)?.toInt() ?? 0;
    return open > 0 && _asInt(row['project_id']) != activeId;
  }).toList();
}

/// "500", "12.5" — drops the trailing zeros the API sends on decimals.
String _qty(Object? v) {
  final n = num.tryParse('$v');
  if (n == null) return '${v ?? ''}';
  if (n == n.roundToDouble()) return n.toInt().toString();
  return n.toStringAsFixed(2).replaceFirst(RegExp(r'0+$'), '');
}

String _helloOnly() {
  final h = DateTime.now().hour;
  if (h < 12) return 'Good morning';
  if (h < 17) return 'Good afternoon';
  return 'Good evening';
}

/// Shared home layout for supervisor and engineer: hero, alerts, actions, recent list.
class _HomeTab extends StatelessWidget {
  const _HomeTab({
    required this.hero,
    required this.otherSites,
    required this.onOpenOtherSite,
    required this.primaryAction,
    required this.quickActions,
    required this.onRefresh,
    this.recentTitle,
    this.loadingRecent = false,
    this.recentError,
    this.recent = const [],
    this.onRetryRecent,
    this.onSeeAll,
  });

  final Widget hero;
  final List<Map<String, dynamic>> otherSites;
  final Future<void> Function(int projectId) onOpenOtherSite;
  final Widget primaryAction;
  final List<Widget> quickActions;
  final Future<void> Function() onRefresh;

  /// When null the "recent" section is hidden.
  final String? recentTitle;
  final bool loadingRecent;
  final String? recentError;
  final List<Map<String, dynamic>> recent;
  final VoidCallback? onRetryRecent;
  final VoidCallback? onSeeAll;

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: onRefresh,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
        children: [
          hero,
          if (otherSites.isNotEmpty) ...[
            const SizedBox(height: 12),
            _OtherSitesBanner(rows: otherSites, onOpen: onOpenOtherSite),
          ],
          const SizedBox(height: 22),
          const SectionEyebrow('Quick actions'),
          const SizedBox(height: 10),
          primaryAction,
          const SizedBox(height: 10),
          LayoutBuilder(
            builder: (context, constraints) {
              const gap = 10.0;
              final cols = quickActions.length <= 2 ? quickActions.length.clamp(1, 2) : 2;
              final tileW = (constraints.maxWidth - gap * (cols - 1)) / cols;
              return Wrap(
                spacing: gap,
                runSpacing: gap,
                children: [
                  for (var i = 0; i < quickActions.length; i++)
                    SizedBox(
                      // Three leftover tiles: keep a 2-up row, then let the last one fill the width.
                      width: quickActions.length == 3 && i == 2 ? constraints.maxWidth : tileW,
                      child: quickActions[i],
                    ),
                ],
              );
            },
          ),
          if (recentTitle != null) ...[
            const SizedBox(height: 24),
            Row(
              children: [
                Expanded(child: SectionEyebrow(recentTitle!)),
                if (!loadingRecent && recent.isNotEmpty && onSeeAll != null)
                  TextButton(
                    onPressed: onSeeAll,
                    style: TextButton.styleFrom(
                      visualDensity: VisualDensity.compact,
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                    ),
                    child: const Text('See all'),
                  ),
              ],
            ),
            const SizedBox(height: 6),
            if (loadingRecent && recent.isEmpty)
              const SkeletonList(count: 3)
            else if (recentError != null && recent.isEmpty)
              StateMessage.error(message: recentError!, onAction: onRetryRecent)
            else if (recent.isEmpty)
              const StateMessage(
                icon: Icons.local_shipping_outlined,
                title: 'Nothing logged this week',
                message: 'Deliveries you log appear here.',
              )
            else
              _DeliveryGroup(rows: recent.take(5).toList()),
          ],
        ],
      ),
    );
  }
}

/// Navy summary card: greeting, project and the three numbers that matter today.
class _HomeHero extends StatelessWidget {
  const _HomeHero({required this.displayName, required this.roleName, required this.switcher, required this.stats});

  final String displayName;
  final String roleName;
  final Widget switcher;
  final List<_HeroStat> stats;

  @override
  Widget build(BuildContext context) {
    final dark = NirmaanColors.isDark;
    final showRole = roleName.trim().toLowerCase() != displayName.trim().toLowerCase();
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: dark ? const [Color(0xFF182C4F), Color(0xFF0F1C34)] : [NirmaanColors.navy, const Color(0xFF1B3A6B)],
        ),
        border: dark ? Border.all(color: NirmaanColors.border) : null,
        boxShadow: dark
            ? null
            : [
                BoxShadow(
                  color: NirmaanColors.navy.withValues(alpha: 0.14),
                  blurRadius: 14,
                  offset: const Offset(0, 6),
                ),
              ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 18, 18, 0),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        _helloOnly(),
                        style: const TextStyle(color: Color(0xFFB9C6DA), fontSize: 13, fontWeight: FontWeight.w500),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        displayName,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 24,
                          fontWeight: FontWeight.w700,
                          letterSpacing: -0.5,
                          height: 1.15,
                        ),
                      ),
                      if (showRole) ...[
                        const SizedBox(height: 2),
                        Text(roleName, style: const TextStyle(color: Color(0xFF9FB0C9), fontSize: 13)),
                      ],
                    ],
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.08),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    _dateLine(),
                    style: const TextStyle(color: Color(0xFFDCE4F0), fontSize: 12, fontWeight: FontWeight.w600),
                  ),
                ),
              ],
            ),
          ),
          Padding(padding: const EdgeInsets.fromLTRB(12, 14, 12, 0), child: switcher),
          const SizedBox(height: 14),
          Container(height: 1, color: Colors.white.withValues(alpha: 0.08)),
          IntrinsicHeight(
            child: Row(
              children: [
                for (var i = 0; i < stats.length; i++) ...[
                  if (i > 0) VerticalDivider(width: 1, thickness: 1, color: Colors.white.withValues(alpha: 0.08)),
                  Expanded(child: stats[i]),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }

  static String _dateLine() {
    const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    final d = DateTime.now();
    return '${days[d.weekday - 1]}, ${d.day} ${months[d.month - 1]}';
  }
}

class _HeroStat extends StatelessWidget {
  const _HeroStat({required this.value, required this.label, this.alert = false, this.onTap});

  final String value;
  final String label;
  final bool alert;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final valueColor = alert ? const Color(0xFFFF9B9B) : Colors.white;
    return Material(
      type: MaterialType.transparency,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 8, 14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                value,
                style: TextStyle(
                  color: valueColor,
                  fontSize: 22,
                  fontWeight: FontWeight.w700,
                  letterSpacing: -0.4,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
              const SizedBox(height: 2),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: Color(0xFFA9B8CE), fontSize: 12, fontWeight: FontWeight.w500),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Project pill inside the hero; opens a sheet to switch when there is more than one.
class _ProjectSwitcher extends StatelessWidget {
  const _ProjectSwitcher({
    required this.projectName,
    required this.projectSiteMeta,
    required this.projects,
    required this.activeProjectId,
    required this.attention,
    required this.onSwitch,
  });

  final String projectName;
  final String projectSiteMeta;
  final List<Map<String, dynamic>> projects;
  final int? activeProjectId;
  final List<Map<String, dynamic>> attention;
  final Future<void> Function(int projectId) onSwitch;

  int _openFor(int id) {
    for (final row in attention) {
      if (_asInt(row['project_id']) == id) return (row['open_count'] as num?)?.toInt() ?? 0;
    }
    return 0;
  }

  Future<void> _pick(BuildContext context) async {
    if (projects.length <= 1) return;
    final chosen = await showModalBottomSheet<int>(
      context: context,
      builder: (ctx) {
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(8, 0, 8, 16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Padding(
                  padding: EdgeInsets.fromLTRB(12, 0, 12, 12),
                  child: Text('Switch project', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                ),
                ...projects.map((p) {
                  final id = _asInt(p['id']);
                  if (id == null) return const SizedBox.shrink();
                  final name = '${p['name'] ?? 'Project'}';
                  final open = _openFor(id);
                  final selected = id == activeProjectId;
                  return ListTile(
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                    selected: selected,
                    selectedTileColor: NirmaanColors.accentDim,
                    leading: Icon(
                      Icons.apartment_outlined,
                      color: selected ? NirmaanColors.accent : NirmaanColors.muted,
                    ),
                    title: Text(name, style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: open > 0
                        ? Text(
                            '$open open ticket${open == 1 ? '' : 's'}',
                            style: TextStyle(color: NirmaanColors.warning, fontSize: 12),
                          )
                        : Text('No open tickets', style: TextStyle(color: NirmaanColors.faint, fontSize: 12)),
                    trailing: selected ? Icon(Icons.check_circle, color: NirmaanColors.accent, size: 20) : null,
                    onTap: () => Navigator.pop(ctx, id),
                  );
                }),
              ],
            ),
          ),
        );
      },
    );
    if (chosen != null) await onSwitch(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final multi = projects.length > 1;
    final empty = projects.isEmpty;

    return Material(
      color: Colors.white.withValues(alpha: 0.07),
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: multi ? () => _pick(context) : null,
        borderRadius: BorderRadius.circular(14),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
          child: Row(
            children: [
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(color: NirmaanColors.brand, borderRadius: BorderRadius.circular(9)),
                child: Icon(Icons.apartment_rounded, color: NirmaanColors.onBrand, size: 19),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      multi ? 'WORKING ON · TAP TO SWITCH' : 'PROJECT',
                      style: const TextStyle(
                        color: Color(0xFF9FB0C9),
                        fontSize: 10,
                        fontWeight: FontWeight.w700,
                        letterSpacing: 0.6,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      empty ? 'No project assigned' : projectName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 15),
                    ),
                    if (!empty && projectSiteMeta.isNotEmpty)
                      Text(
                        projectSiteMeta,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(color: Color(0xFFC6D1E2), fontSize: 11, fontWeight: FontWeight.w500),
                      ),
                  ],
                ),
              ),
              if (multi) const Icon(Icons.unfold_more_rounded, color: Color(0xFFC6D1E2), size: 20),
            ],
          ),
        ),
      ),
    );
  }
}

/// Shown only when another of the user's sites has open tickets.
class _OtherSitesBanner extends StatelessWidget {
  const _OtherSitesBanner({required this.rows, required this.onOpen});

  final List<Map<String, dynamic>> rows;
  final Future<void> Function(int projectId) onOpen;

  @override
  Widget build(BuildContext context) {
    final tone = NirmaanColors.warning;
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 12, 6, 6),
      decoration: BoxDecoration(
        color: tone.withValues(alpha: NirmaanColors.isDark ? 0.10 : 0.07),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: tone.withValues(alpha: 0.3)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.notifications_active_outlined, color: tone, size: 18),
              const SizedBox(width: 8),
              const Expanded(
                child: Text('Tickets on your other sites', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
              ),
            ],
          ),
          const SizedBox(height: 4),
          for (final row in rows)
            InkWell(
              onTap: _asInt(row['project_id']) == null ? null : () => onOpen(_asInt(row['project_id'])!),
              borderRadius: BorderRadius.circular(8),
              child: Padding(
                padding: const EdgeInsets.fromLTRB(26, 8, 4, 8),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        '${row['project_name'] ?? 'Project'} · ${(row['open_count'] as num?)?.toInt() ?? 0} open',
                        style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                      ),
                    ),
                    Text(
                      'Switch',
                      style: TextStyle(color: NirmaanColors.accent, fontSize: 12.5, fontWeight: FontWeight.w700),
                    ),
                    Icon(Icons.chevron_right, color: NirmaanColors.accent, size: 18),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _HomeHeader extends StatelessWidget {
  const _HomeHeader({required this.displayName, required this.roleName});

  final String displayName;
  final String roleName;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          _helloOnly(),
          style: TextStyle(color: NirmaanColors.muted, fontSize: 13, fontWeight: FontWeight.w500, letterSpacing: 0.2),
        ),
        const SizedBox(height: 4),
        Text(
          displayName,
          style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w700, letterSpacing: -0.5, height: 1.15),
        ),
        // Accounts without a personal name show the role as the name; don't repeat it.
        if (roleName.trim().toLowerCase() != displayName.trim().toLowerCase()) ...[
          const SizedBox(height: 4),
          Text(roleName, style: TextStyle(color: NirmaanColors.faint, fontSize: 13)),
        ],
      ],
    );
  }
}

class _MaterialTab extends StatelessWidget {
  const _MaterialTab({
    required this.loading,
    required this.error,
    required this.rows,
    required this.onRefresh,
    required this.onLogDelivery,
  });

  final bool loading;
  final String? error;
  final List<Map<String, dynamic>> rows;
  final Future<void> Function() onRefresh;
  final VoidCallback onLogDelivery;

  /// This week's deliveries totalled per material and unit, largest count first.
  List<_MaterialTotal> _totals() {
    final byKey = <String, _MaterialTotal>{};
    for (final row in rows) {
      final lines = (row['lines'] as List<dynamic>? ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      if (lines.isEmpty) {
        final name = '${(row['material'] as Map?)?['name'] ?? 'Material'}';
        final unit = '${row['unit'] ?? ''}';
        final t = byKey.putIfAbsent('$name|$unit', () => _MaterialTotal(name, unit));
        t.quantity += num.tryParse('${row['quantity']}') ?? 0;
        t.deliveries++;
        if (row['status'] != 'billed') t.unbilled++;
        continue;
      }
      for (final line in lines) {
        final name = '${(line['material'] as Map?)?['name'] ?? 'Material'}';
        final unit = '${line['unit'] ?? ''}';
        final t = byKey.putIfAbsent('$name|$unit', () => _MaterialTotal(name, unit));
        t.quantity += num.tryParse('${line['quantity']}') ?? 0;
        t.deliveries++;
        if (line['status'] != 'billed') t.unbilled++;
      }
    }
    return byKey.values.toList()..sort((a, b) => b.deliveries.compareTo(a.deliveries));
  }

  @override
  Widget build(BuildContext context) {
    final totals = _totals();
    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: onRefresh,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
        children: [
          _ActionTile(
            icon: Icons.local_shipping_outlined,
            title: 'Log delivery',
            subtitle: 'Challan, quantity and photos',
            primary: true,
            onTap: onLogDelivery,
          ),
          const SizedBox(height: 18),
          SectionEyebrow(
            'Received this week',
            trailing: totals.isEmpty ? null : '${rows.length} deliver${rows.length == 1 ? 'y' : 'ies'}',
          ),
          const SizedBox(height: 10),
          if (loading && rows.isEmpty)
            const SkeletonList(count: 4, itemHeight: 56)
          else if (error != null && rows.isEmpty)
            StateMessage.error(message: error!, onAction: onRefresh)
          else if (totals.isEmpty)
            const StateMessage(
              icon: Icons.inventory_2_outlined,
              title: 'Nothing received this week',
              message: 'Log a delivery when material reaches the site.',
            )
          else
            _GroupCard(
              children: [
                for (final t in totals)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                    child: Row(
                      children: [
                        _RowIcon(Icons.inventory_2_outlined),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                t.name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${t.deliveries} deliver${t.deliveries == 1 ? 'y' : 'ies'}'
                                '${t.unbilled > 0 ? ' · ${t.unbilled} not billed' : ''}',
                                style: TextStyle(color: NirmaanColors.muted, fontSize: 12),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        _Quantity(value: _qty(t.quantity), unit: t.unit),
                      ],
                    ),
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

class _MaterialTotal {
  _MaterialTotal(this.name, this.unit);

  final String name;
  final String unit;
  num quantity = 0;
  int deliveries = 0;
  int unbilled = 0;
}

class _ActivityTab extends StatelessWidget {
  const _ActivityTab({
    required this.title,
    required this.loading,
    required this.error,
    required this.rows,
    required this.onRefresh,
  });

  final String title;
  final bool loading;
  final String? error;
  final List<Map<String, dynamic>> rows;
  final Future<void> Function() onRefresh;

  /// Groups deliveries by day so each day renders as one card.
  List<MapEntry<String, List<Map<String, dynamic>>>> _days() {
    final days = <MapEntry<String, List<Map<String, dynamic>>>>[];
    for (final row in rows) {
      final at = DateTime.tryParse('${row['received_at'] ?? ''}')?.toLocal();
      final day = at == null ? 'Earlier' : formatDayLabel(at);
      if (days.isEmpty || days.last.key != day) days.add(MapEntry(day, []));
      days.last.value.add(row);
    }
    return days;
  }

  @override
  Widget build(BuildContext context) {
    final days = _days();
    final Widget? placeholder = loading && rows.isEmpty
        ? const SkeletonList(count: 6)
        : error != null && rows.isEmpty
        ? StateMessage.error(message: error!, onAction: onRefresh)
        : rows.isEmpty
        ? const StateMessage(
            icon: Icons.inventory_2_outlined,
            title: 'Nothing logged this week',
            message: 'Pull down to refresh.',
          )
        : null;

    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: onRefresh,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
        slivers: [
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            sliver: SliverToBoxAdapter(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(child: Text(title, style: Theme.of(context).textTheme.titleMedium)),
                  if (rows.isNotEmpty)
                    Text(
                      '${rows.length} deliver${rows.length == 1 ? 'y' : 'ies'}',
                      style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
                    ),
                ],
              ),
            ),
          ),
          if (placeholder != null)
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
              sliver: SliverToBoxAdapter(child: placeholder),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 32),
              sliver: SliverList.builder(
                itemCount: days.length,
                itemBuilder: (context, index) {
                  final day = days[index];
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(top: 18, bottom: 8),
                        child: SectionEyebrow(day.key, trailing: '${day.value.length}'),
                      ),
                      _DeliveryGroup(rows: day.value),
                    ],
                  );
                },
              ),
            ),
        ],
      ),
    );
  }
}

/// Card that stacks its children with hairline dividers between them.
class _GroupCard extends StatelessWidget {
  const _GroupCard({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: NirmaanColors.surface,
        borderRadius: BorderRadius.circular(NirmaanRadius.lg),
        border: Border.all(color: NirmaanColors.border),
      ),
      child: Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            if (i > 0) Divider(height: 1, indent: 64, color: NirmaanColors.border),
            children[i],
          ],
        ],
      ),
    );
  }
}

class _DeliveryGroup extends StatelessWidget {
  const _DeliveryGroup({required this.rows});

  final List<Map<String, dynamic>> rows;

  @override
  Widget build(BuildContext context) => _GroupCard(children: [for (final row in rows) _DeliveryRow(row)]);
}

class _DeliveryRow extends StatelessWidget {
  const _DeliveryRow(this.row);

  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    final lines = (row['lines'] as List<dynamic>? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    final material = row['material'] as Map<String, dynamic>?;
    final supplier = row['supplier'] as Map<String, dynamic>?;
    final billed = row['status'] == 'billed';
    final at = DateTime.tryParse('${row['received_at'] ?? ''}')?.toLocal();
    final names = lines
        .map((line) => '${(line['material'] as Map?)?['name'] ?? ''}')
        .where((name) => name.isNotEmpty)
        .join(', ');
    final meta = [
      if ((supplier?['name'] ?? '').toString().isNotEmpty) supplier!['name'],
      if ((row['number'] ?? '').toString().isNotEmpty) row['number'],
      if (at != null) formatTime(at),
    ].join(' · ');

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      child: Row(
        children: [
          _RowIcon(Icons.local_shipping_outlined, highlight: !billed),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  names.isNotEmpty ? names : '${material?['name'] ?? 'Material'}',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
                ),
                const SizedBox(height: 3),
                Text(
                  meta,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(color: NirmaanColors.muted, fontSize: 12),
                ),
              ],
            ),
          ),
          const SizedBox(width: 10),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              lines.length > 1
                  ? Text(
                      '${lines.length} materials',
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                    )
                  : _Quantity(
                      value: _qty(lines.isEmpty ? row['quantity'] : lines.first['quantity']),
                      unit: '${lines.isEmpty ? (row['unit'] ?? '') : (lines.first['unit'] ?? '')}',
                    ),
              const SizedBox(height: 4),
              Text(
                billed ? 'Billed' : 'Not billed',
                style: TextStyle(
                  color: billed ? NirmaanColors.success : NirmaanColors.warning,
                  fontSize: 11,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _RowIcon extends StatelessWidget {
  const _RowIcon(this.icon, {this.highlight = false});

  final IconData icon;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 38,
      height: 38,
      decoration: BoxDecoration(
        color: highlight ? NirmaanColors.brandDim : NirmaanColors.bgElevated,
        borderRadius: BorderRadius.circular(10),
      ),
      child: Icon(
        icon,
        color: highlight
            ? (NirmaanColors.isDark ? NirmaanColors.brand : NirmaanColors.brandStrong)
            : NirmaanColors.muted,
        size: 20,
      ),
    );
  }
}

class _Quantity extends StatelessWidget {
  const _Quantity({required this.value, required this.unit});

  final String value;
  final String unit;

  @override
  Widget build(BuildContext context) {
    return Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text: value,
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
          ),
          if (unit.isNotEmpty)
            TextSpan(
              text: ' $unit',
              style: TextStyle(color: NirmaanColors.muted, fontWeight: FontWeight.w500, fontSize: 12),
            ),
        ],
      ),
      style: const TextStyle(fontFeatures: [FontFeature.tabularFigures()]),
    );
  }
}

/// Shortcut tile for the quick-actions grid (2 columns so labels stay readable).
class _QuickTile extends StatelessWidget {
  const _QuickTile({
    required this.icon,
    required this.label,
    required this.caption,
    required this.onTap,
    this.badge = 0,
  });

  final IconData icon;
  final String label;
  final String caption;
  final VoidCallback onTap;
  final int badge;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: NirmaanColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(NirmaanRadius.lg),
        side: BorderSide(color: NirmaanColors.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 14, 12, 14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(color: NirmaanColors.accentDim, borderRadius: BorderRadius.circular(12)),
                    child: Icon(icon, color: NirmaanColors.accent, size: 22),
                  ),
                  const Spacer(),
                  if (badge > 0)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                      decoration: BoxDecoration(color: NirmaanColors.danger, borderRadius: BorderRadius.circular(999)),
                      child: Text(
                        '$badge',
                        style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w800),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 12),
              Text(
                label,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15, height: 1.2),
              ),
              const SizedBox(height: 3),
              Text(
                caption,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(color: NirmaanColors.muted, fontSize: 12.5, height: 1.25),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ActionTile extends StatelessWidget {
  const _ActionTile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
    this.primary = false,
    this.badge,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback? onTap;
  final bool primary;
  final String? badge;

  @override
  Widget build(BuildContext context) {
    // The main action is solid brand teal so it is the first thing the eye lands on.
    final bg = primary ? NirmaanColors.brand : NirmaanColors.surface;
    final fg = primary ? NirmaanColors.onBrand : NirmaanColors.text;
    final sub = primary ? NirmaanColors.onBrand.withValues(alpha: 0.72) : NirmaanColors.muted;

    return Material(
      color: bg,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(NirmaanRadius.lg),
        side: primary ? BorderSide.none : BorderSide(color: NirmaanColors.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 14, 12, 14),
          child: Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: primary ? Colors.black.withValues(alpha: 0.09) : NirmaanColors.accentDim,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(icon, color: primary ? NirmaanColors.onBrand : NirmaanColors.accent, size: 23),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: fg, letterSpacing: -0.2),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      subtitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: sub, fontSize: 12.5, fontWeight: FontWeight.w500),
                    ),
                  ],
                ),
              ),
              if (badge != null) ...[
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                    color: primary ? NirmaanColors.navy : NirmaanColors.accent,
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    badge!,
                    style: TextStyle(
                      color: primary ? Colors.white : NirmaanColors.onAccent,
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                const SizedBox(width: 6),
              ],
              Icon(primary ? Icons.arrow_forward_rounded : Icons.chevron_right, color: fg.withValues(alpha: 0.8)),
            ],
          ),
        ),
      ),
    );
  }
}
