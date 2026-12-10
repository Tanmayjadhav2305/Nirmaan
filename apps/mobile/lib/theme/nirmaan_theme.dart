import 'dart:ui' show PointerDeviceKind;

import 'package:flutter/cupertino.dart' show CupertinoPageTransitionsBuilder;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// One full set of app colours. Deep navy for structure, the logo's teal and indigo for highlights.
class NirmaanPalette {
  const NirmaanPalette({
    required this.brightness,
    required this.bg,
    required this.bgElevated,
    required this.surface,
    required this.surfaceHover,
    required this.border,
    required this.borderStrong,
    required this.fieldBg,
    required this.text,
    required this.muted,
    required this.faint,
    required this.accent,
    required this.accentDim,
    required this.onAccent,
    required this.brand,
    required this.brandStrong,
    required this.brandDim,
    required this.onBrand,
    required this.navy,
    required this.danger,
    required this.warning,
    required this.success,
    required this.info,
  });

  final Brightness brightness;
  final Color bg;
  final Color bgElevated;
  final Color surface;
  final Color surfaceHover;
  final Color border;
  final Color borderStrong;
  final Color fieldBg;
  final Color text;
  final Color muted;
  final Color faint;

  /// Primary actions: buttons, links, selected tabs.
  final Color accent;
  final Color accentDim;
  final Color onAccent;

  /// Brand highlight (logo teal): active indicators, key figures, the main action.
  final Color brand;
  final Color brandStrong;
  final Color brandDim;
  final Color onBrand;

  /// Deep navy used for hero headers in both modes.
  final Color navy;

  final Color danger;
  final Color warning;
  final Color success;
  final Color info;
}

const nirmaanLight = NirmaanPalette(
  brightness: Brightness.light,
  bg: Color(0xFFF3F5F9),
  bgElevated: Color(0xFFF8FAFC),
  surface: Color(0xFFFFFFFF),
  surfaceHover: Color(0xFFF0F3F8),
  border: Color(0xFFE1E6EE),
  borderStrong: Color(0xFFC8D1DD),
  fieldBg: Color(0xFFFFFFFF),
  text: Color(0xFF0E1A2E),
  muted: Color(0xFF4A5A71),
  faint: Color(0xFF6B788B),
  accent: Color(0xFF2E4A86),
  accentDim: Color(0x172E4A86),
  onAccent: Color(0xFFFFFFFF),
  brand: Color(0xFF1C9AA2),
  brandStrong: Color(0xFF0F7179),
  brandDim: Color(0x241C9AA2),
  onBrand: Color(0xFFFFFFFF),
  navy: Color(0xFF0F213D),
  danger: Color(0xFFC2313B),
  warning: Color(0xFFA35D00),
  success: Color(0xFF157A43),
  info: Color(0xFF1D5FD1),
);

const nirmaanDark = NirmaanPalette(
  brightness: Brightness.dark,
  bg: Color(0xFF0B1220),
  bgElevated: Color(0xFF0F182A),
  surface: Color(0xFF131D31),
  surfaceHover: Color(0xFF1A263D),
  border: Color(0xFF233149),
  borderStrong: Color(0xFF31435F),
  fieldBg: Color(0xFF0F182A),
  text: Color(0xFFE6ECF5),
  muted: Color(0xFF9EACC2),
  faint: Color(0xFF75849C),
  accent: Color(0xFF7F9CE0),
  accentDim: Color(0x267F9CE0),
  onAccent: Color(0xFF0B1220),
  brand: Color(0xFF45C3C8),
  brandStrong: Color(0xFF5FD0D4),
  brandDim: Color(0x2645C3C8),
  onBrand: Color(0xFF052326),
  navy: Color(0xFF081020),
  danger: Color(0xFFF47C80),
  warning: Color(0xFFF3BC55),
  success: Color(0xFF5BD38C),
  info: Color(0xFF6AA8FF),
);

/// The colours of the active theme. Values change when the user switches
/// light/dark, so widgets read them at build time (they are not `const`).
class NirmaanColors {
  static NirmaanPalette _p = nirmaanLight;

  static NirmaanPalette get palette => _p;
  static bool get isDark => _p.brightness == Brightness.dark;

  /// Only [NirmaanThemeController] should call this.
  static void use(NirmaanPalette palette) => _p = palette;

  static Color get bg => _p.bg;
  static Color get bgElevated => _p.bgElevated;
  static Color get surface => _p.surface;
  static Color get surfaceHover => _p.surfaceHover;
  static Color get border => _p.border;
  static Color get borderStrong => _p.borderStrong;
  static Color get fieldBg => _p.fieldBg;
  static Color get text => _p.text;
  static Color get muted => _p.muted;
  static Color get faint => _p.faint;
  static Color get accent => _p.accent;
  static Color get accentDim => _p.accentDim;
  static Color get onAccent => _p.onAccent;
  static Color get brand => _p.brand;
  static Color get brandStrong => _p.brandStrong;
  static Color get brandDim => _p.brandDim;
  static Color get onBrand => _p.onBrand;
  static Color get navy => _p.navy;
  static Color get danger => _p.danger;
  static Color get warning => _p.warning;
  static Color get success => _p.success;
  static Color get info => _p.info;
}

class NirmaanSpace {
  static const s1 = 4.0;
  static const s2 = 8.0;
  static const s3 = 12.0;
  static const s4 = 16.0;
  static const s5 = 24.0;
  static const s6 = 32.0;
}

class NirmaanRadius {
  static const sm = 8.0;
  static const md = 12.0;
  static const lg = 16.0;
}

const nirmaanFont = 'Inter';

SystemUiOverlayStyle nirmaanOverlayStyle() {
  final dark = NirmaanColors.isDark;
  return SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: dark ? Brightness.light : Brightness.dark,
    statusBarBrightness: dark ? Brightness.dark : Brightness.light,
    systemNavigationBarColor: NirmaanColors.surface,
    systemNavigationBarIconBrightness: dark ? Brightness.light : Brightness.dark,
  );
}

/// Lets mouse and trackpad drag-scroll (Chrome device preview, tablets with mice)
/// while keeping each platform's native physics.
class NirmaanScrollBehavior extends MaterialScrollBehavior {
  const NirmaanScrollBehavior();

  @override
  Set<PointerDeviceKind> get dragDevices => const {
    PointerDeviceKind.touch,
    PointerDeviceKind.mouse,
    PointerDeviceKind.trackpad,
    PointerDeviceKind.stylus,
    PointerDeviceKind.invertedStylus,
    PointerDeviceKind.unknown,
  };
}

/// Theme for the active palette ([NirmaanColors]).
ThemeData buildNirmaanTheme() {
  final c = NirmaanColors.palette;
  final dark = c.brightness == Brightness.dark;

  final scheme = ColorScheme(
    brightness: c.brightness,
    primary: c.accent,
    onPrimary: c.onAccent,
    primaryContainer: c.accentDim,
    onPrimaryContainer: c.accent,
    secondary: c.brand,
    onSecondary: c.onBrand,
    secondaryContainer: c.brandDim,
    onSecondaryContainer: c.brandStrong,
    tertiary: c.warning,
    onTertiary: c.onBrand,
    error: c.danger,
    onError: Colors.white,
    surface: c.surface,
    onSurface: c.text,
    onSurfaceVariant: c.muted,
    surfaceContainerLowest: c.bg,
    surfaceContainerLow: c.bgElevated,
    surfaceContainer: c.surface,
    surfaceContainerHigh: c.surface,
    surfaceContainerHighest: c.surfaceHover,
    outline: c.borderStrong,
    outlineVariant: c.border,
    shadow: Colors.black,
    scrim: Colors.black,
    inverseSurface: c.text,
    onInverseSurface: c.bg,
    inversePrimary: c.brand,
    surfaceTint: Colors.transparent,
  );

  final base = ThemeData(useMaterial3: true, colorScheme: scheme, brightness: c.brightness, fontFamily: nirmaanFont);

  final text = base.textTheme
      .copyWith(
        headlineSmall: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700, letterSpacing: -0.4, height: 1.2),
        titleLarge: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, letterSpacing: -0.3),
        titleMedium: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600, letterSpacing: -0.1),
        titleSmall: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
        bodyLarge: const TextStyle(fontSize: 16, height: 1.45),
        bodyMedium: const TextStyle(fontSize: 14, height: 1.45),
        bodySmall: const TextStyle(fontSize: 12, height: 1.4),
        labelLarge: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
        labelSmall: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, letterSpacing: 0.4),
      )
      .apply(bodyColor: c.text, displayColor: c.text, fontFamily: nirmaanFont);

  OutlineInputBorder inputBorder(Color color, [double width = 1]) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(10),
    borderSide: BorderSide(color: color, width: width),
  );

  return base.copyWith(
    scaffoldBackgroundColor: c.bg,
    canvasColor: c.bg,
    textTheme: text,
    // Ripple is cheaper than the shader-based sparkle and has no first-tap jank on web.
    splashFactory: InkRipple.splashFactory,
    pageTransitionsTheme: const PageTransitionsTheme(
      builders: {
        TargetPlatform.android: FadeForwardsPageTransitionsBuilder(),
        TargetPlatform.iOS: CupertinoPageTransitionsBuilder(),
        TargetPlatform.macOS: CupertinoPageTransitionsBuilder(),
      },
    ),
    appBarTheme: AppBarTheme(
      backgroundColor: c.bg,
      foregroundColor: c.text,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      systemOverlayStyle: nirmaanOverlayStyle(),
      titleTextStyle: text.titleLarge,
    ),
    navigationBarTheme: NavigationBarThemeData(
      height: 66,
      elevation: 0,
      backgroundColor: c.surface,
      surfaceTintColor: Colors.transparent,
      indicatorColor: c.brandDim,
      labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => TextStyle(
          fontFamily: nirmaanFont,
          fontSize: 12,
          fontWeight: states.contains(WidgetState.selected) ? FontWeight.w700 : FontWeight.w500,
          color: states.contains(WidgetState.selected) ? c.text : c.muted,
        ),
      ),
      iconTheme: WidgetStateProperty.resolveWith(
        (states) => IconThemeData(
          size: 24,
          color: states.contains(WidgetState.selected) ? (dark ? c.brand : c.brandStrong) : c.muted,
        ),
      ),
    ),
    tabBarTheme: TabBarThemeData(
      labelColor: c.accent,
      unselectedLabelColor: c.muted,
      indicatorColor: c.accent,
      indicatorSize: TabBarIndicatorSize.tab,
      dividerColor: c.border,
      labelStyle: const TextStyle(fontFamily: nirmaanFont, fontWeight: FontWeight.w700, fontSize: 14),
      unselectedLabelStyle: const TextStyle(fontFamily: nirmaanFont, fontWeight: FontWeight.w500, fontSize: 14),
    ),
    badgeTheme: BadgeThemeData(backgroundColor: c.danger, textColor: Colors.white),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: c.surface,
      surfaceTintColor: Colors.transparent,
      showDragHandle: true,
      dragHandleColor: c.borderStrong,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: c.surface,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(NirmaanRadius.lg)),
      titleTextStyle: text.titleLarge,
      contentTextStyle: text.bodyMedium?.copyWith(color: c.muted),
    ),
    popupMenuTheme: PopupMenuThemeData(color: c.surface, surfaceTintColor: Colors.transparent),
    dividerTheme: DividerThemeData(color: c.border, thickness: 1, space: 1),
    progressIndicatorTheme: ProgressIndicatorThemeData(color: c.accent),
    switchTheme: SwitchThemeData(
      thumbColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected) ? c.onAccent : c.borderStrong,
      ),
      trackColor: WidgetStateProperty.resolveWith(
        (states) => states.contains(WidgetState.selected) ? c.accent : c.surfaceHover,
      ),
    ),
    textSelectionTheme: TextSelectionThemeData(
      cursorColor: c.accent,
      selectionColor: c.accent.withValues(alpha: 0.25),
      selectionHandleColor: c.accent,
    ),
    scrollbarTheme: ScrollbarThemeData(
      thumbColor: WidgetStateProperty.all(c.borderStrong),
      radius: const Radius.circular(8),
    ),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: dark ? c.surfaceHover : c.navy,
      contentTextStyle: TextStyle(fontFamily: nirmaanFont, color: dark ? c.text : Colors.white),
      actionTextColor: c.brand,
      behavior: SnackBarBehavior.floating,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(10),
        side: BorderSide(color: dark ? c.border : Colors.transparent),
      ),
    ),
    cardTheme: CardThemeData(
      color: c.surface,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(NirmaanRadius.md),
        side: BorderSide(color: c.border),
      ),
    ),
    listTileTheme: ListTileThemeData(iconColor: c.muted, contentPadding: const EdgeInsets.symmetric(horizontal: 16)),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: c.fieldBg,
      labelStyle: TextStyle(color: c.muted),
      floatingLabelStyle: TextStyle(color: c.muted),
      hintStyle: TextStyle(color: c.faint),
      errorStyle: TextStyle(color: c.danger),
      floatingLabelBehavior: FloatingLabelBehavior.always,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 16),
      border: inputBorder(c.borderStrong),
      enabledBorder: inputBorder(dark ? c.border : c.borderStrong),
      disabledBorder: inputBorder(c.border.withValues(alpha: 0.5)),
      focusedBorder: inputBorder(c.accent, 1.5),
      errorBorder: inputBorder(c.danger),
      focusedErrorBorder: inputBorder(c.danger, 1.5),
    ),
    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(
        backgroundColor: c.accent,
        foregroundColor: c.onAccent,
        disabledBackgroundColor: c.border,
        disabledForegroundColor: c.muted,
        minimumSize: const Size.fromHeight(50),
        elevation: 0,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(NirmaanRadius.md)),
        textStyle: const TextStyle(
          fontFamily: nirmaanFont,
          fontWeight: FontWeight.w700,
          fontSize: 15,
          letterSpacing: 0.1,
        ),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: c.text,
        backgroundColor: c.surface,
        minimumSize: const Size.fromHeight(48),
        side: BorderSide(color: c.borderStrong),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(NirmaanRadius.md)),
        textStyle: const TextStyle(fontFamily: nirmaanFont, fontWeight: FontWeight.w600),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: c.accent,
        textStyle: const TextStyle(fontFamily: nirmaanFont, fontWeight: FontWeight.w600),
      ),
    ),
  );
}
