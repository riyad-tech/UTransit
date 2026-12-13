import 'dart:async';
import 'dart:io';
import 'package:battery_plus/battery_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';
import 'api_client.dart';

class GpsContributorService extends ChangeNotifier {
  final UTransitApiClient api;
  final Battery _battery = Battery();

  GpsContributorService(this.api);

  bool isSharing = false;
  int? activeSessionId;
  int? activeBusId;
  int reportsSent = 0;
  int currentIntervalSeconds = 10;
  double? busConfidence;
  int? activeContributors;
  String? trackingStatus;
  String? errorMessage;

  Timer? _timer;

  Future<bool> _ensureLocationPermission() async {
    final serviceEnabled = await Geolocator.isLocationServiceEnabled();
    if (!serviceEnabled) {
      errorMessage = 'Please enable device Location Services before sharing.';
      notifyListeners();
      return false;
    }

    LocationPermission permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }

    if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) {
      errorMessage = 'Explicit location permission is required to contribute bus GPS.';
      notifyListeners();
      return false;
    }

    return true;
  }

  Future<void> startSharing(int busId) async {
    errorMessage = null;
    final granted = await _ensureLocationPermission();
    if (!granted) return;

    final platform = Platform.isIOS ? 'ios' : 'android';
    try {
      activeSessionId = await api.startGpsSession(
        busId: busId,
        platform: platform,
        deviceFingerprint: 'flutter-$platform-${DateTime.now().millisecondsSinceEpoch}',
      );
      activeBusId = busId;
      isSharing = true;
      reportsSent = 0;
      notifyListeners();

      await _captureAndSend();
    } catch (e) {
      errorMessage = e.toString();
      isSharing = false;
      notifyListeners();
    }
  }

  Future<void> _captureAndSend() async {
    if (!isSharing || activeSessionId == null || activeBusId == null) return;

    try {
      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 15),
        ),
      );

      final batteryLevel = await _battery.batteryLevel;
      final speedKmh = pos.speed >= 0 ? pos.speed * 3.6 : null;

      final data = await api.sendGpsReport(
        contributionId: activeSessionId!,
        busId: activeBusId!,
        latitude: pos.latitude,
        longitude: pos.longitude,
        accuracy: pos.accuracy,
        speedKmh: speedKmh,
        headingDeg: pos.heading >= 0 ? pos.heading : null,
        batteryLevel: batteryLevel,
        timestamp: pos.timestamp,
      );

      reportsSent += 1;
      currentIntervalSeconds = (data['recommended_interval_seconds'] as num?)?.toInt() ?? 10;
      final live = data['bus_live_status'] as Map<String, dynamic>?;
      busConfidence = (live?['confidence_score'] as num?)?.toDouble();
      activeContributors = (live?['active_contributors_count'] as num?)?.toInt();
      trackingStatus = live?['tracking_status'] as String?;
      errorMessage = null;
      notifyListeners();
    } catch (e) {
      errorMessage = e.toString();
      notifyListeners();
    }

    if (isSharing) {
      _timer = Timer(Duration(seconds: currentIntervalSeconds), _captureAndSend);
    }
  }

  Future<void> stopSharing() async {
    isSharing = false;
    _timer?.cancel();
    _timer = null;
    try {
      await api.stopGpsSession(activeSessionId);
    } finally {
      activeSessionId = null;
      activeBusId = null;
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}
