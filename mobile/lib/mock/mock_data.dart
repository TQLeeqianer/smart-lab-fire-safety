import '../features/alerts/models/alert_event.dart';
import '../features/assets/models/asset_item.dart';
import '../features/auth/models/app_user.dart';
import '../features/dashboard/models/sensor_reading.dart';
import '../features/roster/models/duty_roster.dart';
import '../features/sensors/models/sensor_node.dart';

final mockUsers = [
  const AppUser(
    id: 1,
    roleId: 1,
    fullName: 'System Administrator',
    email: 'admin@safelab.test',
    phoneNumber: '+6012-000 1001',
    roleName: 'System Administrator',
    userStatus: 'Active',
  ),
  const AppUser(
    id: 2,
    roleId: 2,
    fullName: 'Duty Personnel',
    email: 'duty@safelab.test',
    phoneNumber: '+6012-000 2002',
    roleName: 'Duty Personnel',
    userStatus: 'Active',
  ),
];

final mockSensorNodes = [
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

final mockSensorReadings = [
  SensorReading(
    id: 1,
    nodeId: 1,
    temperature: 28.4,
    humidity: 61.5,
    smokeLevel: 180,
    flameDetected: false,
    recordedAt: DateTime(2026, 7, 20, 22, 0),
  ),
  SensorReading(
    id: 2,
    nodeId: 2,
    temperature: 42.1,
    humidity: 57.0,
    smokeLevel: 410,
    flameDetected: false,
    recordedAt: DateTime(2026, 7, 20, 22, 5),
  ),
];

final mockAssets = [
  const AssetItem(
    id: 1,
    nodeId: 1,
    assetName: 'Server Rack Alpha',
    assetType: 'IT Infrastructure',
    location: 'Main Laboratory',
    estimatedValue: 45000,
    assetStatus: 'OK',
  ),
  const AssetItem(
    id: 2,
    nodeId: 2,
    assetName: 'Acetone Stock',
    assetType: 'Chemical',
    location: 'Chemical Storage',
    estimatedValue: 120,
    assetStatus: 'High Risk',
  ),
  const AssetItem(
    id: 3,
    nodeId: 1,
    assetName: 'Centrifuge 5810',
    assetType: 'Laboratory Equipment',
    location: 'Main Laboratory',
    estimatedValue: 8500,
    assetStatus: 'OK',
  ),
];

final mockAlerts = [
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
    severityLevel: 'Medium',
    alertStatus: 'Resolved',
    triggeredAt: DateTime(2026, 7, 19, 16, 30),
    resolvedAt: DateTime(2026, 7, 19, 16, 45),
    remarks: 'Checked by duty personnel. No active fire detected.',
  ),
];

final mockDutyRosters = [
  DutyRoster(
    id: 1,
    userId: 2,
    fullName: 'Duty Personnel',
    shiftDate: DateTime(2026, 7, 20),
    startTime: '20:00',
    endTime: '23:59',
    rosterStatus: 'Active',
  ),
];
