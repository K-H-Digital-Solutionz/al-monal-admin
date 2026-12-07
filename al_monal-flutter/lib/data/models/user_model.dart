class UserModel {
  final int id;
  final String name;
  final String email;
  final String? phone;
  final String role;

  UserModel({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    required this.role,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) {
    return UserModel(
      id: json['id'],
      name: json['name'] ?? '',
      email: json['email'] ?? '',
      phone: json['phone'],
      role: json['role'] ?? 'rider',
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'email': email,
        'phone': phone,
        'role': role,
      };
}

class RiderModel {
  final int id;
  final String? vehicleType;
  final String? vehicleNumber;
  final String status;
  final double? lastLat;
  final double? lastLng;
  final DateTime? dutyStartedAt;
  final DateTime? statusChangedAt;

  RiderModel({
    required this.id,
    this.vehicleType,
    this.vehicleNumber,
    required this.status,
    this.lastLat,
    this.lastLng,
    this.dutyStartedAt,
    this.statusChangedAt,
  });

  factory RiderModel.fromJson(Map<String, dynamic> json) {
    return RiderModel(
      id: json['id'],
      vehicleType: json['vehicle_type'],
      vehicleNumber: json['vehicle_number'],
      status: json['status'] ?? 'inactive',
      lastLat: json['last_lat'] != null ? double.tryParse(json['last_lat'].toString()) : null,
      dutyStartedAt: DateTime.tryParse(json['duty_started_at']?.toString() ?? ''),
      statusChangedAt: DateTime.tryParse(json['status_changed_at']?.toString() ?? ''),
      lastLng: json['last_lng'] != null ? double.tryParse(json['last_lng'].toString()) : null,
    );
  }

  RiderModel withDutyStatus(Map<String, dynamic> data) => RiderModel(
        id: id,
        vehicleType: vehicleType,
        vehicleNumber: vehicleNumber,
        status: data['status'] as String,
        lastLat: lastLat,
        lastLng: lastLng,
        dutyStartedAt: DateTime.tryParse(data['duty_started_at']?.toString() ?? ''),
        statusChangedAt: DateTime.tryParse(data['status_changed_at']?.toString() ?? ''),
      );

  bool get isActive => status == 'active';
}
