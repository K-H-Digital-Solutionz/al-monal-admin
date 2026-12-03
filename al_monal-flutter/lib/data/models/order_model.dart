class OrderItemModel {
  final int? id;
  final String name;
  final double unitPrice;
  final int quantity;
  final double lineTotal;

  OrderItemModel({
    this.id,
    required this.name,
    required this.unitPrice,
    required this.quantity,
    required this.lineTotal,
  });

  factory OrderItemModel.fromJson(Map<String, dynamic> json) {
    return OrderItemModel(
      id: json['id'],
      name: json['name'] ?? '',
      unitPrice: double.tryParse('${json['unit_price']}') ?? 0,
      quantity: int.tryParse('${json['quantity']}') ?? 1,
      lineTotal: double.tryParse('${json['line_total']}') ?? 0,
    );
  }
}

class OrderModel {
  final int id;
  final String customerName;
  final String customerPhone;
  final String? customerNotes;
  final String pickupAddress;
  final double? pickupLat;
  final double? pickupLng;
  final String destinationAddress;
  final double? destinationLat;
  final double? destinationLng;
  final String status;
  final String? statusLabel;
  final String? assignedAt;
  final String? pickedUpAt;
  final String? deliveredAt;
  final String? completedAt;
  final String? createdAt;
  final String? createdBy;
  final double? distanceKm;
  final double? distanceToDestinationKm;
  final double? distanceToPickupKm;
  final bool canAccept;
  final bool cityPriority;
  final String paymentType;
  final String? paymentLabel;
  final String currency;
  final double subtotal;
  final double shipping;
  final double total;
  final bool codCollected;
  final String? cancelReason;
  final Map<String, String> cancelReasons;
  final double prepaidAmount;
  final double codDue;
  final List<OrderItemModel> items;
  final NextAction? nextAction;
  final List<StatusHistory>? statusHistory;

  OrderModel({
    required this.id,
    required this.customerName,
    required this.customerPhone,
    this.customerNotes,
    required this.pickupAddress,
    this.pickupLat,
    this.pickupLng,
    required this.destinationAddress,
    this.destinationLat,
    this.destinationLng,
    required this.status,
    this.statusLabel,
    this.assignedAt,
    this.pickedUpAt,
    this.deliveredAt,
    this.completedAt,
    this.createdAt,
    this.createdBy,
    this.distanceKm,
    this.distanceToDestinationKm,
    this.distanceToPickupKm,
    this.canAccept = false,
    this.cityPriority = false,
    this.paymentType = 'cod',
    this.paymentLabel,
    this.currency = 'SAR',
    this.subtotal = 0,
    this.shipping = 0,
    this.total = 0,
    this.codCollected = false,
    this.cancelReason,
    this.cancelReasons = const {},
    this.prepaidAmount = 0,
    this.codDue = 0,
    this.items = const [],
    this.nextAction,
    this.statusHistory,
  });

  factory OrderModel.fromJson(Map<String, dynamic> json) {
    return OrderModel(
      id: json['id'],
      customerName: json['customer_name'] ?? '',
      customerPhone: json['customer_phone'] ?? '',
      customerNotes: json['customer_notes'],
      pickupAddress: json['pickup_address'] ?? '',
      pickupLat: json['pickup_lat'] != null ? double.tryParse(json['pickup_lat'].toString()) : null,
      pickupLng: json['pickup_lng'] != null ? double.tryParse(json['pickup_lng'].toString()) : null,
      destinationAddress: json['destination_address'] ?? '',
      destinationLat: json['destination_lat'] != null ? double.tryParse(json['destination_lat'].toString()) : null,
      destinationLng: json['destination_lng'] != null ? double.tryParse(json['destination_lng'].toString()) : null,
      status: json['status'] ?? '',
      statusLabel: json['status_label'] ?? json['status']?.toString().replaceAll('_', ' '),
      assignedAt: json['assigned_at'],
      pickedUpAt: json['picked_up_at'],
      deliveredAt: json['delivered_at'],
      completedAt: json['completed_at'],
      createdAt: json['created_at'],
      createdBy: json['created_by'],
      distanceKm: json['distance_km'] != null ? double.tryParse(json['distance_km'].toString()) : null,
      distanceToDestinationKm: json['distance_to_destination_km'] != null
          ? double.tryParse(json['distance_to_destination_km'].toString())
          : null,
      distanceToPickupKm: json['distance_to_pickup_km'] != null
          ? double.tryParse(json['distance_to_pickup_km'].toString())
          : null,
      canAccept: json['can_accept'] == true,
      cityPriority: json['city_priority'] == true,
      paymentType: json['payment_type'] ?? 'cod',
      paymentLabel: json['payment_label'],
      currency: json['currency'] ?? 'SAR',
      subtotal: double.tryParse('${json['subtotal']}') ?? 0,
      shipping: double.tryParse('${json['shipping']}') ?? 0,
      total: double.tryParse('${json['total']}') ?? 0,
      codCollected: json['cod_collected'] == true,
      cancelReason: json['cancel_reason']?.toString(),
      cancelReasons: Map<String, String>.from(json['cancel_reasons'] as Map? ?? const {}),
      prepaidAmount: double.tryParse('${json['prepaid_amount'] ?? 0}') ?? 0,
      codDue: double.tryParse('${json['cod_due'] ?? 0}') ?? 0,
      items: json['items'] is List
          ? (json['items'] as List).map((e) => OrderItemModel.fromJson(e)).toList()
          : const [],
      nextAction: json['next_action'] != null ? NextAction.fromJson(json['next_action']) : null,
      statusHistory: json['status_history'] != null
          ? (json['status_history'] as List).map((e) => StatusHistory.fromJson(e)).toList()
          : null,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'status': status,
        'customer_name': customerName,
        'customer_phone': customerPhone,
        'pickup_address': pickupAddress,
        'destination_address': destinationAddress,
        'pickup_lat': pickupLat,
        'pickup_lng': pickupLng,
        'destination_lat': destinationLat,
        'destination_lng': destinationLng,
        'total': total,
        'currency': currency,
        'payment_type': paymentType,
        'cod_collected': codCollected,
        'distance_km': distanceKm,
        'cancel_reason': cancelReason,
        'prepaid_amount': prepaidAmount,
        'cod_due': codDue,
        'city_priority': cityPriority,
      };

    bool get isCod => paymentType == 'cod';
  bool get isClear => paymentType == 'clear';
  bool get isCompleted => status == 'COMPLETED';
  bool get isAvailable => status == 'ORDER_CREATED';

  String money(double v) => '$currency ${v.toStringAsFixed(2)}';

  OrderModel copyWithDistance(double? km) {
    return OrderModel(
      id: id,
      customerName: customerName,
      customerPhone: customerPhone,
      customerNotes: customerNotes,
      pickupAddress: pickupAddress,
      pickupLat: pickupLat,
      pickupLng: pickupLng,
      destinationAddress: destinationAddress,
      destinationLat: destinationLat,
      destinationLng: destinationLng,
      status: status,
      statusLabel: statusLabel,
      assignedAt: assignedAt,
      pickedUpAt: pickedUpAt,
      deliveredAt: deliveredAt,
      completedAt: completedAt,
      createdAt: createdAt,
      createdBy: createdBy,
      distanceKm: km,
      distanceToDestinationKm: km,
      distanceToPickupKm: distanceToPickupKm,
      canAccept: canAccept,
      cityPriority: cityPriority,
      paymentType: paymentType,
      paymentLabel: paymentLabel,
      currency: currency,
      subtotal: subtotal,
      shipping: shipping,
      total: total,
      codCollected: codCollected,
      cancelReason: cancelReason,
      cancelReasons: cancelReasons,
      prepaidAmount: prepaidAmount,
      codDue: codDue,
      items: items,
      nextAction: nextAction,
      statusHistory: statusHistory,
    );
  }

  String get distanceLabel {
    final d = distanceToDestinationKm ?? distanceKm;
    if (d == null) return '— km';
    if (d < 1) return '${(d * 1000).round()} m';
    return '${d.toStringAsFixed(1)} km';
  }

  String get distanceHint => 'straight-line estimate';
}

class CompletedDayGroup {
  final String date;
  final int count;
  final List<OrderModel> orders;

  CompletedDayGroup({required this.date, required this.count, required this.orders});

  factory CompletedDayGroup.fromJson(Map<String, dynamic> json) {
    return CompletedDayGroup(
      date: json['date'] ?? '',
      count: json['count'] ?? 0,
      orders: (json['orders'] as List? ?? []).map((e) => OrderModel.fromJson(e)).toList(),
    );
  }
}

class NextAction {
  final String action;
  final String label;
  final String? endpoint;

  NextAction({required this.action, required this.label, this.endpoint});

  factory NextAction.fromJson(Map<String, dynamic> json) {
    return NextAction(
      action: json['action'] ?? '',
      label: json['label'] ?? '',
      endpoint: json['endpoint'],
    );
  }
}

class StatusHistory {
  final String status;
  final String? notes;
  final String? changedBy;
  final String? createdAt;

  StatusHistory({required this.status, this.notes, this.changedBy, this.createdAt});

  factory StatusHistory.fromJson(Map<String, dynamic> json) {
    return StatusHistory(
      status: json['status'] ?? '',
      notes: json['notes'],
      changedBy: json['changed_by'],
      createdAt: json['created_at'],
    );
  }
}
