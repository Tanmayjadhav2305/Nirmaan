import 'api_client.dart';

class AttendanceApi {
  AttendanceApi({this.baseUrl, this.projectId});

  final String? baseUrl;
  int? projectId;

  void setProject(int? id) => projectId = id;

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  Future<Map<String, dynamic>> day(String token, {String? date}) async {
    return _client.get(
      '/labour-attendance/day',
      token: token,
      query: {if (date != null && date.isNotEmpty) 'date': date},
    );
  }

  Future<Map<String, dynamic>> save(
    String token, {
    required int labourContractorId,
    required String date,
    required int headcount,
    String? remarks,
  }) {
    return _client.post(
      '/labour-attendance',
      token: token,
      body: {
        'labour_contractor_id': labourContractorId,
        'attendance_date': date,
        'headcount': headcount,
        if (remarks != null && remarks.trim().isNotEmpty) 'remarks': remarks.trim(),
      },
    );
  }

  Future<Map<String, dynamic>> list(String token, {String? from, String? to}) {
    return _client.get(
      '/labour-attendance',
      token: token,
      query: {
        if (from != null && from.isNotEmpty) 'from': from,
        if (to != null && to.isNotEmpty) 'to': to,
      },
    );
  }
}
