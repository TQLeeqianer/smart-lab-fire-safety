import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/assets/screens/asset_inventory_screen.dart';
import 'package:mobile/features/assets/services/asset_service.dart';

class _EvidenceAssetService implements AssetService {
  @override
  Future<List<AssetItem>> fetchAssets() async => _assets;
}

const _assets = [
  AssetItem(
    id: 2,
    nodeId: 1,
    assetName: 'Acetone Stock',
    assetType: 'Flammable Chemical',
    location: 'Chemical Preparation Room',
    estimatedValue: 120,
    assetStatus: 'Critical',
    building: AssetBuilding(id: 2, code: 'BLD-SCI', name: 'Science Block'),
    room: AssetRoom(
      id: 3,
      code: 'R01',
      name: 'Chemical Preparation Room',
      type: 'Laboratory',
    ),
    typeDetails: AssetTypeDetails(
      id: 3,
      name: 'Flammable Chemical',
      category: 'Chemical',
    ),
  ),
  AssetItem(
    id: 3,
    nodeId: 3,
    assetName: 'Centrifuge 5810',
    assetType: 'Laboratory Equipment',
    location: 'Instrument Room',
    estimatedValue: 8500,
    assetStatus: 'Active',
    building: AssetBuilding(id: 2, code: 'BLD-SCI', name: 'Science Block'),
    room: AssetRoom(
      id: 4,
      code: 'R02',
      name: 'Instrument Room',
      type: 'Laboratory',
    ),
    typeDetails: AssetTypeDetails(
      id: 4,
      name: 'Laboratory Equipment',
      category: 'Laboratory Equipment',
    ),
  ),
  AssetItem(
    id: 4,
    nodeId: 1,
    assetName: 'Fire Extinguisher',
    assetType: 'Fire Safety Equipment',
    location: 'Common Safety Area',
    estimatedValue: 350,
    assetStatus: 'Critical',
    building: AssetBuilding(id: 2, code: 'BLD-SCI', name: 'Science Block'),
    room: AssetRoom(
      id: 5,
      code: 'C01',
      name: 'Common Safety Area',
      type: 'Other',
    ),
    typeDetails: AssetTypeDetails(
      id: 6,
      name: 'Fire Safety Equipment',
      category: 'Safety Equipment',
    ),
  ),
];

void main() {
  setUpAll(() async {
    Future<void> loadFont(String family, String path) async {
      final bytes = await File(path).readAsBytes();
      final loader = FontLoader(family)
        ..addFont(Future.value(ByteData.sublistView(bytes)));
      await loader.load();
    }

    await loadFont('EvidenceArial', 'C:/Windows/Fonts/arial.ttf');
    await loadFont(
      'MaterialIcons',
      'C:/Users/User/Downloads/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
  });

  Future<void> capture(
    WidgetTester tester, {
    required Size size,
    required String file,
  }) async {
    await tester.binding.setSurfaceSize(size);
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: ThemeData(fontFamily: 'EvidenceArial'),
        home: AssetInventoryScreen(assetService: _EvidenceAssetService()),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    await expectLater(find.byType(MaterialApp), matchesGoldenFile(file));
  }

  testWidgets('captures the phone hierarchy view', (tester) async {
    await capture(
      tester,
      size: const Size(390, 844),
      file:
          '../../artifacts/building-room-asset-hierarchy/real-system/09-flutter-phone-390x844.png',
    );
  });

  testWidgets('captures the tablet hierarchy view', (tester) async {
    await capture(
      tester,
      size: const Size(768, 1024),
      file:
          '../../artifacts/building-room-asset-hierarchy/real-system/10-flutter-tablet-768x1024.png',
    );
  });
}
