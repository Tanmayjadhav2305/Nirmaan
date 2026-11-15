import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

class ApiException implements Exception {
  ApiException(this.message, {this.status});

  final String message;
  final int? status;

  @override
  String toString() => message;
}

typedef UnauthorizedHandler = FutureOr<void> Function();

class ApiClient {
  ApiClient({
    this.baseUrl = 'http://127.0.0.1:8000/api',
    this.projectId,
    this.onUnauthorized,
  });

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

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
    String? token,
  }) async {
    try {
      final response = await http
          .post(
            Uri.parse('$baseUrl$path'),
            headers: _headers(token: token),
            body: jsonEncode(body ?? {}),
          )
          .timeout(const Duration(seconds: 20));
      return _decode(response);
    } on TimeoutException {
      throw ApiException('Request timed out. Check your connection.');
    } on http.ClientException {
      throw ApiException('Cannot reach the API. Is the server running?');
    }
  }

  Future<Map<String, dynamic>> get(
    String path, {
    String? token,
    Map<String, String>? query,
  }) async {
    try {
      final uri = Uri.parse('$baseUrl$path').replace(queryParameters: query);
      final response = await http
          .get(
            uri,
            headers: _headers(token: token, json: false),
          )
          .timeout(const Duration(seconds: 15));
      return _decode(response);
    } on TimeoutException {
      throw ApiException('Request timed out. Check your connection.');
    } on http.ClientException {
      throw ApiException('Cannot reach the API. Is the server running?');
    }
  }

  Map<String, dynamic> _decode(http.Response response) {
    final data = response.body.isEmpty
        ? <String, dynamic>{}
        : jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode >= 400) {
      if (response.statusCode == 401) {
        onUnauthorized?.call();
      }
      throw ApiException(
        humanizeApiMessage(
          (data['message'] as String?) ?? 'Request failed',
          status: response.statusCode,
          errors: data['errors'] as Map<String, dynamic>?,
        ),
        status: response.statusCode,
      );
    }
    return data;
  }
}

String humanizeApiMessage(
  String raw, {
  int? status,
  Map<String, dynamic>? errors,
}) {
  final message = raw.trim();
  if (status == 401) return 'Session expired. Please sign in again.';
  if (status == 403) {
    if (message == 'Forbidden.' || message == 'Forbidden') {
      return 'You do not have permission for this action.';
    }
    if (message == 'Forbidden for this role.') {
      return 'Your role cannot do this. Switch to the right account.';
    }
    return message;
  }
  if (status == 422 && errors != null && errors.isNotEmpty) {
    final first = errors.values.first;
    if (first is List && first.isNotEmpty) return first.first.toString();
  }
  if (status == 429) return 'Too many attempts. Wait a moment and try again.';
  if (status != null && status >= 500) {
    return 'Server error. Try again in a moment.';
  }
  if (message == 'Forbidden.' || message == 'Forbidden') {
    return 'You do not have permission for this action.';
  }
  return message.isEmpty ? 'Request failed' : message;
}
