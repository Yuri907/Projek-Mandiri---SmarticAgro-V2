import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../constants/app_constants.dart';

/// Satu lahan milik akun (FR-11).
class Land {
  final int id;
  final String name;
  const Land(this.id, this.name);

  factory Land.fromJson(Map<String, dynamic> j) => Land((j['id'] as num).toInt(), '${j['name']}');
}

/// Data lahan akun di server + lahan aktif (tempat pengukuran baru dicatat) di perangkat.
class LandService {
  static const _timeout = Duration(seconds: 10);
  Uri get _url => Uri.parse('${AppConstants.baseUrl}/api/lands');

  Future<Map<String, String>?> _headers() async {
    final token = (await SharedPreferences.getInstance()).getString('token');
    if (token == null || token.isEmpty) return null;
    return {'Content-Type': 'application/json', 'Authorization': 'Bearer $token'};
  }

  Future<List<Land>> load() async {
    try {
      final headers = await _headers();
      if (headers == null) return [];
      final res = await http.get(_url, headers: headers).timeout(_timeout);
      if (res.statusCode != 200) return [];
      return [for (final x in (jsonDecode(res.body)['data'] as List? ?? [])) Land.fromJson(Map<String, dynamic>.from(x))];
    } catch (_) {
      return [];
    }
  }

  /// Mengembalikan lahan baru, atau pesan galat dari server.
  Future<(Land?, String?)> add(String name) async {
    try {
      final headers = await _headers();
      if (headers == null) return (null, 'Silakan login ulang.');
      final res = await http.post(_url, headers: headers, body: jsonEncode({'name': name})).timeout(_timeout);
      final body = jsonDecode(res.body);
      if (res.statusCode == 201) return (Land.fromJson(Map<String, dynamic>.from(body['data'])), null);
      return (null, '${body['message'] ?? 'Gagal menyimpan lahan'}');
    } catch (_) {
      return (null, 'Tidak bisa terhubung ke server.');
    }
  }

  String _activeKey(Object? userId) => 'active_land_${userId ?? 'guest'}';

  Future<int?> activeId(Object? userId) async => (await SharedPreferences.getInstance()).getInt(_activeKey(userId));

  Future<void> setActive(Object? userId, int id) async =>
      (await SharedPreferences.getInstance()).setInt(_activeKey(userId), id);
}
