import '../../../core/time/operational_time.dart';

/// A hot work permit: welding, cutting or soldering booked in a room.
class HotWorkPermit {
  const HotWorkPermit({
    required this.id,
    required this.work,
    required this.status,
    required this.startsAt,
    required this.endsAt,
    required this.watchEndsAt,
    this.room,
    this.doneBy,
    this.issuedBy,
    this.signedOffBy,
  });

  final int id;
  final String work;

  /// scheduled, active, fire watch, sign off, done or cancelled.
  final String status;
  final DateTime startsAt;
  final DateTime endsAt;
  final DateTime watchEndsAt;
  final String? room;
  final String? doneBy;
  final String? issuedBy;
  final String? signedOffBy;

  bool get waitingForSignOff => status == 'sign off';

  factory HotWorkPermit.fromJson(Map<String, dynamic> json) => HotWorkPermit(
    id: json['id'] as int,
    work: json['work'] as String? ?? '',
    status: json['status'] as String? ?? 'scheduled',
    startsAt: OperationalTime.parse(json['starts_at'] as String),
    endsAt: OperationalTime.parse(json['ends_at'] as String),
    watchEndsAt: OperationalTime.parse(json['watch_ends_at'] as String),
    room: json['room'] as String?,
    doneBy: json['done_by'] as String?,
    issuedBy: json['issued_by'] as String?,
    signedOffBy: json['signed_off_by'] as String?,
  );
}
