import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../api/sales_api.dart';
import '../auth/auth_state.dart';
import '../sales/sales_labels.dart';
import '../sales/sales_widgets.dart';
import '../theme/nirmaan_theme.dart';
import '../widgets/home_chrome.dart';
import '../widgets/ui.dart';
import 'account_screen.dart';
import 'new_enquiry_screen.dart';
import 'sales_booking_detail_screen.dart';
import 'sales_bookings_screen.dart';
import 'sales_complaints_screen.dart';
import 'sales_enquiries_screen.dart';
import 'sales_enquiry_detail_screen.dart';
import 'sales_follow_ups_screen.dart';

const _leads = 1, _followUps = 2, _bookings = 3, _tickets = 4;

class SalesShell extends StatefulWidget {
  const SalesShell({super.key, required this.auth});

  final AuthState auth;

  @override
  State<SalesShell> createState() => _SalesShellState();
}

class _SalesShellState extends State<SalesShell> {
  late final SalesApi _api;
  int _navIndex = 0;
  int? _boundProjectId;
  final Set<int> _visited = {0};

  int _today = 0;
  int _overdue = 0;
  int _openTickets = 0;
  int _openLeads = 0;
  int _pendingBookings = 0;
  List<Map<String, dynamic>> _dueToday = const [];
  List<Map<String, dynamic>> _overdueRows = const [];
  String _followBucket = 'today';
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = SalesApi(projectId: widget.auth.activeProjectId);
    _boundProjectId = widget.auth.activeProjectId;
    widget.auth.addListener(_onAuth);
    _loadHome();
  }

  @override
  void dispose() {
    widget.auth.removeListener(_onAuth);
    super.dispose();
  }

  void _onAuth() {
    final next = widget.auth.activeProjectId;
    if (next == _boundProjectId) {
      if (mounted) setState(() {});
      return;
    }
    _boundProjectId = next;
    _api.setProject(next);
    _visited
      ..clear()
      ..add(0);
    _navIndex = 0;
    _followBucket = 'today';
    _loadHome();
  }

  Future<void> _loadHome() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final token = widget.auth.token!;
      final results = await Future.wait([
        _api.followUps(token),
        _api.enquiries(token, perPage: 1),
        _api.bookings(token, perPage: 1),
        _api.complaints(token, tab: 'open'),
      ]);
      if (!mounted) return;
      final follow = results[0];
      final counts = asMap(follow['counts']);
      final buckets = asMap(follow['data']);
      final enquiryCounts = asMap(results[1]['counts']);
      final bookingSummary = asMap(results[2]['summary']);
      final complaintCounts = asMap(results[3]['counts']);
      var openLeads = 0;
      for (final key in ['new', 'in_talks', 'visit_scheduled', 'visited', 'on_hold']) {
        openLeads += (enquiryCounts[key] as num?)?.toInt() ?? 0;
      }
      setState(() {
        _today = (counts['today'] as num?)?.toInt() ?? 0;
        _overdue = (counts['overdue'] as num?)?.toInt() ?? 0;
        _dueToday = asMapList(buckets['today']);
        _overdueRows = asMapList(buckets['overdue']);
        _openLeads = openLeads;
        _pendingBookings = (bookingSummary['pending_bookings'] as num?)?.toInt() ?? 0;
        _openTickets = (complaintCounts['open'] as num?)?.toInt() ?? 0;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e is ApiException ? e.message : 'Could not load sales home.';
      });
    }
  }

  void _goTo(int index) {
    if (index == _navIndex) return;
    setState(() {
      _navIndex = index;
      _visited.add(index);
    });
  }

  void _openFollowUps([String bucket = 'today']) {
    setState(() {
      _followBucket = bucket;
      _navIndex = _followUps;
      _visited.add(_followUps);
    });
  }

  Widget _lazy(int index, Widget Function() build) => _visited.contains(index) ? build() : const SizedBox.shrink();

  Future<void> _openNewEnquiry() async {
    final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => NewEnquiryScreen(auth: widget.auth)));
    if (saved == true) await _loadHome();
  }

  String get _title => switch (_navIndex) {
    _leads => 'Enquiries',
    _followUps => 'Follow-ups',
    _bookings => 'Bookings',
    _tickets => 'Complaints',
    _ => 'Home',
  };

  @override
  Widget build(BuildContext context) {
    final user = widget.auth.user!;
    final displayName = user.name.trim().isEmpty ? user.roleName : user.name.trim();
    final onHome = _navIndex == 0;
    final projectKey = widget.auth.activeProjectId;

    return Scaffold(
      extendBody: false,
      appBar: AppBar(
        titleSpacing: onHome ? 12 : null,
        title: onHome
            ? const Align(alignment: Alignment.centerLeft, child: BrandLogo(height: 40))
            : Text(_title, overflow: TextOverflow.ellipsis),
        actions: [
          IconButton(
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => AccountScreen(auth: widget.auth))),
            icon: const Icon(Icons.account_circle_outlined),
            tooltip: 'My account',
          ),
          const SizedBox(width: 4),
        ],
      ),
      body: IndexedStack(
        index: _navIndex,
        sizing: StackFit.expand,
        clipBehavior: Clip.hardEdge,
        children: [
          _SalesHome(
            displayName: displayName,
            roleName: user.roleName,
            projectName: widget.auth.activeProjectName,
            projectSiteMeta: widget.auth.activeProjectSiteMeta,
            projects: user.projects,
            activeProjectId: widget.auth.activeProjectId,
            onSwitch: widget.auth.setActiveProject,
            loading: _loading,
            error: _error,
            today: _today,
            overdue: _overdue,
            openLeads: _openLeads,
            pendingBookings: _pendingBookings,
            openTickets: _openTickets,
            dueToday: _dueToday,
            overdueRows: _overdueRows,
            onRefresh: _loadHome,
            onNewEnquiry: _openNewEnquiry,
            onFollowUps: _openFollowUps,
            onLeads: () => _goTo(_leads),
            onBookings: () => _goTo(_bookings),
            onTickets: () => _goTo(_tickets),
            onOpenDue: (row) async {
              final id = salesInt(row['id']);
              if (id == null) return;
              final kind = '${row['kind'] ?? ''}';
              final changed = await Navigator.of(context).push<bool>(
                MaterialPageRoute(
                  builder: (_) => kind == 'booking'
                      ? SalesBookingDetailScreen(auth: widget.auth, bookingId: id)
                      : SalesEnquiryDetailScreen(auth: widget.auth, enquiryId: id),
                ),
              );
              if (changed == true) await _loadHome();
            },
          ),
          _lazy(_leads, () => SalesEnquiriesScreen(key: ValueKey('sales-leads-$projectKey'), auth: widget.auth)),
          _lazy(
            _followUps,
            () => SalesFollowUpsScreen(
              key: ValueKey('sales-follow-$projectKey-$_followBucket'),
              auth: widget.auth,
              initialBucket: _followBucket,
            ),
          ),
          _lazy(_bookings, () => SalesBookingsScreen(key: ValueKey('sales-book-$projectKey'), auth: widget.auth)),
          _lazy(_tickets, () => SalesComplaintsScreen(key: ValueKey('sales-tickets-$projectKey'), auth: widget.auth)),
        ],
      ),
      bottomNavigationBar: Material(
        color: NirmaanColors.surface,
        elevation: 0,
        child: DecoratedBox(
          decoration: BoxDecoration(border: Border(top: BorderSide(color: NirmaanColors.border))),
          child: SafeArea(
            top: false,
            child: NavigationBar(
              selectedIndex: _navIndex,
              onDestinationSelected: _goTo,
              destinations: [
                const NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Home'),
                const NavigationDestination(icon: Icon(Icons.person_search_outlined), selectedIcon: Icon(Icons.person_search), label: 'Leads'),
                NavigationDestination(
                  icon: Badge(isLabelVisible: _overdue + _today > 0, label: Text('${_overdue + _today}'), child: const Icon(Icons.event_outlined)),
                  selectedIcon: Badge(isLabelVisible: _overdue + _today > 0, label: Text('${_overdue + _today}'), child: const Icon(Icons.event)),
                  label: 'Follow-ups',
                ),
                const NavigationDestination(icon: Icon(Icons.home_work_outlined), selectedIcon: Icon(Icons.home_work), label: 'Bookings'),
                NavigationDestination(
                  icon: Badge(isLabelVisible: _openTickets > 0, label: Text('$_openTickets'), child: const Icon(Icons.confirmation_number_outlined)),
                  selectedIcon: Badge(isLabelVisible: _openTickets > 0, label: Text('$_openTickets'), child: const Icon(Icons.confirmation_number)),
                  label: 'Tickets',
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _SalesHome extends StatelessWidget {
  const _SalesHome({
    required this.displayName,
    required this.roleName,
    required this.projectName,
    required this.projectSiteMeta,
    required this.projects,
    required this.activeProjectId,
    required this.onSwitch,
    required this.loading,
    required this.error,
    required this.today,
    required this.overdue,
    required this.openLeads,
    required this.pendingBookings,
    required this.openTickets,
    required this.dueToday,
    required this.overdueRows,
    required this.onRefresh,
    required this.onNewEnquiry,
    required this.onFollowUps,
    required this.onLeads,
    required this.onBookings,
    required this.onTickets,
    required this.onOpenDue,
  });

  final String displayName;
  final String roleName;
  final String projectName;
  final String projectSiteMeta;
  final List<Map<String, dynamic>> projects;
  final int? activeProjectId;
  final Future<void> Function(int projectId) onSwitch;
  final bool loading;
  final String? error;
  final int today;
  final int overdue;
  final int openLeads;
  final int pendingBookings;
  final int openTickets;
  final List<Map<String, dynamic>> dueToday;
  final List<Map<String, dynamic>> overdueRows;
  final Future<void> Function() onRefresh;
  final VoidCallback onNewEnquiry;
  final void Function([String bucket]) onFollowUps;
  final VoidCallback onLeads;
  final VoidCallback onBookings;
  final VoidCallback onTickets;
  final Future<void> Function(Map<String, dynamic> row) onOpenDue;

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      color: NirmaanColors.accent,
      onRefresh: onRefresh,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
        children: [
          HomeHero(
            displayName: displayName,
            roleName: roleName,
            switcher: ProjectSwitcher(
              projectName: projectName,
              projectSiteMeta: projectSiteMeta,
              projects: projects,
              activeProjectId: activeProjectId,
              attention: const [],
              onSwitch: onSwitch,
            ),
            stats: [
              HeroStat(value: loading && dueToday.isEmpty ? '–' : '$today', label: 'Due today', onTap: () => onFollowUps('today')),
              HeroStat(value: '$overdue', label: 'Overdue', alert: overdue > 0, onTap: () => onFollowUps('overdue')),
              HeroStat(value: '$openTickets', label: 'Open tickets', onTap: onTickets),
            ],
          ),
          const SizedBox(height: 22),
          const SectionEyebrow('Quick actions'),
          const SizedBox(height: 10),
          ActionTile(
            icon: Icons.person_add_alt_1_outlined,
            title: 'New enquiry',
            subtitle: 'Name, mobile and what they want',
            primary: true,
            onTap: onNewEnquiry,
          ),
          const SizedBox(height: 10),
          QuickActionGrid(
            tiles: [
              QuickTile(
                icon: Icons.event_outlined,
                label: 'Follow-ups',
                caption: today + overdue > 0 ? '${today + overdue} waiting' : 'All clear',
                badge: overdue,
                onTap: () => onFollowUps(overdue > 0 ? 'overdue' : 'today'),
              ),
              QuickTile(
                icon: Icons.person_search_outlined,
                label: 'Enquiries',
                caption: openLeads > 0 ? '$openLeads open' : 'No open leads',
                onTap: onLeads,
              ),
              QuickTile(
                icon: Icons.home_work_outlined,
                label: 'Bookings',
                caption: pendingBookings > 0 ? '$pendingBookings waiting approval' : 'Flats and payments',
                onTap: onBookings,
              ),
              QuickTile(
                icon: Icons.confirmation_number_outlined,
                label: 'Complaints',
                caption: openTickets > 0 ? '$openTickets open' : 'All clear',
                badge: openTickets,
                onTap: onTickets,
              ),
            ],
          ),
          const SizedBox(height: 24),
          Row(
            children: [
              Expanded(child: SectionEyebrow(overdueRows.isNotEmpty ? 'Overdue' : 'Due today')),
              if (!loading && (overdueRows.isNotEmpty || dueToday.isNotEmpty))
                TextButton(
                  onPressed: () => onFollowUps(overdueRows.isNotEmpty ? 'overdue' : 'today'),
                  style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
                  child: const Text('See all'),
                ),
            ],
          ),
          const SizedBox(height: 6),
          if (loading && dueToday.isEmpty && overdueRows.isEmpty)
            const SkeletonList(count: 3, itemHeight: 72)
          else if (error != null && dueToday.isEmpty && overdueRows.isEmpty)
            StateMessage.error(message: error!, onAction: onRefresh)
          else if (overdueRows.isEmpty && dueToday.isEmpty)
            const StateMessage(icon: Icons.event_available_outlined, title: 'Nothing due today', message: 'Follow-ups you set for today appear here.')
          else
            for (final row in (overdueRows.isNotEmpty ? overdueRows : dueToday).take(5)) ...[
              SalesCard(
                onTap: () => onOpenDue(row),
                alert: overdueRows.isNotEmpty,
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('${row['title'] ?? row['customer_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                          const SizedBox(height: 3),
                          Text(
                            [
                              '${row['kind']}' == 'booking' ? 'Booking' : 'Enquiry',
                              if ('${row['next_follow_up_task'] ?? ''}'.trim().isNotEmpty) '${row['next_follow_up_task']}',
                            ].join(' · '),
                            style: TextStyle(color: NirmaanColors.muted, fontSize: 13),
                          ),
                        ],
                      ),
                    ),
                    CallButton(mobile: '${row['customer_mobile'] ?? ''}'),
                  ],
                ),
              ),
              const SizedBox(height: 8),
            ],
        ],
      ),
    );
  }
}
