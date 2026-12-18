import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import '../models/prediction_models.dart';
import '../constants/app_constants.dart';

class SensorService {
  Future<String> requestSensorSample() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('token');
    if (token == null || token.isEmpty) {
      throw Exception('Silakan login kembali untuk meminta pembacaan sensor.');
    }

    final response = await http
        .post(
          Uri.parse('${AppConstants.baseUrl}/api/sensor/request'),
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer $token',
          },
        )
        .timeout(const Duration(seconds: 10));
    final decoded = jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode != 202 || decoded['status'] != 'success') {
      throw Exception(decoded['message'] ?? 'Permintaan pembacaan sensor gagal.');
    }
    return decoded['message']?.toString() ?? 'Permintaan pembacaan sensor dikirim ke ESP32.';
  }

  Future<List<Map<String, dynamic>>> fetchSensorHistory() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('token');
    if (token == null || token.isEmpty) {
      throw Exception('Silakan login untuk melihat histori akun.');
    }

    final response = await http.get(
      Uri.parse('${AppConstants.baseUrl}/api/sensor/history'),
      headers: {'Authorization': 'Bearer $token'},
    ).timeout(const Duration(seconds: 10));
    final decoded = jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode < 200 || response.statusCode >= 300 || decoded['data'] is! List) {
      throw Exception(decoded['message'] ?? 'Gagal mengambil histori');
    }
    return (decoded['data'] as List)
        .map((item) {
          final row = Map<String, dynamic>.from(item as Map);
          row['created_at'] = _parseServerTime(row['created_at']?.toString()).toIso8601String();
          row['nitrogen'] = row['nitrogen'] ?? 0;
          row['phosphorus'] = row['phosphorus'] ?? 0;
          row['potassium'] = row['potassium'] ?? 0;
          row['ph'] = row['ph'] ?? 0;
          row['temperature'] = row['temperature'] ?? 0;
          row['humidity'] = row['humidity'] ?? 0;
          row['ec'] = row['ec'] ?? 0;
          row['latitude'] = row['latitude'] ?? 0;
          row['longitude'] = row['longitude'] ?? 0;
          return row;
        })
        .toList();
  }

  Future<void> saveAccountReading(SensorData reading) async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('token');
    if (token == null || token.isEmpty) {
      throw Exception('Silakan login kembali untuk menyimpan histori.');
    }

    final response = await http.post(
      Uri.parse('${AppConstants.baseUrl}/api/sensor/history'),
      headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $token',
      },
      body: jsonEncode({
        'N': reading.n,
        'P': reading.p,
        'K': reading.k,
        'temperature': reading.temperature,
        'humidity': reading.humidity,
        'pH': reading.pH,
        'ec': reading.ec,
        'lat': reading.latitude,
        'lon': reading.longitude,
        'alt': reading.altitude,
        'sat': reading.satellites,
      }),
    ).timeout(const Duration(seconds: 10));

    final decoded = jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode != 201 || decoded['status'] != 'success') {
      throw Exception(decoded['message'] ?? 'Gagal menyimpan histori sensor.');
    }
  }

  Future<SensorData?> fetchLatestSensorData() async {
    try {
      final response = await http
          .get(Uri.parse('${AppConstants.monitoringApiUrl}/overview'))
          .timeout(const Duration(seconds: 6));

      if (response.statusCode != 200) {
        throw Exception('HTTP ${response.statusCode}');
      }

      final jsonResponse = jsonDecode(response.body) as Map<String, dynamic>;

      if (jsonResponse['data'] is! Map || jsonResponse['data']['latest'] is! Map) {
        throw Exception('Invalid API response');
      }

      final overview = Map<String, dynamic>.from(jsonResponse['data'] as Map);
      if (overview['data_status'] != 'available') return null;
      final latest = Map<String, dynamic>.from(overview['latest'] as Map);
      final receivedAt = _parseServerTime(latest['received_at']?.toString());
      return SensorData.fromJson({
        'N': _number(latest['nitrogen']),
        'P': _number(latest['phosphorus']),
        'K': _number(latest['potassium']),
        'temperature': _number(latest['soil_temperature']),
        'humidity': _number(latest['soil_moisture']),
        'pH': _number(latest['soil_ph']),
        'ec': _number(latest['soil_ec']),
        'lat': _number(latest['latitude']),
        'lon': _number(latest['longitude']),
        'alt': _number(latest['altitude']),
        'sat': latest['gps_satellites'] ?? 0,
        'timestamp': receivedAt.millisecondsSinceEpoch / 1000,
        'status_mqtt': 'CONNECTED',
      });
    } catch (e) {
      print('Error fetching sensor data: $e');
      return null;
    }
  }

  double _number(dynamic value) => value is num ? value.toDouble() : double.tryParse('$value') ?? 0;

  DateTime _parseServerTime(String? value) {
    if (value == null) return DateTime.now();
    var normalized = value.replaceFirst(' ', 'T');
    normalized = normalized.replaceFirstMapped(RegExp(r'([+-]\d{2})$'), (m) => '${m[1]}:00');
    return DateTime.tryParse(normalized) ?? DateTime.now();
  }
}

class PredictionService {
  Future<PredictionResult?> predict(Map<String, double> sensorData) async {
    try {
      // Get auth token
      final prefs = await SharedPreferences.getInstance();
      final token = prefs.getString('token');

      if (token == null || token.isEmpty) {
        throw Exception('No auth token available');
      }

      final response = await http
          .post(
            Uri.parse(AppConstants.predictUrl),
            headers: {
              'Content-Type': 'application/json',
              'Authorization': 'Bearer $token',
            },
            body: jsonEncode(sensorData),
          )
          .timeout(const Duration(seconds: 10));

      if (response.statusCode != 200) {
        throw Exception('Prediction failed: HTTP ${response.statusCode}');
      }

      final jsonResponse = jsonDecode(response.body) as Map<String, dynamic>;

      if (jsonResponse['status'] != 'success' ||
          !jsonResponse.containsKey('data')) {
        throw Exception('Invalid prediction response');
      }

      final data = jsonResponse['data'] as Map<String, dynamic>;
      return PredictionResult.fromJson(data);
    } catch (e) {
      print('Error predicting: $e');
      return null;
    }
  }
}
