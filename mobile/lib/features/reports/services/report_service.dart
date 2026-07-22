import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:path_provider/path_provider.dart';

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

enum ReportExportFormat {
  pdf('/reports/export/pdf', 'smart-lab-summary.pdf'),
  excel('/reports/export/excel', 'smart-lab-readings.csv');

  const ReportExportFormat(this.path, this.fileName);
  final String path;
  final String fileName;
}

abstract class ReportService {
  Future<ReportSummary> fetchSummary();
  Future<List<SensorReading>> fetchReadings({int? nodeId});
  Future<String> downloadExport(ReportExportFormat format);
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

  @override
  Future<String> downloadExport(ReportExportFormat format) async {
    try {
      final response = await _dio.get<List<int>>(
        format.path,
        options: (await _authenticatedOptions()).copyWith(
          responseType: ResponseType.bytes,
        ),
      );
      final bytes = response.data;
      if (bytes == null) throw const ReportException('Export file is empty.');
      final directory = await getApplicationDocumentsDirectory();
      final file = File('${directory.path}/${format.fileName}');
      await file.writeAsBytes(bytes, flush: true);
      return file.path;
    } on DioException catch (_) {
      throw const ReportException('Unable to download this report.');
    } on FileSystemException catch (_) {
      throw const ReportException('Unable to save this report on the device.');
    }
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const ReportException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
