import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/sensors/models/sensor_node.dart';

final testSensorNodes = [
  const SensorNode(
    id: 1,
    nodeCode: 'NODE-001',
    location: 'Main Laboratory',
    smokeThreshold: 450,
    temperatureThreshold: 45,
    flameThreshold: true,
    nodeStatus: 'Active',
  ),
  const SensorNode(
    id: 2,
    nodeCode: 'NODE-002',
    location: 'Chemical Storage',
    smokeThreshold: 380,
    temperatureThreshold: 40,
    flameThreshold: true,
    nodeStatus: 'Warning',
  ),
];

final testAssets = [
  const AssetItem(
    id: 1,
    nodeId: 1,
    assetName: 'Server Rack Alpha',
    assetType: 'IT Infrastructure',
    location: 'Main Laboratory',
    estimatedValue: 45000,
    assetStatus: 'Active',
  ),
  const AssetItem(
    id: 2,
    nodeId: 2,
    assetName: 'Acetone Stock',
    assetType: 'Chemical',
    location: 'Chemical Storage',
    estimatedValue: 120,
    assetStatus: 'At Risk',
  ),
];

final testAlerts = [
  AlertEvent(
    id: 1,
    nodeId: 2,
    alertType: 'High Temperature',
    severityLevel: 'Warning',
    alertStatus: 'New',
    triggeredAt: DateTime(2026, 7, 20, 22, 6),
  ),
  AlertEvent(
    id: 2,
    nodeId: 1,
    alertType: 'Smoke Level',
    severityLevel: 'High',
    alertStatus: 'Resolved',
    triggeredAt: DateTime(2026, 7, 19, 16, 30),
    resolvedAt: DateTime(2026, 7, 19, 16, 45),
  ),
];
