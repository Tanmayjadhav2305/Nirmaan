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
    return (value as List<dynamic>? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
  }
}

class DeliveryApi {
  DeliveryApi({this.baseUrl, this.projectId});

  final String? baseUrl;
  int? projectId;
  DeliveryMasters? _cachedMasters;
  DateTime? _mastersCachedAt;

  void setProject(int? id) {
    if (projectId == id) return;
    projectId = id;
    _cachedMasters = null;
    _mastersCachedAt = null;
  }

  ApiClient get _client => ApiClient(baseUrl: baseUrl, projectId: projectId);

  Future<DeliveryMasters> masters(String token, {bool force = false}) async {
    final fresh = _mastersCachedAt != null && DateTime.now().difference(_mastersCachedAt!) < const Duration(minutes: 5);
    if (!force && _cachedMasters != null && fresh) {
      return _cachedMasters!;
    }

    final data = await _client.get('/materials/masters', token: token);
    _cachedMasters = DeliveryMasters.fromJson(data);
    _mastersCachedAt = DateTime.now();
    return _cachedMasters!;
  }

  Future<List<Map<String, dynamic>>> today(String token) async {
    return list(token, filter: 'this_week', perPage: 10);
  }

  Future<List<Map<String, dynamic>>> list(String token, {String filter = 'this_week', int perPage = 50}) async {
    final data = await _client.get('/deliveries', token: token, query: {'filter': filter, 'per_page': '$perPage'});
    return (data['data'] as List<dynamic>? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
  }

  Future<Map<String, dynamic>> create({
    required String token,
    required Map<String, String> fields,
    List<XFile> materialPhotos = const [],
    List<XFile> challanPhotos = const [],
  }) async {
    final data = await _client.multipart(
      '/deliveries',
      token: token,
      fields: fields,
      // Laravel reads `challan_photos[0]`, `challan_photos[1]`… as one array.
      files: {
        for (var i = 0; i < materialPhotos.length; i++) 'material_photos[$i]': materialPhotos[i],
        for (var i = 0; i < challanPhotos.length; i++) 'challan_photos[$i]': challanPhotos[i],
      },
    );
    _mastersCachedAt = null; // refresh progress next open
    return data;
  }
}
