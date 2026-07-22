class AppUser {
  const AppUser({
    required this.id,
    required this.roleId,
    required this.fullName,
    required this.email,
    required this.phoneNumber,
    required this.roleName,
    required this.userStatus,
  });

  final int id;
  final int roleId;
  final String fullName;
  final String email;
  final String phoneNumber;
  final String roleName;
  final String userStatus;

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
    );
  }
}
