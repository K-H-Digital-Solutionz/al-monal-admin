import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../../core/config/app_constants.dart';
import '../models/order_model.dart';

class ApiService {
  final http.Client _client = http.Client();

  void close() => _client.close();
  String? _token;

  void setToken(String? token) => _token = token;

  Future<http.MultipartFile> _paymentSlip(XFile file) async {
    return http.MultipartFile(
      'slip',
      file.openRead(),
      await file.length(),
      filename: file.name,
    );
  }

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
      };

  Future<http.Response> _get(Uri url, {Map<String, String>? headers}) async {
    try {
      return await _client.get(url, headers: headers).timeout(const Duration(seconds: 8));
    } on TimeoutException {
      throw Exception('The server took too long to respond. Please try again.');
    }
  }

  Future<http.Response> _post(
    Uri url, {
    Map<String, String>? headers,
    Object? body,
  }) async {
    try {
      return await _client.post(url, headers: headers, body: body)
          .timeout(const Duration(seconds: 10));
    } on TimeoutException {
      throw Exception('The request timed out. Check the latest status before retrying.');
    }
  }

  Future<http.Response> _sendUpload(http.MultipartRequest request) async {
    try {
      final response = await _client.send(request).timeout(const Duration(seconds: 25));
      return await http.Response.fromStream(response).timeout(const Duration(seconds: 10));
    } on TimeoutException {
      throw Exception('The upload timed out. Check the latest status before retrying.');
    }
  }

  Future<Map<String, dynamic>> login(String email, String password) async {
    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/login'),
      headers: _headers,
      body: jsonEncode({'email': email, 'password': password}),
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return body['data'];
    }
    throw Exception(body['message'] ?? body['email']?[0] ?? 'Login failed');
  }

  Future<Map<String, dynamic>> me() async {
    final res = await _get(Uri.parse('${AppConstants.baseUrl}/me'), headers: _headers);
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return body['data'];
    }
    throw Exception(body['message'] ?? 'Failed to load profile');
  }

  Future<void> logout() async {
    await _post(Uri.parse('${AppConstants.baseUrl}/logout'), headers: _headers);
  }

  Future<Map<String, dynamic>> updateStatus(String status) async {
    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/rider/status'),
      headers: _headers,
      body: jsonEncode({'status': status}),
    );
    final body = jsonDecode(res.body);
    if (res.statusCode != 200 || body['success'] != true) {
      throw Exception(body['message'] ?? 'Status update failed');
    }
    return Map<String, dynamic>.from(body['data'] as Map);
  }

  Future<void> updateLocation(double lat, double lng) async {
    await _post(
      Uri.parse('${AppConstants.baseUrl}/rider/location'),
      headers: _headers,
      body: jsonEncode({'lat': lat, 'lng': lng}),
    );
  }


  Future<Map<String, dynamic>> getRiderHistory() async {
    final res = await _get(
      Uri.parse('${AppConstants.baseUrl}/rider/history'),
      headers: _headers,
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    throw Exception(body['message'] ?? 'Failed to load history');
  }

  /// Available unassigned jobs (with distance_km)
  Future<List<OrderModel>> getAvailableOrders({double? lat, double? lng}) async {
    var url = '${AppConstants.baseUrl}/orders/available';
    if (lat != null && lng != null) {
      url += '?lat=$lat&lng=$lng';
    }
    final res = await _get(Uri.parse(url), headers: _headers);
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return (body['data'] as List).map((e) => OrderModel.fromJson(e)).toList();
    }
    throw Exception(body['message'] ?? 'Failed to load available jobs');
  }

  Future<List<OrderModel>> getOrders({String status = 'active'}) async {
    final res = await _get(
      Uri.parse('${AppConstants.baseUrl}/orders?status=$status'),
      headers: _headers,
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return (body['data'] as List).map((e) => OrderModel.fromJson(e)).toList();
    }
    throw Exception(body['message'] ?? 'Failed to load orders');
  }

  Future<({int total, List<CompletedDayGroup> days})> getCompletedByDate() async {
    final res = await _get(
      Uri.parse('${AppConstants.baseUrl}/orders/completed-by-date?include_cancelled=1'),
      headers: _headers,
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      final days = (body['data'] as List).map((e) => CompletedDayGroup.fromJson(e)).toList();
      final totalFromApi = body['total_done'];
      final int total = totalFromApi is int
          ? totalFromApi
          : days.fold<int>(0, (int s, CompletedDayGroup d) => s + d.count);
      return (total: total, days: days);
    }
    throw Exception(body['message'] ?? 'Failed to load completed orders');
  }

  Future<OrderModel> getOrder(int id, {double? lat, double? lng}) async {
    final res = await _get(Uri.parse('${AppConstants.baseUrl}/orders/$id${(lat != null && lng != null) ? '?lat=$lat&lng=$lng' : ''}'), headers: _headers);
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return OrderModel.fromJson(body['data']);
    }
    throw Exception(body['message'] ?? 'Order not found');
  }

  Future<Map<String, dynamic>> acceptOrder(int id) async {
    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/orders/$id/accept'),
      headers: _headers,
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return body;
    }
    throw Exception(body['message'] ?? 'Could not accept job');
  }



  Future<Map<String, dynamic>> updateOrder(
    int id,
    Map<String, dynamic> data, {
    XFile? slip,
  }) async {
    if (slip != null) {
      final req = http.MultipartRequest(
        'POST',
        Uri.parse('${AppConstants.baseUrl}/orders/$id/update'),
      );
      req.headers.addAll({
        'Accept': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
      });
      if (data['shipping'] != null) {
        req.fields['shipping'] = '${data['shipping']}';
      }
      if (data['extra_payment_method'] != null) {
        req.fields['extra_payment_method'] = '${data['extra_payment_method']}';
      }
      final items = data['items'] as List<dynamic>? ?? [];
      for (var i = 0; i < items.length; i++) {
        final it = items[i] as Map;
        req.fields['items[$i][name]'] = '${it['name']}';
        req.fields['items[$i][unit_price]'] = '${it['unit_price']}';
        req.fields['items[$i][quantity]'] = '${it['quantity']}';
      }
      req.files.add(await _paymentSlip(slip));
      final res = await _sendUpload(req);
      final body = jsonDecode(res.body);
      if (res.statusCode == 200 && body['success'] == true) return body;
      throw Exception(body['message'] ?? 'Update failed');
    }

    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/orders/$id/update'),
      headers: _headers,
      body: jsonEncode(data),
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) return body;
    // Extra payment required
    if (res.statusCode == 422 && body['data'] is Map && body['data']['requires_extra_payment'] == true) {
      throw ExtraPaymentRequired(
        message: body['message']?.toString() ?? 'Extra payment required',
        extraAmount: double.tryParse('${body['data']['extra_amount']}') ?? 0,
        currency: body['data']['currency']?.toString() ?? 'SAR',
      );
    }
    throw Exception(body['message'] ?? 'Update failed');
  }

  Future<Map<String, dynamic>> cancelOrder(int id, {
    required String reasonCode,
    required String notes,
  }) async {
    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/orders/$id/cancel'),
      headers: _headers,
      body: jsonEncode({'reason_code': reasonCode, 'notes': notes}),
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) return body;
    throw Exception(body['message'] ?? 'Cancel failed');
  }

  Future<Map<String, dynamic>> markOnlinePayment(int id, {required double amount, XFile? slip}) async {
    if (slip != null) {
      final req = http.MultipartRequest(
        'POST',
        Uri.parse('${AppConstants.baseUrl}/orders/$id/mark-online'),
      );
      req.headers.addAll({
        'Accept': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
      });
      req.fields['online_amount'] = amount.toStringAsFixed(2);
      req.files.add(await _paymentSlip(slip));
      final res = await _sendUpload(req);
      final body = jsonDecode(res.body);
      if (res.statusCode == 200 && body['success'] == true) return body;
      throw Exception(body['message'] ?? 'Upload failed');
    }
    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/orders/$id/mark-online'),
      headers: _headers,
      body: jsonEncode({'online_amount': amount.toStringAsFixed(2)}),
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) return body;
    throw Exception(body['message'] ?? 'Mark online failed');
  }

  Future<Map<String, dynamic>> collectCod(int id) async {
    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/orders/$id/collect-cod'),
      headers: _headers,
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return body;
    }
    throw Exception(body['message'] ?? 'COD collect failed');
  }

  Future<Map<String, dynamic>> updateOrderStatus(int id, String action) async {
    if (action == 'accept') return acceptOrder(id);

    final endpoints = {
      'pickup': 'pickup',
      'in_transit': 'in-transit',
      'delivery': 'delivery',
      'complete': 'complete',
    };
    final path = endpoints[action];
    if (path == null) throw Exception('Invalid action');

    final res = await _post(
      Uri.parse('${AppConstants.baseUrl}/orders/$id/$path'),
      headers: _headers,
    );
    final body = jsonDecode(res.body);
    if (res.statusCode == 200 && body['success'] == true) {
      return body;
    }
    throw Exception(body['message'] ?? 'Status update failed');
  }
}

class ExtraPaymentRequired implements Exception {
  final String message;
  final double extraAmount;
  final String currency;

  ExtraPaymentRequired({
    required this.message,
    required this.extraAmount,
    required this.currency,
  });

  @override
  String toString() => message;
}
