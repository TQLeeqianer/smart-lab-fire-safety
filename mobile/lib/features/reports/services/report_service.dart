import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../../dashboard/models/sensor_reading.dart';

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
  Future<List<SensorReading>> fetchReadings({int? nodeId});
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

  @override
  Future<List<SensorReading>> fetchReadings({int? nodeId}) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/sensor-readings',
        queryParameters: nodeId == null ? null : {'node_id': nodeId},
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => SensorReading.fromJson(item as Map<String, dynamic>))
          .toList();
    } on DioException catch (_) {
      throw const ReportException('Unable to load sensor readings.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const ReportException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
