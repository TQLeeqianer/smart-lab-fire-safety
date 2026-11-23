import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/ios_components.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/sensor_node.dart';

class ThresholdConfigurationScreen extends StatefulWidget {
  const ThresholdConfigurationScreen({
    super.key,
    required this.node,
    required this.onSave,
  });

  final SensorNode node;
  final Future<SensorNode> Function(SensorNode node) onSave;

  @override
  State<ThresholdConfigurationScreen> createState() =>
      _ThresholdConfigurationScreenState();
}

class _ThresholdConfigurationScreenState
    extends State<ThresholdConfigurationScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _temperatureController;
  late final TextEditingController _smokeController;
  late bool _flameEnabled;
  late String _nodeStatus;
  bool _isSaving = false;

  @override
  void initState() {
    super.initState();
    _temperatureController = TextEditingController(
      text: widget.node.temperatureThreshold.toStringAsFixed(0),
    );
    _smokeController = TextEditingController(
      text: widget.node.smokeThreshold.toString(),
    );
    _flameEnabled = widget.node.flameThreshold;
    _nodeStatus = widget.node.nodeStatus;
  }

  @override
  void dispose() {
    _temperatureController.dispose();
    _smokeController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Sensor settings')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 18, 16, 32),
          children: [
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.surface,
                borderRadius: BorderRadius.circular(14),
              ),
              child: Row(
                children: [
                  IosIconTile(
                    icon: Icons.location_on_outlined,
                    color: AppColors.primary,
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          widget.node.nodeCode,
                          style: Theme.of(context).textTheme.titleMedium,
                        ),
                        Text(
                          widget.node.location,
                          style: Theme.of(context).textTheme.bodyMedium,
                        ),
                      ],
                    ),
                  ),
                  StatusBadge(
                    label: _nodeStatus,
                    severity: _nodeStatus == 'Active'
                        ? StatusSeverity.success
                        : StatusSeverity.warning,
                  ),
                ],
              ),
            ),
            const SizedBox(height: 20),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Alarm Thresholds',
                      style: Theme.of(context).textTheme.headlineSmall,
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Set the operating limits for this sensor node. Values outside these limits will create an alert.',
                      style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                        color: AppColors.textMuted,
                      ),
                    ),
                    const SizedBox(height: 20),
                    _ThresholdSection(
                      icon: Icons.thermostat,
                      title: 'Temperature',
                      child: TextFormField(
                        key: const Key('temperature-threshold'),
                        controller: _temperatureController,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: const InputDecoration(
                          labelText: 'High alert (C)',
                        ),
                        validator: (value) {
                          final threshold = double.tryParse(value ?? '');
                          if (threshold == null || threshold <= 0) {
                            return 'Temperature threshold must be above 0';
                          }
                          return null;
                        },
                      ),
                    ),
                    const SizedBox(height: 16),
                    _ThresholdSection(
                      icon: Icons.cloud_outlined,
                      title: 'Smoke and particulates',
                      child: TextFormField(
                        key: const Key('smoke-threshold'),
                        controller: _smokeController,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'Smoke threshold (ppm)',
                        ),
                        validator: (value) {
                          final threshold = int.tryParse(value ?? '');
                          if (threshold == null || threshold < 0) {
                            return 'Smoke threshold must be zero or greater';
                          }
                          return null;
                        },
                      ),
                    ),
                    const SizedBox(height: 16),
                    _ThresholdSection(
                      icon: Icons.local_fire_department_outlined,
                      title: 'Flame detection',
                      child: SwitchListTile.adaptive(
                        contentPadding: EdgeInsets.zero,
                        title: const Text('Enable flame detection'),
                        value: _flameEnabled,
                        onChanged: (value) =>
                            setState(() => _flameEnabled = value),
                      ),
                    ),
                    const SizedBox(height: 16),
                    DropdownButtonFormField<String>(
                      initialValue: _nodeStatus,
                      isExpanded: true,
                      borderRadius: BorderRadius.circular(14),
                      icon: const Icon(Icons.keyboard_arrow_down_rounded),
                      decoration: const InputDecoration(
                        labelText: 'Sensor status',
                      ),
                      items: const [
                        DropdownMenuItem(
                          value: 'Active',
                          child: Text('Active'),
                        ),
                        DropdownMenuItem(
                          value: 'Warning',
                          child: Text('Warning'),
                        ),
                        DropdownMenuItem(
                          value: 'Inactive',
                          child: Text('Inactive'),
                        ),
                      ],
                      onChanged: (value) =>
                          setState(() => _nodeStatus = value!),
                    ),
                    const SizedBox(height: 24),
                    SizedBox(
                      height: 56,
                      width: double.infinity,
                      child: FilledButton.icon(
                        onPressed: _isSaving ? null : _save,
                        icon: const Icon(Icons.save_outlined),
                        label: Text(
                          _isSaving ? 'Saving...' : 'Save thresholds',
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;

    setState(() => _isSaving = true);
    final node = SensorNode(
      id: widget.node.id,
      nodeCode: widget.node.nodeCode,
      location: widget.node.location,
      smokeThreshold: int.parse(_smokeController.text),
      temperatureThreshold: double.parse(_temperatureController.text),
      flameThreshold: _flameEnabled,
      nodeStatus: _nodeStatus,
    );
    try {
      await widget.onSave(node);
      if (mounted) Navigator.of(context).pop();
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Unable to save sensor thresholds.')),
        );
      }
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }
}

class _ThresholdSection extends StatelessWidget {
  const _ThresholdSection({
    required this.icon,
    required this.title,
    required this.child,
  });

  final IconData icon;
  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(14),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                IosIconTile(icon: icon, color: AppColors.primary),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    title,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 14),
            child,
          ],
        ),
      ),
    );
  }
}
