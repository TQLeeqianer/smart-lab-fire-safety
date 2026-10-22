import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/assets/models/asset_item.dart';
import 'package:mobile/features/incidents/models/command_station_state.dart';
import 'package:mobile/features/roster/models/duty_roster.dart';

void main() {
  final alert = AlertEvent(
    id: 12,
    nodeId: 2,
    alertType: 'High Temperature',
    severityLevel: 'High',
    alertStatus: 'New',
    triggeredAt: DateTime(2026, 7, 22, 8, 30),
    affectedAssets: const [
      AssetItem(
        id: 1,
        nodeId: 2,
        assetName: 'Chemical Cabinet',
        assetType: 'Storage',
        location: 'Chemical Storage',
        estimatedValue: 120,
        assetStatus: 'Active',
      ),
    ],
    notificationStatuses: const ['sent'],
  );

  test('maps an active incident into six command station zone states', () {
    final station = CommandStationState.fromIncident(alert, [
      DutyRoster(
        id: 1,
        userId: 2,
        fullName: 'Duty Personnel',
        shiftDate: DateTime(2026, 7, 22),
        startTime: '08:00',
        endTime: '16:00',
        rosterStatus: 'Active',
      ),
    ]);

    expect(station.zones, hasLength(6));
    expect(
      station.zone(CommandStationZone.incident).status,
      CommandStationStatus.attention,
    );
    expect(
      station.zone(CommandStationZone.asset).status,
      CommandStationStatus.completed,
    );
    expect(station.zone(CommandStationZone.duty).detail, 'Duty Personnel');
    expect(
      station.zone(CommandStationZone.report).status,
      CommandStationStatus.waiting,
    );
    expect(station.activeTasks, hasLength(5));
    expect(station.activeTasks.first.activityLabel, 'Respond now');
  });
}
