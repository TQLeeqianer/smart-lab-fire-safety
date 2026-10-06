import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/drills/models/safety_drill.dart';
import 'package:mobile/features/drills/models/safety_drill_task.dart';
import 'package:mobile/features/drills/screens/safety_drills_screen.dart';
import 'package:mobile/features/drills/services/safety_drill_service.dart';

void main() {
  testWidgets('shows compact assigned drill evidence at 390x844', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(home: SafetyDrillsScreen(service: _FakeService())),
    );
    await tester.pumpAndSettle();

    expect(find.text('Active safety drill'), findsOneWidget);
    expect(find.text('DRL-0042'), findsOneWidget);
    expect(find.text('Alert #91'), findsOneWidget);
    expect(find.text('SIMULATION'), findsOneWidget);
    expect(find.text('Report the simulated condition'), findsOneWidget);
    expect(find.textContaining('Builder'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('shows loading, error, and offline-safe states', (tester) async {
    final pending = Completer<List<SafetyDrill>>();
    await tester.pumpWidget(
      MaterialApp(
        home: SafetyDrillsScreen(service: _FakeService(load: pending.future)),
      ),
    );
    await tester.pump();
    expect(find.byType(CircularProgressIndicator), findsOneWidget);

    pending.completeError(
      const SafetyDrillException(
        'Unable to load drills. Check your connection and try again.',
      ),
    );
    await tester.pumpAndSettle();
    expect(find.textContaining('Check your connection'), findsOneWidget);
    expect(find.text('Retry'), findsOneWidget);
  });
}

class _FakeService implements SafetyDrillService {
  _FakeService({Future<List<SafetyDrill>>? load}) : _load = load;
  final Future<List<SafetyDrill>>? _load;

  @override
  Future<List<SafetyDrill>> fetchAssignedDrills() =>
      _load ?? Future.value([testDrill]);

  @override
  Future<SafetyDrill> fetchDrill(int id) async => testDrill;

  @override
  Future<SafetyDrillTask> updateTask(
    SafetyDrillTask task,
    String status, {
    String? note,
  }) async => task;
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
