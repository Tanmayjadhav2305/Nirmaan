class PageMeta {
  const PageMeta({this.current = 1, this.last = 1, this.total = 0});

  final int current;
  final int last;
  final int total;

  bool get hasMore => current < last;

  factory PageMeta.from(dynamic raw) {
    final map = raw is Map ? Map<String, dynamic>.from(raw) : const <String, dynamic>{};
    int n(Object? v, [int fallback = 0]) => v is int ? v : (v is num ? v.toInt() : int.tryParse('$v') ?? fallback);
    return PageMeta(
      current: n(map['current_page'], 1),
      last: n(map['last_page'], 1),
      total: n(map['total']),
    );
  }
}
