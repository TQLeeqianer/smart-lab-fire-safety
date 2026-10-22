import '../../../core/time/operational_time.dart';

/// The sheet one shift leaves for the next, made automatically when a rostered shift ends.
class ShiftHandover {
  const ShiftHandover({
    required this.id,
    required this.label,
    required this.complete,
    this.summary = const {},
    this.notes,
    this.notesBy,
    this.notesAt,
  });

  final int id;
  final String label;

  /// False while the shift is still running: the sheet covers it so far.
  final bool complete;
  final Map<String, dynamic> summary;
  final String? notes;
  final String? notesBy;
  final DateTime? notesAt;

  Map<String, dynamic> get counts =>
      summary['counts'] as Map<String, dynamic>? ?? const {};

  List<Map<String, dynamic>> list(String key) =>
      (summary[key] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .toList();

  Map<String, dynamic>? get next => summary['next'] as Map<String, dynamic>?;

  factory ShiftHandover.fromJson(Map<String, dynamic> json) => ShiftHandover(
    id: json['id'] as int,
    label: json['label'] as String? ?? '',
    complete: json['complete'] as bool? ?? false,
    summary: json['summary'] as Map<String, dynamic>? ?? const {},
    notes: json['notes'] as String?,
    notesBy: json['notes_by'] as String?,
    notesAt: json['notes_at'] == null
        ? null
        : OperationalTime.parse(json['notes_at'] as String),
  );
}
