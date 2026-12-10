import 'package:image_picker/image_picker.dart';

import 'api_client.dart';

class ComplaintApi {
  ComplaintApi({this.baseUrl, this.projectId});

  final String? baseUrl;
  int? projectId;

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  void setProject(int? id) {
    projectId = id;
  }

  Future<Map<String, dynamic>> masters(String token) {
    return _client.get('/complaints/masters', token: token);
  }

  /// Open tickets needing attention, grouped by project (no X-Project-Id required).
  Future<Map<String, dynamic>> attention(String token) {
    return _client.get('/complaints/attention', token: token);
  }

  Future<List<Map<String, dynamic>>> list(String token, {required String tab}) async {
    final data = await _client.get('/complaints', token: token, query: {'tab': tab, 'mine': '1', 'per_page': '200'});
    return (data['data'] as List<dynamic>? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
  }

  Future<Map<String, dynamic>> show(String token, int id) async {
    final data = await _client.get('/complaints/$id', token: token);
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  Future<Map<String, dynamic>> assignLabour({
    required String token,
    required int id,
    required int labourContractorId,
    String? instruction,
    String? workOnAt,
  }) async {
    final data = await _client.post(
      '/complaints/$id/assign-labour',
      token: token,
      body: {'labour_contractor_id': labourContractorId, 'labour_instruction': instruction, 'work_on_at': workOnAt},
    );
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  Future<Map<String, dynamic>> resolve({
    required String token,
    required int id,
    required String notes,
    String? doneBy,
    String? pondingTest,
    List<XFile> beforePhotos = const [],
    required List<XFile> afterPhotos,
  }) async {
    final data = await _client.multipart(
      '/complaints/$id/resolve',
      token: token,
      fields: {
        'resolution_notes': notes,
        if (doneBy != null && doneBy.isNotEmpty) 'done_by': doneBy,
        if (pondingTest != null && pondingTest.isNotEmpty) 'ponding_test': pondingTest,
      },
      // Laravel reads `before_photos[0]`, `after_photos[0]`… as arrays.
      files: {
        for (var i = 0; i < beforePhotos.length; i++) 'before_photos[$i]': beforePhotos[i],
        for (var i = 0; i < afterPhotos.length; i++) 'after_photos[$i]': afterPhotos[i],
      },
    );
    return Map<String, dynamic>.from(data['data'] as Map);
  }
}
