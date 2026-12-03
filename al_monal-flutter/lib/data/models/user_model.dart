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

  RiderModel({
    required this.id,
    this.vehicleType,
    this.vehicleNumber,
    required this.status,
    this.lastLat,
    this.lastLng,
  });

  factory RiderModel.fromJson(Map<String, dynamic> json) {
    return RiderModel(
      id: json['id'],
      vehicleType: json['vehicle_type'],
      vehicleNumber: json['vehicle_number'],
      status: json['status'] ?? 'inactive',
      lastLat: json['last_lat'] != null ? double.tryParse(json['last_lat'].toString()) : null,
      lastLng: json['last_lng'] != null ? double.tryParse(json['last_lng'].toString()) : null,
    );
  }

  bool get isActive => status == 'active';
}
