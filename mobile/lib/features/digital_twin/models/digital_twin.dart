class DigitalTwinArea {
  const DigitalTwinArea({
    required this.id,
    required this.name,
    required this.code,
    this.building = '',
    this.roomCode = '',
  });

  final int id;
  final String name;
  final String code;
  final String building;
  final String roomCode;

  /// How the room is picked in the app: its name, door number and building.
  String get label => [
    name,
    roomCode.isNotEmpty ? roomCode : code,
    if (building.isNotEmpty) building,
  ].join(' · ');

  factory DigitalTwinArea.fromJson(Map<String, dynamic> json) =>
      DigitalTwinArea(
        id: json['id'] as int,
        name: json['name'] as String? ?? '',
        code: json['code'] as String? ?? '',
        building: json['building'] as String? ?? '',
        roomCode: json['room_code'] as String? ?? '',
      );
}

class DigitalTwinData {
  const DigitalTwinData({
    required this.area,
    required this.plan,
    required this.sensors,
    required this.assets,
    required this.presentation,
    this.incident,
    this.threeDUrl,
  });

  final DigitalTwinArea area;

  /// A short-lived link to the read-only 3D room; null when the room is not on a published floor plan.
  final String? threeDUrl;
  final TwinPlan plan;
  final List<TwinSensor> sensors;
  final List<TwinAsset> assets;
  final TwinPresentation presentation;
  final TwinIncident? incident;

  /// True when the open alert is a sensor that stopped reporting, not heat, smoke or flame.
  bool get isDeviceAlert =>
      presentation.alertKind == 'device' || incident?.type == 'Sensor Offline';

  factory DigitalTwinData.fromJson(Map<String, dynamic> json) =>
      DigitalTwinData(
        area: DigitalTwinArea.fromJson(json['area'] as Map<String, dynamic>),
        plan: TwinPlan.fromJson(json['plan'] as Map<String, dynamic>),
        sensors: _maps(json['sensors']).map(TwinSensor.fromJson).toList(),
        assets: _maps(json['assets']).map(TwinAsset.fromJson).toList(),
        threeDUrl: json['three_d_url'] as String?,
        presentation: json['presentation'] == null
            ? const TwinPresentation.fallback()
            : TwinPresentation.fromJson(
                json['presentation'] as Map<String, dynamic>,
              ),
        incident: json['incident'] == null
            ? null
            : TwinIncident.fromJson(json['incident'] as Map<String, dynamic>),
      );
}

class TwinPresentation {
  const TwinPresentation({
    required this.state,
    required this.evidence,
    required this.exitGuidanceStatus,
    this.updatedAt,
    this.incidentId,
    this.incidentZoneId,
    this.source,
    this.exitGuidance,
    this.alertKind = 'hazard',
  });

  const TwinPresentation.fallback()
    : state = 'normal',
      alertKind = 'hazard',
      evidence = const [],
      exitGuidanceStatus = 'not_required',
      updatedAt = null,
      incidentId = null,
      incidentZoneId = null,
      source = null,
      exitGuidance = null;

  final String state;
  final DateTime? updatedAt;
  final int? incidentId;
  final int? incidentZoneId;
  final String? source;
  final List<TwinEvidence> evidence;
  final TwinExitGuidance? exitGuidance;
  final String exitGuidanceStatus;

  /// 'hazard' for heat, smoke or flame; 'device' when a sensor stopped reporting.
  final String alertKind;

  factory TwinPresentation.fromJson(Map<String, dynamic> json) =>
      TwinPresentation(
        state: json['state'] as String? ?? 'normal',
        updatedAt: _dateTime(json['updated_at']),
        incidentId: json['incident_id'] as int?,
        incidentZoneId: json['incident_zone_id'] as int?,
        source: json['source'] as String?,
        alertKind: json['alert_kind'] as String? ?? 'hazard',
        evidence: _maps(json['evidence']).map(TwinEvidence.fromJson).toList(),
        exitGuidance: json['exit_guidance'] == null
            ? null
            : TwinExitGuidance.fromJson(
                json['exit_guidance'] as Map<String, dynamic>,
              ),
        exitGuidanceStatus:
            json['exit_guidance_status'] as String? ?? 'not_required',
      );
}

class TwinEvidence {
  const TwinEvidence({
    required this.metric,
    required this.message,
    this.value,
    this.threshold,
  });

  final String metric;
  final Object? value;
  final Object? threshold;
  final String message;

  factory TwinEvidence.fromJson(Map<String, dynamic> json) => TwinEvidence(
    metric: json['metric'] as String? ?? '',
    value: json['value'],
    threshold: json['threshold'],
    message: json['message'] as String? ?? '',
  );
}

class TwinExitGuidance {
  const TwinExitGuidance({
    required this.label,
    required this.exitZoneId,
    required this.from,
    required this.to,
  });

  final String label;
  final int exitZoneId;
  final TwinPoint from;
  final TwinPoint to;

  factory TwinExitGuidance.fromJson(Map<String, dynamic> json) =>
      TwinExitGuidance(
        label: json['label'] as String? ?? 'Configured exit guidance',
        exitZoneId: json['exit_zone_id'] as int? ?? 0,
        from: TwinPoint.fromJson(json['from'] as Map<String, dynamic>? ?? {}),
        to: TwinPoint.fromJson(json['to'] as Map<String, dynamic>? ?? {}),
      );
}

class TwinPlan {
  const TwinPlan({
    required this.name,
    required this.status,
    required this.zones,
    this.imageUrl,
    this.imageAspect,
    this.viewport,
  });

  final String name;
  final String status;
  final String? imageUrl;
  final List<TwinZone> zones;

  /// The part of a shared floor plan that is this room; null shows the whole image.
  final TwinViewport? viewport;

  /// Width / height of the plan image; markers are fractions of the image, so the map must keep this shape.
  final double? imageAspect;

  factory TwinPlan.fromJson(Map<String, dynamic> json) {
    final width = json['image_width'] as num?;
    final height = json['image_height'] as num?;
    return TwinPlan(
      name: json['name'] as String? ?? '',
      status: json['status'] as String? ?? '',
      imageUrl: json['image_url'] as String?,
      imageAspect: width != null && height != null && height > 0
          ? width / height
          : null,
      zones: _maps(json['zones']).map(TwinZone.fromJson).toList(),
      viewport: json['viewport'] is Map<String, dynamic>
          ? TwinViewport.fromJson(json['viewport'] as Map<String, dynamic>)
          : null,
    );
  }
}

/// A box on the floor plan as fractions of the image: left, top, width, height.
class TwinViewport {
  const TwinViewport(this.x, this.y, this.w, this.h);

  final double x;
  final double y;
  final double w;
  final double h;

  factory TwinViewport.fromJson(Map<String, dynamic> json) => TwinViewport(
    _double(json['x']),
    _double(json['y']),
    _double(json['w']),
    _double(json['h']),
  );

  bool get isUsable => w > 0.02 && h > 0.02 && w <= 1 && h <= 1;
}

class TwinZone {
  const TwinZone({
    required this.id,
    required this.name,
    required this.risk,
    required this.polygon,
    this.areaId,
    this.isRoomBoundary = false,
  });

  final int id;
  final String name;
  final String risk;
  final List<TwinPoint> polygon;

  /// The room this outline belongs to; a building floor plan also shows the other rooms on that floor.
  final int? areaId;
  final bool isRoomBoundary;

  factory TwinZone.fromJson(Map<String, dynamic> json) => TwinZone(
    id: json['id'] as int,
    name: json['name'] as String? ?? '',
    risk: json['baseline_risk_level'] as String? ?? 'Low',
    areaId: json['area_id'] as int?,
    isRoomBoundary: json['geometry_role'] == 'RoomBoundary',
    polygon: (json['polygon'] as List<dynamic>? ?? [])
        .map((point) => point as List<dynamic>)
        .where((point) => point.length == 2)
        .map((point) => TwinPoint(_double(point[0]), _double(point[1])))
        .toList(),
  );
}

class TwinPoint {
  const TwinPoint(this.x, this.y);

  final double x;
  final double y;

  factory TwinPoint.fromJson(Map<String, dynamic> json) =>
      TwinPoint(_double(json['x']), _double(json['y']));
}

class TwinSensor {
  const TwinSensor({
    required this.id,
    required this.code,
    required this.health,
    this.zoneId,
    this.x,
    this.y,
    this.reading,
  });

  final int id;
  final String code;
  final String health;
  final int? zoneId;
  final double? x;
  final double? y;
  final TwinReading? reading;

  factory TwinSensor.fromJson(Map<String, dynamic> json) => TwinSensor(
    id: json['id'] as int,
    code: json['node_code'] as String? ?? '',
    health: json['health_status'] as String? ?? 'No Data',
    zoneId: json['floor_plan_zone_id'] as int?,
    x: _nullableDouble(json['map_x']),
    y: _nullableDouble(json['map_y']),
    reading: json['latest_reading'] == null
        ? null
        : TwinReading.fromJson(json['latest_reading'] as Map<String, dynamic>),
  );
}

class TwinReading {
  const TwinReading({
    required this.temperature,
    required this.smoke,
    required this.flame,
  });

  final double temperature;
  final int smoke;
  final bool flame;

  factory TwinReading.fromJson(Map<String, dynamic> json) => TwinReading(
    temperature: _double(json['temperature']),
    smoke: _int(json['smoke_level']),
    flame: json['flame_detected'] == true || json['flame_detected'] == 1,
  );
}

class TwinAsset {
  const TwinAsset({
    required this.id,
    required this.name,
    required this.type,
    required this.category,
    required this.risk,
    required this.status,
    required this.value,
    this.zoneId,
    this.x,
    this.y,
  });

  final int id;
  final String name;
  final String type;
  final String category;
  final String risk;
  final String status;
  final double value;
  final int? zoneId;
  final double? x;
  final double? y;

  factory TwinAsset.fromJson(Map<String, dynamic> json) {
    final type = json['asset_type'] as Map<String, dynamic>? ?? const {};
    return TwinAsset(
      id: json['id'] as int,
      name: json['asset_name'] as String? ?? '',
      type: type['name'] as String? ?? 'Unclassified',
      category: type['category'] as String? ?? 'General',
      risk: type['default_risk_level'] as String? ?? 'Low',
      status: json['status'] as String? ?? '',
      value: _double(json['estimated_value']),
      zoneId: json['floor_plan_zone_id'] as int?,
      x: _nullableDouble(json['map_x']),
      y: _nullableDouble(json['map_y']),
    );
  }
}

class TwinIncident {
  const TwinIncident({
    required this.id,
    required this.type,
    required this.severity,
    required this.status,
    required this.source,
    required this.affectedAssetsSource,
    required this.affectedAssetNames,
    required this.thresholdSnapshot,
    this.zoneId,
    this.triggeredAt,
    this.acknowledgedAt,
    this.resolvedAt,
    this.triggerReading,
  });

  final int id;
  final String type;
  final String severity;
  final String status;
  final String source;
  final int? zoneId;
  final DateTime? triggeredAt;
  final DateTime? acknowledgedAt;
  final DateTime? resolvedAt;
  final TwinReading? triggerReading;
  final Map<String, dynamic> thresholdSnapshot;
  final String affectedAssetsSource;
  final List<String> affectedAssetNames;

  factory TwinIncident.fromJson(Map<String, dynamic> json) => TwinIncident(
    id: json['id'] as int,
    type: json['alert_type'] as String? ?? '',
    severity: json['severity_level'] as String? ?? '',
    status: json['status'] as String? ?? '',
    source: json['source'] as String? ?? 'physical',
    zoneId: json['zone_id'] as int?,
    triggeredAt: _dateTime(json['triggered_at']),
    acknowledgedAt: _dateTime(json['acknowledged_at']),
    resolvedAt: _dateTime(json['resolved_at']),
    triggerReading: json['trigger_reading'] == null
        ? null
        : TwinReading.fromJson(json['trigger_reading'] as Map<String, dynamic>),
    thresholdSnapshot: Map<String, dynamic>.unmodifiable(
      json['threshold_snapshot'] as Map<String, dynamic>? ?? const {},
    ),
    affectedAssetsSource:
        json['affected_assets_source'] as String? ?? 'current_placement',
    affectedAssetNames: _maps(json['affected_assets'])
        .map((item) => item['asset_name'] as String? ?? '')
        .where((name) => name.isNotEmpty)
        .toList(),
  );
}

List<Map<String, dynamic>> _maps(Object? value) =>
    (value as List<dynamic>? ?? []).cast<Map<String, dynamic>>();

double _double(Object? value) => switch (value) {
  num() => value.toDouble(),
  String() => double.parse(value),
  _ => 0,
};

double? _nullableDouble(Object? value) => value == null ? null : _double(value);

int _int(Object? value) => switch (value) {
  int() => value,
  num() => value.toInt(),
  String() => int.parse(value),
  _ => 0,
};

DateTime? _dateTime(Object? value) =>
    value is String ? DateTime.tryParse(value) : null;
