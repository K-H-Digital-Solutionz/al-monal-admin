import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:rider_app/core/theme/app_theme.dart';
import 'package:rider_app/data/models/order_model.dart';
import 'package:rider_app/data/remote/api_service.dart';
import 'package:rider_app/features/auth/application/auth_provider.dart';
import 'package:rider_app/features/orders/presentation/history_screen.dart';

class HistoryAuth extends AuthProvider {
  @override
  final ApiService api = HistoryApi();
}

class HistoryApi extends ApiService {
  @override
  Future<Map<String, dynamic>> getRiderHistory() async {
    final period = {
      'completed_count': 2,
      'clear_orders': 1,
      'cod_orders': 1,
      'cash_amount': 20,
    };
    return {
      'summary': {'currency': 'SAR'},
      'by_month': [
        {...period, 'month': '2026-12'}
      ],
      'by_day': [
        {...period, 'day': '2026-12-10'}
      ],
    };
  }

  @override
  Future<List<OrderModel>> getOrders({String status = 'active'}) async => [
        OrderModel(
          id: 3,
          customerName: 'Ali',
          customerPhone: '',
          pickupAddress: '',
          destinationAddress: '',
          status: 'COMPLETED',
          paymentType: 'clear',
        ),
        OrderModel(
          id: 1,
          customerName: 'Sara',
          customerPhone: '',
          pickupAddress: '',
          destinationAddress: '',
          status: 'COMPLETED',
        ),
      ];
}

void main() {
  for (final width in [320.0, 1280.0]) {
    testWidgets('History search and aggregate tabs work at width $width',
        (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = Size(width, 760);
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        ChangeNotifierProvider<AuthProvider>(
          create: (_) => HistoryAuth(),
          child:
              MaterialApp(theme: AppTheme.light, home: const HistoryScreen()),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Order #3'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'Order #1');
      await tester.pumpAndSettle();
      expect(find.text('Order #3'), findsNothing);
      expect(find.text('Order #1'), findsWidgets);
      await tester.tap(find.byTooltip('Clear search'));
      await tester.pumpAndSettle();
      expect(find.text('Order #3'), findsOneWidget);
      await tester.tap(find.text('By Month'));
      await tester.pumpAndSettle();
      expect(find.text('Dec 2026'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    });
  }
}
