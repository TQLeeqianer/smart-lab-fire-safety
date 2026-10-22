class AssetItem {
  const AssetItem({
    required this.id,
    required this.nodeId,
    required this.assetName,
    required this.assetType,
    required this.location,
    required this.estimatedValue,
    required this.assetStatus,
    this.building,
    this.room,
    this.typeDetails,
  });

  final int id;
  final int nodeId;
  final String assetName;
  final String assetType;
  final String location;
  final double estimatedValue;
  final String assetStatus;
  final AssetBuilding? building;
  final AssetRoom? room;
  final AssetTypeDetails? typeDetails;

  factory AssetItem.fromJson(Map<String, dynamic> json) {
    final buildingJson = _asMap(json['building']);
    final roomJson = _asMap(json['room']);
    final typeJson = _asMap(json['asset_type_details']);

    return AssetItem(
      id: json['id'] as int,
      nodeId: json['node_id'] as int,
      assetName: json['asset_name'] as String,
      assetType: json['asset_type'] as String,
      location: json['location'] as String,
      estimatedValue: _asDouble(json['estimated_value']),
      assetStatus: json['asset_status'] as String,
      building: buildingJson == null
          ? null
          : AssetBuilding.fromJson(buildingJson),
      room: roomJson == null
          ? AssetRoom.legacy(name: json['location'] as String? ?? 'Unassigned')
          : AssetRoom.fromJson(roomJson),
      typeDetails: typeJson == null
          ? AssetTypeDetails.legacy(
              name: json['asset_type'] as String? ?? 'Uncategorized',
            )
          : AssetTypeDetails.fromJson(typeJson),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'node_id': nodeId,
      'asset_name': assetName,
      'asset_type': assetType,
      'location': location,
      'estimated_value': estimatedValue,
      'asset_status': assetStatus,
    };
  }

  static double _asDouble(Object? value) => switch (value) {
    num() => value.toDouble(),
    String() => double.parse(value),
    _ => throw FormatException('Invalid numeric value: $value'),
  };

  static Map<String, dynamic>? _asMap(Object? value) => switch (value) {
    Map<String, dynamic>() => value,
    _ => null,
  };
}

class AssetBuilding {
  const AssetBuilding({
    required this.id,
    required this.code,
    required this.name,
  });

  final int id;
  final String code;
  final String name;

  factory AssetBuilding.fromJson(Map<String, dynamic> json) => AssetBuilding(
    id: json['id'] as int,
    code: json['code'] as String,
    name: json['name'] as String,
  );
}

class AssetRoom {
  const AssetRoom({
    required this.id,
    required this.code,
    required this.name,
    required this.type,
  });

  const AssetRoom.legacy({required this.name})
    : id = null,
      code = null,
      type = null;

  final int? id;
  final String? code;
  final String name;
  final String? type;

  factory AssetRoom.fromJson(Map<String, dynamic> json) => AssetRoom(
    id: json['id'] as int,
    code: json['code'] as String?,
    name: json['name'] as String,
    type: json['type'] as String?,
  );
}

class AssetTypeDetails {
  const AssetTypeDetails({
    required this.id,
    required this.name,
    required this.category,
  });

  const AssetTypeDetails.legacy({required this.name})
    : id = null,
      category = 'Uncategorized';

  final int? id;
  final String name;
  final String category;

  factory AssetTypeDetails.fromJson(Map<String, dynamic> json) =>
      AssetTypeDetails(
        id: json['id'] as int,
        name: json['name'] as String,
        category: json['category'] as String,
      );
}
