import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';

class AuthUser {
  AuthUser({
    required this.id,
    required this.name,
    required this.email,
    required this.roleCode,
    required this.roleName,
    required this.projects,
  });

  final int id;
  final String name;
  final String email;
  final String roleCode;
  final String roleName;
  final List<Map<String, dynamic>> projects;

  factory AuthUser.fromJson(Map<String, dynamic> json) {
    final role = json['role'] as Map<String, dynamic>? ?? {};
    final projects = (json['projects'] as List<dynamic>? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    return AuthUser(
      id: json['id'] as int,
      name: json['name'] as String,
      email: json['email'] as String,
      roleCode: role['code'] as String? ?? '',
      roleName: role['name'] as String? ?? '',
      projects: projects,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'email': email,
        'role': {'code': roleCode, 'name': roleName},
        'projects': projects,
      };

  int? get primaryProjectId {
    if (projects.isEmpty) return null;
    final id = projects.first['id'];
    if (id is int) return id;
    if (id is num) return id.toInt();
    return int.tryParse('$id');
  }

  bool get isSupervisor => roleCode == 'gj';
  bool get isEngineer => roleCode == 'rm';
  bool get isOwner => roleCode == 'mc';

  /// Office roles use the responsive web portal (Sales / Accounts / Owner).
  bool get isOfficeRole =>
      roleCode == 'ps' || roleCode == 'ks' || roleCode == 'mc';
}

class AuthState extends ChangeNotifier {
  AuthState({ApiClient? api}) : _api = api ?? ApiClient() {
    _api.onUnauthorized = () {
      logout(localOnly: true);
    };
  }

  final ApiClient _api;
  static const _tokenKey = 'nirmaan_token';
  static const _userKey = 'nirmaan_user';

  String? token;
  AuthUser? user;
  bool loading = true;

  bool get isAuthenticated => token != null && user != null;

  ApiClient get api {
    _api.projectId = user?.primaryProjectId;
    return _api;
  }

  Future<void> bootstrap() async {
    final prefs = await SharedPreferences.getInstance();
    token = prefs.getString(_tokenKey);
    final raw = prefs.getString(_userKey);
    if (token != null && raw != null) {
      user = AuthUser.fromJson(jsonDecode(raw) as Map<String, dynamic>);
      _api.projectId = user?.primaryProjectId;
      try {
        final me = await api.get('/me', token: token);
        user = AuthUser.fromJson(me['user'] as Map<String, dynamic>);
        _api.projectId = user?.primaryProjectId;
        await prefs.setString(_userKey, jsonEncode(user!.toJson()));
      } catch (_) {
        await logout(localOnly: true);
      }
    }
    loading = false;
    notifyListeners();
  }

  Future<void> login(String email, String password) async {
    final data = await api.post('/login', body: {
      'email': email,
      'password': password,
    });
    token = data['token'] as String;
    user = AuthUser.fromJson(data['user'] as Map<String, dynamic>);
    _api.projectId = user?.primaryProjectId;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, token!);
    await prefs.setString(_userKey, jsonEncode(user!.toJson()));
    notifyListeners();
  }

  Future<void> logout({bool localOnly = false}) async {
    try {
      if (!localOnly && token != null) {
        await api.post('/logout', token: token);
      }
    } catch (_) {}
    token = null;
    user = null;
    _api.projectId = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
    await prefs.remove(_userKey);
    notifyListeners();
  }
}
