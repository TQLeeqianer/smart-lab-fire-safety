import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../models/asset_item.dart';
import '../services/asset_service.dart';
import 'asset_form_screen.dart';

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

  @override
  void initState() {
    super.initState();
    _assets = List.of(mockAssets);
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
    if (query.isEmpty) return _assets;
    return _assets.where((asset) {
      return asset.assetName.toLowerCase().contains(query) ||
          asset.assetType.toLowerCase().contains(query) ||
          asset.location.toLowerCase().contains(query);
    }).toList();
  }

  Future<void> _loadAssets() async {
    setState(() {
      _isLoading = true;
      _loadError = null;
    });
    try {
      final assets = await _assetService.fetchAssets();
      if (mounted) setState(() => _assets = assets);
    } on AssetException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('SafeLab Monitor'),
        actions: [
          IconButton(
            tooltip: 'Add asset',
            onPressed: _openCreateForm,
            icon: const Icon(Icons.add_box_outlined),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        tooltip: 'Add asset',
        onPressed: _openCreateForm,
        icon: const Icon(Icons.add),
        label: const Text('Add asset'),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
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
          const SizedBox(height: 20),
          TextField(
            key: const Key('asset-search'),
            controller: _searchController,
            textInputAction: TextInputAction.search,
            decoration: const InputDecoration(
              hintText: 'Search assets...',
              prefixIcon: Icon(Icons.search),
            ),
          ),
          const SizedBox(height: 18),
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
            ..._visibleAssets.map(
              (asset) => Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: _AssetCard(
                  asset: asset,
                  onTap: () => _openEditForm(asset),
                ),
              ),
            ),
        ],
      ),
    );
  }

  void _openCreateForm() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => AssetFormScreen(
          onSave: (asset) async {
            final saved = await _assetService.create(asset);
            if (mounted) setState(() => _assets.add(saved));
            return saved;
          },
          onDelete: (_) async {},
        ),
      ),
    );
  }

  void _openEditForm(AssetItem asset) {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => AssetFormScreen(
          asset: asset,
          onSave: (updatedAsset) async {
            final saved = await _assetService.update(updatedAsset);
            if (mounted) {
              setState(() {
                final index = _assets.indexWhere((item) => item.id == saved.id);
                _assets[index] = saved;
              });
            }
            return saved;
          },
          onDelete: (assetId) async {
            await _assetService.delete(assetId);
            if (mounted) {
              setState(() => _assets.removeWhere((item) => item.id == assetId));
            }
          },
        ),
      ),
    );
  }
}

class _AssetCard extends StatelessWidget {
  const _AssetCard({required this.asset, required this.onTap});

  final AssetItem asset;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final severity = switch (asset.assetStatus) {
      'OK' || 'Active' => StatusSeverity.success,
      'High Risk' || 'Critical' => StatusSeverity.danger,
      _ => StatusSeverity.warning,
    };

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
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
                      borderRadius: BorderRadius.circular(8),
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
                          style: Theme.of(context).textTheme.titleLarge
                              ?.copyWith(fontWeight: FontWeight.w700),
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
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(
                    child: _AssetValue(
                      label: 'Location',
                      value: asset.location,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _AssetValue(
                      label: 'Value',
                      value: NumberFormat.currency(
                        symbol: 'RM ',
                        decimalDigits: 0,
                      ).format(asset.estimatedValue),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              const Divider(height: 1),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(
                  onPressed: onTap,
                  icon: const Icon(Icons.visibility_outlined),
                  label: const Text('View details'),
                ),
              ),
            ],
          ),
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

class _AssetValue extends StatelessWidget {
  const _AssetValue({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.surfaceLow,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: Theme.of(context).textTheme.labelMedium),
          const SizedBox(height: 3),
          Text(value, maxLines: 2, overflow: TextOverflow.ellipsis),
        ],
      ),
    );
  }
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
