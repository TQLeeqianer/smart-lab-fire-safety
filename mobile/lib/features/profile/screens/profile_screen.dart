import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../../auth/models/app_user.dart';
import '../services/profile_service.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, this.profileService});

  final ProfileService? profileService;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  AppUser? _user;
  bool _isLoading = true;
  late final ProfileService _profileService;

  @override
  void initState() {
    super.initState();
    _profileService = widget.profileService ?? LaravelProfileService();
    _loadUser();
  }

  Future<void> _loadUser() async {
    try {
      final user = await _profileService.currentUser();
      if (mounted) setState(() => _user = user);
    } catch (_) {
      if (mounted) setState(() => _user = null);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return Scaffold(
        appBar: _appBar(),
        body: const Center(child: CircularProgressIndicator()),
      );
    }
    if (_user == null) {
      return Scaffold(
        appBar: _appBar(),
        body: _ProfileLoadFailure(
          onRetry: () {
            setState(() => _isLoading = true);
            _loadUser();
          },
        ),
      );
    }
    final user = _user!;
    return Scaffold(
      appBar: _appBar(),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 28, 20, 104),
        children: [
          CircleAvatar(
            radius: 48,
            backgroundColor: AppColors.secondarySoft,
            child: Icon(
              Icons.person_outline,
              size: 52,
              color: AppColors.primary,
            ),
          ),
          const SizedBox(height: 16),
          Text(
            user.fullName,
            textAlign: TextAlign.center,
            style: Theme.of(
              context,
            ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 4),
          Text(
            user.roleName,
            textAlign: TextAlign.center,
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 10),
          Center(
            child: StatusBadge(
              label: user.userStatus,
              severity: StatusSeverity.success,
            ),
          ),
          const SizedBox(height: 32),
          _ProfileSection(
            icon: Icons.contact_page_outlined,
            title: 'Contact Information',
            child: Column(
              children: [
                _DetailRow(
                  icon: Icons.phone_outlined,
                  label: 'Phone Number',
                  value: user.phoneNumber,
                ),
                _DetailRow(
                  icon: Icons.email_outlined,
                  label: 'Email Address',
                  value: user.email,
                ),
                _DetailRow(
                  icon: Icons.badge_outlined,
                  label: 'Staff ID',
                  value: user.staffId,
                ),
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(
                    onPressed: _editProfile,
                    icon: const Icon(Icons.arrow_forward),
                    label: const Text('Update Contact Info'),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          _ProfileSection(
            icon: Icons.work_outline,
            title: 'Work Assignment',
            child: Column(
              children: [
                _DetailRow(
                  icon: Icons.apartment_outlined,
                  label: 'Department',
                  value: user.department,
                ),
                _DetailRow(
                  icon: Icons.assignment_ind_outlined,
                  label: 'Job Title',
                  value: user.jobTitle,
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          _ProfileSection(
            icon: Icons.emergency_outlined,
            title: 'Emergency Contact',
            child: Column(
              children: [
                _DetailRow(
                  icon: Icons.person_outline,
                  label: 'Contact Name',
                  value: user.emergencyContactName,
                ),
                _DetailRow(
                  icon: Icons.phone_in_talk_outlined,
                  label: 'Contact Number',
                  value: user.emergencyContactPhone,
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          _ProfileSection(
            icon: Icons.shield_outlined,
            title: 'Security',
            child: Column(
              children: [
                ListTile(
                  leading: Icon(Icons.key_outlined),
                  title: Text('Change Password'),
                  trailing: Icon(Icons.chevron_right),
                  onTap: _changePassword,
                ),
                Divider(height: 1),
                ListTile(
                  leading: Icon(Icons.phonelink_lock_outlined),
                  title: Text('Two-Factor Authentication'),
                  subtitle: Text('PLANNED - Future phase'),
                  trailing: Switch(value: false, onChanged: null),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          SizedBox(
            height: 56,
            child: OutlinedButton.icon(
              style: OutlinedButton.styleFrom(
                backgroundColor: AppColors.dangerSoft,
                foregroundColor: AppColors.danger,
                side: BorderSide.none,
              ),
              onPressed: _logout,
              icon: const Icon(Icons.logout),
              label: const Text('Log out'),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _logout() async {
    await _profileService.logout();
    if (mounted) context.go('/login');
  }

  Future<void> _changePassword() async {
    final updated = await showDialog<bool>(
      context: context,
      builder: (_) => ChangePasswordDialog(profileService: _profileService),
    );
    if (updated == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Password updated successfully.')),
      );
    }
  }

  Future<void> _editProfile() async {
    final updatedUser = await showDialog<AppUser>(
      context: context,
      builder: (_) =>
          _EditProfileDialog(user: _user!, profileService: _profileService),
    );
    if (updatedUser != null && mounted) setState(() => _user = updatedUser);
  }

  AppBar _appBar() => AppBar(
    title: const Text('SafeLab Monitor'),
    actions: [
      IconButton(
        onPressed: _user == null ? null : _editProfile,
        icon: const Icon(Icons.edit_outlined),
        tooltip: 'Edit profile',
      ),
    ],
  );
}

/// Shared with a student's settings, which have no profile page of their own.
class ChangePasswordDialog extends StatefulWidget {
  const ChangePasswordDialog({super.key, required this.profileService});

  final ProfileService profileService;

  @override
  State<ChangePasswordDialog> createState() => _ChangePasswordDialogState();
}

class _ChangePasswordDialogState extends State<ChangePasswordDialog> {
  final _formKey = GlobalKey<FormState>();
  final _currentPasswordController = TextEditingController();
  final _newPasswordController = TextEditingController();
  final _confirmationController = TextEditingController();
  bool _isSaving = false;
  String? _error;

  @override
  void dispose() {
    _currentPasswordController.dispose();
    _newPasswordController.dispose();
    _confirmationController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Change password'),
    content: Form(
      key: _formKey,
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextFormField(
              controller: _currentPasswordController,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Current password'),
              validator: _required,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _newPasswordController,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'New password'),
              validator: (value) {
                if (value == null || value.length < 8) {
                  return 'Use at least 8 characters.';
                }
                return null;
              },
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _confirmationController,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Confirm password'),
              validator: (value) => value != _newPasswordController.text
                  ? 'Passwords do not match.'
                  : null,
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: TextStyle(color: AppColors.danger)),
            ],
          ],
        ),
      ),
    ),
    actions: [
      TextButton(
        onPressed: _isSaving ? null : () => Navigator.of(context).pop(false),
        child: const Text('Cancel'),
      ),
      FilledButton(
        onPressed: _isSaving ? null : _save,
        child: Text(_isSaving ? 'Updating...' : 'Update Password'),
      ),
    ],
  );

  String? _required(String? value) =>
      value == null || value.isEmpty ? 'This field is required.' : null;

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _isSaving = true;
      _error = null;
    });
    try {
      await widget.profileService.changePassword(
        currentPassword: _currentPasswordController.text,
        newPassword: _newPasswordController.text,
        passwordConfirmation: _confirmationController.text,
      );
      if (mounted) Navigator.of(context).pop(true);
    } catch (_) {
      if (mounted) {
        setState(() {
          _isSaving = false;
          _error = 'Unable to update password. Check your current password.';
        });
      }
    }
  }
}

class _ProfileLoadFailure extends StatelessWidget {
  const _ProfileLoadFailure({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.cloud_off_outlined, size: 40),
          const SizedBox(height: 12),
          Text(
            'Unable to load profile.',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh),
            label: const Text('Retry'),
          ),
        ],
      ),
    ),
  );
}

class _EditProfileDialog extends StatefulWidget {
  const _EditProfileDialog({required this.user, required this.profileService});

  final AppUser user;
  final ProfileService profileService;

  @override
  State<_EditProfileDialog> createState() => _EditProfileDialogState();
}

class _EditProfileDialogState extends State<_EditProfileDialog> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _fullNameController;
  late final TextEditingController _phoneController;
  late final TextEditingController _staffIdController;
  late final TextEditingController _departmentController;
  late final TextEditingController _jobTitleController;
  late final TextEditingController _emergencyNameController;
  late final TextEditingController _emergencyPhoneController;

  @override
  void initState() {
    super.initState();
    _fullNameController = TextEditingController(text: widget.user.fullName);
    _phoneController = TextEditingController(text: widget.user.phoneNumber);
    _staffIdController = TextEditingController(text: widget.user.staffId);
    _departmentController = TextEditingController(text: widget.user.department);
    _jobTitleController = TextEditingController(text: widget.user.jobTitle);
    _emergencyNameController = TextEditingController(
      text: widget.user.emergencyContactName,
    );
    _emergencyPhoneController = TextEditingController(
      text: widget.user.emergencyContactPhone,
    );
  }

  @override
  void dispose() {
    _fullNameController.dispose();
    _phoneController.dispose();
    _staffIdController.dispose();
    _departmentController.dispose();
    _jobTitleController.dispose();
    _emergencyNameController.dispose();
    _emergencyPhoneController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Edit profile'),
    content: SizedBox(
      width: 420,
      child: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                controller: _fullNameController,
                decoration: const InputDecoration(labelText: 'Full name'),
                validator: (value) => value == null || value.trim().isEmpty
                    ? 'Full name is required.'
                    : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _phoneController,
                decoration: const InputDecoration(labelText: 'Phone number'),
                keyboardType: TextInputType.phone,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _staffIdController,
                decoration: const InputDecoration(labelText: 'Staff ID'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _departmentController,
                decoration: const InputDecoration(labelText: 'Department'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _jobTitleController,
                decoration: const InputDecoration(labelText: 'Job title'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _emergencyNameController,
                decoration: const InputDecoration(
                  labelText: 'Emergency contact name',
                ),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _emergencyPhoneController,
                decoration: const InputDecoration(
                  labelText: 'Emergency contact phone',
                ),
                keyboardType: TextInputType.phone,
              ),
            ],
          ),
        ),
      ),
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.of(context).pop(),
        child: const Text('Cancel'),
      ),
      FilledButton(onPressed: _save, child: const Text('Save')),
    ],
  );

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    try {
      final user = await widget.profileService.updateProfile(
        fullName: _fullNameController.text.trim(),
        phoneNumber: _phoneController.text.trim(),
        staffId: _staffIdController.text.trim(),
        department: _departmentController.text.trim(),
        jobTitle: _jobTitleController.text.trim(),
        emergencyContactName: _emergencyNameController.text.trim(),
        emergencyContactPhone: _emergencyPhoneController.text.trim(),
      );
      if (mounted) Navigator.of(context).pop(user);
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Unable to update profile.')),
        );
      }
    }
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({
    required this.icon,
    required this.label,
    required this.value,
  });
  final IconData icon;
  final String label;
  final String value;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 12),
    child: Row(
      children: [
        IosIconTile(icon: icon, color: AppColors.secondary, size: 30),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: Theme.of(context).textTheme.labelMedium),
              const SizedBox(height: 2),
              Text(value.isEmpty ? 'Not provided' : value),
            ],
          ),
        ),
      ],
    ),
  );
}

class _ProfileSection extends StatelessWidget {
  const _ProfileSection({
    required this.icon,
    required this.title,
    required this.child,
  });

  final IconData icon;
  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              IosIconTile(icon: icon, color: AppColors.primary),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  title,
                  style: Theme.of(context).textTheme.titleLarge?.copyWith(
                    fontSize: 20,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          const Divider(),
          child,
        ],
      ),
    ),
  );
}
