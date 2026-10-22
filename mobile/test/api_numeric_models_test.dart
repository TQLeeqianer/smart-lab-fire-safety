import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';

void main() {
  test('parses Laravel decimal strings in API models', () {
    final asset = AssetItem.fromJson({
      'id': 1,
      'node_id': 2,
      'asset_name': 'Chemical Cabinet',
      'asset_type': 'Storage',
      'location': 'Chemical Storage',
      'estimated_value': '120.00',
      'asset_status': 'Active',
    });
    final reading = SensorReading.fromJson({
      'id': 1,
      'node_id': 2,
      'temperature': '28.40',
      'humidity': '55.00',
      'smoke_level': '380',
      'flame_detected': false,
      'recorded_at': '2026-07-22T06:28:35.000000Z',
    });

    expect(asset.estimatedValue, 120);
    expect(reading.temperature, 28.4);
    expect(reading.humidity, 55);
    expect(reading.smokeLevel, 380);
  });

  test('parses a latest reading included with a sensor node', () {
    final node = SensorNode.fromJson({
      'id': 2,
      'node_code': 'NODE-002',
      'location': 'Chemical Storage',
      'smoke_threshold': 380,
      'temperature_threshold': '40.00',
      'flame_threshold': true,
      'node_status': 'Active',
      'latest_reading': {
        'id': 9,
        'node_id': 2,
        'temperature': '39.50',
        'humidity': '54.00',
        'smoke_level': 205,
        'flame_detected': false,
        'recorded_at': '2026-08-01T06:28:35.000000Z',
      },
    });

    expect(node.latestReading?.temperature, 39.5);
  });
}
