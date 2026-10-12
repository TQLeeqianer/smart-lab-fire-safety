import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/asset_item.dart';
import '../services/asset_service.dart';

class AssetInventoryScreen extends StatefulWidget {
  const AssetInventoryScreen({super.key, this.assetService});

  final AssetService? assetService;

  @override
  State<AssetInventoryScreen> createState() => _AssetInventoryScreenState();
}

class _AssetInventoryScreenState extends State<AssetInventoryScreen> {
  final _searchController = TextEditingController();
  late List<AssetItem> _assets;
  late final AssetService _assetService;
  bool _isLoading = false;
  String? _loadError;
  String _selectedBuilding = 'All Buildings';
  String _selectedRoom = 'All Rooms';
  String _selectedCategory = 'All Categories';

  @override
  void initState() {
    super.initState();
    _assets = const [];
    _assetService = widget.assetService ?? LaravelAssetService();
    _searchController.addListener(() => setState(() {}));
    _loadAssets();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<AssetItem> get _visibleAssets {
    final query = _searchController.text.trim().toLowerCase();
    return _assets.where((asset) {
      final matchesSearch =
          query.isEmpty ||
          asset.assetName.toLowerCase().contains(query) ||
          asset.assetType.toLowerCase().contains(query) ||
          asset.location.toLowerCase().contains(query) ||
          _buildingLabel(asset).toLowerCase().contains(query) ||
          _roomLabel(asset).toLowerCase().contains(query);
      final matchesBuilding =
          _selectedBuilding == 'All Buildings' ||
          _buildingLabel(asset) == _selectedBuilding;
      final matchesRoom =
          _selectedRoom == 'All Rooms' || _roomLabel(asset) == _selectedRoom;
      final matchesCategory =
          _selectedCategory == 'All Categories' ||
          _categoryLabel(asset) == _selectedCategory;
      return matchesSearch && matchesBuilding && matchesRoom && matchesCategory;
    }).toList();
  }

  List<String> get _buildings {
    final values = {for (final asset in _assets) _buildingLabel(asset)}.toList()
      ..sort();
    return ['All Buildings', ...values];
  }

  List<String> get _rooms {
    final values = {
      for (final asset in _assets)
        if (_selectedBuilding == 'All Buildings' ||
            _buildingLabel(asset) == _selectedBuilding)
          _roomLabel(asset),
    }.toList()..sort();
    return ['All Rooms', ...values];
  }

  List<String> get _categories {
    final values = {for (final asset in _assets) _categoryLabel(asset)}.toList()
      ..sort();
    return ['All Categories', ...values];
  }

  Map<String, List<AssetItem>> get _groupedAssets {
    final groups = <String, List<AssetItem>>{};
    for (final asset in _visibleAssets) {
      groups.putIfAbsent(_categoryLabel(asset), () => []).add(asset);
    }
    return Map.fromEntries(
      groups.entries.toList()..sort((a, b) => a.key.compareTo(b.key)),
    );
  }

  String _buildingLabel(AssetItem asset) =>
      asset.building?.name ?? 'Unassigned Building';

  String _roomLabel(AssetItem asset) {
    final room = asset.room;
    if (room == null) return asset.location;
    return room.code == null ? room.name : '${room.code} ${room.name}';
  }

  String _categoryLabel(AssetItem asset) =>
      asset.typeDetails?.category ?? asset.assetType;

  Future<void> _loadAssets() async {
    setState(() {
      _isLoading = true;
      _loadError = null;
    });
    try {
      final assets = await _assetService.fetchAssets();
      if (mounted) {
        setState(() {
          _assets = assets;
          final buildings = {for (final asset in assets) _buildingLabel(asset)};
          if (buildings.length == 1) {
            _selectedBuilding = buildings.single;
          }
        });
      }
    } on AssetException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('SafeLab Monitor')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 24, 20, 104),
        children: [
          Text(
            'Asset Inventory',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          const SizedBox(height: 6),
          Text(
            'Monitor protected laboratory equipment and materials.',
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 24),
          TextField(
            key: const Key('asset-search'),
            controller: _searchController,
            textInputAction: TextInputAction.search,
            decoration: const InputDecoration(
              hintText: 'Search assets...',
              prefixIcon: Icon(Icons.search),
            ),
          ),
          const SizedBox(height: 24),
          _HierarchyFilters(
            buildings: _buildings,
            rooms: _rooms,
            categories: _categories,
            selectedBuilding: _selectedBuilding,
            selectedRoom: _selectedRoom,
            selectedCategory: _selectedCategory,
            onBuildingChanged: (value) => setState(() {
              _selectedBuilding = value;
              _selectedRoom = 'All Rooms';
            }),
            onRoomChanged: (value) => setState(() => _selectedRoom = value),
            onCategoryChanged: (value) =>
                setState(() => _selectedCategory = value),
          ),
          const SizedBox(height: 24),
          Row(
            children: [
              Expanded(
                child: _AssetMetric(
                  icon: Icons.inventory_2_outlined,
                  label: 'TOTAL ASSETS',
                  value: '${_assets.length}',
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: _AssetMetric(
                  icon: Icons.warning_amber_rounded,
                  label: 'NEEDS ATTENTION',
                  value:
                      '${_assets.where((asset) => asset.assetStatus == 'High Risk' || asset.assetStatus == 'Critical').length}',
                  danger: true,
                ),
              ),
            ],
          ),
          const SizedBox(height: 32),
          Row(
            children: [
              Expanded(
                child: Text(
                  _selectedRoom != 'All Rooms'
                      ? '$_selectedRoom Inventory'
                      : _selectedBuilding == 'All Buildings'
                      ? 'All Assets'
                      : '$_selectedBuilding Assets',
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
              ),
              TextButton(
                onPressed: () => setState(() {
                  _searchController.clear();
                  _selectedBuilding = 'All Buildings';
                  _selectedRoom = 'All Rooms';
                  _selectedCategory = 'All Categories';
                }),
                child: const Text('Reset Filters'),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (_isLoading) const LinearProgressIndicator(),
          if (_loadError != null) ...[
            const SizedBox(height: 12),
            TextButton.icon(
              onPressed: _loadAssets,
              icon: const Icon(Icons.refresh),
              label: Text(_loadError!),
            ),
          ],
          if (_visibleAssets.isEmpty)
            const _EmptyAssets()
          else
            ..._groupedAssets.entries.map(
              (entry) =>
                  _AssetCategoryGroup(category: entry.key, assets: entry.value),
            ),
        ],
      ),
    );
  }
}

class _HierarchyFilters extends StatelessWidget {
  const _HierarchyFilters({
    required this.buildings,
    required this.rooms,
    required this.categories,
    required this.selectedBuilding,
    required this.selectedRoom,
    required this.selectedCategory,
    required this.onBuildingChanged,
    required this.onRoomChanged,
    required this.onCategoryChanged,
  });

  final List<String> buildings;
  final List<String> rooms;
  final List<String> categories;
  final String selectedBuilding;
  final String selectedRoom;
  final String selectedCategory;
  final ValueChanged<String> onBuildingChanged;
  final ValueChanged<String> onRoomChanged;
  final ValueChanged<String> onCategoryChanged;

  @override
  Widget build(BuildContext context) {
    final controls = [
      _HierarchyDropdown(
        key: const Key('building-filter'),
        label: 'Building',
        icon: Icons.domain_outlined,
        value: selectedBuilding,
        options: buildings,
        onChanged: onBuildingChanged,
      ),
      _HierarchyDropdown(
        key: const Key('room-filter'),
        label: 'Room',
        icon: Icons.meeting_room_outlined,
        value: selectedRoom,
        options: rooms,
        onChanged: onRoomChanged,
      ),
      _HierarchyDropdown(
        key: const Key('category-filter'),
        label: 'Category',
        icon: Icons.category_outlined,
        value: selectedCategory,
        options: categories,
        onChanged: onCategoryChanged,
      ),
    ];

    return LayoutBuilder(
      builder: (context, constraints) {
        if (constraints.maxWidth < 560) {
          return Column(
            children: [
              for (var index = 0; index < controls.length; index++) ...[
                controls[index],
                if (index < controls.length - 1) const SizedBox(height: 10),
              ],
            ],
          );
        }
        return Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (var index = 0; index < controls.length; index++) ...[
              Expanded(child: controls[index]),
              if (index < controls.length - 1) const SizedBox(width: 10),
            ],
          ],
        );
      },
    );
  }
}

class _HierarchyDropdown extends StatelessWidget {
  const _HierarchyDropdown({
    super.key,
    required this.label,
    required this.icon,
    required this.value,
    required this.options,
    required this.onChanged,
  });

  final String label;
  final IconData icon;
  final String value;
  final List<String> options;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => DropdownButtonFormField<String>(
    initialValue: value,
    isExpanded: true,
    decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon)),
    items: options
        .map(
          (option) => DropdownMenuItem(
            value: option,
            child: Text(option, maxLines: 1, overflow: TextOverflow.ellipsis),
          ),
        )
        .toList(),
    onChanged: (next) {
      if (next != null) onChanged(next);
    },
  );
}

class _AssetCategoryGroup extends StatelessWidget {
  const _AssetCategoryGroup({required this.category, required this.assets});

  final String category;
  final List<AssetItem> assets;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 22),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          category,
          style: Theme.of(
            context,
          ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: 10),
        for (final asset in assets)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: _AssetCard(asset: asset),
          ),
      ],
    ),
  );
}

class _AssetCard extends StatelessWidget {
  const _AssetCard({required this.asset});

  final AssetItem asset;

  @override
  Widget build(BuildContext context) {
    final severity = switch (asset.assetStatus) {
      'OK' || 'Active' => StatusSeverity.success,
      'High Risk' || 'Critical' => StatusSeverity.danger,
      _ => StatusSeverity.warning,
    };

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  width: 52,
                  height: 52,
                  decoration: BoxDecoration(
                    color: AppColors.secondarySoft,
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: Icon(
                    _assetIcon(asset.assetType),
                    color: AppColors.secondary,
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        asset.assetName,
                        style: Theme.of(context).textTheme.titleLarge?.copyWith(
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        asset.assetType,
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
                    ],
                  ),
                ),
                StatusBadge(label: asset.assetStatus, severity: severity),
              ],
            ),
            const SizedBox(height: 14),
            Text(
              '${asset.building?.name ?? 'Unassigned Building'}  /  ${asset.room?.name ?? asset.location}',
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(
                context,
              ).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 12,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(
                  'Sensor #${asset.nodeId}',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
                Text(
                  NumberFormat.currency(
                    symbol: 'RM ',
                    decimalDigits: 0,
                  ).format(asset.estimatedValue),
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: AppColors.primary,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  IconData _assetIcon(String type) {
    if (type.toLowerCase().contains('chemical')) return Icons.science_outlined;
    if (type.toLowerCase().contains('it')) return Icons.dns_outlined;
    return Icons.biotech_outlined;
  }
}

class _AssetMetric extends StatelessWidget {
  const _AssetMetric({
    required this.icon,
    required this.label,
    required this.value,
    this.danger = false,
  });

  final IconData icon;
  final String label;
  final String value;
  final bool danger;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(
            icon,
            color: danger ? AppColors.danger : AppColors.text,
            size: 24,
          ),
          const SizedBox(height: 12),
          Text(label, style: Theme.of(context).textTheme.labelMedium),
          const SizedBox(height: 8),
          Text(
            value,
            style: Theme.of(context).textTheme.displaySmall?.copyWith(
              color: danger ? AppColors.danger : AppColors.text,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    ),
  );
}

class _EmptyAssets extends StatelessWidget {
  const _EmptyAssets();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 48),
      child: Column(
        children: [
          const Icon(
            Icons.inventory_2_outlined,
            size: 44,
            color: AppColors.secondary,
          ),
          const SizedBox(height: 12),
          Text(
            'No matching assets found.',
            style: Theme.of(context).textTheme.titleMedium,
          ),
        ],
      ),
    );
  }
}
