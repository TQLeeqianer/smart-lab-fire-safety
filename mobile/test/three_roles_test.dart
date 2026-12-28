import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/emergency/services/my_day_service.dart';
import 'package:mobile/features/emergency/widgets/my_day_card.dart';
import 'package:mobile/features/safety/models/safety_pages.dart';
import 'package:mobile/features/safety/screens/roll_call_screen.dart';
import 'package:mobile/features/safety/services/safety_pages_service.dart';

void main() {
  Future<void> pump(WidgetTester tester, Widget child) async {
    tester.view.physicalSize = const Size(390, 1800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(home: child));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  }

  testWidgets('roll call shows what each student said on their own phone', (
    tester,
  ) async {
    final service = _RollCalls();
    await pump(tester, RollCallScreen(service: service));

    expect(find.text('Out, phone agrees'), findsOneWidget);
    expect(find.text('Did not scan in today'), findsOneWidget);
    expect(
      find.textContaining('In Chemistry Lab · TRAPPED · HARD TO BREATHE'),
      findsOneWidget,
    );
    expect(find.textContaining('HURT'), findsNothing);

    // Moving the assembly point asks first, then shows the new place.
    await tester.tap(find.byKey(const Key('move-assembly-1')));
    await tester.pumpAndSettle();
    expect(service.moves, isEmpty);
    await tester.tap(find.byKey(const Key('confirm-move')));
    await tester.pumpAndSettle();
    expect(service.moves, [false]);
    expect(find.text('Assembly point: Field behind Block C'), findsOneWidget);
    expect(find.text('Use Car park A again'), findsOneWidget);
  });

  testWidgets('a student sees the class and that the scan was received', (
    tester,
  ) async {
    await pump(
      tester,
      Scaffold(body: MyDayCard(service: _Day(scanned: true))),
    );
    expect(find.text('CHM101'), findsOneWidget);
    expect(find.text('Scanned in. Your lecturer sees you.'), findsOneWidget);
    expect(find.text('You are signed in to Chemistry Lab'), findsOneWidget);
    expect(find.textContaining('scan the QR code'), findsNothing);
  });

  testWidgets('a student who has not scanned in is told how', (tester) async {
    await pump(
      tester,
      Scaffold(body: MyDayCard(service: _Day(scanned: false))),
    );
    expect(find.text('Not scanned in yet'), findsOneWidget);
    expect(find.textContaining('scan the QR code'), findsOneWidget);
  });
}

class _Day implements MyDayService {
  _Day({required this.scanned});

  final bool scanned;

  @override
  Future<MyDay> fetch() async => MyDay.fromJson({
    'signed_in': scanned
        ? {
            'title': 'You are signed in to Chemistry Lab',
            'note': 'Since 09:02.',
          }
        : null,
    'classes': [
      {
        'name': 'CHM101',
        'room': 'Chemistry Lab',
        'time': '09:00–11:00',
        'now': true,
        'scanned_in': scanned,
      },
    ],
  });
}

class _RollCalls implements SafetyPagesService {
  final moves = <bool>[];

  @override
  Future<RollCallBoard> fetchRollCalls() async => RollCallBoard.fromJson({
    'can_run': true,
    'buildings': [
      {
        'id': 1,
        'name': 'Science Block',
        'point': {
          'id': 4,
          'name': moves.isEmpty ? 'Car park A' : 'Field behind Block C',
          'main_name': 'Car park A',
          'backup_name': 'Field behind Block C',
          'moved': moves.isNotEmpty,
        },
        'running': {
          'id': 9,
          'started_at': '2026-12-28T02:00:00Z',
          'help': [
            {
              'name': 'Lim Wei',
              'room': 'Chemistry Lab',
              'answers': {'trapped': true, 'injured': false, 'breathing': true},
            },
          ],
          'safe': [
            // PHP sends an empty list when nothing was answered.
            {'name': 'Siti', 'room': 'Chemistry Lab', 'answers': []},
          ],
          'classes': [
            {
              'id': 3,
              'name': 'CHM101',
              'mine': true,
              'students': [
                {
                  'user_id': 7,
                  'name': 'Siti',
                  'state': 'phone_out',
                  'scanned_in': true,
                },
                {
                  'user_id': 8,
                  'name': 'Lim Wei',
                  'state': 'help',
                  'scanned_in': false,
                },
              ],
            },
          ],
        },
      },
    ],
  });

  @override
  Future<RollCallBoard> moveAssemblyPoint(
    int rollCallId, {
    bool back = false,
  }) {
    moves.add(back);
    return fetchRollCalls();
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}
