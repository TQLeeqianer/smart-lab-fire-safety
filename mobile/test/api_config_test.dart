import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_config.dart';

void main() {
  test('creates API clients with a bounded connection timeout', () {
    final client = ApiConfig.createClient();

    expect(client.options.connectTimeout, const Duration(seconds: 8));
    expect(client.options.receiveTimeout, const Duration(seconds: 12));
  });
}
