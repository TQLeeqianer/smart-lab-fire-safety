import 'package:flutter/material.dart';

import '../../../core/auth/session_controller.dart';
import '../../auth/models/app_user.dart';
import '../../profile/screens/profile_screen.dart';
import '../../profile/services/profile_service.dart';
import 'student_style.dart';

/// A student's settings, the same as on the web: who they are, whom to call if they are hurt, the language, the
/// password and signing out.
class StudentSettings extends StatefulWidget {
  const StudentSettings({
    super.key,
    required this.words,
    required this.languages,
    required this.language,
    required this.onLanguage,
    required this.onBack,
    this.service,
  });

  final Map<String, String> words;
  final Map<String, String> languages;
  final String language;
  final Future<void> Function(String language) onLanguage;
  final VoidCallback onBack;
  final ProfileService? service;

  @override
  State<StudentSettings> createState() => _StudentSettingsState();
}

class _StudentSettingsState extends State<StudentSettings> {
  late final ProfileService _service =
      widget.service ?? LaravelProfileService();
  final _phone = TextEditingController();
  final _contactName = TextEditingController();
  final _contactPhone = TextEditingController();
  AppUser? _user;
  bool _editing = false;
  bool _busy = false;
  bool _saved = false;
  String? _error;
  NavigatorState? _dialogNavigator;

  String _t(String key, String fallback) => widget.words[key] ?? fallback;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    // An alarm replaces this page: a password box left open must not cover it.
    final navigator = _dialogNavigator;
    if (navigator != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (navigator.mounted) navigator.pop();
      });
    }
    _phone.dispose();
    _contactName.dispose();
    _contactPhone.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final user = await _service.currentUser();
      if (mounted) setState(() => _user = user);
    } catch (_) {
      if (mounted) setState(() => _error = 'Cannot reach SafeLab.');
    }
  }

  void _edit() => setState(() {
    _phone.text = _user!.phoneNumber;
    _contactName.text = _user!.emergencyContactName;
    _contactPhone.text = _user!.emergencyContactPhone;
    _editing = true;
    _saved = false;
  });

  Future<void> _save() async {
    final user = _user!;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final updated = await _service.updateProfile(
        fullName: user.fullName,
        phoneNumber: _phone.text.trim(),
        staffId: user.staffId,
        department: user.department,
        jobTitle: user.jobTitle,
        emergencyContactName: _contactName.text.trim(),
        emergencyContactPhone: _contactPhone.text.trim(),
      );
      if (!mounted) return;
      setState(() {
        _user = updated;
        _editing = false;
        _saved = true;
      });
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not save. Try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _changePassword() async {
    _dialogNavigator = Navigator.of(context, rootNavigator: true);
    final updated = await showDialog<bool>(
      context: context,
      builder: (_) => ChangePasswordDialog(profileService: _service),
    );
    _dialogNavigator = null;
    if (updated == true && mounted) setState(() => _saved = true);
  }

  Future<void> _signOut() async {
    setState(() => _busy = true);
    try {
      await _service.logout();
    } catch (_) {
      // Signed out on this phone even when the server cannot be reached.
      await appSession.expire();
    }
  }

  @override
  Widget build(BuildContext context) => ListView(
    key: const Key('student-settings-page'),
    padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
    children: [
      Align(
        alignment: Alignment.centerLeft,
        child: TextButton.icon(
          onPressed: widget.onBack,
          icon: const Icon(Icons.chevron_left_rounded),
          label: Text(_t('back', 'Back')),
          style: TextButton.styleFrom(foregroundColor: studentColors.accent),
        ),
      ),
      Text(
        _t('title', 'Settings'),
        style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w700),
      ),
      const SizedBox(height: 16),
      _profile(),
      const SizedBox(height: 16),
      if (widget.languages.isNotEmpty) ...[
        _languages(),
        const SizedBox(height: 16),
      ],
      StudentCard(
        children: [
          Text(_t('account', 'Account'), style: studentHeading),
          const SizedBox(height: 12),
          _row(
            icon: Icons.key_outlined,
            label: _t('password', 'Change password'),
            onTap: _changePassword,
          ),
          const SizedBox(height: 8),
          _row(
            key: const Key('student-sign-out'),
            icon: Icons.logout_rounded,
            label: _t('sign_out', 'Sign out'),
            color: studentColors.danger,
            onTap: _busy ? null : _signOut,
          ),
        ],
      ),
    ],
  );

  Widget _profile() {
    final user = _user;
    final muted = TextStyle(color: studentColors.textMuted, fontSize: 14);
    return StudentCard(
      children: [
        Text(_t('profile', 'My profile'), style: studentHeading),
        const SizedBox(height: 12),
        if (user == null && _error == null)
          const Center(child: CircularProgressIndicator()),
        if (user != null) ...[
          Row(
            children: [
              CircleAvatar(
                radius: 26,
                backgroundColor: studentColors.accentFill,
                foregroundColor: studentColors.onAccent,
                child: Text(
                  user.fullName.isEmpty
                      ? '?'
                      : user.fullName.characters.first.toUpperCase(),
                  style: const TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      user.fullName,
                      style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      _t('role_${user.roleName.toLowerCase()}', user.roleName),
                      style: muted,
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (_editing) ...[
            _field(_phone, _t('phone', 'Phone'), TextInputType.phone),
            _field(
              _contactName,
              _t('contact_name', 'Emergency contact'),
              TextInputType.name,
            ),
            _field(
              _contactPhone,
              _t('contact_phone', 'Emergency contact phone'),
              TextInputType.phone,
            ),
            Text(
              _t('contact_hint', 'Who we call if you are hurt.'),
              style: muted,
            ),
            const SizedBox(height: 12),
            FilledButton(
              style: studentPrimary,
              onPressed: _busy ? null : _save,
              child: Text(_t('save', 'Save')),
            ),
            const SizedBox(height: 8),
            OutlinedButton(
              style: studentSecondary,
              onPressed: () => setState(() => _editing = false),
              child: Text(_t('cancel', 'Cancel')),
            ),
          ] else ...[
            for (final (label, value) in [
              (_t('staff_id', 'Student or staff ID'), user.staffId),
              (_t('email', 'Email'), user.email),
              (_t('department', 'Department'), user.department),
              (_t('phone', 'Phone'), user.phoneNumber),
              (
                _t('contact_name', 'Emergency contact'),
                user.emergencyContactName,
              ),
              (
                _t('contact_phone', 'Emergency contact phone'),
                user.emergencyContactPhone,
              ),
            ])
              Container(
                padding: const EdgeInsets.symmetric(vertical: 11),
                decoration: BoxDecoration(
                  border: Border(
                    top: BorderSide(color: studentColors.outlineVariant),
                  ),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(flex: 3, child: Text(label, style: muted)),
                    const SizedBox(width: 12),
                    Expanded(
                      flex: 5,
                      child: Text(
                        value.isEmpty ? _t('not_set', 'Not set') : value,
                        textAlign: TextAlign.right,
                        style: TextStyle(
                          color: value.isEmpty ? studentColors.outline : null,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            _row(
              key: const Key('student-edit'),
              icon: Icons.edit_outlined,
              label: _t('edit', 'Edit phone and contact'),
              onTap: _edit,
            ),
          ],
        ],
        if (_saved)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Text(
              _t('saved', 'Saved.'),
              style: TextStyle(
                color: studentColors.success,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        if (_error != null)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Text(
              _error!,
              style: TextStyle(
                color: studentColors.danger,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
      ],
    );
  }

  Widget _languages() => StudentCard(
    children: [
      Text(_t('language', 'Language'), style: studentHeading),
      const SizedBox(height: 6),
      Text(
        _t(
          'language_hint',
          'Used for the fire alarm, your classes and these settings.',
        ),
        style: TextStyle(color: studentColors.textMuted, fontSize: 14),
      ),
      for (final entry in widget.languages.entries) ...[
        const SizedBox(height: 8),
        Semantics(
          selected: widget.language == entry.key,
          child: _row(
            key: Key('student-lang-${entry.key}'),
            label: entry.value,
            chosen: widget.language == entry.key,
            onTap: () async {
              try {
                await widget.onLanguage(entry.key);
              } catch (_) {
                if (mounted) {
                  setState(() => _error = 'Could not save. Try again.');
                }
              }
            },
          ),
        ),
      ],
    ],
  );

  Widget _field(
    TextEditingController controller,
    String label,
    TextInputType type,
  ) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextField(
      controller: controller,
      keyboardType: type,
      style: TextStyle(color: studentColors.text),
      decoration: InputDecoration(
        labelText: label,
        labelStyle: TextStyle(color: studentColors.textMuted),
        filled: true,
        fillColor: studentColors.surfaceContainer,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),
  );

  Widget _row({
    Key? key,
    IconData? icon,
    required String label,
    Color? color,
    bool chosen = false,
    required VoidCallback? onTap,
  }) => OutlinedButton(
    key: key,
    onPressed: onTap,
    style: OutlinedButton.styleFrom(
      minimumSize: const Size.fromHeight(52),
      padding: const EdgeInsets.symmetric(horizontal: 14),
      foregroundColor: color ?? studentColors.text,
      side: BorderSide(
        color: chosen ? studentColors.accent : studentColors.outlineVariant,
        width: chosen ? 2 : 1,
      ),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
    ),
    child: Row(
      children: [
        if (icon != null) ...[Icon(icon, size: 20), const SizedBox(width: 12)],
        Expanded(child: Text(label)),
        if (chosen) Icon(Icons.check_rounded, color: studentColors.accent),
      ],
    ),
  );
}
