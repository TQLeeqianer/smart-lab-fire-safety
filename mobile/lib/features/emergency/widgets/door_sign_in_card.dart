import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../services/location_probe.dart';
import '../services/my_day_service.dart';
import 'student_style.dart';

/// Builds the camera. [onRunning] is called once it shows a picture, [onCode] with the text of a QR code.
typedef DoorScannerBuilder =
    Widget Function(
      VoidCallback onRunning,
      ValueChanged<String> onCode,
      String blocked,
    );

/// Scan a lab door's QR code: signs the student in, asks before signing them out, and lists their own records.
class DoorSignInCard extends StatefulWidget {
  const DoorSignInCard({
    super.key,
    required this.day,
    required this.service,
    required this.onChanged,
    required this.onOpen,
    this.scanner,
    this.probe = const LocationProbe(),
  });

  final MyDay day;
  final MyDayService service;
  final Future<void> Function() onChanged;
  final Future<void> Function(String url) onOpen;
  final DoorScannerBuilder? scanner;
  final LocationProbe probe;

  @override
  State<DoorSignInCard> createState() => _DoorSignInCardState();
}

class _DoorSignInCardState extends State<DoorSignInCard> {
  bool _scanning = false;
  bool _busy = false;
  bool _leaving = false;
  String? _notice;
  String? _problem;
  Future<Position>? _where;

  String _t(String key, String fallback) => widget.day.door[key] ?? fallback;

  void _start() => setState(() {
    _notice = _problem = null;
    _leaving = false;
    _where = null;
    _scanning = true;
  });

  Future<void> _found(String text) async {
    if (_busy || !_scanning) return;
    setState(() {
      _scanning = false;
      _busy = true;
    });
    // Where the phone is helps the fire check later, but a slow GPS must not hold up the door.
    final where = await (_where ?? Future.value(const Position())).timeout(
      const Duration(seconds: 3),
      onTimeout: () => const Position(),
    );
    await _send(() => widget.service.scan(text, where));
  }

  Future<void> _send(Future<DoorResult> Function() action) async {
    setState(() => _busy = true);
    try {
      final result = await action();
      if (!mounted) return;
      setState(() {
        _leaving = result.outcome == 'leaving';
        _problem = result.outcome == 'refused' ? result.message : null;
        _notice = _leaving || _problem != null ? null : result.message;
      });
      if (result.open != null) await widget.onOpen(result.open!);
      await widget.onChanged();
    } catch (_) {
      if (mounted) {
        setState(() {
          _notice = null;
          _problem = 'Cannot reach SafeLab. Try again.';
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final day = widget.day;
    final inside = day.signedInTitle != null;
    return StudentCard(
      children: [
        Text(_t('title', 'Lab door sign-in'), style: studentHeading),
        const SizedBox(height: 12),
        if (inside) ...[
          Row(
            children: [
              Icon(Icons.where_to_vote_outlined, color: studentColors.success),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      day.signedInTitle!,
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    Text(
                      day.signedInNote ?? '',
                      style: TextStyle(
                        color: studentColors.textMuted,
                        fontSize: 13,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
        ],
        if (_notice != null) _line(_notice!, studentColors.success),
        if (_problem != null) _line(_problem!, studentColors.danger),
        if (_scanning)
          ..._scanner()
        else if (_leaving && inside) ...[
          Text(
            _t('leaving', 'You are signed in here. Are you leaving the lab?'),
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 10),
          FilledButton(
            key: const Key('door-leave-confirm'),
            style: studentPrimary,
            onPressed: _busy ? null : () => _send(widget.service.leave),
            child: Text(_t('sign_out', 'Sign out')),
          ),
          const SizedBox(height: 10),
          OutlinedButton(
            style: studentSecondary,
            onPressed: () => setState(() => _leaving = false),
            child: Text(_t('stay', 'No, I am staying')),
          ),
        ] else ...[
          FilledButton.icon(
            key: const Key('door-scan'),
            style: studentPrimary,
            onPressed: _busy ? null : _start,
            icon: const Icon(Icons.qr_code_scanner_rounded),
            label: Text(
              _busy
                  ? _t('working', 'Signing in…')
                  : _t('scan', 'Scan door QR code'),
            ),
          ),
          if (inside) ...[
            const SizedBox(height: 10),
            OutlinedButton(
              key: const Key('door-leave'),
              style: studentSecondary,
              onPressed: _busy
                  ? null
                  : () => setState(() {
                      _leaving = true;
                      _notice = _problem = null;
                    }),
              child: Text(_t('sign_out', 'Sign out')),
            ),
          ],
        ],
        const SizedBox(height: 18),
        Text(
          _t('records', 'My sign-in records'),
          style: const TextStyle(fontWeight: FontWeight.w600),
        ),
        const SizedBox(height: 8),
        if (day.records.isEmpty)
          Text(
            _t('no_records', 'No records yet.'),
            style: TextStyle(color: studentColors.textMuted),
          ),
        for (final record in day.records) _record(record),
      ],
    );
  }

  Widget _line(String text, Color color) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: Semantics(
      liveRegion: true,
      child: Text(
        text,
        style: TextStyle(color: color, fontWeight: FontWeight.w600),
      ),
    ),
  );

  List<Widget> _scanner() {
    final blocked = _t(
      'no_camera_app',
      "Allow the camera for SafeLab in this phone's settings, or scan the code with the phone's own camera app.",
    );
    return [
      ClipRRect(
        borderRadius: BorderRadius.circular(14),
        child: AspectRatio(
          aspectRatio: 1,
          child: (widget.scanner ?? _camera)(
            // Asked for only once the camera runs, so the phone never has two permission questions at the same time.
            () => _where ??= widget.probe.read(const []),
            _found,
            blocked,
          ),
        ),
      ),
      const SizedBox(height: 10),
      Text(_t('point', 'Point the camera at the QR code on the lab door.')),
      const SizedBox(height: 10),
      OutlinedButton(
        key: const Key('door-scan-cancel'),
        style: studentSecondary,
        onPressed: () => setState(() => _scanning = false),
        child: Text(_t('cancel', 'Cancel')),
      ),
    ];
  }

  Widget _record(SignInRecord record) => Container(
    padding: const EdgeInsets.symmetric(vertical: 10),
    decoration: BoxDecoration(
      border: Border(top: BorderSide(color: studentColors.outlineVariant)),
    ),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                record.room,
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              if (record.className != null)
                Text(
                  record.className!,
                  style: TextStyle(
                    color: studentColors.textMuted,
                    fontSize: 13,
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(width: 12),
        Column(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(
              record.date,
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            Text(
              record.time,
              style: TextStyle(color: studentColors.textMuted, fontSize: 13),
            ),
          ],
        ),
      ],
    ),
  );
}

Widget _camera(
  VoidCallback onRunning,
  ValueChanged<String> onCode,
  String blocked,
) => MobileScanner(
  onDetect: (capture) {
    final text = capture.barcodes
        .map((code) => code.rawValue)
        .nonNulls
        .firstOrNull;
    if (text != null) onCode(text);
  },
  // Drawn only while the camera shows a picture.
  overlayBuilder: (context, _) {
    WidgetsBinding.instance.addPostFrameCallback((_) => onRunning());
    return FractionallySizedBox(
      widthFactor: 0.64,
      heightFactor: 0.64,
      child: DecoratedBox(
        decoration: BoxDecoration(
          border: Border.all(color: Colors.white, width: 3),
          borderRadius: BorderRadius.circular(16),
        ),
      ),
    );
  },
  errorBuilder: (context, error) => ColoredBox(
    color: Colors.black,
    child: Center(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Text(
          blocked,
          textAlign: TextAlign.center,
          style: const TextStyle(
            color: Colors.white,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
    ),
  ),
);
