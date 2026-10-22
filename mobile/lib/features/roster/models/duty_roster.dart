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
    );
  }
}
