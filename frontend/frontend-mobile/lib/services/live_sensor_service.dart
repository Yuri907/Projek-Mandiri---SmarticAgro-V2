import 'dart:async';

import 'package:socket_io_client/socket_io_client.dart' as io;

import '../constants/app_constants.dart';
import '../models/prediction_models.dart';

/// Satu pembacaan real-time dari ESP32 (topik smarticagro/live/sensor).
/// Tidak disimpan di database; hanya untuk tampilan "LIVE" di Home.
class LiveReading {
  final SensorData data;
  final DateTime receivedAt;

  /// false = sensor NPK / CWT gagal dibaca pada siklus ini (nilai = baca terakhir).
  final bool npkOk;
  final bool cwtOk;

  /// ESP32 sedang mode cepat (tiap 2 detik) karena ada app yang terbuka.
  final bool fastMode;

  const LiveReading({
    required this.data,
    required this.receivedAt,
    required this.npkOk,
    required this.cwtOk,
    required this.fastMode,
  });

  bool get sensorsOk => npkOk && cwtOk;
}

/// Koneksi WebSocket ke backend untuk data sensor real-time.
///
/// Selama tersambung, app mengirim `live:start` tiap 30 detik supaya ESP32
/// membaca sensor tiap 2 detik. Begitu app ditutup, ESP32 kembali ke
/// 10 detik sendiri (setelah 60 detik tanpa permintaan).
class LiveSensorService {
  io.Socket? _socket;
  Timer? _keepLive;

  final _readings = StreamController<LiveReading>.broadcast();
  final _connection = StreamController<bool>.broadcast();

  Stream<LiveReading> get readings => _readings.stream;

  /// true = tersambung ke server, false = terputus.
  Stream<bool> get connection => _connection.stream;

  void start() {
    if (_socket != null) return;
    // Pakai origin saja: path seperti /backend akan dianggap namespace oleh
    // socket.io. Jalur /socket.io/ diteruskan nginx ke backend.
    final socket = io.io(
      Uri.parse(AppConstants.baseUrl).origin,
      io.OptionBuilder()
          .setTransports(['websocket'])
          .disableAutoConnect()
          .enableReconnection()
          .setReconnectionDelay(2000)
          .setReconnectionDelayMax(10000)
          .build(),
    );
    _socket = socket;

    socket.onConnect((_) {
      _connection.add(true);
      _requestLive();
      _keepLive?.cancel();
      _keepLive = Timer.periodic(const Duration(seconds: 30), (_) => _requestLive());
    });
    socket.onDisconnect((_) {
      _keepLive?.cancel();
      _connection.add(false);
    });
    socket.onConnectError((_) => _connection.add(false));
    socket.on('sensor-live', _onLive);
    socket.connect();
  }

  void _requestLive() => _socket?.emit('live:start');

  void _onLive(dynamic message) {
    if (message is! Map || message['data'] is! Map) return;
    final d = Map<String, dynamic>.from(message['data'] as Map);
    double n(String key) {
      final v = d[key];
      return v is num ? v.toDouble() : double.tryParse('$v') ?? 0;
    }

    final now = DateTime.now();
    _readings.add(LiveReading(
      receivedAt: now,
      npkOk: d['npk_ok'] != false,
      cwtOk: d['cwt_ok'] != false,
      fastMode: d['live_mode'] == true,
      data: SensorData(
        n: n('nitrogen'),
        p: n('phosphorus'),
        k: n('potassium'),
        temperature: n('soil_temperature'),
        humidity: n('soil_moisture'),
        pH: n('soil_ph'),
        ec: n('soil_ec'),
        latitude: n('latitude'),
        longitude: n('longitude'),
        altitude: n('altitude'),
        satellites: 0,
        timestamp: now.millisecondsSinceEpoch / 1000,
        mqttStatus: 'LIVE',
        airTemperature: d['air_temperature'] == null ? null : n('air_temperature'),
        airHumidity: d['air_humidity'] == null ? null : n('air_humidity'),
      ),
    ));
  }

  void stop() {
    _keepLive?.cancel();
    _keepLive = null;
    _socket?.dispose();
    _socket = null;
  }

  void dispose() {
    stop();
    _readings.close();
    _connection.close();
  }
}
