class AssetItem {
  const AssetItem({
    required this.id,
    required this.nodeId,
    required this.assetName,
    required this.assetType,
    required this.location,
    required this.estimatedValue,
    required this.assetStatus,
  });

  final int id;
  final int nodeId;
  final String assetName;
  final String assetType;
  final String location;
  final double estimatedValue;
  final String assetStatus;

  factory AssetItem.fromJson(Map<String, dynamic> json) {
    return AssetItem(
      id: json['id'] as int,
      nodeId: json['node_id'] as int,
      assetName: json['asset_name'] as String,
      assetType: json['asset_type'] as String,
      location: json['location'] as String,
      estimatedValue: (json['estimated_value'] as num).toDouble(),
      assetStatus: json['asset_status'] as String,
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
}
