import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../../sensors/models/sensor_node.dart';
import '../models/sensor_reading.dart';

class DashboardData {
  const DashboardData({
    required this.openAlerts,
    required this.nodes,
    required this.latestReadings,
  });
  final int openAlerts;
  final List<SensorNode> nodes;
  final List<SensorReading> latestReadings;
}

abstract class MonitoringService {
  Future<DashboardData> fetchDashboard();
}

class LaravelMonitoringService implements MonitoringService {
  LaravelMonitoringService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? Dio(BaseOptions(baseUrl: ApiConfig.baseUrl)),
      _storage = storage ?? const FlutterSecureStorage();
  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<DashboardData> fetchDashboard() async {
    final token = await _storage.read(key: 'auth_token');
    final response = await _dio.get<Map<String, dynamic>>(
      '/dashboard',
      options: Options(headers: {'Authorization': 'Bearer $token'}),
    );
    final data = response.data!;
    final nodes = (data['nodes'] as List<dynamic>)
        .map((item) => SensorNode.fromJson(item as Map<String, dynamic>))
        .toList();
    final readings = (data['nodes'] as List<dynamic>)
        .map((item) => item as Map<String, dynamic>)
        .where((item) => item['latest_reading'] != null)
        .map(
          (item) => SensorReading.fromJson(
            item['latest_reading'] as Map<String, dynamic>,
          ),
        )
        .toList();
    return DashboardData(
      openAlerts:
          (data['metrics'] as Map<String, dynamic>)['open_alerts'] as int,
      nodes: nodes,
      latestReadings: readings,
    );
  }
}
