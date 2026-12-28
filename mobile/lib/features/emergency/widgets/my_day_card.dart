import 'dart:async';

import 'package:flutter/material.dart';

import '../services/my_day_service.dart';

/// Today's classes on a student's phone, and whether their door scan reached the lecturer's list.
class MyDayCard extends StatefulWidget {
  const MyDayCard({super.key, this.service});

  final MyDayService? service;

  @override
  State<MyDayCard> createState() => _MyDayCardState();
}

class _MyDayCardState extends State<MyDayCard> {
  late final MyDayService _service = widget.service ?? LaravelMyDayService();
  MyDay? _day;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => _load());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final day = await _service.fetch();
      if (mounted) setState(() => _day = day);
    } catch (_) {
      // The alarm does not depend on this card: keep the last classes shown.
    }
  }

  @override
  Widget build(BuildContext context) {
    final day = _day;
    if (day == null) return const SizedBox.shrink();
    const muted = TextStyle(color: Colors.white70, fontSize: 14);
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(18),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            day.t('title', 'My classes today'),
            style: const TextStyle(
              color: Colors.white,
              fontSize: 18,
              fontWeight: FontWeight.w800,
            ),
          ),
          if (day.signedInTitle != null) ...[
            const SizedBox(height: 10),
            Text(
              day.signedInTitle!,
              style: const TextStyle(
                color: Color(0xFF3DDC97),
                fontWeight: FontWeight.w800,
              ),
            ),
            Text(day.signedInNote ?? '', style: muted),
          ],
          if (day.classes.isEmpty) ...[
            const SizedBox(height: 10),
            Text(day.t('free_day', 'No class this day.'), style: muted),
          ],
          for (final item in day.classes) ...[
            const SizedBox(height: 14),
            Row(
              children: [
                Expanded(
                  child: Text(
                    item.name,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                if (item.now)
                  Text(
                    day.t('now', 'Now'),
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
              ],
            ),
            Text(
              [item.time, if (item.room != null) item.room!].join(' · '),
              style: muted,
            ),
            const SizedBox(height: 2),
            Text(
              _state(day, item),
              style: TextStyle(
                color: item.scannedIn
                    ? const Color(0xFF3DDC97)
                    : const Color(0xFFFFC53D),
                fontSize: 14,
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
          if (day.signedInTitle == null) ...[
            const SizedBox(height: 14),
            Text(
              day.t(
                'how',
                "To sign in, open your phone's camera and scan the QR code on the lab door.",
              ),
              style: muted,
            ),
          ],
        ],
      ),
    );
  }

  String _state(MyDay day, MyDayClass item) {
    if (item.movedTo != null) {
      return day.t('moved', 'Moved to :date').replaceAll(':date', item.movedTo!);
    }
    if (item.scannedIn) {
      return day.t('scanned', 'Scanned in. Your lecturer sees you.');
    }
    return item.over
        ? day.t('missed', 'Did not scan in')
        : day.t('not_scanned', 'Not scanned in yet');
  }
}
