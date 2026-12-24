import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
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
    this.mustChangePassword = false,
  });

  final int id;
  final String name;
  final String email;
  final String roleCode;
  final String roleName;
  final List<Map<String, dynamic>> projects;
  final bool mustChangePassword;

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
      mustChangePassword: json['must_change_password'] == true,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'email': email,
    'must_change_password': mustChangePassword,
    'role': {'code': roleCode, 'name': roleName},
    'projects': projects,
  };

  AuthUser copyWith({bool? mustChangePassword}) => AuthUser(
    id: id,
    name: name,
    email: email,
    roleCode: roleCode,
    roleName: roleName,
    projects: projects,
    mustChangePassword: mustChangePassword ?? this.mustChangePassword,
  );

  int? get primaryProjectId {
    if (projects.isEmpty) return null;
    final id = projects.first['id'];
    if (id is int) return id;
    if (id is num) return id.toInt();
    return int.tryParse('$id');
  }

  Map<String, dynamic>? projectFor(int? id) {
    if (id == null) return null;
    for (final p in projects) {
      final pid = p['id'];
      final asInt = pid is int ? pid : (pid is num ? pid.toInt() : int.tryParse('$pid'));
      if (asInt == id) return p;
    }
    return null;
  }

  String? projectNameFor(int? id) {
    final project = projectFor(id);
    if (project == null) return null;
    return '${project['name'] ?? 'Project'}';
  }

  String projectSiteMetaFor(int? id) {
    final project = projectFor(id);
    if (project == null) return '';
    final building = '${project['building_number'] ?? ''}'.trim();
    final address = '${project['address'] ?? ''}'.trim();
    return [
      if (building.isNotEmpty) 'Bldg $building',
      if (address.isNotEmpty) address,
    ].join(' · ');
  }

  bool get isSupervisor => roleCode == 'gj';
  bool get isEngineer => roleCode == 'rm';
  bool get isOwner => roleCode == 'mc';
  bool get isSales => roleCode == 'ps';

  /// Accounts and owner keep using the responsive web portal on the phone.
  bool get isOfficeRole => roleCode == 'ks' || roleCode == 'mc';
}

/// One signed-in browser or phone, as returned by `/auth/sessions`.
class DeviceSession {
  DeviceSession({
    required this.id,
    required this.isApp,
    required this.device,
    required this.current,
    this.ipAddress,
    this.lastActiveAt,
  });

  final String id;
  final bool isApp;
  final String device;
  final bool current;
  final String? ipAddress;
  final DateTime? lastActiveAt;

  factory DeviceSession.fromJson(Map<String, dynamic> json) => DeviceSession(
    id: json['id'] as String,
    isApp: json['client'] == 'app',
    device: json['device'] as String? ?? 'Unknown device',
    current: json['current'] == true,
    ipAddress: json['ip_address'] as String?,
    lastActiveAt: DateTime.tryParse('${json['last_active_at'] ?? ''}')?.toLocal(),
  );
}

class AuthState extends ChangeNotifier {
  AuthState({ApiClient? api}) : _api = api ?? ApiClient() {
    ApiClient.onAnyUnauthorized = () {
      if (token != null) logout(localOnly: true);
    };
    ApiClient.onPasswordChangeRequired = () {
      if (user != null && !user!.mustChangePassword) {
        user = user!.copyWith(mustChangePassword: true);
        notifyListeners();
      }
    };
  }

  final ApiClient _api;
  static const _tokenKey = 'nirmaan_token';
  static const _userKey = 'nirmaan_user';
  static const _projectKey = 'nirmaan_active_project';

  /// Android Keystore / iOS Keychain. The profile and project choice stay in
  /// SharedPreferences because they are not secrets.
  static const _secure = FlutterSecureStorage();

  String? token;
  AuthUser? user;
  int? activeProjectId;
  bool loading = true;

  bool get isAuthenticated => token != null && user != null;

  String get activeProjectName => user?.projectNameFor(activeProjectId) ?? 'No project';

  String get activeProjectSiteMeta => user?.projectSiteMetaFor(activeProjectId) ?? '';

  ApiClient get api {
    _api.projectId = activeProjectId ?? user?.primaryProjectId;
    return _api;
  }

  Future<void> bootstrap() async {
    final prefs = await SharedPreferences.getInstance();
    token = await _readToken(prefs);
    final raw = prefs.getString(_userKey);
    if (token != null && raw != null) {
      try {
        user = AuthUser.fromJson(jsonDecode(raw) as Map<String, dynamic>);
        activeProjectId = prefs.getInt(_projectKey) ?? user?.primaryProjectId;
        _syncProjectHeader();
        final me = await api.get('/me', token: token);
        await _storeUser(prefs, AuthUser.fromJson(me['user'] as Map<String, dynamic>));
        await _ensureActiveProject(prefs);
      } on ApiException catch (e) {
        // 401 already logged out via onAnyUnauthorized. Offline or server down:
        // keep the cached session so site staff are not signed out without signal.
        if (e.status == 401 && token != null) await logout(localOnly: true);
      } catch (_) {
        // Corrupt cached profile.
        await logout(localOnly: true);
      }
    } else if (token != null) {
      await logout(localOnly: true);
    }
    loading = false;
    notifyListeners();
  }

  Future<void> login(String email, String password) async {
    final data = await api.post('/login', body: {'email': email, 'password': password, 'device_name': _deviceName()});
    final prefs = await SharedPreferences.getInstance();
    token = data['token'] as String;
    await _secure.write(key: _tokenKey, value: token);
    await _storeUser(prefs, AuthUser.fromJson(data['user'] as Map<String, dynamic>));
    await _ensureActiveProject(prefs);
    notifyListeners();
  }

  /// Other devices are signed out by the server; this one stays signed in.
  Future<String> changePassword({required String current, required String next, required String confirm}) async {
    final data = await api.post(
      '/auth/password',
      token: token,
      body: {'current_password': current, 'password': next, 'password_confirmation': confirm},
    );
    final prefs = await SharedPreferences.getInstance();
    await _storeUser(prefs, AuthUser.fromJson(data['user'] as Map<String, dynamic>));
    notifyListeners();
    return data['message'] as String? ?? 'Password changed.';
  }

  Future<List<DeviceSession>> fetchSessions() async {
    final data = await api.get('/auth/sessions', token: token);
    return (data['data'] as List<dynamic>? ?? [])
        .map((e) => DeviceSession.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<String> revokeSession(String id) async {
    final data = await api.delete('/auth/sessions/${Uri.encodeComponent(id)}', token: token);
    return data['message'] as String? ?? 'Device signed out.';
  }

  Future<String> revokeOtherSessions() async {
    final data = await api.post('/auth/sessions/revoke-others', token: token);
    return data['message'] as String? ?? 'Other devices signed out.';
  }

  Future<void> setActiveProject(int projectId) async {
    if (user == null) return;
    final allowed = user!.projects.any((p) {
      final id = p['id'];
      final asInt = id is int ? id : (id is num ? id.toInt() : int.tryParse('$id'));
      return asInt == projectId;
    });
    if (!allowed || activeProjectId == projectId) return;

    activeProjectId = projectId;
    _syncProjectHeader();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setInt(_projectKey, projectId);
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
    activeProjectId = null;
    _api.projectId = null;
    try {
      await _secure.delete(key: _tokenKey);
    } catch (_) {}
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
    await prefs.remove(_userKey);
    await prefs.remove(_projectKey);
    notifyListeners();
  }

  /// Reads the token from secure storage, moving it there from SharedPreferences
  /// for installs that signed in before secure storage was used.
  Future<String?> _readToken(SharedPreferences prefs) async {
    try {
      final stored = await _secure.read(key: _tokenKey);
      if (stored != null) return stored;
      final legacy = prefs.getString(_tokenKey);
      if (legacy == null) return null;
      await _secure.write(key: _tokenKey, value: legacy);
      await prefs.remove(_tokenKey);
      return legacy;
    } catch (_) {
      // Keystore unavailable or reset (e.g. restored backup): sign in again.
      await prefs.remove(_tokenKey);
      return null;
    }
  }

  Future<void> _storeUser(SharedPreferences prefs, AuthUser next) async {
    user = next;
    await prefs.setString(_userKey, jsonEncode(next.toJson()));
  }

  static String _deviceName() {
    if (kIsWeb) return 'Web browser';
    return switch (defaultTargetPlatform) {
      TargetPlatform.android => 'Android phone',
      TargetPlatform.iOS => 'iPhone',
      _ => 'SB Realty app',
    };
  }

  Future<void> _ensureActiveProject(SharedPreferences prefs) async {
    final ids =
        user?.projects
            .map((p) {
              final id = p['id'];
              if (id is int) return id;
              if (id is num) return id.toInt();
              return int.tryParse('$id');
            })
            .whereType<int>()
            .toList() ??
        const <int>[];

    if (ids.isEmpty) {
      activeProjectId = null;
      await prefs.remove(_projectKey);
      _syncProjectHeader();
      return;
    }

    if (activeProjectId == null || !ids.contains(activeProjectId)) {
      activeProjectId = ids.first;
    }
    await prefs.setInt(_projectKey, activeProjectId!);
    _syncProjectHeader();
  }

  void _syncProjectHeader() {
    _api.projectId = activeProjectId ?? user?.primaryProjectId;
  }
}
