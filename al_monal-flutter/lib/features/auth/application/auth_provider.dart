import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/config/app_constants.dart';
import '../../../data/models/user_model.dart';
import '../../../data/remote/api_service.dart';

class AuthProvider extends ChangeNotifier {
  final ApiService api = ApiService();

  UserModel? user;
  RiderModel? rider;
  bool isLoading = false;
  /// True while checking saved token on app start (auto-login).
  bool isRestoring = true;
  bool isLoggedIn = false;
  String? error;
  Future<void>? _activation;

  @override
  void dispose() {
    api.close();
    super.dispose();
  }

  Future<void> init() async {
    isRestoring = true;
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      final token = prefs.getString(AppConstants.tokenKey);
      if (token == null || token.isEmpty) return;
      api.setToken(token);
      final data = await api.me();
      user = UserModel.fromJson(data['user']);
      if (data['rider'] != null) {
        rider = RiderModel.fromJson(data['rider']);
      }
      isLoggedIn = true;
    } catch (_) {
      api.setToken(null);
    } finally {
      isRestoring = false;
      notifyListeners();
    }
  }

  /// Option C: Login → status = active
  Future<bool> login(String email, String password) async {
    isLoading = true;
    error = null;
    notifyListeners();

    try {
      final data = await api.login(email, password);
      final token = data['token'] as String;
      api.setToken(token);

      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(AppConstants.tokenKey, token);

      user = UserModel.fromJson(data['user']);
      if (data['rider'] != null) {
        rider = RiderModel.fromJson(data['rider']);
      }

      if (rider?.isActive == false) {
        _activation = _activateRider();
      }

      isLoggedIn = true;
      isLoading = false;
      notifyListeners();
      return true;
    } catch (e) {
      error = e.toString().replaceFirst('Exception: ', '');
      isLoading = false;
      notifyListeners();
      return false;
    }
  }

  Future<void> _activateRider() async {
    try {
      await api.updateStatus('active');
      final current = rider;
      if (current == null) return;
      rider = RiderModel(
        id: current.id,
        vehicleType: current.vehicleType,
        vehicleNumber: current.vehicleNumber,
        status: 'active',
        lastLat: current.lastLat,
        lastLng: current.lastLng,
      );
      notifyListeners();
    } catch (_) {
      // The rider can retry using the duty switch.
    } finally {
      _activation = null;
    }
  }

  /// Option C: Logout → status = inactive
  Future<void> logout({bool setInactive = true}) async {
    await _activation;
    if (setInactive && isLoggedIn) {
      try {
        await api.updateStatus('inactive');
      } catch (_) {}
    }
    try {
      await api.logout();
    } catch (_) {}

    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(AppConstants.tokenKey);
    api.setToken(null);
    user = null;
    rider = null;
    isLoggedIn = false;
    notifyListeners();
  }

  /// Save current GPS to server (last_lat / last_lng)
  Future<bool> syncLocation(double lat, double lng) async {
    try {
      await api.updateLocation(lat, lng);
      if (rider != null) {
        rider = RiderModel(
          id: rider!.id,
          vehicleType: rider!.vehicleType,
          vehicleNumber: rider!.vehicleNumber,
          status: rider!.status,
          lastLat: lat,
          lastLng: lng,
        );
        notifyListeners();
      }
      return true;
    } catch (_) {
      return false;
    }
  }

  Future<void> toggleStatus() async {
    await _activation;
    if (rider == null) return;
    final newStatus = rider!.isActive ? 'inactive' : 'active';
    await api.updateStatus(newStatus);
    rider = RiderModel(
      id: rider!.id,
      vehicleType: rider!.vehicleType,
      vehicleNumber: rider!.vehicleNumber,
      status: newStatus,
      lastLat: rider!.lastLat,
      lastLng: rider!.lastLng,
    );
    notifyListeners();
  }
}
