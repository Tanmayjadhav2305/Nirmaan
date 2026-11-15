import 'package:flutter/material.dart';

class NirmaanColors {
  static const bg = Color(0xFF0B0D0C);
  static const bgElevated = Color(0xFF121614);
  static const surface = Color(0xFF171B19);
  static const surfaceHover = Color(0xFF1E2421);
  static const border = Color(0xFF2A322E);
  static const borderStrong = Color(0xFF3D4A43);
  static const text = Color(0xFFE8EEE9);
  static const muted = Color(0xFF8B9A91);
  static const faint = Color(0xFF5C6B62);
  static const accent = Color(0xFF2DD4BF);
  static const accentDim = Color(0x242DD4BF);
  static const danger = Color(0xFFF07178);
  static const warning = Color(0xFFE6C07B);
  static const success = Color(0xFF7FD962);
  static const onAccent = Color(0xFF06201C);
}

class NirmaanSpace {
  static const s1 = 4.0;
  static const s2 = 8.0;
  static const s3 = 12.0;
  static const s4 = 16.0;
  static const s5 = 24.0;
  static const s6 = 32.0;
}

ThemeData buildNirmaanTheme() {
  final base = ThemeData(
    useMaterial3: true,
    brightness: Brightness.dark,
  );

  return base.copyWith(
    scaffoldBackgroundColor: NirmaanColors.bg,
    colorScheme: const ColorScheme.dark(
      primary: NirmaanColors.accent,
      surface: NirmaanColors.surface,
      error: NirmaanColors.danger,
      onPrimary: NirmaanColors.onAccent,
      onSurface: NirmaanColors.text,
    ),
    appBarTheme: const AppBarTheme(
      backgroundColor: NirmaanColors.bg,
      foregroundColor: NirmaanColors.text,
      elevation: 0,
      centerTitle: false,
    ),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: NirmaanColors.bgElevated,
      contentTextStyle: const TextStyle(color: NirmaanColors.text),
      behavior: SnackBarBehavior.floating,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(10),
        side: const BorderSide(color: NirmaanColors.border),
      ),
    ),
    cardTheme: CardThemeData(
      color: NirmaanColors.surface,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: const BorderSide(color: NirmaanColors.border),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: NirmaanColors.bgElevated,
      labelStyle: const TextStyle(color: NirmaanColors.muted),
      hintStyle: const TextStyle(color: NirmaanColors.faint),
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: NirmaanColors.border),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: NirmaanColors.border),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: NirmaanColors.accent),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: NirmaanColors.danger),
      ),
    ),
    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(
        backgroundColor: NirmaanColors.accent,
        foregroundColor: NirmaanColors.onAccent,
        disabledBackgroundColor: NirmaanColors.border,
        disabledForegroundColor: NirmaanColors.muted,
        minimumSize: const Size.fromHeight(48),
        elevation: 0,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        textStyle: const TextStyle(fontWeight: FontWeight.w700, letterSpacing: 0.2),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(foregroundColor: NirmaanColors.accent),
    ),
  );
}
