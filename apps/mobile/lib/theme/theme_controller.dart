import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'nirmaan_theme.dart';

/// Light (default) or dark, saved on the device.
class NirmaanThemeController extends ChangeNotifier {
  static const _key = 'nirmaan.theme';

  ThemeMode _mode = ThemeMode.light;
  ThemeData _theme = buildNirmaanTheme();

  ThemeMode get mode => _mode;
  ThemeData get theme => _theme;
  bool get isDark => _mode == ThemeMode.dark;

  /// Reads the saved choice. Call before the first frame so the app opens in it.
  Future<void> load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      _apply(prefs.getString(_key) == 'dark' ? ThemeMode.dark : ThemeMode.light);
    } catch (_) {
      _apply(ThemeMode.light);
    }
  }

  Future<void> setDark(bool dark) async {
    final mode = dark ? ThemeMode.dark : ThemeMode.light;
    if (mode == _mode) return;
    _apply(mode);
    notifyListeners();
    // Screens read NirmaanColors directly, so every element must rebuild, not just
    // the ones that depend on Theme. Reassembling rebuilds the tree and keeps state.
    WidgetsBinding.instance.addPostFrameCallback((_) => WidgetsBinding.instance.reassembleApplication());
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_key, dark ? 'dark' : 'light');
    } catch (_) {
      // Not saved; the choice still applies until the app restarts.
    }
  }

  void _apply(ThemeMode mode) {
    _mode = mode;
    NirmaanColors.use(mode == ThemeMode.dark ? nirmaanDark : nirmaanLight);
    _theme = buildNirmaanTheme();
    SystemChrome.setSystemUIOverlayStyle(nirmaanOverlayStyle());
  }
}

/// App-wide access to the theme controller.
class NirmaanThemeScope extends InheritedNotifier<NirmaanThemeController> {
  const NirmaanThemeScope({super.key, required NirmaanThemeController controller, required super.child})
    : super(notifier: controller);

  static NirmaanThemeController of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<NirmaanThemeScope>()!.notifier!;
}
