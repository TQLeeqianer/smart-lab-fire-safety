class DutyRoster {
  const DutyRoster({
    required this.id,
    required this.userId,
    required this.fullName,
    required this.shiftDate,
    required this.startTime,
    required this.endTime,
    required this.rosterStatus,
    this.phoneNumber = '',
    this.department = '',
    this.jobTitle = '',
    this.attendanceStatus = 'Not Started',
    this.substituteUserId,
  });

  final int id;
  final int userId;
  final String fullName;
  final DateTime shiftDate;
  final String startTime;
  final String endTime;
  final String rosterStatus;
  final String phoneNumber;
  final String department;
  final String jobTitle;
  final String attendanceStatus;
  final int? substituteUserId;

  /// Clock in and clock out are for the person on the shift or their substitute.
  bool isAssignedTo(int userId) =>
      userId == this.userId || userId == substituteUserId;

  bool get canClockIn =>
      rosterStatus != 'Cancelled' &&
      const {'Not Started', 'Absent', 'Substituted'}.contains(attendanceStatus);

  bool get canClockOut => const {'Present', 'Late'}.contains(attendanceStatus);

  factory DutyRoster.fromJson(Map<String, dynamic> json) {
    final user = json['user'] as Map<String, dynamic>?;
    final startTime = json['start_time'] as String;
    final endTime = json['end_time'] as String;

    return DutyRoster(
      id: json['id'] as int,
      userId: json['user_id'] as int,
      fullName: user?['full_name'] as String? ?? 'Assigned personnel',
      shiftDate: DateTime.parse(json['shift_date'] as String),
      startTime: startTime.substring(0, 5),
      endTime: endTime.substring(0, 5),
      rosterStatus: json['roster_status'] as String,
      phoneNumber: user?['phone_number'] as String? ?? '',
      department: user?['department'] as String? ?? '',
      jobTitle: user?['job_title'] as String? ?? '',
      attendanceStatus: json['attendance_status'] as String? ?? 'Not Started',
      substituteUserId: json['substitute_user_id'] as int?,
    );
  }
}
