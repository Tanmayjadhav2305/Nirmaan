import 'package:flutter/material.dart';

import 'auth/auth_state.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';
import 'theme/nirmaan_theme.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const NirmaanApp());
}

class NirmaanApp extends StatefulWidget {
  const NirmaanApp({super.key});

  @override
  State<NirmaanApp> createState() => _NirmaanAppState();
}

class _NirmaanAppState extends State<NirmaanApp> {
  final auth = AuthState();

  @override
  void initState() {
    super.initState();
    auth.bootstrap();
    auth.addListener(_onAuth);
  }

  void _onAuth() => setState(() {});

  @override
  void dispose() {
    auth.removeListener(_onAuth);
    auth.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Nirmaan',
      debugShowCheckedModeBanner: false,
      theme: buildNirmaanTheme(),
      home: auth.loading
          ? const Scaffold(
              body: Center(child: CircularProgressIndicator()),
            )
          : auth.isAuthenticated
              ? HomeShell(auth: auth)
              : LoginScreen(auth: auth),
    );
  }
}
