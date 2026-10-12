import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/assets/models/asset_item.dart';

void main() {
  test('parses structured building room and type data', () {
    final item = AssetItem.fromJson({
      'id': 1,
      'node_id': 10,
      'asset_name': 'Acetone Stock',
      'asset_type': 'Chemical',
      'location': 'Chemical Preparation Room',
      'estimated_value': 120,
      'asset_status': 'Active',
      'building': {'id': 2, 'code': 'BLD-SCI', 'name': 'Science Block'},
      'room': {
        'id': 3,
        'code': 'R01',
        'name': 'Chemical Preparation Room',
        'type': 'Laboratory',
      },
      'asset_type_details': {
        'id': 4,
        'name': 'Flammable Chemical',
        'category': 'Chemical',
      },
    });

    expect(item.building?.code, 'BLD-SCI');
    expect(item.room?.code, 'R01');
    expect(item.typeDetails?.category, 'Chemical');
  });

  test('accepts legacy payload without structured location', () {
    final item = AssetItem.fromJson({
      'id': 1,
      'node_id': 10,
      'asset_name': 'Acetone Stock',
      'asset_type': 'Chemical',
      'location': 'Main Laboratory',
      'estimated_value': 120,
      'asset_status': 'Active',
    });

    expect(item.building, isNull);
    expect(item.room?.name, 'Main Laboratory');
    expect(item.typeDetails?.name, 'Chemical');
    expect(item.typeDetails?.category, 'Uncategorized');
  });
}
