import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import 'api_client.dart';

class DeliveryMasters {
  DeliveryMasters({
    required this.suppliers,
    required this.materials,
    required this.unloadLocations,
    required this.plans,
  });

  final List<Map<String, dynamic>> suppliers;
  final List<Map<String, dynamic>> materials;
  final List<Map<String, dynamic>> unloadLocations;
  final List<Map<String, dynamic>> plans;

  factory DeliveryMasters.fromJson(Map<String, dynamic> json) {
    return DeliveryMasters(
      suppliers: _list(json['suppliers']),
      materials: _list(json['materials']),
      unloadLocations: _list(json['unload_locations']),
      plans: _list(json['plans']),
    );
  }

  static List<Map<String, dynamic>> _list(dynamic value) {
    return (value as List<dynamic>? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }
}

class DeliveryApi {
  DeliveryApi({this.baseUrl = 'http://127.0.0.1:8000/api', this.projectId});

  final String baseUrl;
  final int? projectId;
  DeliveryMasters? _cachedMasters;
  DateTime? _mastersCachedAt;

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  Future<DeliveryMasters> masters(String token, {bool force = false}) async {
    final fresh = _mastersCachedAt != null &&
        DateTime.now().difference(_mastersCachedAt!) < const Duration(minutes: 5);
    if (!force && _cachedMasters != null && fresh) {
      return _cachedMasters!;
    }

    final data = await _client.get('/materials/masters', token: token);
    _cachedMasters = DeliveryMasters.fromJson(data);
    _mastersCachedAt = DateTime.now();
    return _cachedMasters!;
  }

  Future<List<Map<String, dynamic>>> today(String token) async {
    final data = await _client.get(
      '/deliveries',
      token: token,
      query: {'filter': 'this_week', 'per_page': '10'},
    );
    return (data['data'] as List<dynamic>? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
  }

  Future<Map<String, dynamic>> create({
    required String token,
    required Map<String, String> fields,
    XFile? materialPhoto,
    XFile? challanPhoto,
  }) async {
    final request = http.MultipartRequest('POST', Uri.parse('$baseUrl/deliveries'));
    request.headers['Accept'] = 'application/json';
    request.headers['Authorization'] = 'Bearer $token';
    if (projectId != null) {
      request.headers['X-Project-Id'] = '$projectId';
    }
    request.fields.addAll(fields);

    if (materialPhoto != null) {
      final bytes = await materialPhoto.readAsBytes();
      request.files.add(http.MultipartFile.fromBytes(
        'material_photo',
        bytes,
        filename: materialPhoto.name,
      ));
    }
    if (challanPhoto != null) {
      final bytes = await challanPhoto.readAsBytes();
      request.files.add(http.MultipartFile.fromBytes(
        'challan_photo',
        bytes,
        filename: challanPhoto.name,
      ));
    }

    final streamed = await request.send().timeout(const Duration(seconds: 45));
    final body = await streamed.stream.bytesToString();
    final data = body.isEmpty ? <String, dynamic>{} : jsonDecode(body) as Map<String, dynamic>;
    if (streamed.statusCode >= 400) {
      throw ApiException(
        (data['message'] as String?) ?? 'Could not save delivery',
        status: streamed.statusCode,
      );
    }
    _mastersCachedAt = null; // refresh progress next open
    return data;
  }
}
