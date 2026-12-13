import 'dart:convert';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;

class UTransitApiClient {
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api',
  );

  final FlutterSecureStorage _storage = const FlutterSecureStorage();
  static const _tokenKey = 'utransit_sanctum_token';

  Future<String?> getToken() => _storage.read(key: _tokenKey);

  Future<void> saveToken(String token) => _storage.write(key: _tokenKey, value: token);

  Future<void> clearToken() => _storage.delete(key: _tokenKey);

  Future<Map<String, String>> _headers() async {
    final token = await getToken();
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    };
  }

  Future<Map<String, dynamic>> login(String email, String password) async {
    final res = await http.post(
      Uri.parse('$baseUrl/auth/login'),
      headers: await _headers(),
      body: jsonEncode({
        'email': email,
        'password': password,
        'device_name': 'utransit-flutter-mobile',
      }),
    );

    final body = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw Exception(body['message'] ?? 'Login failed');
    }

    final token = body['data']['token'] as String;
    await saveToken(token);
    return body['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> fetchActiveBuses() async {
    final res = await http.get(
      Uri.parse('$baseUrl/buses?operational_status=active'),
      headers: await _headers(),
    );
    final body = jsonDecode(res.body) as Map<String, dynamic>;
    return (body['data'] as List<dynamic>?) ?? [];
  }

  Future<int> startGpsSession({
    required int busId,
    required String platform,
    required String deviceFingerprint,
  }) async {
    final res = await http.post(
      Uri.parse('$baseUrl/gps/start-session'),
      headers: await _headers(),
      body: jsonEncode({
        'bus_id': busId,
        'confirmed_on_bus': true,
        'privacy_consent_accepted': true,
        'platform': platform,
        'device_fingerprint': deviceFingerprint,
      }),
    );

    final body = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw Exception(body['message'] ?? 'Could not start GPS session');
    }
    return body['data']['session']['id'] as int;
  }

  Future<Map<String, dynamic>> sendGpsReport({
    required int contributionId,
    required int busId,
    required double latitude,
    required double longitude,
    required double accuracy,
    double? speedKmh,
    double? headingDeg,
    int? batteryLevel,
    required DateTime timestamp,
  }) async {
    final res = await http.post(
      Uri.parse('$baseUrl/gps/contribute'),
      headers: await _headers(),
      body: jsonEncode({
        'contribution_id': contributionId,
        'bus_id': busId,
        'latitude': latitude,
        'longitude': longitude,
        'accuracy': accuracy,
        'speed': speedKmh,
        'heading': headingDeg,
        'battery_level': batteryLevel,
        'timestamp': timestamp.toUtc().toIso8601String(),
      }),
    );

    final body = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw Exception(body['message'] ?? 'GPS report rejected');
    }
    return body['data'] as Map<String, dynamic>;
  }

  Future<void> stopGpsSession(int? contributionId) async {
    await http.post(
      Uri.parse('$baseUrl/gps/stop-session'),
      headers: await _headers(),
      body: jsonEncode({
        if (contributionId != null) 'contribution_id': contributionId,
        'reason': 'user_stopped',
      }),
    );
  }
}
