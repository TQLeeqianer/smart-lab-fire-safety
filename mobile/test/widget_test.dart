import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';

void main() {
  testWidgets('shows the login screen on launch', (tester) async {
    await tester.pumpWidget(const SmartLabApp());
    await tester.pumpAndSettle();

    expect(find.text('SafeLab Monitor'), findsOneWidget);
    expect(find.text('For lab safety staff only'), findsOneWidget);
    expect(find.text('Log In'), findsOneWidget);
  });
}
