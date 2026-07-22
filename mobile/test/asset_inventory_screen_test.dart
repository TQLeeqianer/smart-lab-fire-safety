import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/assets/screens/asset_inventory_screen.dart';
import 'package:mobile/features/assets/services/asset_service.dart';
import 'package:mobile/mock/mock_data.dart';

class _InMemoryAssetService implements AssetService {
  _InMemoryAssetService([List<AssetItem>? assets]) : _assets = [...?assets];

  final List<AssetItem> _assets;

  @override
  Future<List<AssetItem>> fetchAssets() async => List.of(_assets);

  @override
  Future<AssetItem> create(AssetItem asset) async {
    final saved = AssetItem(
      id: _assets.isEmpty
          ? 1
          : _assets.map((item) => item.id).reduce((a, b) => a > b ? a : b) + 1,
      nodeId: asset.nodeId,
      assetName: asset.assetName,
      assetType: asset.assetType,
      location: asset.location,
      estimatedValue: asset.estimatedValue,
      assetStatus: asset.assetStatus,
    );
    _assets.add(saved);
    return saved;
  }

  @override
  Future<AssetItem> update(AssetItem asset) async {
    final index = _assets.indexWhere((item) => item.id == asset.id);
    _assets[index] = asset;
    return asset;
  }

  @override
  Future<void> delete(int assetId) async {
    _assets.removeWhere((item) => item.id == assetId);
  }
}

void main() {
  testWidgets('filters assets by name', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService(mockAssets),
        ),
      ),
    );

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

    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService(mockAssets),
        ),
      ),
    );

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

    await tester.pumpWidget(
      MaterialApp(
        home: AssetInventoryScreen(
          assetService: _InMemoryAssetService(mockAssets),
        ),
      ),
    );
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

    expect(find.text('Backend Asset'), findsOneWidget);
  });
}
