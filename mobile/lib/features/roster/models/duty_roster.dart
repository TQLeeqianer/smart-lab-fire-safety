class DutyRoster {
  const DutyRoster({
    required this.id,
    required this.userId,
    required this.fullName,
    required this.shiftDate,
    required this.startTime,
    required this.endTime,
    required this.rosterStatus,
  });

  final int id;
  final int userId;
  final String fullName;
  final DateTime shiftDate;
  final String startTime;
  final String endTime;
  final String rosterStatus;
}
