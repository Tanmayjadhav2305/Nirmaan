import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'auth/auth_state.dart';
import 'screens/change_password_screen.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';
import 'theme/nirmaan_theme.dart';
import 'theme/theme_controller.dart';
import 'widgets/ui.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final theme = NirmaanThemeController();
  await theme.load();
  runApp(NirmaanApp(theme: theme));
}

class NirmaanApp extends StatefulWidget {
  const NirmaanApp({super.key, required this.theme});

  final NirmaanThemeController theme;

  @override
  State<NirmaanApp> createState() => _NirmaanAppState();
}

class _NirmaanAppState extends State<NirmaanApp> {
  final auth = AuthState();
  final _navigatorKey = GlobalKey<NavigatorState>();

  @override
  void initState() {
    super.initState();
    auth.bootstrap();
    auth.addListener(_onAuth);
    widget.theme.addListener(_onTheme);
  }

  void _onTheme() => setState(() {});

  void _onAuth() {
    // A revoked session or a forced password change must not leave a pushed
    // screen (ticket, delivery form, account) on top of the sign-in flow.
    if (!auth.isAuthenticated || auth.user!.mustChangePassword) {
      _navigatorKey.currentState?.popUntil((route) => route.isFirst);
    }
    setState(() {});
  }

  @override
  void dispose() {
    auth.removeListener(_onAuth);
    widget.theme.removeListener(_onTheme);
    auth.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = widget.theme.theme;
    return MaterialApp(
      navigatorKey: _navigatorKey,
      title: Brand.name,
      debugShowCheckedModeBanner: false,
      theme: theme,
      darkTheme: theme,
      themeMode: widget.theme.mode,
      // The palette switch already rebuilds every screen; skip the colour cross-fade.
      themeAnimationDuration: Duration.zero,
      scrollBehavior: const NirmaanScrollBehavior(),
      builder: (context, child) {
        // Respect the phone's text size, within a range the layouts are designed for.
        final mq = MediaQuery.of(context);
        return NirmaanThemeScope(
          controller: widget.theme,
          child: AnnotatedRegion<SystemUiOverlayStyle>(
            value: nirmaanOverlayStyle(),
            child: MediaQuery(
              data: mq.copyWith(textScaler: mq.textScaler.clamp(minScaleFactor: 0.9, maxScaleFactor: 1.3)),
              child: child!,
            ),
          ),
        );
      },
      home: AnimatedSwitcher(
        duration: const Duration(milliseconds: 220),
        child: auth.loading
            ? const _Splash()
            : !auth.isAuthenticated
            ? LoginScreen(auth: auth)
            : auth.user!.mustChangePassword
            ? ChangePasswordScreen(key: ValueKey('password-${auth.user?.id}'), auth: auth, forced: true)
            : HomeShell(key: ValueKey('home-${auth.user?.id}'), auth: auth),
      ),
    );
  }
}

class _Splash extends StatelessWidget {
  const _Splash();

  @override
  Widget build(BuildContext context) {
    return const Scaffold(
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            BrandLogo(height: 72),
            SizedBox(height: 28),
            SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2)),
          ],
        ),
      ),
    );
  }
}
