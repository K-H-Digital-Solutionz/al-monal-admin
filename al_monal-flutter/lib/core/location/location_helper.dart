import 'package:geolocator/geolocator.dart';
import 'package:permission_handler/permission_handler.dart';

class LocationHelper {
  /// Returns true if location service is on AND permission granted.
  static Future<bool> isLocationReady() async {
    final serviceOn = await Geolocator.isLocationServiceEnabled();
    if (!serviceOn) return false;

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied ||
        permission == LocationPermission.deniedForever) {
      return false;
    }
    return true;
  }

  /// Ensure location is available; request permission if needed.
  /// Returns true if OK to continue.
  static Future<bool> ensureLocation({
    required Future<void> Function(String message) onNeedEnable,
  }) async {
    final serviceOn = await Geolocator.isLocationServiceEnabled();
    if (!serviceOn) {
      await onNeedEnable('Please turn on Location (GPS) to receive nearby orders.');
      // Try open location settings
      await Geolocator.openLocationSettings();
      return false;
    }

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }

    if (permission == LocationPermission.denied) {
      await onNeedEnable('Location permission is required for the rider app.');
      return false;
    }

    if (permission == LocationPermission.deniedForever) {
      await onNeedEnable(
        'Location permission is permanently denied. Open app settings to enable it.',
      );
      await openAppSettings();
      return false;
    }

    return true;
  }
}
