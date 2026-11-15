/// Office web app URL for PS / KS / MC.
///
/// Override at build/run time:
/// `flutter run --dart-define=WEB_PORTAL_URL=http://192.168.1.10:5173`
///
/// Defaults:
/// - Android emulator → host machine via 10.0.2.2
/// - Other platforms → localhost Vite
const String kWebPortalUrl = String.fromEnvironment(
  'WEB_PORTAL_URL',
  defaultValue: 'http://10.0.2.2:5173',
);
