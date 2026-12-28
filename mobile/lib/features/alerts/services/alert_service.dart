import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_config.dart';
import '../models/alert_event.dart';
import '../models/incident_replay.dart';

class AlertException implements Exception {
  const AlertException(this.message);

  final String message;
}

class AlertPage {
  const AlertPage({
    required this.items,
    required this.total,
    required this.hasMore,
    this.nextCursor,
  });
  final List<AlertEvent> items;
  final int total;
  final bool hasMore;
  final String? nextCursor;
}

abstract class AlertService {
  Future<List<AlertEvent>> fetchAlerts();
  Future<AlertEvent> fetchAlert(int alertId);
  Future<IncidentReplay> fetchReplay(int alertId);
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks);
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks);
}

/// Closing an alert, for people allowed to (duty staff and administrators).
abstract class ResolvableAlertService {
  /// [resolutionType] is Resolved or False Alarm; [remarks] says how it ended.
  Future<AlertEvent> resolve(
    AlertEvent alert, {
    required String resolutionType,
    required String remarks,
  });
}

/// The AI call: a voice call with SafeLab AI about an alert, and "Call Bomba"
/// (SafeLab AI rings the fire brigade contact and reports the fire).
abstract class AlertCallService {
  Future<String> callLink(int alertId);
  Future<String> callBrigade(int alertId);
}

abstract class PaginatedAlertService {
  Future<AlertPage> fetchAlertPage({int page = 1, int perPage = 50});
}

abstract class CursorPaginatedAlertService {
  Future<AlertPage> fetchAlertCursor({String? cursor, int perPage = 20});
}

/// Only the alerts that are open now, for a lecturer's phone.
abstract class OpenAlertService {
  Future<List<AlertEvent>> fetchOpenAlerts();
}

class LaravelAlertService
    implements
        AlertService,
        AlertCallService,
        ResolvableAlertService,
        PaginatedAlertService,
        OpenAlertService,
        CursorPaginatedAlertService {
  LaravelAlertService({Dio? dio, FlutterSecureStorage? storage})
    : _dio = dio ?? ApiConfig.createClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final Dio _dio;
  final FlutterSecureStorage _storage;

  @override
  Future<List<AlertEvent>> fetchAlerts() async {
    return (await fetchAlertPage()).items;
  }

  @override
  Future<List<AlertEvent>> fetchOpenAlerts() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts',
        queryParameters: {'open': 1, 'per_page': 100},
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      return data
          .map((item) => AlertEvent.fromJson(item as Map<String, dynamic>))
          .where((alert) => alert.isOpen)
          .toList();
    } on DioException catch (_) {
      throw const AlertException('Unable to load alert events.');
    }
  }

  @override
  Future<AlertPage> fetchAlertPage({int page = 1, int perPage = 50}) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts',
        queryParameters: {'page': page, 'per_page': perPage},
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      final items = data
          .map((item) => AlertEvent.fromJson(item as Map<String, dynamic>))
          .toList();
      final meta = response.data?['meta'] as Map<String, dynamic>? ?? const {};
      return AlertPage(
        items: items,
        total: meta['total'] as int? ?? items.length,
        hasMore: meta['has_more'] as bool? ?? false,
      );
    } on DioException catch (_) {
      throw const AlertException('Unable to load alert events.');
    }
  }

  @override
  Future<AlertPage> fetchAlertCursor({String? cursor, int perPage = 20}) async {
    try {
      final queryParameters = <String, dynamic>{
        'pagination': 'cursor',
        'per_page': perPage,
        'cursor': cursor,
      }..removeWhere((_, value) => value == null);
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts',
        queryParameters: queryParameters,
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as List<dynamic>? ?? [];
      final items = data
          .map((item) => AlertEvent.fromJson(item as Map<String, dynamic>))
          .toList();
      final meta = response.data?['meta'] as Map<String, dynamic>? ?? const {};
      return AlertPage(
        items: items,
        total: items.length,
        hasMore: meta['has_more'] as bool? ?? false,
        nextCursor: meta['next_cursor'] as String?,
      );
    } on DioException catch (_) {
      throw const AlertException('Unable to load alert events.');
    }
  }

  @override
  Future<AlertEvent> fetchAlert(int alertId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts/$alertId',
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const AlertException('Invalid alert response.');
      return AlertEvent.fromJson(data);
    } on DioException catch (_) {
      throw const AlertException('Unable to load alert details.');
    }
  }

  @override
  Future<IncidentReplay> fetchReplay(int alertId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts/$alertId/replay',
        options: await _authenticatedOptions(),
      );
      final data = response.data?['data'] as Map<String, dynamic>?;
      if (data == null) throw const AlertException('Invalid replay response.');
      return IncidentReplay.fromJson(data);
    } on DioException catch (_) {
      throw const AlertException('Unable to load incident timeline.');
    }
  }

  @override
  Future<AlertEvent> acknowledge(AlertEvent alert, String remarks) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/alerts/${alert.id}/acknowledgements',
        data: {'remarks': remarks},
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const AlertException('Invalid alert response.');
      return AlertEvent.fromJson(data);
    } on DioException catch (_) {
      throw const AlertException('Unable to acknowledge this alert.');
    }
  }

  @override
  Future<AlertEvent> updateRemarks(AlertEvent alert, String remarks) async {
    try {
      final response = await _dio.patch<Map<String, dynamic>>(
        '/alerts/${alert.id}/remarks',
        data: {'remarks': remarks},
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const AlertException('Invalid alert response.');
      return AlertEvent.fromJson(data);
    } on DioException catch (_) {
      throw const AlertException('Unable to save incident remarks.');
    }
  }

  @override
  Future<AlertEvent> resolve(
    AlertEvent alert, {
    required String resolutionType,
    required String remarks,
  }) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/alerts/${alert.id}/resolve',
        data: {'resolution_type': resolutionType, 'remarks': remarks},
        options: await _authenticatedOptions(),
      );
      final data = response.data;
      if (data == null) throw const AlertException('Invalid alert response.');
      return AlertEvent.fromJson(data);
    } on DioException catch (error) {
      throw AlertException(_firstError(error) ?? 'Unable to close this alert.');
    }
  }

  @override
  Future<String> callLink(int alertId) async {
    try {
      final response = await _dio.get<Map<String, dynamic>>(
        '/alerts/$alertId/call-link',
        options: await _authenticatedOptions(),
      );
      final url = response.data?['url'];
      if (url is! String) throw const AlertException('Invalid call response.');
      return url;
    } on DioException catch (error) {
      throw AlertException(_firstError(error) ?? 'Unable to start the call.');
    }
  }

  @override
  Future<String> callBrigade(int alertId) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/alerts/$alertId/brigade-call',
        options: await _authenticatedOptions(),
      );
      return (response.data?['message'] as String?) ??
          'Calling the fire brigade contact.';
    } on DioException catch (error) {
      throw AlertException(
        _firstError(error) ?? 'Unable to call the fire brigade.',
      );
    }
  }

  /// The server's own reason, such as "An alert must be acknowledged before resolution."
  static String? _firstError(DioException error) {
    final data = error.response?.data;
    if (data is! Map) return null;
    final errors = data['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) return first.first.toString();
    }
    final message = data['message'];
    return message is String && message.isNotEmpty ? message : null;
  }

  Future<Options> _authenticatedOptions() async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null) throw const AlertException('Please log in again.');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }
}
