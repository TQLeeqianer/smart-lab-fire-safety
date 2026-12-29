import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/safety/models/safety_pages.dart';
import 'package:mobile/features/safety/screens/fire_safety_screen.dart';
import 'package:mobile/features/safety/screens/roll_call_screen.dart';
import 'package:mobile/features/safety/screens/room_risk_screen.dart';
import 'package:mobile/features/safety/screens/sensor_history_screen.dart';
import 'package:mobile/features/safety/services/safety_pages_service.dart';

/// The same JSON the API sends for each page.
Map<String, dynamic> _rollCalls({bool running = false}) => {
  'can_run': true,
  'buildings': [
    {
      'id': 1,
      'name': 'Science Block',
      'point': {
        'id': 4,
        'name': 'Car park A',
        'check_in_url': 'http://lab.test/muster/abc',
      },
      'labs': [
        {
          'id': 2,
          'code': 'LAB01',
          'name': 'Physics Lab',
          'in': 1,
          'people': [
            {
              'id': 5,
              'name': 'Ravi',
              'since': '2026-10-21T06:00:00Z',
              'lecturer': false,
              'class': 'CHM101',
              'state': 'inside',
            },
          ],
        },
        {'id': 3, 'code': null, 'name': 'Store', 'in': 0, 'people': []},
      ],
      'running': running
          ? {
              'id': 9,
              'started_at': '2026-10-21T06:31:00Z',
              'practice': false,
              'started_by': 'the Flame Detected alert',
              'safe': [
                {
                  'name': 'Nur Aisyah',
                  'room': 'Chemistry Lab',
                  'at': '2026-10-21T06:34:00Z',
                },
              ],
              'help': [
                {'name': 'Lim Wei', 'room': null, 'at': '2026-10-21T06:35:00Z'},
              ],
              'inside': [
                {
                  'name': 'Ravi',
                  'room': 'Physics Lab',
                  'at': '2026-10-21T06:00:00Z',
                },
              ],
              'missing': [
                {'name': 'Hafiz Rahman', 'phone': '012-3456789'},
              ],
            }
          : null,
      'recent': running
          ? []
          : [
              {
                'started_at': '2026-10-20T02:00:00Z',
                'ended_at': '2026-10-20T02:20:00Z',
                'practice': true,
                'safe': 12,
                'help': 0,
              },
            ],
    },
  ],
};

Map<String, dynamic> _fireSafety({bool checked = false}) => {
  'score': checked ? 80 : 40,
  'label': checked ? 'Nearly there' : 'Needs work',
  'rules': [
    {
      'label': 'Equipment checked in the last 30 days and fine',
      'passed': checked ? 1 : 0,
      'total': 1,
    },
  ],
  'todo': checked ? [] : ['CO2 Extinguisher (Chemistry Lab): never checked'],
  'equipment': [
    {
      'id': 5,
      'name': 'CO2 Extinguisher',
      'room': 'Chemistry Lab',
      'extinguisher': true,
      'monthly': checked ? 'problem' : 'never',
      'due_soon': false,
      'monthly_text': checked ? 'last check found a problem' : 'never checked',
      'service': 'missing',
      'service_text': 'no service date recorded',
      'service_due_on': null,
      'problems': checked ? ['Pressure gauge needle is in the green'] : [],
      'checked_at': null,
      'checked_by': null,
      'items': [
        {'key': 'pressure', 'label': 'Pressure gauge needle is in the green'},
        {'key': 'seal', 'label': 'Safety pin and tamper seal are in place'},
      ],
    },
  ],
};

class _Service implements SafetyPagesService {
  bool running = false;
  final started = <int>[];
  final ended = <int>[];
  Map<String, bool>? answers;
  String? serviceDueOn;
  String? range;

  @override
  Future<RollCallBoard> fetchRollCalls() async =>
      RollCallBoard.fromJson(_rollCalls(running: running));

  @override
  Future<RollCallBoard> startRollCall(int pointId) async {
    started.add(pointId);
    running = true;
    return fetchRollCalls();
  }

  @override
  Future<RollCallBoard> endRollCall(int rollCallId) async {
    ended.add(rollCallId);
    running = false;
    return fetchRollCalls();
  }

  final moves = <bool>[];

  @override
  Future<RollCallBoard> moveAssemblyPoint(
    int rollCallId, {
    bool back = false,
  }) async {
    moves.add(back);
    return fetchRollCalls();
  }

  @override
  Future<RollCallBoard> tickPerson(
    int rollCallId,
    int userId, {
    required bool seen,
  }) async => fetchRollCalls();

  @override
  Future<RollCallBoard> tickClass(int rollCallId, int classId) async =>
      fetchRollCalls();

  @override
  Future<FireSafetyOverview> fetchFireSafety() async =>
      FireSafetyOverview.fromJson(_fireSafety());

  @override
  Future<(String, FireSafetyOverview)> recordFireCheck(
    int assetId, {
    required Map<String, bool> answers,
    String? serviceDueOn,
    String? notes,
  }) async {
    this.answers = answers;
    this.serviceDueOn = serviceDueOn;
    return (
      'CO2 Extinguisher checked: 1 problem recorded. Get it fixed or replaced.',
      FireSafetyOverview.fromJson(_fireSafety(checked: true)),
    );
  }

  @override
  Future<RoomRiskOverview> fetchRoomRisk() async => RoomRiskOverview.fromJson({
    'rooms': [
      {
        'id': 2,
        'name': 'Chemistry Lab',
        'building': 'Science Block',
        'score': 64,
        'level': 'high',
        'parts': [
          {
            'key': 'alerts',
            'label': 'Recent alerts',
            'points': 12,
            'max': 20,
            'reason': '3 alerts in the last 90 days.',
            'fix': 'Find out what keeps setting off the sensor.',
          },
        ],
      },
      {
        'id': 3,
        'name': 'Pottery Studio',
        'room_code': 'A-01',
        'building': 'Arts Block',
        'score': 20,
        'level': 'low',
        'parts': [],
      },
    ],
    'first_fixes': [
      {
        'room': 'Chemistry Lab',
        'fix': 'Find out what keeps setting off the sensor.',
        'points': 12,
      },
    ],
  });

  @override
  Future<SensorHistory> fetchSensorHistory(int nodeId, {String? range}) async {
    this.range = range;
    return SensorHistory.fromJson({
      'node': {'id': nodeId, 'code': 'NODE-CHEM', 'room': 'Chemistry Lab'},
      'range': range ?? '1h',
      'ranges': [
        {'key': '1h', 'label': '1 hour'},
        {'key': '6h', 'label': '6 hours'},
        {'key': '24h', 'label': '24 hours'},
        {'key': '7d', 'label': '7 days'},
      ],
      'from': '2026-10-21T05:30:00Z',
      'to': '2026-10-21T06:30:00Z',
      'temperature_limit': 45,
      'smoke_limit': 400,
      'flame_alarm': true,
      'latest': {
        'at': '2026-10-21T06:28:00Z',
        'temperature': 29.6,
        'humidity': 64,
        'smoke': 1594,
        'flame': false,
      },
      'reading_count': 3,
      'peak_temperature': 52.0,
      'peak_smoke': 610,
      'points': [
        {
          'at': '2026-10-21T06:00:00Z',
          'temperature': 40.0,
          'smoke': 120,
          'flame': false,
        },
        {
          'at': '2026-10-21T06:20:00Z',
          'temperature': 44.0,
          'smoke': 380,
          'flame': false,
        },
        {
          'at': '2026-10-21T06:28:00Z',
          'temperature': 52.0,
          'smoke': 610,
          'flame': false,
        },
      ],
      'alerts': [
        {
          'id': 1,
          'type': 'High Smoke Level',
          'at': '2026-10-21T06:28:00Z',
          'early_warning': false,
        },
      ],
    });
  }
}

void main() {
  setUp(() {});

  Future<void> pump(WidgetTester tester, Widget screen) async {
    await tester.binding.setSurfaceSize(const Size(390, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(MaterialApp(home: screen));
    await tester.pumpAndSettle();
  }

  testWidgets('starts a roll call and shows who to look for', (tester) async {
    final service = _Service();
    await pump(tester, RollCallScreen(service: service));

    expect(find.text('Science Block'), findsOneWidget);
    expect(find.text('Assembly point: Car park A'), findsOneWidget);
    expect(find.textContaining('12 safe'), findsOneWidget);
    expect(find.text('Who is in each lab now'), findsOneWidget);
    expect(find.text('Nobody has scanned in.'), findsOneWidget);

    await tester.tap(find.byKey(const Key('start-roll-call-1')));
    await tester.pump();
    expect(service.started, [4]);
    expect(find.text('Running'), findsOneWidget);
    expect(find.text('Who was in each lab'), findsOneWidget);
    expect(find.text('Not out yet'), findsOneWidget);
    expect(find.text('LAB01 · Physics Lab'), findsOneWidget);
    expect(find.textContaining('Ravi', findRichText: true), findsOneWidget);
    expect(find.textContaining('Lim Wei', findRichText: true), findsOneWidget);
    expect(
      find.textContaining('012-3456789', findRichText: true),
      findsOneWidget,
    );

    await tester.tap(find.byKey(const Key('end-roll-call-1')));
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'End roll call'));
    await tester.pump();
    expect(service.ended, [9]);
    // Stop the 5-second refresh before the test ends.
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('records a monthly extinguisher check', (tester) async {
    final service = _Service();
    await pump(tester, FireSafetyScreen(service: service));

    expect(find.text('40%'), findsOneWidget);
    expect(find.text('Needs work'), findsOneWidget);
    expect(
      find.text('CO2 Extinguisher (Chemistry Lab): never checked'),
      findsOneWidget,
    );

    await tester.tap(find.text('Check'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('check-item-pressure')));
    await tester.tap(find.byKey(const Key('save-fire-check')));
    await tester.pumpAndSettle();
    // An extinguisher needs the next service date from its tag.
    expect(
      find.text('Enter the next service date printed on the extinguisher tag.'),
      findsOneWidget,
    );
    expect(service.answers, isNull);

    await tester.tap(find.text('Choose'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('save-fire-check')));
    await tester.pumpAndSettle();

    expect(service.answers, {'pressure': false, 'seal': true});
    expect(service.serviceDueOn, isNotNull);
    expect(find.text('80%'), findsOneWidget);
    expect(find.textContaining('1 problem recorded'), findsOneWidget);
  });

  testWidgets('ranks rooms by risk and says what lowers the score', (
    tester,
  ) async {
    await pump(tester, RoomRiskScreen(service: _Service()));

    expect(find.text('Do these first'), findsOneWidget);
    expect(find.text('64'), findsOneWidget);
    expect(find.text('High risk · Science Block'), findsOneWidget);

    await tester.tap(find.text('Chemistry Lab').last);
    await tester.pumpAndSettle();
    expect(find.text('3 alerts in the last 90 days.'), findsOneWidget);
    expect(
      find.text('To lower it: Find out what keeps setting off the sensor.'),
      findsOneWidget,
    );
  });

  testWidgets('filters rooms by name, building and risk', (tester) async {
    await pump(tester, RoomRiskScreen(service: _Service()));

    expect(find.text('Pottery Studio (A-01)'), findsOneWidget);
    await tester.tap(find.byKey(const Key('room-risk-level-high')));
    await tester.pumpAndSettle();
    expect(find.text('Pottery Studio (A-01)'), findsNothing);
    expect(find.text('1 of 2 rooms'), findsOneWidget);

    await tester.tap(find.byKey(const Key('room-risk-level-high')));
    await tester.enterText(find.byKey(const Key('room-risk-search')), 'a-01');
    await tester.pumpAndSettle();
    expect(find.text('Pottery Studio (A-01)'), findsOneWidget);
    expect(find.byKey(const Key('room-risk-2')), findsNothing);

    await tester.enterText(find.byKey(const Key('room-risk-search')), '');
    await tester.tap(find.byKey(const Key('room-risk-building')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Science Block').last);
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('room-risk-2')), findsOneWidget);
    expect(find.text('Pottery Studio (A-01)'), findsNothing);
  });

  testWidgets('draws a sensor\'s temperature and smoke with its alerts', (
    tester,
  ) async {
    final service = _Service();
    await pump(tester, SensorHistoryScreen(nodeId: 1, service: service));

    expect(find.text('NODE-CHEM'), findsOneWidget);
    expect(find.text('29.6 °C'), findsOneWidget);
    expect(find.textContaining('Reading 1594'), findsOneWidget);
    // The reading is old, so each row says it is the last one, not live.
    expect(find.text('Last reading'), findsNWidgets(3));
    expect(find.text('No flame'), findsOneWidget);
    expect(find.text('52.0 °C'), findsOneWidget);
    expect(find.text('610'), findsOneWidget);
    expect(find.byType(LineChart), findsNWidgets(2));
    expect(find.text('Alarm level 45.0 °C'), findsOneWidget);
    expect(find.text('Alarm level 400'), findsOneWidget);
    expect(find.textContaining('High Smoke Level'), findsOneWidget);

    // The periods scroll sideways on a phone, so bring "7 days" into view first.
    await tester.ensureVisible(find.text('7 days'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('7 days'));
    await tester.pumpAndSettle();
    expect(service.range, '7d');
  });
}
