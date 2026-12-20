import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

import 'api_client.dart';
import 'app_controller.dart';
import 'local_store.dart';
import 'screens/assignment_screen.dart';
import 'screens/home_screen.dart';
import 'screens/login_screen.dart';

const brand = Color(0xFF1E3A5F);

class SecureTokenVault implements TokenVault {
  static const _key = 'api_token';
  static const _storage = FlutterSecureStorage();

  @override
  Future<String?> read() async {
    try {
      return await _storage.read(key: _key);
    } on Exception {
      // An unreadable keystore only means the officer has to log in again.
      return null;
    }
  }

  @override
  Future<void> write(String? token) => token == null
      ? _storage.delete(key: _key)
      : _storage.write(key: _key, value: token);
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final store = await LocalStore.open(
    databaseFactory,
    p.join(await getDatabasesPath(), 'presensi.db'),
  );
  final controller = AppController(
    store: store,
    api: ApiClient(http.Client()),
    vault: SecureTokenVault(),
  );

  await controller.init();
  controller.startAutoSync();
  Connectivity().onConnectivityChanged.listen((results) {
    if (!results.contains(ConnectivityResult.none)) {
      unawaited(controller.syncNow());
    }
  });

  runApp(PresensiApp(controller: controller));
}

class PresensiApp extends StatelessWidget {
  const PresensiApp({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) => MaterialApp(
    title: 'Presensi Petugas',
    debugShowCheckedModeBanner: false,
    theme: ThemeData(
      colorScheme: ColorScheme.fromSeed(seedColor: brand, primary: brand),
      scaffoldBackgroundColor: const Color(0xFFF4F6F9),
      inputDecorationTheme: const InputDecorationTheme(
        border: OutlineInputBorder(),
        filled: true,
        fillColor: Colors.white,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(64, 52),
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
        ),
      ),
    ),
    home: ListenableBuilder(
      listenable: controller,
      builder: (context, _) {
        // With an event on the phone, scanning must continue even if the login has expired.
        if (controller.event != null) {
          return HomeScreen(controller: controller);
        }

        return controller.hasSession
            ? AssignmentScreen(controller: controller)
            : LoginScreen(controller: controller);
      },
    ),
  );
}
