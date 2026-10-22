import '../../assets/models/asset_item.dart';
import '../../dashboard/models/sensor_reading.dart';
import '../../../core/time/operational_time.dart';
import 'alert_briefing.dart';

class AlertEvent {
  const AlertEvent({
    required this.id,
    required this.nodeId,
    required this.alertType,
    required this.severityLevel,
    required this.alertStatus,
    required this.triggeredAt,
    this.resolvedAt,
    this.remarks,
    this.nodeCode,
    this.nodeLocation,
    this.triggerReading,
    this.affectedAssets = const [],
    this.notificationStatuses = const [],
    this.source = 'device',
    this.resolutionType,
    this.resolutionRemarks,
    this.resolvedBy,
    this.briefing,
  });

  /// Early warnings fire before a reading reaches the alarm level.
  static const earlyWarningTypes = {'Rapid Temperature Rise', 'Smoke Rising'};

  final int id;
  final int nodeId;
  final String alertType;
  final String severityLevel;
  final String alertStatus;
  final DateTime triggeredAt;
  final DateTime? resolvedAt;
  final String? remarks;
  final String? nodeCode;
  final String? nodeLocation;
  final SensorReading? triggerReading;
  final List<AssetItem> affectedAssets;
  final List<String> notificationStatuses;

  /// device, or simulation for demo and drill alerts.
  final String source;

  /// Resolved or False Alarm once someone has closed the alert.
  final String? resolutionType;
  final String? resolutionRemarks;
  final String? resolvedBy;

  /// Only the single-alert API response carries the briefing.
  final AlertBriefing? briefing;

  bool get isOpen => alertStatus == 'New' || alertStatus == 'Acknowledged';
  bool get isEarlyWarning => earlyWarningTypes.contains(alertType);
  bool get isPractice => source == 'simulation';

  factory AlertEvent.fromJson(Map<String, dynamic> json) {
    final acknowledgements = json['acknowledgements'] as List<dynamic>? ?? [];
    final sensorNode = json['sensor_node'] as Map<String, dynamic>?;
    final notifications = json['notifications'] as List<dynamic>? ?? [];
    final resolver = json['resolver'] as Map<String, dynamic>?;
    final briefing = json['briefing'] as Map<String, dynamic>?;
    final latestAcknowledgement = acknowledgements.isEmpty
        ? null
        : acknowledgements.last as Map<String, dynamic>;

    return AlertEvent(
      id: json['id'] as int,
      nodeId: json['node_id'] as int,
      alertType: json['alert_type'] as String,
      severityLevel: json['severity_level'] as String,
      alertStatus: json['alert_status'] as String,
      triggeredAt: OperationalTime.parse(json['triggered_at'] as String),
      resolvedAt: json['resolved_at'] == null
          ? null
          : OperationalTime.parse(json['resolved_at'] as String),
      remarks: latestAcknowledgement?['remarks'] as String?,
      nodeCode: sensorNode?['node_code'] as String?,
      nodeLocation: sensorNode?['location'] as String?,
      triggerReading: json['trigger_reading'] == null
          ? null
          : SensorReading.fromJson(
              json['trigger_reading'] as Map<String, dynamic>,
            ),
      affectedAssets: (json['asset_snapshots'] as List<dynamic>? ?? []).map((
        item,
      ) {
        final snapshot = item as Map<String, dynamic>;
        return AssetItem(
          id: snapshot['asset_id'] as int? ?? snapshot['id'] as int,
          nodeId: json['node_id'] as int,
          assetName: snapshot['asset_name'] as String,
          assetType: snapshot['asset_type'] as String,
          location: snapshot['location'] as String,
          estimatedValue: switch (snapshot['estimated_value']) {
            num value => value.toDouble(),
            String value => double.parse(value),
            _ => 0,
          },
          assetStatus: snapshot['asset_status'] as String,
        );
      }).toList(),
      notificationStatuses: notifications
          .map(
            (item) =>
                (item as Map<String, dynamic>)['message_status'] as String,
          )
          .toList(),
      source: json['source'] as String? ?? 'device',
      resolutionType: json['resolution_type'] as String?,
      resolutionRemarks: json['resolution_remarks'] as String?,
      resolvedBy: (resolver?['full_name'] ?? resolver?['name']) as String?,
      briefing: briefing == null ? null : AlertBriefing.fromJson(briefing),
    );
  }
}
