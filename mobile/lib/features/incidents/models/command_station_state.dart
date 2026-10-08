import '../../alerts/models/alert_event.dart';
import '../../roster/models/duty_roster.dart';

enum CommandStationZone { incident, sensor, asset, duty, notification, report }

enum CommandStationStatus { attention, processing, completed, waiting }

class CommandStationZoneState {
  const CommandStationZoneState({
    required this.zone,
    required this.title,
    required this.status,
    required this.detail,
  });

  final CommandStationZone zone;
  final String title;
  final CommandStationStatus status;
  final String detail;
}

class ResponseTask {
  const ResponseTask({
    required this.id,
    required this.title,
    required this.detail,
    required this.status,
    required this.zone,
  });

  final String id;
  final String title;
  final String detail;
  final CommandStationStatus status;
  final CommandStationZone zone;

  String get activityLabel => switch (status) {
    CommandStationStatus.attention => 'Respond now',
    CommandStationStatus.completed => 'Completed',
    CommandStationStatus.waiting => 'Waiting',
    CommandStationStatus.processing => switch (title) {
      'Sensor Wall' => 'Checking sensor',
      'Duty Dispatch' => 'Dispatching duty',
      'Telegram Relay' => 'Sending alert',
      'Report Desk' => 'Updating report',
      _ => 'In progress',
    },
  };
}

class CommandStationState {
  const CommandStationState(this.zones);

  final Map<CommandStationZone, CommandStationZoneState> zones;

  CommandStationZoneState zone(CommandStationZone value) => zones[value]!;

  List<ResponseTask> get activeTasks => zones.values
      .where((state) => state.status != CommandStationStatus.waiting)
      .map(
        (state) => ResponseTask(
          id: state.zone.name,
          title: state.title,
          detail: state.detail,
          status: state.status,
          zone: state.status == CommandStationStatus.completed
              ? CommandStationZone.incident
              : state.zone,
        ),
      )
      .toList();

  factory CommandStationState.fromIncident(
    AlertEvent alert,
    List<DutyRoster> rosters,
  ) {
    final roster = rosters.where((item) {
      return _isSameDate(item.shiftDate, alert.triggeredAt);
    }).firstOrNull;
    final isNew = alert.alertStatus == 'New';

    return CommandStationState({
      CommandStationZone.incident: CommandStationZoneState(
        zone: CommandStationZone.incident,
        title: 'Incident Command',
        status: isNew
            ? CommandStationStatus.attention
            : CommandStationStatus.processing,
        detail: '${alert.alertType} - ${alert.severityLevel}',
      ),
      CommandStationZone.sensor: CommandStationZoneState(
        zone: CommandStationZone.sensor,
        title: 'Sensor Wall',
        status: CommandStationStatus.processing,
        detail: alert.nodeCode ?? 'Sensor node ${alert.nodeId}',
      ),
      CommandStationZone.asset: CommandStationZoneState(
        zone: CommandStationZone.asset,
        title: 'Asset Assessment',
        status: alert.affectedAssets.isEmpty
            ? CommandStationStatus.waiting
            : CommandStationStatus.completed,
        detail: alert.affectedAssets.isEmpty
            ? 'No affected assets'
            : '${alert.affectedAssets.length} affected asset(s)',
      ),
      CommandStationZone.duty: CommandStationZoneState(
        zone: CommandStationZone.duty,
        title: 'Duty Dispatch',
        status: roster == null
            ? CommandStationStatus.attention
            : CommandStationStatus.completed,
        detail: roster?.fullName ?? 'No personnel assigned',
      ),
      CommandStationZone.notification: CommandStationZoneState(
        zone: CommandStationZone.notification,
        title: 'Telegram Relay',
        status: alert.notificationStatuses.isEmpty
            ? CommandStationStatus.waiting
            : CommandStationStatus.completed,
        detail: alert.notificationStatuses.isEmpty
            ? 'No notification record'
            : 'Telegram ${alert.notificationStatuses.last}',
      ),
      CommandStationZone.report: CommandStationZoneState(
        zone: CommandStationZone.report,
        title: 'Report Desk',
        status: alert.remarks == null
            ? CommandStationStatus.waiting
            : CommandStationStatus.completed,
        detail: alert.remarks ?? 'Remarks pending',
      ),
    });
  }

  static bool _isSameDate(DateTime first, DateTime second) {
    return first.year == second.year &&
        first.month == second.month &&
        first.day == second.day;
  }
}
