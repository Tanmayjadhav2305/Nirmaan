import 'package:flutter/material.dart';

import '../theme/nirmaan_theme.dart';

int? asInt(Object? v) => v is int ? v : (v is num ? v.toInt() : int.tryParse('$v'));

String helloOnly() {
  final h = DateTime.now().hour;
  if (h < 12) return 'Good morning';
  if (h < 17) return 'Good afternoon';
  return 'Good evening';
}

/// Navy summary card: greeting, project and the three numbers that matter today.
class HomeHero extends StatelessWidget {
  const HomeHero({super.key, required this.displayName, required this.roleName, required this.switcher, required this.stats});

  final String displayName;
  final String roleName;
  final Widget switcher;
  final List<HeroStat> stats;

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
                        helloOnly(),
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

class HeroStat extends StatelessWidget {
  const HeroStat({super.key, required this.value, required this.label, this.alert = false, this.onTap});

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
class ProjectSwitcher extends StatelessWidget {
  const ProjectSwitcher({
    super.key,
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
      if (asInt(row['project_id']) == id) return (row['open_count'] as num?)?.toInt() ?? 0;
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
                  final id = asInt(p['id']);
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
                        : Text(
                            attention.isEmpty ? 'Tap to switch' : 'No open tickets',
                            style: TextStyle(color: NirmaanColors.faint, fontSize: 12),
                          ),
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

class ActionTile extends StatelessWidget {
  const ActionTile({
    super.key,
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

class QuickTile extends StatelessWidget {
  const QuickTile({
    super.key,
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

/// Two-column quick-action grid matching supervisor Home.
class QuickActionGrid extends StatelessWidget {
  const QuickActionGrid({super.key, required this.tiles});

  final List<Widget> tiles;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        const gap = 10.0;
        final cols = tiles.length <= 2 ? tiles.length.clamp(1, 2) : 2;
        final tileW = (constraints.maxWidth - gap * (cols - 1)) / cols;
        return Wrap(
          spacing: gap,
          runSpacing: gap,
          children: [
            for (var i = 0; i < tiles.length; i++)
              SizedBox(
                width: tiles.length == 3 && i == 2 ? constraints.maxWidth : tileW,
                child: tiles[i],
              ),
          ],
        );
      },
    );
  }
}
