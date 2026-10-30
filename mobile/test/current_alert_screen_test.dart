import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/models/incident_replay.dart';
import 'package:mobile/features/alerts/services/alert_service.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';
import 'package:mobile/features/incidents/screens/current_alert_screen.dart';

Map<String, dynamic> _alert({
  int id = 7,
  String status = 'New',
  String type = 'Flame Detected',
  String source = 'device',
  List<Map<String, dynamic>> responders = const [],
}) => {
  'id': id,
  'node_id': 1,
  'alert_type': type,
  'severity_level': 'Critical',
  'alert_status': status,
  'source': source,
  'triggered_at': '2026-10-21T06:30:00Z',
  'sensor_node': {'node_code': 'NODE-CHEM', 'location': 'Bench'},
  'briefing': {
    'room': 'Chemistry Lab',
    'building': 'Science Block',
    'steps': [
      {'key': 'detected', 'label': 'Detected', 'done': true},
      {'key': 'notified', 'label': 'Team notified', 'done': true},
      {
        'key': 'responding',
        'label': 'Someone responding',
        'done': status != 'New',
      },
      {'key': 'resolved', 'label': 'Resolved', 'done': false},
    ],
    'escalation': {
      'state': status == 'New' ? 'waiting' : 'answered',
      'minutes': 5,
    },
    'advice': {
      'headline': 'Do not use water',
      'extinguisher': 'CO2 or dry powder (ABC)',
      'water': false,
      'hazards': [],
      'equipment': [],
      'leave': 'If the fire is bigger than a waste bin, leave and call 999.',
    },
    'people_inside': [
      {'name': 'Nur Aisyah', 'since': '2026-10-21T06:10:00Z', 'left': null},
    ],
    'responders': responders,
    'can_close': true,
  },
};

class _Alerts implements AlertService, ResolvableAlertService {
  _Alerts(this.alerts);

  List<AlertEvent> alerts;
  final acknowledged = <int>[];
  String? closedAs;

  @override
  Future<List<AlertEvent>> fetchAlerts() async => alerts;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async =>
      alerts.firstWhere((alert) => alert.id == alertId);

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async =>
      throw const AlertException('Replay unavailable.');

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async {
    acknowledged.add(alert.id);
    alerts = [
      AlertEvent.fromJson(
        _alert(
          id: alert.id,
          status: 'Acknowledged',
          responders: [
            {'name': 'Hafiz Rahman', 'at': '2026-10-21T06:33:00Z'},
          ],
        ),
      ),
    ];
    return alerts.first;
  }

  @override
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks) async =>
      alert;

  @override
  Future<AlertEvent> resolve(
    AlertEvent alert, {
    required String resolutionType,
    required String remarks,
  }) async {
    closedAs = resolutionType;
    alerts = [];
    return alert;
  }
}

class _Monitoring implements MonitoringService {
  _Monitoring({this.rollCalls = const []});

  final List<RollCallStatus> rollCalls;

  @override
  Future<DashboardData> fetchDashboard() async => DashboardData(
    openAlerts: 1,
    nodes: const [],
    latestReadings: const [],
    rollCalls: rollCalls,
  );
}

void main() {
  Future<void> pump(
    WidgetTester tester,
    _Alerts alerts, {
    _Monitoring? monitoring,
  }) async {
    await tester.binding.setSurfaceSize(const Size(390, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: CurrentAlertScreen(
          alertService: alerts,
          monitoringService: monitoring ?? _Monitoring(),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('says plainly where the alert is and what to do next', (
    tester,
  ) async {
    final alerts = _Alerts([AlertEvent.fromJson(_alert())]);
    await pump(
      tester,
      alerts,
      monitoring: _Monitoring(
        rollCalls: [
          const RollCallStatus(
            point: 'Car park A',
            checkInUrl: 'http://example.test/muster/abc',
            alertType: 'Flame Detected',
            alertRoom: 'Chemistry Lab',
            safe: 4,
            missing: ['Lim Wei'],
          ),
        ],
      ),
    );

    expect(find.text('Current alert'), findsOneWidget);
    expect(find.text('Flame Detected'), findsOneWidget);
    expect(find.text('Chemistry Lab, Science Block'), findsOneWidget);
    expect(find.text('Nobody responding yet'), findsOneWidget);
    expect(find.text('What to do now'), findsOneWidget);
    expect(find.text('Go and look at Chemistry Lab'), findsOneWidget);
    expect(find.text('Get 1 person out of Chemistry Lab'), findsOneWidget);
    expect(
      find.text(
        'If there is a fire: CO2 or dry powder (ABC). Do not use water.',
      ),
      findsOneWidget,
    );
    expect(find.text('Roll call at Car park A'), findsOneWidget);
    expect(find.text('Look for: Lim Wei'), findsOneWidget);
    // None of the old command-station words.
    expect(find.textContaining('Incident'), findsNothing);
    expect(find.textContaining('Dispatch'), findsNothing);
  });

  testWidgets('takes the alert on, then closes it with a note', (tester) async {
    final alerts = _Alerts([AlertEvent.fromJson(_alert())]);
    await pump(tester, alerts);

    // A tap does nothing: the knob has to be slid to the end.
    await tester.tap(find.byKey(const Key('take-on-alert')));
    await tester.pumpAndSettle();
    expect(alerts.acknowledged, isEmpty);
    await tester.drag(
      find.byKey(const Key('take-on-alert')),
      const Offset(600, 0),
    );
    await tester.pumpAndSettle();
    expect(alerts.acknowledged, [7]);
    expect(find.text('Someone is responding'), findsOneWidget);
    expect(find.text('Who is responding'), findsOneWidget);
    expect(find.textContaining('Hafiz Rahman'), findsWidgets);

    await tester.tap(find.byKey(const Key('close-current-alert')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('close-remarks-field')),
      'Burnt toast, nothing burning.',
    );
    await tester.tap(find.text('False alarm'));
    await tester.tap(find.byKey(const Key('confirm-close')));
    await tester.pumpAndSettle();

    expect(alerts.closedAs, 'False Alarm');
    expect(find.text('No open alerts'), findsOneWidget);
  });

  testWidgets(
    'a real alarm comes before a practice alert and an early warning',
    (tester) async {
      final alerts = _Alerts([
        AlertEvent.fromJson(_alert(id: 1, type: 'Smoke Rising')),
        AlertEvent.fromJson(_alert(id: 2, source: 'simulation')),
        AlertEvent.fromJson(_alert(id: 3, type: 'High Smoke Level')),
      ]);
      await pump(tester, alerts);

      expect(find.text('High Smoke Level'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Other open alerts (2)'), 300);
      expect(find.text('Other open alerts (2)'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Smoke Rising'), 300);

      await tester.tap(find.text('Smoke Rising'));
      await tester.pumpAndSettle();
      expect(find.text('Early warning'), findsOneWidget);
    },
  );

  testWidgets('shows that everything is clear when nothing is open', (
    tester,
  ) async {
    await pump(tester, _Alerts([]));

    expect(find.text('No open alerts'), findsOneWidget);
  });
}
