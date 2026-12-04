import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/digital_twin/models/digital_twin.dart';
import 'package:mobile/features/digital_twin/screens/digital_twin_screen.dart';
import 'package:mobile/features/digital_twin/services/digital_twin_service.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('parses shared incident presentation contract', () {
    final data = DigitalTwinData.fromJson(twinJson);

    expect(data.presentation.state, 'response');
    expect(data.presentation.exitGuidanceStatus, 'available');
    expect(data.presentation.evidence.first.message, '48.0 C exceeds 45.0 C');
    expect(data.incident!.status, 'Acknowledged');
    expect(data.incident!.source, 'simulation');
    expect(data.incident!.triggeredAt, isNotNull);
    expect(data.incident!.acknowledgedAt, isNotNull);
    expect(data.incident!.triggerReading?.temperature, 48);
    expect(data.incident!.thresholdSnapshot['temperature_threshold'], 45);
  });

  test('reads the plan image size and which room each outline belongs to', () {
    final fixture = Map<String, dynamic>.from(twinJson);
    fixture['plan'] = {
      ...Map<String, dynamic>.from(twinJson['plan'] as Map),
      'image_width': 1600,
      'image_height': 800,
      'zones': [
        {
          'id': 10,
          'name': 'Main Laboratory',
          'area_id': 1,
          'geometry_role': 'RoomBoundary',
          'polygon': [
            [0.1, 0.1],
            [0.4, 0.1],
            [0.4, 0.5],
          ],
        },
      ],
    };
    final plan = DigitalTwinData.fromJson(fixture).plan;

    expect(plan.imageAspect, 2);
    expect(plan.zones.single.areaId, 1);
    expect(plan.zones.single.isRoomBoundary, isTrue);
  });

  test('missing presentation and exit guidance use safe fallbacks', () {
    final fixture = Map<String, dynamic>.from(twinJson)..remove('presentation');
    fixture['incident'] = {
      ...Map<String, dynamic>.from(twinJson['incident'] as Map),
      'affected_assets_source': 'current_placement',
    };
    final data = DigitalTwinData.fromJson(fixture);

    expect(data.presentation.state, 'normal');
    expect(data.plan.imageAspect, isNull);
    expect(data.plan.zones.first.areaId, isNull);
    expect(data.presentation.exitGuidance, isNull);
    expect(data.presentation.exitGuidanceStatus, 'not_required');
    expect(data.incident!.affectedAssetsSource, 'current_placement');
  });

  test(
    'production service uses authenticated area and twin endpoints',
    () async {
      FlutterSecureStorage.setMockInitialValues({'auth_token': 'twin-token'});
      final requests = <RequestOptions>[];
      final dio = Dio(BaseOptions(baseUrl: 'http://safelab.test/api'));
      dio.interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) {
            requests.add(options);
            if (options.path == '/areas') {
              handler.resolve(
                Response(
                  requestOptions: options,
                  statusCode: 200,
                  data: {
                    'data': [areaJson],
                  },
                ),
              );
            } else {
              handler.resolve(
                Response(
                  requestOptions: options,
                  statusCode: 200,
                  data: {'data': twinJson},
                ),
              );
            }
          },
        ),
      );
      final service = LaravelDigitalTwinService(
        dio: dio,
        storage: const FlutterSecureStorage(),
      );

      final areas = await service.fetchAreas();
      final twin = await service.fetchTwin(areas.first.id);

      expect(requests.map((item) => item.path), [
        '/areas',
        '/areas/1/digital-twin',
      ]);
      expect(
        requests.every(
          (item) => item.headers['Authorization'] == 'Bearer twin-token',
        ),
        isTrue,
      );
      expect(twin.plan.status, 'Published');
      expect(
        twin.plan.imageUrl,
        'http://safelab.test/storage/floor-plans/main-laboratory.png',
      );
      expect(twin.sensors.single.health, 'Online');
      expect(twin.incident?.affectedAssetsSource, 'alert_snapshot');
    },
  );

  testWidgets(
    'renders a stable read-only twin at 390x844 with distinct modes and details',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(
        MaterialApp(home: DigitalTwinScreen(service: _FakeTwinService())),
      );
      await tester.pumpAndSettle();

      expect(find.text('Main Laboratory · LAB-01'), findsOneWidget);
      expect(find.text('Response in Progress'), findsOneWidget);
      expect(find.text('SIMULATION'), findsOneWidget);
      expect(find.text('Alert #40'), findsOneWidget);
      expect(find.text('48.0 C exceeds 45.0 C'), findsOneWidget);
      expect(
        find.bySemanticsLabel('Chemical Workbench zone Response in Progress'),
        findsOneWidget,
      );
      expect(find.byTooltip('NODE-001'), findsOneWidget);
      expect(find.text('Exit route'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Fire alarm'), 100);
      expect(find.text('Offline'), findsWidgets);
      expect(find.text('Fire alarm'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byTooltip('Open full map'));
      await tester.pumpAndSettle();
      expect(
        find.text('Pinch to zoom. Tap a marker for details.'),
        findsOneWidget,
      );
      expect(find.byTooltip('NODE-001'), findsOneWidget);
      await tester.tap(find.byTooltip('Close'));
      await tester.pumpAndSettle();

      await tester.scrollUntilVisible(find.text('Sensor health'), 200);
      expect(find.text('Sensor health'), findsOneWidget);

      await tester.drag(find.byType(ListView), const Offset(0, 1200));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Equipment'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('Protected inventory'), 200);
      expect(find.text('Protected inventory'), findsOneWidget);
      await tester.drag(find.byType(ListView), const Offset(0, 1200));
      await tester.pumpAndSettle();
      expect(find.byTooltip('Acetone Stock'), findsOneWidget);

      await tester.tap(find.byTooltip('Acetone Stock'));
      await tester.pumpAndSettle();
      expect(find.text('Flammable Chemical · At Risk'), findsOneWidget);
      expect(find.text('Estimated value'), findsWidgets);
      Navigator.of(tester.element(find.text('Acetone Stock').last)).pop();
      await tester.pumpAndSettle();

      await tester.ensureVisible(find.text('Risk'));
      await tester.tap(find.text('Risk'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('Zone risk profile'), 200);
      expect(find.text('Zone risk profile'), findsOneWidget);
      expect(find.text('Active incident'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'opens on the room part of a shared floor plan and can show the whole floor',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final fixture = Map<String, dynamic>.from(twinJson);
      fixture['plan'] = {
        ...Map<String, dynamic>.from(twinJson['plan'] as Map),
        'viewport': {'x': 0.1, 'y': 0.1, 'w': 0.5, 'h': 0.5},
      };

      await tester.pumpWidget(
        MaterialApp(
          home: DigitalTwinScreen(service: _FakeTwinService(fixture)),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Whole floor'), findsOneWidget);
      expect(find.byTooltip('NODE-001'), findsOneWidget);
      await tester.tap(find.text('Whole floor'));
      await tester.pumpAndSettle();
      expect(find.text('Show this room'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('offers the 3D room only when the server sends a link', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final fixture = Map<String, dynamic>.from(twinJson)
      ..['three_d_url'] = 'http://safelab.test/m/rooms/1/3d?signature=x';

    await tester.pumpWidget(
      MaterialApp(home: DigitalTwinScreen(service: _FakeTwinService(fixture))),
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('View this room in 3D'), 200);
    expect(find.text('View this room in 3D'), findsOneWidget);
  });

  testWidgets('a plan without a room viewport shows the whole image', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(home: DigitalTwinScreen(service: _FakeTwinService())),
    );
    await tester.pumpAndSettle();

    expect(find.text('Whole floor'), findsNothing);
  });

  testWidgets('an offline sensor reads as a device problem, not a fire', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final fixture = Map<String, dynamic>.from(twinJson);
    fixture['incident'] = {
      ...Map<String, dynamic>.from(twinJson['incident'] as Map),
      'type': 'Sensor Offline',
      'severity': 'High',
      'source': 'physical',
      'status': 'Active',
    };
    fixture['presentation'] = {
      ...Map<String, dynamic>.from(twinJson['presentation'] as Map),
      'state': 'critical',
      'alert_kind': 'device',
      'source': 'physical',
      'exit_guidance': null,
      'exit_guidance_status': 'not_required',
      'evidence': [
        {
          'metric': 'connection',
          'value': null,
          'message': 'NODE-001 has not reported since 14:05.',
        },
      ],
    };

    await tester.pumpWidget(
      MaterialApp(home: DigitalTwinScreen(service: _FakeTwinService(fixture))),
    );
    await tester.pumpAndSettle();

    expect(find.text('Sensor offline'), findsOneWidget);
    expect(find.text('Critical'), findsNothing);
    expect(find.text('NODE-001 has not reported since 14:05.'), findsOneWidget);
    expect(find.textContaining('Check the sensor board'), findsOneWidget);
    expect(find.textContaining('Affected:'), findsNothing);
    expect(find.text('Exit route'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('missing zone and physical source remain accurate on mobile', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final fixture = Map<String, dynamic>.from(twinJson);
    fixture['incident'] = {
      ...Map<String, dynamic>.from(twinJson['incident'] as Map),
      'source': 'physical',
      'zone_id': null,
      'affected_assets': [
        {
          'asset_name':
              'Very Long Laboratory Asset Name That Must Never Overflow',
        },
      ],
    };
    fixture['presentation'] = {
      ...Map<String, dynamic>.from(twinJson['presentation'] as Map),
      'incident_zone_id': null,
      'source': 'physical',
      'exit_guidance': null,
      'exit_guidance_status': 'no_incident_zone',
    };

    await tester.pumpWidget(
      MaterialApp(home: DigitalTwinScreen(service: _FakeTwinService(fixture))),
    );
    await tester.pumpAndSettle();

    expect(find.text('Main Laboratory · Zone not configured'), findsOneWidget);
    expect(find.text('Exit route'), findsNothing);
    expect(find.text('SIMULATION'), findsNothing);
    expect(
      find.textContaining('Very Long Laboratory Asset Name'),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
  });
}

class _FakeTwinService implements DigitalTwinService {
  _FakeTwinService([Map<String, dynamic>? fixture])
    : fixture = fixture ?? twinJson;

  final Map<String, dynamic> fixture;

  @override
  Future<List<DigitalTwinArea>> fetchAreas() async => [
    DigitalTwinArea.fromJson(areaJson),
  ];

  @override
  Future<DigitalTwinData> fetchTwin(int areaId) async =>
      DigitalTwinData.fromJson(fixture);
}

const areaJson = {'id': 1, 'name': 'Main Laboratory', 'code': 'LAB-01'};

final twinJson = <String, dynamic>{
  'area': areaJson,
  'plan': {
    'name': 'Main Laboratory Plan',
    'status': 'Published',
    'image_url': 'http://localhost/storage/floor-plans/main-laboratory.png',
    'zones': [
      {
        'id': 10,
        'name': 'Chemical Workbench',
        'baseline_risk_level': 'High',
        'polygon': [
          [0.08, 0.12],
          [0.48, 0.12],
          [0.48, 0.72],
          [0.08, 0.72],
        ],
      },
    ],
  },
  'sensors': [
    {
      'id': 20,
      'node_code': 'NODE-001',
      'health_status': 'Online',
      'floor_plan_zone_id': 10,
      'map_x': '0.28',
      'map_y': '0.36',
      'latest_reading': {
        'temperature': '48.00',
        'smoke_level': 520,
        'flame_detected': false,
      },
    },
  ],
  'assets': [
    {
      'id': 30,
      'asset_name': 'Acetone Stock',
      'floor_plan_zone_id': 10,
      'map_x': '0.22',
      'map_y': '0.42',
      'estimated_value': '500.00',
      'status': 'At Risk',
      'asset_type': {
        'name': 'Flammable Chemical',
        'category': 'Chemical',
        'default_risk_level': 'High',
      },
    },
  ],
  'incident': {
    'id': 40,
    'alert_type': 'High Temperature',
    'severity_level': 'High',
    'status': 'Acknowledged',
    'source': 'simulation',
    'zone_id': 10,
    'triggered_at': '2026-09-30T07:00:00Z',
    'acknowledged_at': '2026-09-30T07:01:00Z',
    'resolved_at': null,
    'trigger_reading': {
      'temperature': 48,
      'smoke_level': 520,
      'flame_detected': false,
    },
    'threshold_snapshot': {'temperature_threshold': 45, 'smoke_threshold': 450},
    'affected_assets_source': 'alert_snapshot',
    'affected_assets': [
      {'asset_name': 'Acetone Stock'},
    ],
  },
  'presentation': {
    'state': 'response',
    'updated_at': '2026-09-30T07:01:00Z',
    'incident_id': 40,
    'incident_zone_id': 10,
    'source': 'simulation',
    'evidence': [
      {
        'metric': 'temperature',
        'value': 48,
        'threshold': 45,
        'message': '48.0 C exceeds 45.0 C',
      },
    ],
    'exit_guidance_status': 'available',
    'exit_guidance': {
      'label': 'Configured exit guidance',
      'from': {'x': 0.28, 'y': 0.36},
      'to': {'x': 0.5, 'y': 0.85},
      'exit_zone_id': 11,
    },
  },
};
