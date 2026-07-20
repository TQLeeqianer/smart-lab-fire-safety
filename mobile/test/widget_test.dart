import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';

void main() {
  testWidgets('shows the login screen on launch', (tester) async {
    await tester.pumpWidget(const SmartLabApp());
    await tester.pumpAndSettle();

    expect(find.text('Smart Lab Fire Safety'), findsOneWidget);
    expect(find.text('Authorized Personnel Only'), findsOneWidget);
    expect(find.text('Log in'), findsOneWidget);
  });
}
