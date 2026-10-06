import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/drills/models/safety_drill.dart';
import 'package:mobile/features/drills/models/safety_drill_task.dart';
import 'package:mobile/features/drills/screens/safety_drill_detail_screen.dart';
import 'package:mobile/features/drills/services/safety_drill_service.dart';

void main() {
  testWidgets('shows permitted controls and requires a note for unable', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final service = _TransitionService(testDrill);

    await tester.pumpWidget(
      MaterialApp(home: SafetyDrillDetailScreen(drillId: 42, service: service)),
    );
    await tester.pumpAndSettle();

    expect(find.text('DRL-0042'), findsOneWidget);
    expect(find.text('Alert #91'), findsOneWidget);
    expect(find.text('Start task'), findsOneWidget);
    expect(find.text('Unable to Complete'), findsOneWidget);
    expect(find.textContaining('Builder'), findsNothing);

    await tester.tap(find.text('Unable to Complete'));
    await tester.pumpAndSettle();
    expect(find.text('Reason required'), findsOneWidget);
    expect(find.byType(TextField), findsOneWidget);
    expect(find.widgetWithText(FilledButton, 'Save status'), findsOneWidget);
  });

  testWidgets('keeps unauthorized task controls disabled', (tester) async {
    final readonly = testDrill.copyWith(
      tasks: [
        testDrill.tasks.single.copyWith(
          canUpdate: false,
          permittedTransitions: const [],
        ),
      ],
    );
    await tester.pumpWidget(
      MaterialApp(
        home: SafetyDrillDetailScreen(
          drillId: 42,
          service: _TransitionService(readonly),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Read only'), findsOneWidget);
    expect(find.text('Start task'), findsNothing);
  });
}

class _TransitionService implements SafetyDrillService {
  _TransitionService(this.drill);
  final SafetyDrill drill;

  @override
  Future<List<SafetyDrill>> fetchAssignedDrills() async => [drill];

  @override
  Future<SafetyDrill> fetchDrill(int id) async => drill;

  @override
  Future<SafetyDrillTask> updateTask(
    SafetyDrillTask task,
    String status, {
    String? note,
  }) async => task.copyWith(status: status, outcomeNote: note);
}

final testDrill = SafetyDrill.fromJson({
  'id': 42,
  'reference': 'DRL-0042',
  'area_id': 3,
  'alert_event_id': 91,
  'scenario': 'High Temperature',
  'status': 'Running',
  'source': 'simulation',
  'is_simulation': true,
  'started_at': '2026-10-06T08:15:30Z',
  'area': {'id': 3, 'code': 'LAB-01', 'name': 'Main Laboratory'},
  'tasks': [
    {
      'id': 7,
      'safety_drill_id': 42,
      'sequence': 1,
      'code': 'REPORT',
      'title': 'Report the simulated condition',
      'safety_note': 'Do not enter a hazardous area.',
      'required': true,
      'status': 'Assigned',
      'lock_version': 2,
      'can_update': true,
      'permitted_transitions': ['In Progress', 'Skipped', 'Unable to Complete'],
    },
  ],
});
