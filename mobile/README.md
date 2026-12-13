# UTransit Mobile (Flutter — Android & iOS)

Passenger-powered live bus GPS contribution app for Daffodil International University (DIU).

## Platform Location Compliance

- **Explicit Opt-In**: Location is never collected silently. Students must select an active bus, confirm they are riding, and grant explicit OS permission.
- **Android 10+ / 14+**: Requires `ACCESS_FINE_LOCATION`, `FOREGROUND_SERVICE`, and `FOREGROUND_SERVICE_LOCATION` with a visible persistent notification ("Sharing DIU Bus Location — Tap to Stop") whenever active.
- **iOS**: Requires `NSLocationWhenInUseUsageDescription` (and optionally `NSLocationAlwaysAndWhenInUseUsageDescription` + `UIBackgroundModes: location` with the blue status indicator active while contributing).
- **Adaptive Battery**: Uses `battery_plus` + backend `recommended_interval_seconds` to slow down reporting when stopped or below 20% battery.

## Running Locally

```bash
cd mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://YOUR_LAN_IP:8000/api
```
