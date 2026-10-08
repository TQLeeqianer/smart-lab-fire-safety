class OperationalTime {
  static const Duration malaysiaOffset = Duration(hours: 8);

  static DateTime parse(String value) {
    final utc = DateTime.parse(value).toUtc().add(malaysiaOffset);

    return DateTime(
      utc.year,
      utc.month,
      utc.day,
      utc.hour,
      utc.minute,
      utc.second,
      utc.millisecond,
      utc.microsecond,
    );
  }
}
