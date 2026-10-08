import '../../assets/models/asset_item.dart';
import '../../dashboard/models/sensor_reading.dart';
import '../../../core/time/operational_time.dart';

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
  });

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

  bool get isOpen => alertStatus == 'New' || alertStatus == 'Acknowledged';

  factory AlertEvent.fromJson(Map<String, dynamic> json) {
    final acknowledgements = json['acknowledgements'] as List<dynamic>? ?? [];
    final sensorNode = json['sensor_node'] as Map<String, dynamic>?;
    final notifications = json['notifications'] as List<dynamic>? ?? [];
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
    );
  }
}
