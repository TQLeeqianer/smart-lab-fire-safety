import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/assets/screens/asset_inventory_screen.dart';

void main() {
  testWidgets('filters assets by name', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: AssetInventoryScreen()));

    await tester.enterText(find.byKey(const Key('asset-search')), 'Acetone');
    await tester.pumpAndSettle();

    expect(find.text('Acetone Stock'), findsOneWidget);
    expect(find.text('Server Rack Alpha'), findsNothing);
  });

  testWidgets('validates required fields before saving an asset', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(400, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(const MaterialApp(home: AssetInventoryScreen()));

    await tester.tap(find.widgetWithText(FloatingActionButton, 'Add asset'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save asset'));
    await tester.pumpAndSettle();

    expect(find.text('Asset name is required'), findsOneWidget);
    expect(find.text('Location is required'), findsOneWidget);
  });

  testWidgets('creates and deletes an asset after confirmation', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(400, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(const MaterialApp(home: AssetInventoryScreen()));
    await tester.tap(find.widgetWithText(FloatingActionButton, 'Add asset'));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byKey(const Key('asset-name')),
      'Fume Hood Beta',
    );
    await tester.enterText(
      find.byKey(const Key('asset-location')),
      'Main Laboratory',
    );
    await tester.enterText(find.byKey(const Key('asset-value')), '1200');
    await tester.tap(find.text('Save asset'));
    await tester.pumpAndSettle();

    expect(find.text('Fume Hood Beta'), findsOneWidget);

    await tester.tap(find.text('Fume Hood Beta'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Delete asset'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Delete permanently'));
    await tester.pumpAndSettle();

    expect(find.text('Fume Hood Beta'), findsNothing);
  });
}
