import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';

void main() {
  testWidgets('shows the login placeholder on launch', (tester) async {
    await tester.pumpWidget(const SmartLabApp());
    await tester.pumpAndSettle();

    expect(find.text('Login'), findsWidgets);
    expect(
      find.text('Authentication screen based on the Stitch login design.'),
      findsOneWidget,
    );
  });
}
