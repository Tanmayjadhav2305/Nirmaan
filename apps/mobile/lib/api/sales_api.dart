import 'package:image_picker/image_picker.dart';

import 'api_client.dart';

List<Map<String, dynamic>> asMapList(dynamic value) {
  return (value as List<dynamic>? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
}

Map<String, dynamic> asMap(dynamic value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) return Map<String, dynamic>.from(value);
  return <String, dynamic>{};
}

class SalesApi {
  SalesApi({this.baseUrl, this.projectId});

  final String? baseUrl;
  int? projectId;

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  void setProject(int? id) {
    projectId = id;
  }

  Future<Map<String, dynamic>> enquiries(
    String token, {
    String? status,
    String? q,
    int page = 1,
    int perPage = 25,
  }) {
    return _client.get(
      '/enquiries',
      token: token,
      query: {
        'page': '$page',
        'per_page': '$perPage',
        if (status != null && status.isNotEmpty) 'status': status,
        if (q != null && q.trim().isNotEmpty) 'q': q.trim(),
      },
    );
  }

  Future<Map<String, dynamic>> enquiry(String token, int id) async {
    final data = await _client.get('/enquiries/$id', token: token);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> createEnquiry(String token, Map<String, dynamic> body) async {
    final data = await _client.post('/enquiries', token: token, body: body);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> updateEnquiryStatus(
    String token,
    int id, {
    required String status,
    String? lostReason,
  }) async {
    final data = await _client.post(
      '/enquiries/$id/status',
      token: token,
      body: {'status': status, 'lost_reason': ?lostReason},
    );
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> addEnquiryNote(
    String token,
    int id, {
    required String body,
    String? nextFollowUpAt,
    String? task,
  }) async {
    final data = await _client.post(
      '/enquiries/$id/notes',
      token: token,
      body: {
        'body': body,
        'next_follow_up_at': ?nextFollowUpAt,
        if (task != null && task.isNotEmpty) 'task': task,
      },
    );
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> enquiryFollowUpDone(String token, int id) async {
    final data = await _client.post('/enquiries/$id/follow-up-done', token: token);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> scheduleEnquiryFollowUp(
    String token,
    int id, {
    required String nextFollowUpAt,
    String? task,
  }) async {
    final data = await _client.post(
      '/enquiries/$id/follow-up',
      token: token,
      body: {'next_follow_up_at': nextFollowUpAt, if (task != null && task.isNotEmpty) 'task': task},
    );
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> clearEnquiryFollowUp(String token, int id, {String? reason}) async {
    final data = await _client.post('/enquiries/$id/follow-up/clear', token: token, body: {'reason': reason});
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> followUps(
    String token, {
    String? q,
    String? kind,
    String? bucket,
    int page = 1,
    int perPage = 25,
  }) {
    return _client.get(
      '/bookings/follow-ups',
      token: token,
      query: {
        'page': '$page',
        'per_page': '$perPage',
        if (q != null && q.trim().isNotEmpty) 'q': q.trim(),
        if (kind != null && kind.isNotEmpty) 'kind': kind,
        if (bucket != null && bucket.isNotEmpty) 'bucket': bucket,
      },
    );
  }

  Future<Map<String, dynamic>> flats(String token, {String? wing}) {
    return _client.get('/flats', token: token, query: {if (wing != null && wing.isNotEmpty) 'wing': wing});
  }

  Future<Map<String, dynamic>> bookings(
    String token, {
    String? q,
    String? stage,
    String? queue,
    int page = 1,
    int perPage = 25,
  }) {
    return _client.get(
      '/bookings',
      token: token,
      query: {
        'page': '$page',
        'per_page': '$perPage',
        if (q != null && q.trim().isNotEmpty) 'q': q.trim(),
        if (stage != null && stage.isNotEmpty) 'stage': stage,
        if (queue != null && queue.isNotEmpty) 'queue': queue,
      },
    );
  }

  Future<Map<String, dynamic>> booking(String token, int id) async {
    final data = await _client.get('/bookings/$id', token: token);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> createBooking(String token, Map<String, dynamic> body) async {
    final data = await _client.post('/bookings', token: token, body: body);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> updateBookingStage(String token, int id, Map<String, dynamic> body) async {
    final data = await _client.post('/bookings/$id/stage', token: token, body: body);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> addBookingNote(
    String token,
    int id, {
    required String body,
    String? nextFollowUpAt,
    String? task,
  }) async {
    final data = await _client.post(
      '/bookings/$id/notes',
      token: token,
      body: {
        'body': body,
        'next_follow_up_at': ?nextFollowUpAt,
        if (task != null && task.isNotEmpty) 'task': task,
      },
    );
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> bookingFollowUpDone(String token, int id) async {
    final data = await _client.post('/bookings/$id/follow-up-done', token: token);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> scheduleBookingFollowUp(
    String token,
    int id, {
    required String nextFollowUpAt,
    String? task,
  }) async {
    final data = await _client.post(
      '/bookings/$id/follow-up',
      token: token,
      body: {'next_follow_up_at': nextFollowUpAt, if (task != null && task.isNotEmpty) 'task': task},
    );
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> clearBookingFollowUp(String token, int id, {String? reason}) async {
    final data = await _client.post('/bookings/$id/follow-up/clear', token: token, body: {'reason': reason});
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> addBookingPayment(String token, int id, Map<String, dynamic> body) async {
    final data = await _client.post('/bookings/$id/payments', token: token, body: body);
    return asMap(data['data']);
  }

  Future<List<Map<String, dynamic>>> paymentModes(String token) async {
    final data = await _client.get('/payment-modes', token: token);
    return asMapList(data['data']);
  }

  Future<Map<String, dynamic>> complaints(String token, {required String tab, String? q, int page = 1, int perPage = 25}) {
    return _client.get(
      '/complaints',
      token: token,
      query: {
        'tab': tab,
        'mine': '0',
        'page': '$page',
        'per_page': '$perPage',
        if (q != null && q.trim().isNotEmpty) 'q': q.trim(),
      },
    );
  }

  Future<Map<String, dynamic>> complaintMasters(String token) {
    return _client.get('/complaints/masters', token: token);
  }

  Future<Map<String, dynamic>> complaint(String token, int id) async {
    final data = await _client.get('/complaints/$id', token: token);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> createComplaint(
    String token, {
    required Map<String, String> fields,
    List<XFile> photos = const [],
  }) async {
    if (photos.isEmpty) {
      const idKeys = {'booking_id', 'flat_id', 'assigned_engineer_id'};
      final body = <String, dynamic>{
        for (final e in fields.entries) e.key: idKeys.contains(e.key) ? int.tryParse(e.value) ?? e.value : e.value,
      };
      final data = await _client.post('/complaints', token: token, body: body);
      return asMap(data['data']);
    }
    final data = await _client.multipart(
      '/complaints',
      token: token,
      fields: fields,
      files: {for (var i = 0; i < photos.length; i++) 'photos[$i]': photos[i]},
    );
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> closeComplaint(String token, int id) async {
    final data = await _client.post('/complaints/$id/close', token: token);
    return asMap(data['data']);
  }

  Future<Map<String, dynamic>> reopenComplaint(
    String token,
    int id, {
    required String reason,
    required String fixBy,
    int? engineerId,
  }) async {
    final data = await _client.post(
      '/complaints/$id/reopen',
      token: token,
      body: {
        'reason': reason,
        'fix_by': fixBy,
        'assigned_engineer_id': ?engineerId,
      },
    );
    return asMap(data['data']);
  }
}
