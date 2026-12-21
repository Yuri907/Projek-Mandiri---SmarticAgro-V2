import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../constants/app_constants.dart';
import '../models/prediction_models.dart';

/// Satu hasil rekomendasi beserta pengukuran yang menjadi dasarnya.
class RecommendationRecord {
  final DateTime time;
  final PredictionResult result;
  final SensorData basis;
  final int? landId;
  final String? landName;

  RecommendationRecord({required this.time, required this.result, required this.basis, this.landId, this.landName});

  Map<String, dynamic> toJson() => {
        'time': time.toIso8601String(),
        'prediction': result.crop,
        'confidence': result.confidence,
        'top_crops': [for (final c in result.topCrops) {'crop': c.crop, 'probability': c.probability}],
        'basis': basis.toJson(),
        if (landId != null) 'land_id': landId,
        if (landName != null) 'land_name': landName,
      };

  factory RecommendationRecord.fromJson(Map<String, dynamic> j) => RecommendationRecord(
        time: DateTime.parse(j['time']).toLocal(),
        result: PredictionResult.fromJson(j),
        basis: SensorData.fromJson(Map<String, dynamic>.from(j['basis'])),
        landId: (j['land_id'] as num?)?.toInt(),
        landName: j['land_name'] as String?,
      );
}

/// Riwayat rekomendasi disimpan di server per akun.
/// Salinan di perangkat dipakai hanya saat server tidak bisa dihubungi.
class RecommendationHistoryService {
  static const _max = 200;
  static const _timeout = Duration(seconds: 10);

  String _key(Object? userId) => 'recommendation_history_${userId ?? 'guest'}';
  Uri get _url => Uri.parse('${AppConstants.baseUrl}/api/prediction/history');

  Future<Map<String, String>?> _headers() async {
    final token = (await SharedPreferences.getInstance()).getString('token');
    if (token == null || token.isEmpty) return null;
    return {'Content-Type': 'application/json', 'Authorization': 'Bearer $token'};
  }

  Future<List<RecommendationRecord>> load(Object? userId) async {
    try {
      final headers = await _headers();
      if (headers != null) {
        final res = await http.get(_url, headers: headers).timeout(_timeout);
        if (res.statusCode == 200) {
          final rows = (jsonDecode(res.body)['data'] as List?) ?? [];
          final list = [for (final x in rows) RecommendationRecord.fromJson(Map<String, dynamic>.from(x))];
          await _saveLocal(userId, list);
          return list;
        }
      }
    } catch (_) {}
    return _loadLocal(userId);
  }

  /// Menyimpan satu hasil (terbaru di depan) dan mengembalikan daftar baru.
  Future<List<RecommendationRecord>> add(Object? userId, RecommendationRecord r) async {
    try {
      final headers = await _headers();
      if (headers != null) {
        await http.post(_url, headers: headers, body: jsonEncode(r.toJson())).timeout(_timeout);
      }
    } catch (_) {}
    final list = [r, ...await _loadLocal(userId)].take(_max).toList();
    await _saveLocal(userId, list);
    return list;
  }

  Future<List<RecommendationRecord>> _loadLocal(Object? userId) async {
    try {
      final raw = (await SharedPreferences.getInstance()).getString(_key(userId));
      if (raw == null) return [];
      return [for (final x in jsonDecode(raw) as List) RecommendationRecord.fromJson(Map<String, dynamic>.from(x))];
    } catch (_) {
      return [];
    }
  }

  Future<void> _saveLocal(Object? userId, List<RecommendationRecord> list) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_key(userId), jsonEncode([for (final x in list) x.toJson()]));
  }
}
