import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:smartic/models/prediction_models.dart';
import 'package:smartic/redesigned_mobile_flow.dart';
import 'package:smartic/services/land_service.dart';
import 'package:smartic/services/live_sensor_service.dart';
import 'package:smartic/services/sensor_service.dart';
import 'package:smartic/ui/smartic_theme.dart';
import 'package:smartic/ui/soil_kit.dart';

SensorData reading({double n = 41, double ec = 117, double time = 1000}) => SensorData(
    n: n, p: 52, k: 63, temperature: 28, humidity: 60, pH: 6, ec: ec, latitude: -5, longitude: 105,
    altitude: 120, satellites: 5, timestamp: time, mqttStatus: 'LIVE');

Map<String, dynamic> row(double n, String time, {String source = 'account', String? username, int? land}) => {
      'source': source, 'account_username': username, 'created_at': time, 'nitrogen': n, 'phosphorus': 2,
      'land_id': land, 'land_name': land == null ? null : 'Lahan$land',
      'potassium': 3, 'temperature': 28, 'humidity': 60, 'ph': 6, 'ec': 100,
    };

class FakeSensor extends SensorService {
  List<Map<String, dynamic>> rows;
  SensorData? latest;
  bool saveOk = true;
  final saved = <SensorData>[];
  final savedLand = <int?>[];
  FakeSensor([this.rows = const []]);

  @override
  Future<List<Map<String, dynamic>>> fetchSensorHistory() async => rows;
  @override
  Future<SensorData?> fetchLatestSensorData() async => latest;
  @override
  Future<bool> saveReading(SensorData data, {int? landId}) async {
    if (!saveOk) return false;
    saved.add(data);
    savedLand.add(landId);
    rows = [row(data.n, DateTime.now().toIso8601String()), ...rows];
    return true;
  }
}

class FakeLand extends LandService {
  final List<Land> lands;
  FakeLand(this.lands);
  @override
  Future<List<Land>> load() async => lands;
}

class FakeLive extends LiveSensorService {
  final controller = StreamController<LiveReading>.broadcast();
  @override
  Stream<LiveReading> get readings => controller.stream;
  @override
  void start() {}
  void send(SensorData d) =>
      controller.add(LiveReading(data: d, receivedAt: DateTime.now(), npkOk: true, cwtOk: true, fastMode: false));
}

class FakePrediction extends PredictionService {
  Map<String, double>? input;
  @override
  Future<PredictionResult?> predict(Map<String, double> sensorData) async {
    input = sensorData;
    return PredictionResult.fromJson({
      'prediction': 'semangka', 'confidence': 50.0, 'altitude': 120.0,
      'top_crops': [{'crop': 'semangka', 'probability': 50.0}],
    });
  }
}

void main() {
  late FakeLive live;
  late FakePrediction prediction;

  Future<void> settle(WidgetTester t) async {
    await t.pump();
    await t.pump(const Duration(seconds: 2));
  }

  Future<void> open(WidgetTester t, FakeSensor sensor, {Size size = const Size(600, 2400), List<Land> lands = const []}) async {
    SAFonts.enabled = false;
    SharedPreferences.setMockInitialValues({});
    t.view.physicalSize = size;
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    live = FakeLive();
    prediction = FakePrediction();
    await t.pumpWidget(MaterialApp(home: FlowHome(sensorService: sensor, liveService: live, predictionService: prediction, landService: FakeLand(lands))));
    await settle(t);
  }

  Future<void> openLandSheet(WidgetTester t) async {
    final pill = find.ancestor(of: find.byIcon(Icons.expand_more_rounded), matching: find.byType(Pressable));
    t.widget<Pressable>(pill).onTap();
    await settle(t);
  }

  bool enabled(WidgetTester t, String label) =>
      t.widget<FilledButton>(find.widgetWithText(FilledButton, label)).onPressed != null;

  testWidgets('akun baru: semua 0, data lama alat tidak ikut tampil', (t) async {
    final sensor = FakeSensor()..latest = reading(n: 77);
    await open(t, sensor);
    await t.pump(const Duration(seconds: 6));
    await settle(t);
    expect(find.text('Belum ada pembacaan'), findsOneWidget);
    expect(find.text('77'), findsNothing);
    expect(find.text('Tidak bisa direkomendasikan'), findsNothing);
    expect(enabled(t, 'Analisis Tanah'), isFalse);
    expect(sensor.saved, isEmpty);
  });

  testWidgets('akun lama: tampil pengukuran terakhir miliknya saja', (t) async {
    await open(t, FakeSensor([
      row(99, '2026-12-20T09:00:00Z', source: 'device'),
      row(88, '2026-12-20T08:00:00Z', username: 'orang_lain'),
      row(11, '2026-12-18T08:00:00Z'),
      row(22, '2026-12-19T08:00:00Z'),
    ]));
    expect(find.text('22'), findsOneWidget);
    for (final x in ['99', '88', '11']) {
      expect(find.text(x), findsNothing);
    }
  });

  testWidgets('data alat tampil otomatis dan tiap data valid tersimpan ke akun', (t) async {
    final sensor = FakeSensor();
    await open(t, sensor);
    live.send(reading(ec: 0));
    await settle(t);
    expect(sensor.saved, isEmpty);
    live.send(reading());
    await settle(t);
    expect(find.text('41'), findsOneWidget);
    for (var i = 0; i < 4; i++) {
      live.send(reading(n: 42));
      await t.pump(const Duration(seconds: 5));
    }
    await settle(t);
    expect(find.text('42'), findsOneWidget);
    expect(sensor.saved.length, 5);
  });

  testWidgets('tanpa live: data baru dari server tetap tampil', (t) async {
    final sensor = FakeSensor()..latest = reading(n: 77, time: 1000);
    await open(t, sensor);
    sensor.latest = reading(n: 78, time: 1005);
    await t.pump(const Duration(seconds: 6));
    await settle(t);
    expect(find.text('78'), findsOneWidget);
    expect(sensor.saved.single.n, 78);
  });

  testWidgets('Analisis ulang kembali ke tampilan awal', (t) async {
    await open(t, FakeSensor([row(22, '2026-12-19T08:00:00Z')]));
    await t.tap(find.text('Analisis Tanah'));
    await settle(t);
    await settle(t);
    expect(prediction.input!['N'], 22);
    expect(find.text('50%'), findsWidgets);
    expect(find.textContaining('Sesuai'), findsNothing);
    await t.tap(find.byIcon(Icons.arrow_back_rounded));
    await settle(t);
    expect(find.text('Semangka'), findsOneWidget);
    expect(find.textContaining('Sesuai'), findsNothing);
    await t.tap(find.text('Analisis ulang'));
    await settle(t);
    expect(find.text('Semangka'), findsNothing);
    expect(enabled(t, 'Analisis Tanah'), isTrue);
  });

  testWidgets('Riwayat dipisah: rekomendasi dan pengukuran', (t) async {
    await open(t, FakeSensor([row(22, DateTime.now().toIso8601String())]));
    await t.tap(find.text('Analisis Tanah'));
    await settle(t);
    await settle(t);
    await t.tap(find.byIcon(Icons.arrow_back_rounded));
    await settle(t);
    await t.tap(find.byIcon(Icons.history_rounded).last);
    await settle(t);
    expect(find.text('Riwayat Rekomendasi'), findsOneWidget);
    expect(find.text('Riwayat Pengukuran'), findsOneWidget);

    await t.tap(find.text('Riwayat Rekomendasi'));
    await settle(t);
    expect(find.text('Hari ini'), findsOneWidget);
    expect(find.text('Semangka'), findsOneWidget);
    await t.tap(find.text('7 hari'));
    await settle(t);
    expect(find.text('Semangka'), findsOneWidget);

    await t.tap(find.byTooltip('Kembali'));
    await settle(t);
    await t.tap(find.text('Riwayat Pengukuran'));
    await settle(t);
    expect(find.textContaining('N 22'), findsOneWidget);
  });

  testWidgets('Lahan: pengukuran dicatat ke lahan aktif dan riwayat bisa difilter per lahan', (t) async {
    final now = DateTime.now().toIso8601String();
    final sensor = FakeSensor([row(11, now, land: 1), row(22, now, land: 2)]);
    await open(t, sensor, lands: const [Land(1, 'Lahan1'), Land(2, 'Lahan2')]);
    expect(find.text('Lahan: Lahan1'), findsOneWidget);

    live.send(reading(n: 33));
    await settle(t);
    expect(sensor.savedLand.last, 1);

    await t.tap(find.byIcon(Icons.history_rounded).last);
    await settle(t);
    await t.tap(find.text('Riwayat Pengukuran'));
    await settle(t);
    expect(find.text('Semua lahan'), findsOneWidget);
    expect(find.textContaining('N 11'), findsOneWidget);
    expect(find.textContaining('N 22'), findsOneWidget);

    await t.tap(find.widgetWithText(ChoiceChip, 'Lahan2'));
    await settle(t);
    expect(find.textContaining('N 11'), findsNothing);
    expect(find.textContaining('N 22'), findsOneWidget);
  });

  testWidgets('Home menampilkan pengukuran terakhir lahan yang dipilih', (t) async {
    final now = DateTime.now();
    final sensor = FakeSensor([
      row(11, now.toIso8601String(), land: 1),
      row(22, now.subtract(const Duration(hours: 1)).toIso8601String(), land: 2),
    ]);
    await open(t, sensor, lands: const [Land(1, 'Lahan1'), Land(2, 'Lahan2'), Land(3, 'Lahan3')]);
    expect(find.text('11'), findsOneWidget);

    await openLandSheet(t);
    await t.tap(find.text('Lahan2'));
    await settle(t);
    expect(find.text('Lahan: Lahan2'), findsOneWidget);
    expect(find.text('22'), findsOneWidget);
    expect(find.text('11'), findsNothing);

    await openLandSheet(t);
    await t.tap(find.text('Lahan3'));
    await settle(t);
    expect(find.text('Belum ada pembacaan'), findsOneWidget);
  });
}
