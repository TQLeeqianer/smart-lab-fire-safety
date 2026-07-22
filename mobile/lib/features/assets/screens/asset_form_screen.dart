import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../mock/mock_data.dart';
import '../models/asset_item.dart';

class AssetFormScreen extends StatefulWidget {
  const AssetFormScreen({
    super.key,
    this.asset,
    required this.onSave,
    required this.onDelete,
  });

  final AssetItem? asset;
  final Future<AssetItem> Function(AssetItem asset) onSave;
  final Future<void> Function(int assetId) onDelete;

  @override
  State<AssetFormScreen> createState() => _AssetFormScreenState();
}

class _AssetFormScreenState extends State<AssetFormScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _nameController;
  late final TextEditingController _locationController;
  late final TextEditingController _valueController;
  late String _assetType;
  late String _status;
  late int _nodeId;
  bool _isSaving = false;

  bool get _isEditing => widget.asset != null;

  @override
  void initState() {
    super.initState();
    final asset = widget.asset;
    _nameController = TextEditingController(text: asset?.assetName ?? '');
    _locationController = TextEditingController(text: asset?.location ?? '');
    _valueController = TextEditingController(
      text: asset == null ? '' : asset.estimatedValue.toStringAsFixed(0),
    );
    _assetType = asset?.assetType ?? 'Laboratory Equipment';
    _status = asset?.assetStatus ?? 'OK';
    _nodeId = asset?.nodeId ?? mockSensorNodes.first.id;
  }

  @override
  void dispose() {
    _nameController.dispose();
    _locationController.dispose();
    _valueController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final node = mockSensorNodes.firstWhere((item) => item.id == _nodeId);

    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'Edit Asset' : 'Add Asset')),
      body: SafeArea(
        top: false,
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 20, 16, 32),
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          const Icon(
                            Icons.inventory_2_outlined,
                            color: AppColors.primary,
                            size: 30,
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Text(
                              'Asset Details',
                              overflow: TextOverflow.ellipsis,
                              style: Theme.of(context).textTheme.headlineSmall,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 18),
                      TextFormField(
                        key: const Key('asset-name'),
                        controller: _nameController,
                        textCapitalization: TextCapitalization.words,
                        decoration: const InputDecoration(
                          labelText: 'Asset name',
                        ),
                        validator: (value) =>
                            value == null || value.trim().isEmpty
                            ? 'Asset name is required'
                            : null,
                      ),
                      const SizedBox(height: 16),
                      DropdownButtonFormField<String>(
                        initialValue: _assetType,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Type'),
                        items: const [
                          DropdownMenuItem(
                            value: 'Laboratory Equipment',
                            child: Text(
                              'Laboratory Equipment',
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          DropdownMenuItem(
                            value: 'Chemical',
                            child: Text('Chemical'),
                          ),
                          DropdownMenuItem(
                            value: 'IT Infrastructure',
                            child: Text('IT Infrastructure'),
                          ),
                        ],
                        onChanged: (value) =>
                            setState(() => _assetType = value!),
                      ),
                      const SizedBox(height: 16),
                      TextFormField(
                        key: const Key('asset-location'),
                        controller: _locationController,
                        textCapitalization: TextCapitalization.words,
                        decoration: const InputDecoration(
                          labelText: 'Location',
                        ),
                        validator: (value) =>
                            value == null || value.trim().isEmpty
                            ? 'Location is required'
                            : null,
                      ),
                      const SizedBox(height: 16),
                      DropdownButtonFormField<int>(
                        initialValue: _nodeId,
                        isExpanded: true,
                        decoration: const InputDecoration(
                          labelText: 'Protected sensor node',
                        ),
                        items: [
                          for (final sensor in mockSensorNodes)
                            DropdownMenuItem(
                              value: sensor.id,
                              child: Text(
                                '${sensor.nodeCode} - ${sensor.location}',
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                        ],
                        onChanged: (value) => setState(() => _nodeId = value!),
                      ),
                      const SizedBox(height: 16),
                      TextFormField(
                        key: const Key('asset-value'),
                        controller: _valueController,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: const InputDecoration(
                          labelText: 'Estimated value (RM)',
                          prefixText: 'RM ',
                        ),
                        validator: (value) {
                          final parsedValue = double.tryParse(value ?? '');
                          if (parsedValue == null || parsedValue < 0) {
                            return 'Estimated value must be zero or greater';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: 16),
                      DropdownButtonFormField<String>(
                        initialValue: _status,
                        isExpanded: true,
                        decoration: const InputDecoration(
                          labelText: 'Asset status',
                        ),
                        items: const [
                          DropdownMenuItem(value: 'OK', child: Text('OK')),
                          DropdownMenuItem(
                            value: 'High Risk',
                            child: Text('High Risk'),
                          ),
                          DropdownMenuItem(
                            value: 'Maintenance Due',
                            child: Text('Maintenance Due'),
                          ),
                        ],
                        onChanged: (value) => setState(() => _status = value!),
                      ),
                      const SizedBox(height: 20),
                      _SensorStatus(
                        nodeCode: node.nodeCode,
                        status: node.nodeStatus,
                      ),
                      const SizedBox(height: 24),
                      SizedBox(
                        height: 56,
                        width: double.infinity,
                        child: FilledButton.icon(
                          onPressed: _isSaving ? null : _save,
                          icon: const Icon(Icons.save_outlined),
                          label: Text(
                            _isSaving
                                ? 'Saving...'
                                : _isEditing
                                ? 'Save changes'
                                : 'Save asset',
                          ),
                        ),
                      ),
                      if (_isEditing) ...[
                        const SizedBox(height: 12),
                        SizedBox(
                          height: 56,
                          width: double.infinity,
                          child: OutlinedButton.icon(
                            style: OutlinedButton.styleFrom(
                              foregroundColor: AppColors.danger,
                            ),
                            onPressed: _isSaving ? null : _confirmDelete,
                            icon: const Icon(Icons.delete_outline),
                            label: const Text('Delete asset'),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;

    setState(() => _isSaving = true);
    final asset = AssetItem(
      id: widget.asset?.id ?? 0,
      nodeId: _nodeId,
      assetName: _nameController.text.trim(),
      assetType: _assetType,
      location: _locationController.text.trim(),
      estimatedValue: double.parse(_valueController.text),
      assetStatus: _status,
    );
    try {
      await widget.onSave(asset);
      if (mounted) Navigator.of(context).pop();
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  Future<void> _confirmDelete() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        icon: const Icon(Icons.warning_amber_rounded, color: AppColors.danger),
        title: const Text('Delete asset?'),
        content: Text(
          'Delete ${widget.asset!.assetName}? This cannot be undone.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.danger),
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Delete permanently'),
          ),
        ],
      ),
    );
    if (confirmed == true && mounted) {
      setState(() => _isSaving = true);
      try {
        await widget.onDelete(widget.asset!.id);
        if (mounted) Navigator.of(context).pop();
      } finally {
        if (mounted) setState(() => _isSaving = false);
      }
    }
  }
}

class _SensorStatus extends StatelessWidget {
  const _SensorStatus({required this.nodeCode, required this.status});

  final String nodeCode;
  final String status;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surfaceLow,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        children: [
          const Icon(Icons.sensors_outlined, color: AppColors.secondary),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Associated sensor',
                  style: Theme.of(context).textTheme.labelMedium,
                ),
                const SizedBox(height: 2),
                Text('$nodeCode - $status'),
              ],
            ),
          ),
          StatusBadge(
            label: status,
            severity: status == 'Active'
                ? StatusSeverity.success
                : StatusSeverity.warning,
          ),
        ],
      ),
    );
  }
}
