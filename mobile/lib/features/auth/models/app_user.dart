class AppUser {
  const AppUser({
    required this.id,
    required this.roleId,
    required this.fullName,
    required this.email,
    required this.phoneNumber,
    required this.roleName,
    required this.userStatus,
    this.staffId = '',
    this.department = '',
    this.jobTitle = '',
    this.emergencyContactName = '',
    this.emergencyContactPhone = '',
  });

  final int id;
  final int roleId;
  final String fullName;
  final String email;
  final String phoneNumber;
  final String roleName;
  final String userStatus;
  final String staffId;
  final String department;
  final String jobTitle;
  final String emergencyContactName;
  final String emergencyContactPhone;

  bool get isAdministrator => roleName == 'System Administrator';

  factory AppUser.fromJson(Map<String, dynamic> json) {
    final role = json['role'] as Map<String, dynamic>?;
    return AppUser(
      id: json['id'] as int,
      roleId: json['role_id'] as int? ?? 0,
      fullName: json['full_name'] as String? ?? json['name'] as String? ?? '',
      email: json['email'] as String,
      phoneNumber: json['phone_number'] as String? ?? '',
      roleName: role?['role_name'] as String? ?? 'Unassigned',
      userStatus: json['user_status'] as String? ?? 'Active',
      staffId: json['staff_id'] as String? ?? '',
      department: json['department'] as String? ?? '',
      jobTitle: json['job_title'] as String? ?? '',
      emergencyContactName: json['emergency_contact_name'] as String? ?? '',
      emergencyContactPhone: json['emergency_contact_phone'] as String? ?? '',
    );
  }
}
