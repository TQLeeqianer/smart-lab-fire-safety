import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_blue_plus/flutter_blue_plus.dart';
import 'package:geolocator/geolocator.dart' as geo;

import '../models/emergency_alarm.dart';

/// Where the phone is: GPS, and which lab's sensor it hears over Bluetooth. Either may be missing.
class Position {
  const Position({
    this.latitude,
    this.longitude,
    this.accuracy,
    this.heardAreaId,
    this.listened = false,
  });

  final double? latitude;
  final double? longitude;
  final int? accuracy;

  /// The lab whose beacon is loudest; null with [listened] means the phone heard no lab at all.
  final int? heardAreaId;
  final bool listened;

  Map<String, dynamic> toJson() => {
    if (latitude != null) 'latitude': latitude,
    if (longitude != null) 'longitude': longitude,
    if (accuracy != null) 'accuracy_m': accuracy,
    if (listened) 'heard_area_id': heardAreaId,
  };
}

/// Reads GPS and listens a few seconds for the lab beacons. Never throws: a phone without permission or
/// Bluetooth simply sends less.
class LocationProbe {
  const LocationProbe();

  static const _scanTime = Duration(seconds: 4);

  /// Beacons weaker than this are a lab further down the corridor, not the one the phone is in.
  static const _nearRssi = -85;

  Future<Position> read(List<Beacon> beacons) async {
    if (kIsWeb) return const Position();
    final results = await Future.wait([_gps(), _beacon(beacons)]);
    final gps = results[0] as geo.Position?;
    final heard = results[1] as (bool, int?);
    return Position(
      latitude: gps?.latitude,
      longitude: gps?.longitude,
      accuracy: gps?.accuracy.round(),
      listened: heard.$1,
      heardAreaId: heard.$2,
    );
  }

  Future<geo.Position?> _gps() async {
    try {
      if (!await geo.Geolocator.isLocationServiceEnabled()) return null;
      var permission = await geo.Geolocator.checkPermission();
      if (permission == geo.LocationPermission.denied) {
        permission = await geo.Geolocator.requestPermission();
      }
      if (permission == geo.LocationPermission.denied ||
          permission == geo.LocationPermission.deniedForever) {
        return null;
      }
      return await geo.Geolocator.getCurrentPosition(
        locationSettings: const geo.LocationSettings(
          accuracy: geo.LocationAccuracy.high,
          timeLimit: Duration(seconds: 6),
        ),
      );
    } catch (_) {
      return geo.Geolocator.getLastKnownPosition().catchError((_) => null);
    }
  }

  /// (listened, area id of the loudest lab beacon).
  Future<(bool, int?)> _beacon(List<Beacon> beacons) async {
    if (beacons.isEmpty) return (false, null);
    try {
      if (!await FlutterBluePlus.isSupported) return (false, null);
      if (FlutterBluePlus.adapterStateNow != BluetoothAdapterState.on) {
        return (false, null);
      }
      final codes = {for (final beacon in beacons) beacon.code: beacon.areaId};
      int? best;
      var bestRssi = -999;
      final subscription = FlutterBluePlus.onScanResults.listen((results) {
        for (final result in results) {
          final name = result.advertisementData.advName.isNotEmpty
              ? result.advertisementData.advName
              : result.device.platformName;
          final area = codes[name];
          if (area != null && result.rssi > bestRssi) {
            bestRssi = result.rssi;
            best = area;
          }
        }
      });
      await FlutterBluePlus.startScan(timeout: _scanTime);
      await FlutterBluePlus.isScanning.where((scanning) => !scanning).first;
      await subscription.cancel();
      return (true, bestRssi >= _nearRssi ? best : null);
    } catch (_) {
      return (false, null);
    }
  }
}
