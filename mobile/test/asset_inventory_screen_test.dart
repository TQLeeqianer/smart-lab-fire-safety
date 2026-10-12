import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/assets/screens/asset_inventory_screen.dart';
import 'package:mobile/features/assets/services/asset_service.dart';

import 'support/test_fixtures.dart';

class _InMemoryAssetService implements AssetService {
  _InMemoryAssetService([List<AssetItem>? assets]) : _assets = [...?assets];

  final List<AssetItem> _assets;

  @override
  Future<List<AssetItem>> fetchAssets() async => List.of(_assets);
}

void main() {
  testWidgets('filters assets by name', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService(testAssets),
        ),
      ),
    );

    await tester.enterText(find.byKey(const Key('asset-search')), 'Acetone');
    await tester.pumpAndSettle();
    await tester.drag(find.byType(ListView), const Offset(0, -520));
    await tester.pumpAndSettle();

    expect(find.text('Acetone Stock'), findsOneWidget);
    expect(find.text('Server Rack Alpha'), findsNothing);
  });

  testWidgets('loads asset records from the configured API service', (
    tester,
  ) async {
    const apiAsset = AssetItem(
      id: 88,
      nodeId: 1,
      assetName: 'Backend Asset',
      assetType: 'IT Infrastructure',
      location: 'Main Laboratory',
      estimatedValue: 500,
      assetStatus: 'OK',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService([apiAsset]),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.drag(find.byType(ListView), const Offset(0, -520));
    await tester.pumpAndSettle();

    expect(find.text('Backend Asset'), findsOneWidget);
  });

  testWidgets('browses structured assets by building room and category', (
    tester,
  ) async {
    const assets = [
      AssetItem(
        id: 1,
        nodeId: 1,
        assetName: 'Acetone Stock',
        assetType: 'Flammable Chemical',
        location: 'Chemical Preparation Room',
        estimatedValue: 120,
        assetStatus: 'High Risk',
        building: AssetBuilding(id: 1, code: 'BLD-SCI', name: 'Science Block'),
        room: AssetRoom(
          id: 1,
          code: 'R01',
          name: 'Chemical Preparation Room',
          type: 'Laboratory',
        ),
        typeDetails: AssetTypeDetails(
          id: 1,
          name: 'Flammable Chemical',
          category: 'Chemical',
        ),
      ),
      AssetItem(
        id: 2,
        nodeId: 2,
        assetName: 'Centrifuge 5810',
        assetType: 'Laboratory Equipment',
        location: 'Instrument Room',
        estimatedValue: 8500,
        assetStatus: 'Active',
        building: AssetBuilding(id: 1, code: 'BLD-SCI', name: 'Science Block'),
        room: AssetRoom(
          id: 2,
          code: 'R02',
          name: 'Instrument Room',
          type: 'Laboratory',
        ),
        typeDetails: AssetTypeDetails(
          id: 2,
          name: 'Laboratory Equipment',
          category: 'Equipment',
        ),
      ),
    ];

    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(assetService: _InMemoryAssetService(assets)),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('building-filter')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Science Block').last);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('room-filter')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('R01 Chemical Preparation Room').last);
    await tester.pumpAndSettle();
    await tester.drag(find.byType(ListView), const Offset(0, -520));
    await tester.pumpAndSettle();

    expect(find.text('Acetone Stock'), findsOneWidget);
    expect(find.text('Centrifuge 5810'), findsNothing);
    expect(find.text('Chemical'), findsWidgets);
  });

  testWidgets('shows legacy assets under Unassigned Building', (tester) async {
    const legacyAsset = AssetItem(
      id: 1,
      nodeId: 1,
      assetName: 'Legacy Cabinet',
      assetType: 'Storage',
      location: 'Main Laboratory',
      estimatedValue: 500,
      assetStatus: 'Active',
      room: AssetRoom.legacy(name: 'Main Laboratory'),
      typeDetails: AssetTypeDetails.legacy(name: 'Storage'),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService([legacyAsset]),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Unassigned Building'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, -620));
    await tester.pumpAndSettle();
    expect(find.text('Legacy Cabinet'), findsOneWidget);
  });

  testWidgets('fits hierarchy controls at 320 pixels', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 800));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService(testAssets),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(tester.takeException(), isNull);
  });
}
