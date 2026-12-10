import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nirmaan_mobile/main.dart';
import 'package:nirmaan_mobile/theme/nirmaan_theme.dart';
import 'package:nirmaan_mobile/theme/theme_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('App boots in the light theme by default', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final theme = NirmaanThemeController();
    await theme.load();

    await tester.pumpWidget(NirmaanApp(theme: theme));
    await tester.pump();

    expect(find.byType(NirmaanApp), findsOneWidget);
    expect(theme.mode, ThemeMode.light);
    expect(NirmaanColors.bg, nirmaanLight.bg);
  });

  testWidgets('Switching to dark swaps the palette and is saved', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final theme = NirmaanThemeController();
    await theme.load();
    await tester.pumpWidget(NirmaanApp(theme: theme));

    await theme.setDark(true);
    await tester.pump();

    expect(theme.isDark, isTrue);
    expect(NirmaanColors.bg, nirmaanDark.bg);
    expect(theme.theme.brightness, Brightness.dark);
    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString('nirmaan.theme'), 'dark');

    final reloaded = NirmaanThemeController();
    await reloaded.load();
    expect(reloaded.isDark, isTrue);

    await theme.setDark(false);
    await tester.pump();
    expect(NirmaanColors.bg, nirmaanLight.bg);
  });
}
