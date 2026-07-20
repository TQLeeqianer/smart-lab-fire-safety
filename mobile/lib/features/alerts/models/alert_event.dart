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
  });

  final int id;
  final int nodeId;
  final String alertType;
  final String severityLevel;
  final String alertStatus;
  final DateTime triggeredAt;
  final DateTime? resolvedAt;
  final String? remarks;

  bool get isOpen => alertStatus == 'New' || alertStatus == 'Acknowledged';
}
