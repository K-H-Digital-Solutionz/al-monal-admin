import 'package:flutter_test/flutter_test.dart';
import 'package:rider_app/app/rider_app.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('Rider app opens sign-in without a saved session',
      (tester) async {
    SharedPreferences.setMockInitialValues({});

    await tester.pumpWidget(const RiderApp());
    await tester.pumpAndSettle();

    expect(find.text('Al Monal Rider'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
  });
}
