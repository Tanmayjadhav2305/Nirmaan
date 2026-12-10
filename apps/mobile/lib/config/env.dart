import 'package:flutter/foundation.dart';

/// API base URL, including the `/api` suffix.
///
/// Override per build:
/// `flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000/api`
/// `flutter build apk --release --dart-define=API_BASE_URL=https://erp.example.com/api`
const String _apiBaseUrlOverride = String.fromEnvironment('API_BASE_URL');

String get kApiBaseUrl {
  if (_apiBaseUrlOverride.isNotEmpty) return _apiBaseUrlOverride;
  // The Android emulator reaches the host machine through 10.0.2.2.
  if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
    return 'http://10.0.2.2:8000/api';
  }
  return 'http://127.0.0.1:8000/api';
}
