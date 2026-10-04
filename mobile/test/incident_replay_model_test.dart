import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/incident_replay.dart';

void main() {
  test('parses complete replay identity order and operational time', () {
    final replay = IncidentReplay.fromJson({
      'alert': {
        'id': 241,
        'reference': 'ALT-0241',
        'area_id': 3,
        'area_name': 'Main Laboratory',
        'source': 'simulation',
      },
      'events': [
        {
          'id': 'trigger-241',
          'type': 'trigger',
          'occurred_at': '2026-10-01T02:00:00Z',
          'label': 'Alert triggered',
          'state': 'critical',
          'payload': <String, dynamic>{},
        },
        {
          'id': 'notification-91',
          'type': 'notification',
          'occurred_at': '2026-10-01T02:00:05Z',
          'label': 'Notification sent',
          'state': 'critical',
          'payload': {'channel': 'Telegram', 'status': 'sent'},
        },
        {
          'id': 'acknowledgement-12',
          'type': 'acknowledgement',
          'occurred_at': '2026-10-01T02:00:20Z',
          'label': 'Incident acknowledged',
          'state': 'response',
          'payload': {'actor': 'Nur Shamilla'},
        },
        {
          'id': 'resolution-241',
          'type': 'resolution',
          'occurred_at': '2026-10-01T02:01:00Z',
          'label': 'Incident resolved',
          'state': 'resolved',
          'payload': {'actor': 'System Administrator'},
        },
      ],
      'missing_evidence': <String>[],
    });

    expect(replay.alertId, 241);
    expect(replay.reference, 'ALT-0241');
    expect(replay.areaId, 3);
    expect(replay.source, 'simulation');
    expect(replay.events.map((event) => event.type), [
      'trigger',
      'notification',
      'acknowledgement',
      'resolution',
    ]);
    expect(replay.events.first.occurredAt, DateTime(2026, 10, 1, 10));
    expect(replay.events[2].actor, 'Nur Shamilla');
  });

  test('preserves missing evidence and unavailable actor fallback', () {
    final replay = IncidentReplay.fromJson({
      'alert': {
        'id': 7,
        'reference': 'ALT-0007',
        'area_id': 3,
        'area_name': 'Main Laboratory',
        'source': 'physical',
      },
      'events': [
        {
          'id': 'acknowledgement-8',
          'type': 'acknowledgement',
          'occurred_at': '2026-10-01T02:00:20Z',
          'label': 'Incident acknowledged',
          'state': 'response',
          'payload': {'actor': 'Former or unavailable user'},
        },
      ],
      'missing_evidence': [
        'Floor plan unavailable',
        'No retained delivery evidence',
      ],
    });

    expect(replay.events.single.actor, 'Former or unavailable user');
    expect(replay.missingEvidence, [
      'Floor plan unavailable',
      'No retained delivery evidence',
    ]);
  });
}
