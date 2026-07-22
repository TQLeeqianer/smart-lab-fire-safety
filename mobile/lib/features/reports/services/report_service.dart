import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';

class ReportSummary {
  const ReportSummary({
    required this.totalAlerts,
    required this.openAlerts,
    required this.mostFrequentAlertType,
    required this.assetsAtRisk,
  });

  final int totalAlerts;
  final int openAlerts;
  final String? mostFrequentAlertType;
  final int assetsAtRisk;

  factory ReportSummary.fromJson(Map<String, dynamic> json) => ReportSummary(
    totalAlerts: json['total_alerts'] as int? ?? 0,
    openAlerts: json['open_alerts'] as int? ?? 0,
    mostFrequentAlertType: json['most_frequent_alert_type'] as String?,
    assetsAtRisk: json['assets_at_risk'] as int? ?? 0,
  );
}

class ReportException implements Exception {
  const ReportException(this.message);

  final String message;
}

abstract class ReportService {
  Future<ReportSummary> fetchSummary();
}

class LaravelReportService implements ReportService {
  LaravelReportService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<ReportSummary> fetchSummary() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/reports/summary',
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const ReportException('Invalid report summary.');
      return ReportSummary.fromJson(data);
    } on DioException catch (_) {
      throw const ReportException('Unable to load report summary.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const ReportException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
