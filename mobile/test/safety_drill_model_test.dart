import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/drills/models/safety_drill.dart';
import 'package:mobile/features/drills/models/safety_drill_task.dart';
import 'package:mobile/features/drills/services/safety_drill_service.dart';

void main() {
  test('parses drill identity, server timestamps, and optional evidence', () {
    final drill = SafetyDrill.fromJson({
      'id': '42',
      'reference': 'DRL-0042',
      'area_id': 3,
      'alert_event_id': '91',
      'scenario': 'High Temperature',
      'status': 'Running',
      'source': 'simulation',
      'is_simulation': true,
      'started_at': '2026-10-06T08:15:30Z',
      'completed_at': null,
      'resolution_outcome': null,
      'area': {'id': 3, 'code': 'LAB-01', 'name': 'Main Laboratory'},
      'tasks': [taskJson],
    });

    expect(drill.id, 42);
    expect(drill.reference, 'DRL-0042');
    expect(drill.alertEventId, 91);
    expect(drill.areaName, 'Main Laboratory');
    expect(drill.startedAt, DateTime.parse('2026-10-06T08:15:30Z'));
    expect(drill.completedAt, isNull);
    expect(drill.resolutionOutcome, isNull);
    expect(drill.tasks.single.drillId, 42);
    expect(drill.tasks.single.assignee, isNull);
  });

  test('parses permission flags, evidence, and every task status', () {
    const statuses = [
      'Pending',
      'Assigned',
      'In Progress',
      'Completed',
      'Skipped',
      'Unable to Complete',
    ];

    for (final status in statuses) {
      final task = SafetyDrillTask.fromJson({
        ...taskJson,
        'id': '${statuses.indexOf(status) + 1}',
        'status': status,
        'assigned_at': '2026-10-06T08:16:00Z',
        'started_at': status == 'Pending' ? null : '2026-10-06T08:17:00Z',
        'completed_at': status == 'Completed' ? '2026-10-06T08:18:00Z' : null,
        'outcome_note': status == 'Unable to Complete'
            ? 'Route blocked.'
            : null,
        'can_update': status == 'Assigned',
        'permitted_transitions': status == 'Assigned'
            ? ['In Progress', 'Skipped', 'Unable to Complete']
            : <String>[],
      });

      expect(task.status, status);
      expect(task.assignedAt, isNotNull);
      expect(task.canUpdate, status == 'Assigned');
      expect(
        task.outcomeNote,
        status == 'Unable to Complete' ? 'Route blocked.' : null,
      );
    }
  });

  test(
    'service uses authenticated endpoints and returns current task on 409',
    () async {
      FlutterSecureStorage.setMockInitialValues({'auth_token': 'drill-token'});
      final requests = <RequestOptions>[];
      final dio = Dio(BaseOptions(baseUrl: 'http://safelab.test/api'));
      dio.interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) {
            requests.add(options);
            if (options.path == '/safety-drills/assigned') {
              handler.resolve(
                Response(
                  requestOptions: options,
                  data: {
                    'data': [drillJson],
                  },
                ),
              );
            } else if (options.path == '/safety-drills/42') {
              handler.resolve(
                Response(requestOptions: options, data: drillJson),
              );
            } else {
              handler.reject(
                DioException(
                  requestOptions: options,
                  response: Response(
                    requestOptions: options,
                    statusCode: 409,
                    data: {
                      'message': 'Task version conflict.',
                      'task': {
                        ...taskJson,
                        'status': 'In Progress',
                        'lock_version': 3,
                      },
                    },
                  ),
                ),
              );
            }
          },
        ),
      );
      final service = LaravelSafetyDrillService(
        dio: dio,
        storage: const FlutterSecureStorage(),
      );

      final assigned = await service.fetchAssignedDrills();
      final detail = await service.fetchDrill(42);
      SafetyDrillConflictException? conflict;
      try {
        await service.updateTask(detail.tasks.single, 'In Progress');
      } on SafetyDrillConflictException catch (error) {
        conflict = error;
      }

      expect(assigned.single.reference, 'DRL-0042');
      expect(detail.alertEventId, 91);
      expect(requests.map((item) => item.path), [
        '/safety-drills/assigned',
        '/safety-drills/42',
        '/safety-drill-tasks/7',
      ]);
      expect(requests.last.data, containsPair('expected_version', 2));
      expect(
        requests.every(
          (item) => item.headers['Authorization'] == 'Bearer drill-token',
        ),
        isTrue,
      );
      expect(conflict?.currentTask.status, 'In Progress');
      expect(conflict?.currentTask.lockVersion, 3);
    },
  );
}

final drillJson = <String, dynamic>{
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
  'tasks': [taskJson],
};

const taskJson = <String, dynamic>{
  'id': 7,
  'safety_drill_id': '42',
  'sequence': 1,
  'code': 'REPORT',
  'title': 'Report the simulated condition',
  'safety_note': 'Do not enter a hazardous area.',
  'required': true,
  'status': 'Assigned',
  'lock_version': 2,
  'assigned_at': null,
  'started_at': null,
  'completed_at': null,
  'outcome_note': null,
  'assigned_to': null,
  'can_update': true,
  'permitted_transitions': ['In Progress', 'Skipped', 'Unable to Complete'],
};
