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
}
