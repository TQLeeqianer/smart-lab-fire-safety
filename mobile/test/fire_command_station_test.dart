import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/incidents/models/command_station_state.dart';
import 'package:mobile/features/incidents/widgets/fire_command_station.dart';

void main() {
  final state = CommandStationState({
    for (final zone in CommandStationZone.values)
      zone: CommandStationZoneState(
        zone: zone,
        title: zone.name,
        status: zone == CommandStationZone.sensor
            ? CommandStationStatus.waiting
            : CommandStationStatus.processing,
        detail: 'Live data',
      ),
  });

  testWidgets('renders six tappable fire command station zones', (
    tester,
  ) async {
    CommandStationZone? selected;
    ResponseTask? selectedTask;

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: FireCommandStation(
              state: state,
              onZoneSelected: (zone) => selected = zone,
              onTaskSelected: (task) => selectedTask = task,
            ),
          ),
        ),
      ),
    );

    expect(find.byKey(const Key('command-station')), findsOneWidget);
    expect(find.byType(InteractiveViewer), findsNothing);
    expect(find.byKey(const Key('fire-command-scene')), findsOneWidget);
    expect(find.byKey(const Key('agent-card-incident')), findsNothing);
    expect(find.byKey(const Key('response-task-incident')), findsOneWidget);
    expect(find.byKey(const Key('response-task-sensor')), findsNothing);
    for (final zone in CommandStationZone.values) {
      expect(find.byKey(Key('station-zone-${zone.name}')), findsOneWidget);
    }

    await tester.ensureVisible(find.byKey(const Key('station-zone-sensor')));
    await tester.tap(find.byKey(const Key('station-zone-sensor')));
    expect(selected, CommandStationZone.sensor);

    await tester.tap(find.byKey(const Key('response-task-incident')));
    expect(selectedTask?.id, 'incident');
  });
}
