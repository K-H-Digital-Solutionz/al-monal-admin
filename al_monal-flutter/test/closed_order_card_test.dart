import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rider_app/data/models/order_model.dart';
import 'package:rider_app/features/orders/presentation/closed_order_card.dart';

void main() {
  testWidgets(
      'A closed order opens from its number and View affordance on a phone',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    var opens = 0;
    final order = OrderModel(
      id: 3,
      customerName: 'Customer with a long delivery name',
      customerPhone: '',
      pickupAddress: '',
      destinationAddress: '',
      status: 'COMPLETED',
      paymentType: 'clear',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Padding(
            padding: const EdgeInsets.all(16),
            child: ClosedOrderCard(order: order, onTap: () => opens++),
          ),
        ),
      ),
    );

    expect(tester.takeException(), isNull);
    expect(find.text('Completed'), findsOneWidget);
    expect(find.text('Paid online'), findsOneWidget);
    await tester.tap(find.text('Order #3'));
    await tester.tap(find.text('View'));
    expect(opens, 2);
  });
}
