import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../models/prediction_models.dart';

/// Satu hasil rekomendasi beserta pengukuran yang menjadi dasarnya.
class RecommendationRecord {
  final DateTime time;
  final PredictionResult result;
  final SensorData basis;

  RecommendationRecord({required this.time, required this.result, required this.basis});

  Map<String, dynamic> toJson() => {
        'time': time.toIso8601String(),
        'prediction': result.crop,
        'confidence': result.confidence,
        'top_crops': [for (final c in result.topCrops) {'crop': c.crop, 'probability': c.probability}],
        'basis': basis.toJson(),
      };

  factory RecommendationRecord.fromJson(Map<String, dynamic> j) => RecommendationRecord(
        time: DateTime.parse(j['time']),
        result: PredictionResult.fromJson(j),
        basis: SensorData.fromJson(Map<String, dynamic>.from(j['basis'])),
      );
}

/// Riwayat rekomendasi disimpan di perangkat, terpisah per akun.
class RecommendationHistoryService {
  static const _max = 200;

  String _key(Object? userId) => 'recommendation_history_${userId ?? 'guest'}';

  Future<List<RecommendationRecord>> load(Object? userId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_key(userId));
      if (raw == null) return [];
      return [for (final x in jsonDecode(raw) as List) RecommendationRecord.fromJson(Map<String, dynamic>.from(x))];
    } catch (_) {
      return [];
    }
  }

  /// Menambah satu hasil (terbaru di depan) dan mengembalikan daftar baru.
  Future<List<RecommendationRecord>> add(Object? userId, RecommendationRecord r) async {
    final list = [r, ...await load(userId)].take(_max).toList();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_key(userId), jsonEncode([for (final x in list) x.toJson()]));
    return list;
  }
}
