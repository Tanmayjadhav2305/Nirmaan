import 'package:image_picker/image_picker.dart';

import 'api_client.dart';

/// Additional site expenses added by supervisors and engineers.
class ExpenseApi {
  ExpenseApi({this.baseUrl, this.projectId});

  final String? baseUrl;
  int? projectId;

  void setProject(int? id) => projectId = id;

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  Future<List<Map<String, dynamic>>> categories(String token) async {
    final data = await _client.get('/expenses/categories', token: token);
    return _rows(data['data']);
  }

  /// Only the caller's own expenses come back. [status] is pending|approved|rejected|withdrawn, or empty for all.
  Future<ExpensePage> list(String token, {String status = '', int page = 1}) async {
    final data = await _client.get(
      '/expenses',
      token: token,
      query: {if (status.isNotEmpty) 'status': status, 'page': '$page', 'per_page': '25'},
    );
    final meta = Map<String, dynamic>.from(data['meta'] as Map? ?? {});
    return ExpensePage(
      rows: _rows(data['data']),
      counts: {
        for (final e in Map<String, dynamic>.from(data['counts'] as Map? ?? {}).entries)
          e.key: (e.value as num?)?.toInt() ?? 0,
      },
      currentPage: (meta['current_page'] as num?)?.toInt() ?? 1,
      lastPage: (meta['last_page'] as num?)?.toInt() ?? 1,
    );
  }

  Future<Map<String, dynamic>> show(String token, int id) async {
    final data = await _client.get('/expenses/$id', token: token);
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  Future<Map<String, dynamic>> create({
    required String token,
    required Map<String, String> fields,
    List<XFile> photos = const [],
  }) async {
    final data = await _client.multipart('/expenses', token: token, fields: fields, files: _photoFiles(photos));
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  /// Corrects a waiting or rejected expense. A rejected one goes back to waiting.
  Future<Map<String, dynamic>> update({
    required String token,
    required int id,
    required Map<String, String> fields,
    List<XFile> photos = const [],
  }) async {
    final data = await _client.multipart(
      '/expenses/$id/update',
      token: token,
      fields: fields,
      files: _photoFiles(photos),
    );
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  Future<Map<String, dynamic>> withdraw(String token, int id) async {
    final data = await _client.post('/expenses/$id/withdraw', token: token);
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  /// Laravel reads `photos[0]`, `photos[1]`… as the photos array.
  static Map<String, XFile?> _photoFiles(List<XFile> photos) => {
    for (var i = 0; i < photos.length; i++) 'photos[$i]': photos[i],
  };

  static List<Map<String, dynamic>> _rows(dynamic value) =>
      (value as List<dynamic>? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
}

class ExpensePage {
  const ExpensePage({required this.rows, required this.counts, required this.currentPage, required this.lastPage});

  final List<Map<String, dynamic>> rows;
  final Map<String, int> counts;
  final int currentPage;
  final int lastPage;

  bool get hasMore => currentPage < lastPage;
}
