import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../config/env.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.status, this.code});

  final String message;
  final int? status;

  /// Machine-readable reason from the API, e.g. `password_change_required`.
  final String? code;

  bool get isNetwork => status == null;

  @override
  String toString() => message;
}

typedef UnauthorizedHandler = FutureOr<void> Function();

const _unreachable = 'Unable to connect. Check your internet connection and try again.';

class ApiClient {
  ApiClient({String? baseUrl, this.projectId, this.onUnauthorized}) : baseUrl = baseUrl ?? kApiBaseUrl;

  /// One keep-alive connection pool for the whole app instead of a new socket per request.
  static http.Client _http = http.Client();

  /// Tests swap in a fake client so screens render without a server.
  @visibleForTesting
  static set httpClient(http.Client client) => _http = client;

  /// Called on any 401 from any client (session expired or revoked).
  static UnauthorizedHandler? onAnyUnauthorized;

  /// Called when the API refuses work until the user sets a new password.
  static UnauthorizedHandler? onPasswordChangeRequired;

  final String baseUrl;
  int? projectId;
  UnauthorizedHandler? onUnauthorized;

  Map<String, String> _headers({String? token, bool json = true}) {
    return {
      'Accept': 'application/json',
      if (json) 'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
      if (projectId != null) 'X-Project-Id': '$projectId',
    };
  }

  Future<Map<String, dynamic>> post(String path, {Map<String, dynamic>? body, String? token}) {
    return _guard(
      () => _http.post(
        Uri.parse('$baseUrl$path'),
        headers: _headers(token: token),
        body: jsonEncode(body ?? {}),
      ),
      const Duration(seconds: 20),
    );
  }

  Future<Map<String, dynamic>> get(String path, {String? token, Map<String, String>? query}) {
    final uri = Uri.parse('$baseUrl$path').replace(queryParameters: query);
    return _guard(() => _http.get(uri, headers: _headers(token: token, json: false)), const Duration(seconds: 15));
  }

  Future<Map<String, dynamic>> delete(String path, {String? token}) {
    return _guard(
      () => _http.delete(Uri.parse('$baseUrl$path'), headers: _headers(token: token, json: false)),
      const Duration(seconds: 15),
    );
  }

  /// Multipart POST used for photo uploads. Null files are skipped.
  Future<Map<String, dynamic>> multipart(
    String path, {
    required String token,
    Map<String, String> fields = const {},
    Map<String, XFile?> files = const {},
  }) async {
    final request = http.MultipartRequest('POST', Uri.parse('$baseUrl$path'))
      ..headers.addAll(_headers(token: token, json: false))
      ..fields.addAll(fields);
    for (final entry in files.entries) {
      final file = entry.value;
      if (file == null) continue;
      request.files.add(
        http.MultipartFile.fromBytes(
          entry.key,
          await file.readAsBytes(),
          filename: file.name.isEmpty ? '${entry.key}.jpg' : file.name,
        ),
      );
    }
    return _guard(
      () async => http.Response.fromStream(await _http.send(request)),
      const Duration(seconds: 60),
      timeoutMessage: 'Upload timed out. Check your connection and try again.',
    );
  }

  Future<Map<String, dynamic>> _guard(
    Future<http.Response> Function() send,
    Duration timeout, {
    String timeoutMessage = 'Request timed out. Check your connection.',
  }) async {
    final http.Response response;
    try {
      response = await send().timeout(timeout);
    } on TimeoutException {
      throw ApiException(timeoutMessage);
    } on http.ClientException {
      throw ApiException(_unreachable);
    }
    return _decode(response);
  }

  Map<String, dynamic> _decode(http.Response response) {
    Map<String, dynamic> data;
    try {
      data = response.body.isEmpty ? <String, dynamic>{} : jsonDecode(response.body) as Map<String, dynamic>;
    } on FormatException {
      data = <String, dynamic>{};
    }
    if (response.statusCode >= 400) {
      final code = data['code'] as String?;
      if (response.statusCode == 401) {
        (onUnauthorized ?? onAnyUnauthorized)?.call();
      }
      if (response.statusCode == 403 && code == 'password_change_required') {
        onPasswordChangeRequired?.call();
      }
      throw ApiException(
        humanizeApiMessage(
          (data['message'] as String?) ?? 'Request failed',
          status: response.statusCode,
          errors: data['errors'] as Map<String, dynamic>?,
        ),
        status: response.statusCode,
        code: code,
      );
    }
    return data;
  }
}

bool _looksTechnical(String message) {
  final lower = message.toLowerCase();
  return message.length > 280 ||
      lower.contains('sqlstate') ||
      lower.contains('stack trace') ||
      lower.contains('typeerror') ||
      lower.contains('econnrefused') ||
      lower.contains('illuminate\\') ||
      lower.contains('symfony\\') ||
      lower.contains('fatal error') ||
      lower.contains('pdoexception') ||
      lower.contains('curl error');
}

String? _firstValidationError(Map<String, dynamic>? errors) {
  if (errors == null || errors.isEmpty) return null;
  final first = errors.values.first;
  if (first is List && first.isNotEmpty) return first.first.toString();
  if (first is String && first.isNotEmpty) return first;
  return null;
}

String humanizeApiMessage(String raw, {int? status, Map<String, dynamic>? errors}) {
  final message = raw.trim();
  final validation = _firstValidationError(errors);

  if (status == 401) {
    if (validation != null) return validation;
    return message.isEmpty || message == 'Unauthenticated.' || _looksTechnical(message)
        ? 'Session expired. Please sign in again.'
        : message;
  }
  if (status == 403) {
    if (validation != null) return validation;
    if (message == 'Forbidden.' || message == 'Forbidden') {
      return 'You do not have permission for this action.';
    }
    if (message == 'Forbidden for this role.') {
      return 'Your role cannot do this. Switch to the right account.';
    }
    return _looksTechnical(message) ? 'You do not have permission for this action.' : message;
  }
  if (status == 404) {
    return validation ??
        (message.isNotEmpty && !_looksTechnical(message) ? message : 'That item could not be found.');
  }
  if (status == 413) return 'Photo is too large. Choose a smaller photo.';
  if (status == 422) {
    return validation ??
        (message.isNotEmpty && !_looksTechnical(message) ? message : 'Please check the form and try again.');
  }
  if (status == 429) {
    return validation ??
        (message.isNotEmpty && !_looksTechnical(message)
            ? message
            : 'Too many attempts. Wait a moment and try again.');
  }
  if (status != null && status >= 500) {
    return 'Something went wrong on our side. Please try again in a moment.';
  }
  if (message == 'Forbidden.' || message == 'Forbidden') {
    return 'You do not have permission for this action.';
  }
  if (validation != null) return validation;
  if (message.isEmpty || _looksTechnical(message)) {
    return 'Something went wrong. Please try again.';
  }
  return message;
}
