import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import 'api_client.dart';

class ComplaintApi {
  ComplaintApi({
    this.baseUrl = 'http://127.0.0.1:8000/api',
    this.projectId,
  });

  final String baseUrl;
  final int? projectId;

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  Map<String, String> get _projectHeaders => {
        if (projectId != null) 'X-Project-Id': '$projectId',
      };

  Future<Map<String, dynamic>> masters(String token) {
    return _client.get('/complaints/masters', token: token);
  }

  Future<List<Map<String, dynamic>>> list(
    String token, {
    required String tab,
  }) async {
    final data = await _client.get(
      '/complaints',
      token: token,
      query: {'tab': tab, 'mine': '1'},
    );
    return (data['data'] as List<dynamic>? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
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
      body: {
        'labour_contractor_id': labourContractorId,
        'labour_instruction': instruction,
        'work_on_at': workOnAt,
      },
    );
    return Map<String, dynamic>.from(data['data'] as Map);
  }

  Future<Map<String, dynamic>> resolve({
    required String token,
    required int id,
    required String notes,
    String? doneBy,
    String? pondingTest,
    XFile? beforePhoto,
    required XFile afterPhoto,
  }) async {
    final request = http.MultipartRequest(
      'POST',
      Uri.parse('$baseUrl/complaints/$id/resolve'),
    );
    request.headers['Accept'] = 'application/json';
    request.headers['Authorization'] = 'Bearer $token';
    request.headers.addAll(_projectHeaders);
    request.fields['resolution_notes'] = notes;
    if (doneBy != null && doneBy.isNotEmpty) {
      request.fields['done_by'] = doneBy;
    }
    if (pondingTest != null && pondingTest.isNotEmpty) {
      request.fields['ponding_test'] = pondingTest;
    }
    if (beforePhoto != null) {
      final beforeBytes = await beforePhoto.readAsBytes();
      request.files.add(http.MultipartFile.fromBytes(
        'before_photo',
        beforeBytes,
        filename: beforePhoto.name.isEmpty ? 'before.jpg' : beforePhoto.name,
      ));
    }
    final afterBytes = await afterPhoto.readAsBytes();
    request.files.add(http.MultipartFile.fromBytes(
      'after_photo',
      afterBytes,
      filename: afterPhoto.name.isEmpty ? 'after.jpg' : afterPhoto.name,
    ));

    final streamed = await request.send().timeout(const Duration(seconds: 45));
    final response = await http.Response.fromStream(streamed);
    final body = response.body.isEmpty
        ? <String, dynamic>{}
        : jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode >= 400) {
      throw ApiException(
        humanizeApiMessage(
          (body['message'] as String?) ?? 'Resolve failed',
          status: response.statusCode,
          errors: body['errors'] as Map<String, dynamic>?,
        ),
        status: response.statusCode,
      );
    }
    return Map<String, dynamic>.from(body['data'] as Map);
  }
}
