import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/time/operational_time.dart';

void main() {
  test('UTC instants are converted to Malaysia operational time', () {
    final result = OperationalTime.parse('2026-08-11T16:30:00.000Z');

    expect(result, DateTime(2026, 8, 12, 0, 30));
  });

  test('offset instants are normalized before Malaysia conversion', () {
    final result = OperationalTime.parse('2026-08-11T18:30:00.000+02:00');

    expect(result, DateTime(2026, 8, 12, 0, 30));
  });
}
