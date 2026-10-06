import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/drills/models/safety_drill.dart';
import 'package:mobile/features/drills/models/safety_drill_task.dart';
import 'package:mobile/features/drills/screens/safety_drill_detail_screen.dart';
import 'package:mobile/features/drills/services/safety_drill_service.dart';

void main() {
  testWidgets(
    'keeps loaded evidence and disables mutation after refresh goes offline',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final service = _OfflineService();

      await tester.pumpWidget(
        MaterialApp(
          home: SafetyDrillDetailScreen(drillId: 42, service: service),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('DRL-0042'), findsOneWidget);
      expect(find.text('Start task'), findsOneWidget);

      service.online = false;
      await tester.drag(find.byType(ListView), const Offset(0, 500));
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));

      expect(find.text('Offline · loaded copy'), findsOneWidget);
      expect(find.text('DRL-0042'), findsOneWidget);
      final start = tester.widget<OutlinedButton>(
        find.widgetWithText(OutlinedButton, 'Start task'),
      );
      expect(start.onPressed, isNull);

      service.online = true;
      await tester.pump(const Duration(seconds: 1));
      expect(service.updateCalls, 0);
      expect(find.text('Offline · loaded copy'), findsOneWidget);
    },
  );
}

class _OfflineService implements SafetyDrillService {
  bool online = true;
  int updateCalls = 0;

  @override
  Future<List<SafetyDrill>> fetchAssignedDrills() async => [drill];

  @override
  Future<SafetyDrill> fetchDrill(int id) async {
    if (!online) throw const SafetyDrillOfflineException();
    return drill;
  }

  @override
  Future<SafetyDrillTask> updateTask(
    SafetyDrillTask task,
    String status, {
    String? note,
  }) async {
    updateCalls++;
    return task;
  }
}

final drill = SafetyDrill.fromJson({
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
      'permitted_transitions': ['In Progress'],
    },
  ],
});
