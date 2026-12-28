import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/alerts/models/alert_event.dart';
import 'package:mobile/features/alerts/models/incident_replay.dart';
import 'package:mobile/features/alerts/screens/alert_detail_screen.dart';
import 'package:mobile/features/alerts/screens/alerts_list_screen.dart';
import 'package:mobile/features/alerts/services/alert_service.dart';

import 'support/test_fixtures.dart';

class _InMemoryAlertService implements AlertService {
  _InMemoryAlertService([List<AlertEvent>? alerts, this.replay])
    : _alerts = [...?alerts];

  final List<AlertEvent> _alerts;
  final IncidentReplay? replay;

  @override
  Future<AlertEvent> fetchAlert(int alertId) async =>
      _alerts.firstWhere((alert) => alert.id == alertId);

  @override
  Future<List<AlertEvent>> fetchAlerts() async => List.of(_alerts);

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async =>
      replay ?? (throw const AlertException('Replay unavailable.'));

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async {
    final updated = AlertEvent(
      id: alert.id,
      nodeId: alert.nodeId,
      alertType: alert.alertType,
      severityLevel: alert.severityLevel,
      alertStatus: 'Acknowledged',
      triggeredAt: alert.triggeredAt,
      resolvedAt: alert.resolvedAt,
      remarks: remarks,
    );
    _alerts[_alerts.indexWhere((item) => item.id == alert.id)] = updated;
    return updated;
  }

  @override
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks) async =>
      acknowledge(alert, remarks);
}

class _BrokenAlerts extends _InMemoryAlertService {
  @override
  Future<List<AlertEvent>> fetchAlerts() async =>
      throw const AlertException('Unable to load alert events.');
}

void main() {
  testWidgets('loads the next alert page instead of stopping at fifty', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(home: AlertsListScreen(alertService: _PagedAlertService())),
    );
    await tester.pumpAndSettle();
    final verticalScroll = find
        .descendant(
          of: find.byType(ListView),
          matching: find.byType(Scrollable),
        )
        .first;

    await tester.scrollUntilVisible(
      find.text('Load older alerts'),
      600,
      scrollable: verticalScroll,
    );
    expect(find.text('Load older alerts'), findsOneWidget);
    await tester.tap(find.text('Load older alerts'));
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Alert 51'),
      200,
      scrollable: verticalScroll,
    );
    expect(find.text('Alert 51'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('51 of 51 alerts'),
      200,
      scrollable: verticalScroll,
    );
    expect(find.text('51 of 51 alerts'), findsOneWidget);
  });

  testWidgets('continues alert history from the server cursor', (tester) async {
    final service = _CursorAlertService();
    await tester.pumpWidget(
      MaterialApp(home: AlertsListScreen(alertService: service)),
    );
    await tester.pumpAndSettle();
    final verticalScroll = find
        .descendant(
          of: find.byType(ListView),
          matching: find.byType(Scrollable),
        )
        .first;

    await tester.scrollUntilVisible(
      find.text('Load older alerts'),
      300,
      scrollable: verticalScroll,
    );
    await tester.tap(find.text('Load older alerts'));
    await tester.pumpAndSettle();

    expect(service.receivedCursor, 'next-page-token');
    expect(find.text('Older alert'), findsOneWidget);
  });

  testWidgets('filters the alert history by status', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _InMemoryAlertService(testAlerts)),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Alert History'), findsOneWidget);
    expect(find.text('High Temperature'), findsOneWidget);
    expect(find.text('Smoke Level'), findsOneWidget);

    await tester.tap(find.widgetWithText(ChoiceChip, 'New'));
    await tester.pumpAndSettle();

    expect(find.text('High Temperature'), findsOneWidget);
    expect(find.text('Smoke Level'), findsNothing);
  });

  testWidgets('a lecturer sees only the alerts that are open now', (
    tester,
  ) async {
    final closed = AlertEvent(
      id: 3,
      nodeId: 1,
      alertType: 'Old Flame Alert',
      severityLevel: 'Critical',
      alertStatus: 'Resolved',
      triggeredAt: DateTime(2026, 7, 19),
    );
    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(
          alertService: _InMemoryAlertService([testAlerts.first, closed]),
          openOnly: true,
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Alerts'), findsOneWidget);
    expect(find.text('Alert History'), findsNothing);
    expect(find.byType(ChoiceChip), findsNothing);
    expect(find.text('High Temperature'), findsOneWidget);
    expect(find.text('Old Flame Alert'), findsNothing);
  });

  testWidgets('no open alert says so, and still says to get out first', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(
          alertService: _InMemoryAlertService(),
          openOnly: true,
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('No open alerts right now.'), findsOneWidget);
    expect(find.textContaining('get out first'), findsOneWidget);
  });

  testWidgets('an alert list that did not load never says there is none', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _BrokenAlerts(), openOnly: true),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Unable to load alert events.'), findsOneWidget);
    expect(find.text('No open alerts right now.'), findsNothing);
  });

  testWidgets('responds to an alert with a note', (tester) async {
    await tester.binding.setSurfaceSize(const Size(400, 1000));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final alert = AlertEvent(
      id: 1,
      nodeId: 2,
      alertType: 'High Temperature',
      severityLevel: 'Warning',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 20, 22, 6),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _InMemoryAlertService([alert]),
        ),
      ),
    );

    await tester.enterText(
      find.byKey(const Key('remarks-field')),
      'Duty personnel checked the area.',
    );
    await tester.tap(find.text("I'm responding"));
    await tester.pumpAndSettle();

    expect(find.text('Acknowledged'), findsWidgets);
    expect(find.text('Duty personnel checked the area.'), findsWidgets);
  });

  testWidgets('loads alerts from the configured API service', (tester) async {
    final alert = AlertEvent(
      id: 9,
      nodeId: 1,
      alertType: 'Backend Smoke Alert',
      severityLevel: 'High',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 21),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _InMemoryAlertService([alert])),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Backend Smoke Alert'), findsOneWidget);
  });

  testWidgets('does not allow a resolved alert to be acknowledged again', (
    tester,
  ) async {
    final alert = AlertEvent(
      id: 11,
      nodeId: 1,
      alertType: 'Resolved Smoke Alert',
      severityLevel: 'High',
      alertStatus: 'Resolved',
      triggeredAt: DateTime(2026, 7, 22),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _InMemoryAlertService([alert]),
        ),
      ),
    );
    await tester.pumpAndSettle();

    final button = tester.widget<FilledButton>(
      find.widgetWithText(FilledButton, 'Resolved'),
    );
    expect(button.onPressed, isNull);
  });

  testWidgets('allows remarks to be saved after an alert is acknowledged', (
    tester,
  ) async {
    final alert = AlertEvent(
      id: 12,
      nodeId: 1,
      alertType: 'Acknowledged Fire Alert',
      severityLevel: 'High',
      alertStatus: 'Acknowledged',
      remarks: 'Initial inspection complete.',
      triggeredAt: DateTime(2026, 8, 11),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertDetailScreen(
          alert: alert,
          alertService: _InMemoryAlertService([alert]),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Save note'), findsOneWidget);
    final button = tester.widget<FilledButton>(
      find.widgetWithText(FilledButton, 'Save note'),
    );
    expect(button.onPressed, isNotNull);
  });

  testWidgets(
    'shows compact retained incident timeline without playback controls',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(400, 1400));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final alert = AlertEvent(
        id: 241,
        nodeId: 1,
        alertType: 'Flame Detected',
        severityLevel: 'Critical',
        alertStatus: 'Resolved',
        triggeredAt: DateTime(2026, 10, 1, 10),
      );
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
            'id': 'notification-1',
            'type': 'notification',
            'occurred_at': '2026-10-01T02:00:05Z',
            'label': 'Notification sent',
            'state': 'critical',
            'payload': {'channel': 'Telegram', 'status': 'sent'},
          },
          {
            'id': 'acknowledgement-1',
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
        'missing_evidence': ['Pre-trigger samples unavailable'],
      });

      await tester.pumpWidget(
        MaterialApp(
          home: AlertDetailScreen(
            alert: alert,
            alertService: _InMemoryAlertService([alert], replay),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Alert ALT-0241'), findsOneWidget);
      expect(find.text('SIMULATION'), findsOneWidget);
      expect(find.text('Triggered'), findsOneWidget);
      expect(find.text('Telegram sent'), findsOneWidget);
      expect(find.text('Acknowledged by Nur Shamilla'), findsOneWidget);
      expect(find.text('Resolved by System Administrator'), findsOneWidget);
      expect(find.text('Pre-trigger samples unavailable'), findsOneWidget);
      expect(find.text('Play'), findsNothing);
    },
  );

  testWidgets('uses the alert node details returned by the API', (
    tester,
  ) async {
    final alert = AlertEvent(
      id: 10,
      nodeId: 999,
      nodeCode: 'API-NODE-99',
      nodeLocation: 'Remote Lab',
      alertType: 'Remote API Alert',
      severityLevel: 'High',
      alertStatus: 'New',
      triggeredAt: DateTime(2026, 7, 22),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: AlertsListScreen(alertService: _InMemoryAlertService([alert])),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Remote Lab - API-NODE-99'), findsOneWidget);
  });
}

class _PagedAlertService extends _InMemoryAlertService
    implements PaginatedAlertService {
  _PagedAlertService() : super();

  int page = 0;

  @override
  Future<List<AlertEvent>> fetchAlerts() async {
    page++;
    final start = page == 1 ? 1 : 51;
    final end = page == 1 ? 50 : 51;
    return [
      for (var index = start; index <= end; index++)
        AlertEvent(
          id: index,
          nodeId: 1,
          alertType: 'Alert $index',
          severityLevel: 'Warning',
          alertStatus: 'Resolved',
          triggeredAt: DateTime(2026, 8, 12),
        ),
    ];
  }

  @override
  Future<AlertPage> fetchAlertPage({int page = 1, int perPage = 50}) async {
    this.page = page - 1;
    final items = await fetchAlerts();
    return AlertPage(items: items, total: 51, hasMore: page == 1);
  }
}

class _CursorAlertService extends _InMemoryAlertService
    implements CursorPaginatedAlertService {
  _CursorAlertService() : super();

  String? receivedCursor;

  @override
  Future<AlertPage> fetchAlertCursor({String? cursor, int perPage = 20}) async {
    receivedCursor = cursor;
    if (cursor == null) {
      return AlertPage(
        items: [
          AlertEvent(
            id: 2,
            nodeId: 1,
            alertType: 'Recent alert',
            severityLevel: 'High',
            alertStatus: 'New',
            triggeredAt: DateTime(2026, 8, 25),
          ),
        ],
        total: 1,
        hasMore: true,
        nextCursor: 'next-page-token',
      );
    }
    return AlertPage(
      items: [
        AlertEvent(
          id: 1,
          nodeId: 1,
          alertType: 'Older alert',
          severityLevel: 'Warning',
          alertStatus: 'Resolved',
          triggeredAt: DateTime(2026, 8, 24),
        ),
      ],
      total: 2,
      hasMore: false,
    );
  }
}
