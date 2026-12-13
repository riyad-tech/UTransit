import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'screens/contribute_screen.dart';
import 'screens/login_screen.dart';
import 'services/api_client.dart';
import 'services/gps_contributor_service.dart';

void main() {
  final api = UTransitApiClient();
  runApp(
    ChangeNotifierProvider(
      create: (_) => GpsContributorService(api),
      child: UTransitMobileApp(api: api),
    ),
  );
}

class UTransitMobileApp extends StatelessWidget {
  final UTransitApiClient api;

  const UTransitMobileApp({super.key, required this.api});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'UTransit — DIU Bus Live',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF2563EB),
          primary: const Color(0xFF2563EB),
          secondary: const Color(0xFF0D9488),
          surface: const Color(0xFFF5F7FB),
        ),
      ),
      darkTheme: ThemeData.dark(useMaterial3: true),
      home: FutureBuilder<String?>(
        future: api.getToken(),
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Scaffold(body: Center(child: CircularProgressIndicator()));
          }
          if (snapshot.data != null) {
            return ContributeScreen(api: api);
          }
          return LoginScreen(api: api);
        },
      ),
    );
  }
}
