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
}
