import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('the release manifest allows network access', () {
    final manifest = File(
      'android/app/src/main/AndroidManifest.xml',
    ).readAsStringSync();

    expect(manifest, contains('android.permission.INTERNET'));
    expect(manifest, contains('android:label="Smart Lab Fire Safety"'));
  });

  test('the Android package identity is project-specific', () {
    final buildFile = File('android/app/build.gradle.kts').readAsStringSync();
    final activity = File(
      'android/app/src/main/kotlin/com/smartlab/firesafety/MainActivity.kt',
    ).readAsStringSync();

    expect(buildFile, contains('namespace = "com.smartlab.firesafety"'));
    expect(buildFile, contains('applicationId = "com.smartlab.firesafety"'));
    expect(activity, contains('package com.smartlab.firesafety'));
  });
}
