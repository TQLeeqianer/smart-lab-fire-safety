import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';
import 'package:mobile/features/sensors/screens/sensor_management_screen.dart';
import 'package:mobile/features/sensors/services/sensor_node_service.dart';

import 'support/test_fixtures.dart';

class _InMemorySensorNodeService implements SensorNodeService {
  _InMemorySensorNodeService([List<SensorNode>? nodes]) : _nodes = [...?nodes];

  final List<SensorNode> _nodes;

  @override
  Future<List<SensorNode>> fetchNodes() async => List.of(_nodes);

  @override
  Future<SensorNode> update(SensorNode node) async {
    final index = _nodes.indexWhere((item) => item.id == node.id);
    _nodes[index] = node;
    return node;
  }
}

void main() {
  testWidgets('filters sensor nodes by location', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: SensorManagementScreen(
          sensorNodeService: _InMemorySensorNodeService(testSensorNodes),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.byKey(const Key('sensor-search')),
      250,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.enterText(find.byKey(const Key('sensor-search')), 'Chemical');
    await tester.pumpAndSettle();

    expect(find.text('NODE-002'), findsOneWidget);
    expect(find.text('NODE-001'), findsNothing);
  });

  testWidgets('rejects a non-positive temperature threshold', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        home: SensorManagementScreen(
          sensorNodeService: _InMemorySensorNodeService(testSensorNodes),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('NODE-001'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('temperature-threshold')), '0');
    await tester.tap(find.text('Save thresholds'));
    await tester.pumpAndSettle();

    expect(find.text('Temperature threshold must be above 0'), findsOneWidget);
  });

  testWidgets('saves threshold changes to the sensor node', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        home: SensorManagementScreen(
          sensorNodeService: _InMemorySensorNodeService(testSensorNodes),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('NODE-001'));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byKey(const Key('temperature-threshold')),
      '55',
    );
    await tester.tap(find.text('Save thresholds'));
    await tester.pumpAndSettle();

    expect(find.text('Temperature alarm at: 55 C'), findsOneWidget);
  });

  testWidgets('loads nodes from the configured API service', (tester) async {
    const node = SensorNode(
      id: 9,
      nodeCode: 'NODE-009',
      location: 'Network Room',
      smokeThreshold: 300,
      temperatureThreshold: 38,
      flameThreshold: true,
      nodeStatus: 'Active',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: SensorManagementScreen(
          sensorNodeService: _InMemorySensorNodeService([node]),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('NODE-009'),
      250,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('NODE-009'), findsOneWidget);
  });

  test(
    'counts online and offline from health status, not the Active setting',
    () {
      SensorNode node(String status, String? health) => SensorNode(
        id: 1,
        nodeCode: 'NODE-X',
        location: 'Lab',
        smokeThreshold: 450,
        temperatureThreshold: 45,
        flameThreshold: true,
        nodeStatus: status,
        healthStatus: health,
      );

      expect(sensorConnection(node('Active', 'Online')), 'Online');
      expect(sensorConnection(node('Active', 'Offline')), 'Offline');
      expect(sensorConnection(node('Active', 'Unknown')), 'No data');
      expect(sensorConnection(node('Warning', null)), 'No data');
      expect(sensorConnection(node('Inactive', 'Online')), 'Inactive');
    },
  );
}
