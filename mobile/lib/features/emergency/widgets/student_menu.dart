import 'package:flutter/material.dart';

import '../../../core/auth/session_controller.dart';
import '../../profile/services/profile_service.dart';
import 'student_style.dart';

/// The web page's sidebar for a student: their page, the settings, who is signed in, and signing out.
///
/// Drawn over the student's page itself, not as a [Drawer], so a new alarm always covers it.
class StudentMenu extends StatefulWidget {
  const StudentMenu({
    super.key,
    required this.open,
    required this.settings,
    required this.words,
    required this.name,
    required this.role,
    required this.onPick,
    required this.onClose,
    this.service,
  });

  final bool open;

  /// Whether the settings are showing now, and not the home page.
  final bool settings;
  final Map<String, String> words;
  final String name;
  final String role;

  /// Called with true for the settings and false for the home page.
  final ValueChanged<bool> onPick;
  final VoidCallback onClose;
  final ProfileService? service;

  @override
  State<StudentMenu> createState() => _StudentMenuState();
}

class _StudentMenuState extends State<StudentMenu> {
  bool _busy = false;

  Future<void> _signOut() async {
    setState(() => _busy = true);
    try {
      await (widget.service ?? LaravelProfileService()).logout();
    } catch (_) {
      // Signed out on this phone even when the server cannot be reached.
      await appSession.expire();
    }
  }

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    final time = still ? Duration.zero : const Duration(milliseconds: 220);
    final signOut = widget.words['sign_out'] ?? 'Sign out';
    return IgnorePointer(
      ignoring: !widget.open,
      child: ExcludeSemantics(
        excluding: !widget.open,
        child: Stack(
          children: [
            Positioned.fill(
              child: AnimatedOpacity(
                opacity: widget.open ? 1 : 0,
                duration: time,
                child: GestureDetector(
                  key: const Key('student-menu-outside'),
                  onTap: widget.onClose,
                  child: const ColoredBox(color: Color(0x99000000)),
                ),
              ),
            ),
            AnimatedSlide(
              offset: Offset(widget.open ? 0 : -1, 0),
              duration: time,
              curve: Curves.easeOutCubic,
              child: FractionallySizedBox(
                widthFactor: 0.78,
                heightFactor: 1,
                alignment: Alignment.centerLeft,
                child: Material(
                  color: const Color(0xFF081022),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 16, 8, 24),
                        child: Row(
                          children: [
                            _badge('S', square: true),
                            const SizedBox(width: 12),
                            const Expanded(
                              child: Text(
                                'SafeLab Sentinel',
                                style: TextStyle(
                                  fontSize: 17,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                            IconButton(
                              onPressed: widget.onClose,
                              tooltip: 'Close menu',
                              color: studentColors.text,
                              icon: const Icon(Icons.close_rounded),
                            ),
                          ],
                        ),
                      ),
                      _item(
                        key: const Key('student-menu-home'),
                        icon: Icons.gpp_maybe_outlined,
                        label: 'My safety',
                        chosen: !widget.settings,
                        onTap: () => widget.onPick(false),
                      ),
                      _item(
                        key: const Key('student-menu-settings'),
                        icon: Icons.settings_outlined,
                        label: widget.words['title'] ?? 'Settings',
                        chosen: widget.settings,
                        onTap: () => widget.onPick(true),
                      ),
                      const Spacer(),
                      Divider(height: 1, color: studentColors.outlineVariant),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 14, 8, 14),
                        child: Row(
                          children: [
                            _badge(
                              widget.name.isEmpty
                                  ? '?'
                                  : widget.name.characters.first.toUpperCase(),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    widget.name,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                  Text(
                                    widget.role,
                                    style: TextStyle(
                                      color: studentColors.textMuted,
                                      fontSize: 13,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            IconButton(
                              key: const Key('student-menu-sign-out'),
                              onPressed: _busy ? null : _signOut,
                              tooltip: signOut,
                              color: studentColors.text,
                              icon: const Icon(Icons.logout_rounded),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _badge(String letter, {bool square = false}) => Container(
    width: 42,
    height: 42,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: studentColors.accentFill,
      borderRadius: BorderRadius.circular(square ? 10 : 21),
    ),
    child: Text(
      letter,
      style: TextStyle(
        color: studentColors.onAccent,
        fontSize: 18,
        fontWeight: FontWeight.w700,
      ),
    ),
  );

  Widget _item({
    required Key key,
    required IconData icon,
    required String label,
    required bool chosen,
    required VoidCallback onTap,
  }) {
    final color = chosen ? studentColors.onPrimary : studentColors.textMuted;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
      child: ListTile(
        key: key,
        selected: chosen,
        selectedTileColor: studentColors.primary,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        leading: Icon(icon, color: color),
        title: Text(
          label,
          style: TextStyle(color: color, fontWeight: FontWeight.w600),
        ),
        onTap: onTap,
      ),
    );
  }
}
