import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/models/incident_replay.dart';
import 'package:mobile/features/alerts/screens/alert_detail_screen.dart';
import 'package:mobile/features/alerts/services/alert_service.dart';
import 'package:mobile/features/dashboard/models/sensor_reading.dart';
import 'package:mobile/features/dashboard/screens/dashboard_screen.dart';
import 'package:mobile/features/dashboard/services/monitoring_service.dart';
import 'package:mobile/features/response/models/hot_work_permit.dart';
import 'package:mobile/features/response/models/shift_handover.dart';
import 'package:mobile/features/response/screens/hot_work_screen.dart';
import 'package:mobile/features/response/screens/shift_handover_screen.dart';
import 'package:mobile/features/response/services/response_service.dart';

/// The alert JSON the API returns for one alert, with the briefing the web page shows.
Map<String, dynamic> _alertJson({
  String status = 'Acknowledged',
  String type = 'Flame Detected',
  bool canClose = true,
}) => {
  'id': 7,
  'node_id': 1,
  'alert_type': type,
  'severity_level': 'Critical',
  'alert_status': status,
  'source': 'device',
  'triggered_at': '2026-10-21T06:30:00Z',
  'sensor_node': {'node_code': 'NODE-CHEM', 'location': 'Bench'},
  'briefing': {
    'room': 'Chemistry Lab',
    'building': 'Science Block',
    'steps': [
      {
        'key': 'detected',
        'label': 'Detected',
        'at': '2026-10-21T06:30:00Z',
        'done': true,
      },
      {'key': 'notified', 'label': 'Team notified', 'at': null, 'done': false},
      {
        'key': 'responding',
        'label': 'Someone responding',
        'at': null,
        'done': status != 'New',
      },
      {'key': 'resolved', 'label': 'Resolved', 'at': null, 'done': false},
    ],
    'escalation': {
      'state': status == 'New' ? 'waiting' : 'answered',
      'at': '2026-10-21T06:35:00Z',
      'minutes': 5,
    },
    'confidence': {
      'level': 'likely',
      'label': 'Likely real',
      'score': 4,
      'for': ['The flame sensor saw a flame.'],
      'against': [],
    },
    'trend': null,
    'readings': [],
    'advice': {
      'headline': 'Do not use water',
      'extinguisher': 'CO2 or dry powder (ABC)',
      'water': false,
      'hazards': [
        {
          'key': 'chemical',
          'label': 'Flammable chemicals',
          'advice': 'Use foam, CO2 or dry powder.',
          'items': ['Acetone'],
        },
      ],
      'equipment': [
        {'name': 'CO2 extinguisher', 'metres': 2.5},
      ],
      'leave': 'If the fire is bigger than a waste bin, leave and call 999.',
    },
    'at_risk': {'recorded': true, 'total': 1200, 'items': []},
    'people_inside': [
      {
        'name': 'Nur Aisyah',
        'since': '2026-10-21T06:10:00Z',
        'left': null,
        'came_later': false,
      },
    ],
    'hot_work': {
      'work': 'Welding a bench frame',
      'done_by': 'Ahmad',
      'starts_at': '2026-10-21T05:30:00Z',
      'ends_at': '2026-10-21T07:30:00Z',
    },
    'responders': [],
    'notified': [],
    'opened': [],
    'can_close': canClose,
  },
};

class _ClosingAlertService implements AlertService, ResolvableAlertService {
  _ClosingAlertService(this.alert);

  AlertEvent alert;
  String? closedAs;
  String? closingRemark;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async => alert;

  @override
  Future<List<AlertEvent>> fetchAlerts() async => [alert];

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async =>
      throw const AlertException('Replay unavailable.');

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async =>
      alert;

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
    closingRemark = remarks;
    this.alert = AlertEvent.fromJson({
      ..._alertJson(status: 'Resolved'),
      'resolution_type': resolutionType,
      'resolution_remarks': remarks,
      'resolver': {'full_name': 'Hafiz Rahman'},
    });
    return this.alert;
  }
}

class _FakeResponseService implements ResponseService {
  final permits = [
    HotWorkPermit(
      id: 3,
      work: 'Soldering',
      status: 'sign off',
      room: 'Chemistry Lab',
      doneBy: 'Ravi',
      startsAt: DateTime(2026, 10, 21, 12),
      endsAt: DateTime(2026, 10, 21, 13),
      watchEndsAt: DateTime(2026, 10, 21, 14),
    ),
  ];
  final signedOff = <int>[];
  String? savedNotes;

  @override
  Future<List<HotWorkPermit>> fetchHotWork() async =>
      permits.where((permit) => !signedOff.contains(permit.id)).toList();

  @override
  Future<HotWorkPermit> signOffHotWork(HotWorkPermit permit) async {
    signedOff.add(permit.id);
    return permit;
  }

  @override
  Future<ShiftHandover?> fetchLatestHandover() async => ShiftHandover(
    id: 9,
    label: 'Wed 21 Oct, 08:00 to 16:00',
    complete: true,
    notes: savedNotes,
    summary: const {
      'counts': {'alerts': 3, 'real': 2, 'resolved': 1},
      'open': [
        {
          'type': 'Smoke Rising',
          'room': 'Chemistry Lab',
          'status': 'New',
          'practice': false,
        },
      ],
      'sensors': [],
      'equipment': [],
      'repairs': [],
      'next': {
        'start': '2026-10-21T08:00:00Z',
        'end': '2026-10-21T15:59:00Z',
        'staff': ['Ravi Kumar'],
      },
    },
  );

  @override
  Future<ShiftHandover> saveHandoverNotes(
    ShiftHandover handover,
    String notes,
  ) async {
    savedNotes = notes;
    return (await fetchLatestHandover())!;
  }
}

class _RollCallMonitoringService implements MonitoringService {
  @override
  Future<DashboardData> fetchDashboard() async => DashboardData(
    openAlerts: 1,
    practiceOpenAlerts: 2,
    hotWork: 1,
    rollCalls: [
      RollCallStatus.fromJson({
        'point': 'Car park A',
        'practice': false,
        'alert': {'id': 7, 'type': 'Flame Detected', 'room': 'Chemistry Lab'},
        'check_in_url': 'http://192.168.0.7:8000/muster/abc',
        'safe': 4,
        'help': ['Siti'],
        'missing': ['Hafiz Rahman'],
        'inside': [
          {'name': 'Nur Aisyah', 'room': 'Chemistry Lab'},
        ],
      }),
    ],
    nodes: const [],
    latestReadings: [
      SensorReading(
        id: 1,
        nodeId: 1,
        temperature: 24,
        humidity: 50,
        smokeLevel: 100,
        flameDetected: false,
        recordedAt: DateTime(2026, 10, 21),
      ),
    ],
  );
}

void main() {
  testWidgets('the alert detail shows what the web page shows', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 3000));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final alert = AlertEvent.fromJson(_alertJson(status: 'New'));

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _ClosingAlertService(alert),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Chemistry Lab - NODE-CHEM'), findsOneWidget);
    expect(find.text('Team notified'), findsOneWidget);
    expect(
      find.textContaining('If nobody does by 14:35, the alert goes out again'),
      findsOneWidget,
    );
    expect(find.text('Likely real'), findsOneWidget);
    expect(find.text('Do not use water'), findsOneWidget);
    expect(
      find.text('CO2 extinguisher (2.5 m from the sensor)'),
      findsOneWidget,
    );
    expect(find.text('1 not signed out'), findsOneWidget);
    expect(find.text('Hot work in this room'), findsOneWidget);
    // Nobody is responding yet, so the alert cannot be closed.
    expect(find.byKey(const Key('close-alert')), findsNothing);
  });

  testWidgets('duty staff close an acknowledged alert with a remark', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(400, 3000));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final alert = AlertEvent.fromJson(_alertJson());
    final service = _ClosingAlertService(alert);

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(alert: alert, alertService: service),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('close-alert')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('False alarm'));
    await tester.tap(find.byKey(const Key('confirm-close')));
    await tester.pumpAndSettle();
    expect(find.text('Write what happened before closing.'), findsOneWidget);
    expect(service.closedAs, isNull);

    await tester.enterText(
      find.byKey(const Key('close-remarks-field')),
      'Steam from the autoclave.',
    );
    await tester.tap(find.byKey(const Key('confirm-close')));
    await tester.pumpAndSettle();

    expect(service.closedAs, 'False Alarm');
    expect(service.closingRemark, 'Steam from the autoclave.');
    expect(
      find.text('Closed as a false alarm by Hafiz Rahman'),
      findsOneWidget,
    );
    expect(find.text('Steam from the autoclave.'), findsOneWidget);
    expect(find.byKey(const Key('close-alert')), findsNothing);
  });

  testWidgets('people without the close permission see no close button', (
    tester,
  ) async {
    final alert = AlertEvent.fromJson(_alertJson(canClose: false));

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _ClosingAlertService(alert),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('close-alert')), findsNothing);
  });

  testWidgets('early warnings are yellow and say they are not an alarm yet', (
    tester,
  ) async {
    final alert = AlertEvent.fromJson(
      _alertJson(status: 'New', type: 'Rapid Temperature Rise'),
    );
    expect(alert.isEarlyWarning, isTrue);

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _ClosingAlertService(alert),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Early warning'), findsOneWidget);
    expect(
      find.textContaining('have not reached the alarm level yet'),
      findsOneWidget,
    );
  });

  testWidgets(
    'the dashboard shows the roll call and leaves out practice alerts',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(400, 2000));
      addTearDown(() => tester.binding.setSurfaceSize(null));

      await tester.pumpWidget(
        MaterialApp(
          home: DashboardScreen(
            monitoringService: _RollCallMonitoringService(),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Roll call at Car park A'), findsOneWidget);
      expect(
        find.text('4 safe, 1 need help, 1 on duty not heard from.'),
        findsOneWidget,
      );
      expect(find.text('Need help: Siti'), findsOneWidget);
      expect(find.text('Say I am safe'), findsOneWidget);
      expect(find.text('Active alerts (+2 practice)'), findsOneWidget);
      expect(find.text('1 permit need attention'), findsOneWidget);
    },
  );

  testWidgets('hot work is signed off from the phone', (tester) async {
    final service = _FakeResponseService();

    await tester.pumpWidget(MaterialApp(home: HotWorkScreen(service: service)));
    await tester.pumpAndSettle();
    expect(find.text('Waiting for sign-off'), findsOneWidget);

    await tester.tap(find.byKey(const Key('sign-off-3')));
    await tester.pumpAndSettle();
    await tester.tap(
      find.widgetWithText(FilledButton, 'Area is safe, sign off').last,
    );
    await tester.pumpAndSettle();

    expect(service.signedOff, [3]);
    expect(find.text('No hot work going on or planned.'), findsOneWidget);
  });

  testWidgets('the latest handover is read and notes are saved', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(400, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final service = _FakeResponseService();

    await tester.pumpWidget(
      MaterialApp(home: ShiftHandoverScreen(service: service)),
    );
    await tester.pumpAndSettle();

    expect(find.text('Wed 21 Oct, 08:00 to 16:00'), findsOneWidget);
    expect(
      find.text('2 alerts on this shift (plus 1 practice), 1 closed.'),
      findsOneWidget,
    );
    expect(find.text('• Smoke Rising in Chemistry Lab (New)'), findsOneWidget);
    expect(find.text('16:00 to 23:59: Ravi Kumar'), findsOneWidget);

    await tester.enterText(
      find.byKey(const Key('handover-notes')),
      'Server rack still smells of smoke.',
    );
    await tester.tap(find.text('Save notes'));
    await tester.pumpAndSettle();

    expect(service.savedNotes, 'Server rack still smells of smoke.');
  });
}
