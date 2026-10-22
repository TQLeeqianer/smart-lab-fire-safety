import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/status_badge.dart';
import '../models/duty_roster.dart';
import '../services/duty_roster_service.dart';

class DutyRosterScreen extends StatefulWidget {
  const DutyRosterScreen({
    super.key,
    this.rosterService,
    this.onCall,
    this.now,
  });

  final DutyRosterService? rosterService;
  final Future<void> Function(String phoneNumber)? onCall;
  final DateTime Function()? now;

  @override
  State<DutyRosterScreen> createState() => _DutyRosterScreenState();
}

class _DutyRosterScreenState extends State<DutyRosterScreen> {
  late List<DutyRoster> _rosters;
  late final DutyRosterService _rosterService;
  String? _loadError;
  _RosterFilter _selectedFilter = _RosterFilter.today;

  List<DutyRoster> get _filteredRosters {
    final today = DateUtils.dateOnly(widget.now?.call() ?? DateTime.now());
    return switch (_selectedFilter) {
      _RosterFilter.all => _rosters,
      _RosterFilter.today =>
        _rosters
            .where((roster) => DateUtils.isSameDay(roster.shiftDate, today))
            .toList(),
      _RosterFilter.upcoming =>
        _rosters.where((roster) => roster.shiftDate.isAfter(today)).toList(),
    };
  }

  @override
  void initState() {
    super.initState();
    _rosters = const [];
    _rosterService = widget.rosterService ?? LaravelDutyRosterService();
    _loadRosters();
  }

  Future<void> _loadRosters() async {
    try {
      final rosters = await _rosterService.fetchRosters();
      if (mounted) setState(() => _rosters = rosters);
    } on DutyRosterException catch (error) {
      if (mounted) setState(() => _loadError = error.message);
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
            'Duty Roster',
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          const SizedBox(height: 6),
          Text(
            'Today, ${DateFormat('d MMM').format(widget.now?.call() ?? DateTime.now())} - Safety Operations',
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 24),
          _RosterFilters(
            selected: _selectedFilter,
            onSelected: (filter) => setState(() => _selectedFilter = filter),
          ),
          const SizedBox(height: 32),
          if (_loadError != null) ...[
            Text(_loadError!, style: TextStyle(color: AppColors.danger)),
            const SizedBox(height: 12),
          ],
          if (_filteredRosters.isEmpty && _loadError == null)
            const _EmptyRoster()
          else
            ..._filteredRosters.map(
              (roster) => Padding(
                padding: const EdgeInsets.only(bottom: 18),
                child: _RosterCard(roster: roster, onCall: _callPersonnel),
              ),
            ),
        ],
      ),
    );
  }

  Future<void> _callPersonnel(String phoneNumber) async {
    if (widget.onCall != null) {
      await widget.onCall!(phoneNumber);
      return;
    }
    final opened = await launchUrl(Uri(scheme: 'tel', path: phoneNumber));
    if (!opened && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('No calling app is available on this device.'),
        ),
      );
    }
  }
}

class _RosterCard extends StatelessWidget {
  const _RosterCard({required this.roster, required this.onCall});
  final DutyRoster roster;
  final Future<void> Function(String phoneNumber) onCall;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 54,
                height: 54,
                decoration: BoxDecoration(
                  color: AppColors.primary,
                  borderRadius: BorderRadius.circular(15),
                ),
                child: Center(
                  child: Text(
                    roster.startTime,
                    style: TextStyle(
                      color: AppColors.onPrimary,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Text(
                  _shiftName(roster.startTime),
                  style: Theme.of(
                    context,
                  ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                ),
              ),
              StatusBadge(
                label: roster.rosterStatus,
                severity: roster.rosterStatus == 'Active'
                    ? StatusSeverity.success
                    : StatusSeverity.warning,
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            DateFormat('EEE, d MMM yyyy').format(roster.shiftDate),
            style: Theme.of(
              context,
            ).textTheme.bodyLarge?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 4),
          Text(
            '${roster.startTime} - ${roster.endTime}',
            style: Theme.of(
              context,
            ).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted),
          ),
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppColors.surfaceLow,
              borderRadius: BorderRadius.circular(14),
            ),
            child: Row(
              children: [
                CircleAvatar(
                  backgroundColor: AppColors.secondarySoft,
                  child: Icon(Icons.person_outline, color: AppColors.primary),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        roster.fullName,
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      Text(
                        [
                              if (roster.jobTitle.isNotEmpty) roster.jobTitle,
                              if (roster.department.isNotEmpty)
                                roster.department,
                            ].join(' · ').isEmpty
                            ? 'Assigned duty personnel'
                            : [
                                if (roster.jobTitle.isNotEmpty) roster.jobTitle,
                                if (roster.department.isNotEmpty)
                                  roster.department,
                              ].join(' · '),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  tooltip: 'Call ${roster.fullName}',
                  onPressed: roster.phoneNumber.isEmpty
                      ? null
                      : () => onCall(roster.phoneNumber),
                  icon: const Icon(Icons.phone_outlined),
                  color: AppColors.primary,
                ),
              ],
            ),
          ),
        ],
      ),
    ),
  );

  String _shiftName(String startTime) {
    final hour = int.tryParse(startTime.split(':').first) ?? 0;
    if (hour < 12) return 'Morning Patrol';
    if (hour < 20) return 'Evening Watch';
    return 'Night Shift';
  }
}

enum _RosterFilter { all, today, upcoming }

class _RosterFilters extends StatelessWidget {
  const _RosterFilters({required this.selected, required this.onSelected});

  final _RosterFilter selected;
  final ValueChanged<_RosterFilter> onSelected;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: double.infinity,
    child: SegmentedButton<_RosterFilter>(
      showSelectedIcon: false,
      segments: const [
        ButtonSegment(value: _RosterFilter.all, label: Text('All Shifts')),
        ButtonSegment(value: _RosterFilter.today, label: Text('Today')),
        ButtonSegment(value: _RosterFilter.upcoming, label: Text('Upcoming')),
      ],
      selected: {selected},
      onSelectionChanged: (value) => onSelected(value.first),
    ),
  );
}

class _EmptyRoster extends StatelessWidget {
  const _EmptyRoster();

  @override
  Widget build(BuildContext context) => const Padding(
    padding: EdgeInsets.symmetric(vertical: 56),
    child: Center(child: Text('No shifts are scheduled yet.')),
  );
}
