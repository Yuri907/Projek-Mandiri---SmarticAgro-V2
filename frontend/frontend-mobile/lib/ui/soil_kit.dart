import 'dart:async';
import 'dart:math' as math;
import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../models/prediction_models.dart';
import 'smartic_theme.dart';

// ─────────────────────────────────────────────────────────────────────────────
// Spesifikasi parameter sensor
// ─────────────────────────────────────────────────────────────────────────────

enum Level { low, ideal, high }

/// Rentang tampilan & rentang "ideal" tiap parameter.
///
/// CATATAN: rentang ideal adalah acuan umum tanaman pangan, dipakai hanya
/// untuk visualisasi (Rendah/Ideal/Tinggi). Sesuaikan dengan kalibrasi V2.
class MetricSpec {
  final String key;
  final String label;
  final String short;
  final String unit;
  final IconData icon;
  final Tone tone;
  final double min, max, idealLo, idealHi;
  final int decimals;

  /// Penjelasan singkat untuk warga awam (FR-12).
  final String desc;

  const MetricSpec({
    required this.key,
    required this.label,
    required this.short,
    required this.unit,
    required this.icon,
    required this.tone,
    required this.desc,
    required this.min,
    required this.max,
    required this.idealLo,
    required this.idealHi,
    this.decimals = 0,
  });

  Level levelOf(double v) => v < idealLo ? Level.low : (v > idealHi ? Level.high : Level.ideal);

  double valueOf(SensorData d) => valueOrNull(d) ?? 0;

  /// null = belum ada data (suhu/kelembapan udara pada pengukuran lama).
  double? valueOrNull(SensorData d) {
    switch (key) {
      case 'airTemp':
        return d.airTemperature;
      case 'airHum':
        return d.airHumidity;
      case 'n':
        return d.n;
      case 'p':
        return d.p;
      case 'k':
        return d.k;
      case 'ph':
        return d.pH;
      case 'temp':
        return d.temperature;
      case 'moist':
        return d.humidity;
      default:
        return d.ec;
    }
  }

  String idealText() => 'Ideal ${fmt(idealLo, decimals)}–${fmt(idealHi, decimals)}${unit.isEmpty ? '' : ' $unit'}';
}

class Metrics {
  Metrics._();

  static const n = MetricSpec(
      key: 'n', label: 'Nitrogen', short: 'N', unit: 'mg/kg', icon: Icons.grass_rounded, tone: Tone.n, min: 0, max: 200, idealLo: 40, idealHi: 120,
      desc: 'Unsur hara untuk pertumbuhan daun dan batang. Tanaman kekurangan nitrogen biasanya daunnya menguning.');
  static const p = MetricSpec(
      key: 'p', label: 'Fosfor', short: 'P', unit: 'mg/kg', icon: Icons.local_florist_rounded, tone: Tone.p, min: 0, max: 200, idealLo: 25, idealHi: 80,
      desc: 'Mendukung perkembangan akar, bunga, dan buah — penting untuk umbi-umbian.');
  static const k = MetricSpec(
      key: 'k', label: 'Kalium', short: 'K', unit: 'mg/kg', icon: Icons.spa_rounded, tone: Tone.k, min: 0, max: 300, idealLo: 60, idealHi: 200,
      desc: 'Menguatkan jaringan tanaman dan membantu ketahanan terhadap kekeringan serta penyakit.');
  static const ph = MetricSpec(
      key: 'ph', label: 'pH Tanah', short: 'pH', unit: '', icon: Icons.water_drop_outlined, tone: Tone.ph, min: 3, max: 9, idealLo: 5.5, idealHi: 7.0, decimals: 1,
      desc: 'Tingkat keasaman tanah. Di bawah 7 berarti asam, di atas 7 basa. pH memengaruhi seberapa mudah akar menyerap hara.');
  static const temp = MetricSpec(
      key: 'temp', label: 'Suhu Tanah', short: 'Suhu', unit: '°C', icon: Icons.thermostat_rounded, tone: Tone.temp, min: 0, max: 50, idealLo: 18, idealHi: 32, decimals: 1,
      desc: 'Suhu di dalam tanah. Memengaruhi perkecambahan benih dan aktivitas akar.');
  static const moist = MetricSpec(
      key: 'moist', label: 'Kelembapan Tanah', short: 'Lembap', unit: '%', icon: Icons.opacity_rounded, tone: Tone.moist, min: 0, max: 100, idealLo: 35, idealHi: 70, decimals: 1,
      desc: 'Banyaknya air di dalam tanah. Tanah terlalu kering membuat pembacaan sensor kurang akurat.');
  static const ec = MetricSpec(
      key: 'ec', label: 'Konduktivitas (EC)', short: 'EC', unit: 'µS/cm', icon: Icons.bolt_rounded, tone: Tone.ec, min: 0, max: 3000, idealLo: 200, idealHi: 1500,
      desc: 'Menunjukkan jumlah garam dan hara terlarut. Terlalu rendah berarti tanah miskin hara, terlalu tinggi bisa membuat akar stres.');

  static const airTemp = MetricSpec(
      key: 'airTemp', label: 'Suhu Udara', short: 'Suhu Udara', unit: '°C', icon: Icons.wb_sunny_rounded, tone: Tone.airTemp, min: 0, max: 50, idealLo: 20, idealHi: 32, decimals: 1,
      desc: 'Suhu udara di sekitar lahan. Ikut dipakai model AI untuk menentukan tanaman yang cocok.');
  static const airHum = MetricSpec(
      key: 'airHum', label: 'Kelembapan Udara', short: 'Lembap Udara', unit: '%', icon: Icons.cloud_rounded, tone: Tone.airHum, min: 0, max: 100, idealLo: 50, idealHi: 80, decimals: 1,
      desc: 'Kelembapan udara di sekitar lahan. Ikut dipakai model AI untuk menentukan tanaman yang cocok.');

  /// Enam parameter di Home (sesuai wireframe); kelembapan tanah & udara tampil di Detail.
  static const home = [n, p, k, ph, temp, ec];
  static const all = [n, p, k, ph, temp, moist, ec, airTemp, airHum];
}

// ─────────────────────────────────────────────────────────────────────────────
// Validasi data & indeks kesesuaian (Bab 5.3 proposal)
// ─────────────────────────────────────────────────────────────────────────────

class DataCheck {
  final bool valid;
  final String title;
  final String message;
  const DataCheck(this.valid, this.title, this.message);
}

/// Aturan spesifikasi: jika ada SATU saja parameter bernilai 0, aplikasi
/// tidak boleh memberi rekomendasi (firmware hanya menahan payload bila >4 nol).
DataCheck checkValues({
  required double n,
  required double p,
  required double k,
  required double temp,
  required double moist,
  required double ph,
  required double ec,
}) {
  final zero = <String>[
    if (n == 0) 'Nitrogen',
    if (p == 0) 'Fosfor',
    if (k == 0) 'Kalium',
    if (temp == 0) 'Suhu tanah',
    if (moist == 0) 'Kelembapan',
    if (ph == 0) 'pH',
    if (ec == 0) 'EC',
  ];
  if (zero.isNotEmpty) {
    final names = zero.length == 1
        ? zero.first
        : '${zero.sublist(0, zero.length - 1).join(', ')} dan ${zero.last}';
    return DataCheck(false, 'Tidak bisa direkomendasikan',
        '$names bernilai 0. Pastikan probe tertancap tegak lurus di tanah, lalu tunggu pembacaan berikutnya.');
  }
  if (ph < 3 || ph > 9) {
    return const DataCheck(false, 'pH di luar jangkauan sensor', 'Sensor hanya akurat pada pH 3–9. Bersihkan probe lalu ukur ulang.');
  }
  return const DataCheck(true, 'Data tervalidasi', 'Semua parameter berada dalam rentang wajar sensor.');
}

DataCheck checkReading(SensorData d) =>
    checkValues(n: d.n, p: d.p, k: d.k, temp: d.temperature, moist: d.humidity, ph: d.pH, ec: d.ec);

// ─────────────────────────────────────────────────────────────────────────────
// Skor kesesuaian agronomis (tomat sebagai tanaman utama)
// ─────────────────────────────────────────────────────────────────────────────

/// Rentang ideal satu parameter + toleransi (jarak di luar ideal sebelum skor
/// jatuh ke 40%).
class _Band {
  final double lo, hi, tol;
  const _Band(this.lo, this.hi, this.tol);

  /// 100 di dalam rentang ideal; turun linear ke 40 sejauh [tol];
  /// lalu turun lagi ke minimum 10 sejauh 2×[tol].
  double score(double v) {
    final d = v < lo ? lo - v : (v > hi ? v - hi : 0.0);
    if (d == 0) return 100;
    if (d <= tol) return 100 - 60 * d / tol;
    return math.max(10, 40 - 30 * (d - tol) / tol);
  }
}

class _CropProfile {
  final String name;
  final _Band ph, temp, moist, n, p, k, ec;
  const _CropProfile(this.name, {required this.ph, required this.temp, required this.moist, required this.n, required this.p, required this.k, required this.ec});
}

/// Bobot parameter (jumlah 1,0). pH & kelembapan paling menentukan.
const _wPh = .25, _wMoist = .20, _wTemp = .15, _wN = .15, _wP = .10, _wK = .10, _wEc = .05;

/// Acuan rentang ideal (satuan sensor: N/P/K mg/kg, suhu °C, kelembapan %,
/// EC µS/cm). Angka adalah acuan umum budidaya; sesuaikan setelah kalibrasi.
const _tomato = _CropProfile('Tomat',
    ph: _Band(5.5, 6.8, 1.0), temp: _Band(20, 30, 5), moist: _Band(60, 80, 15),
    n: _Band(40, 100, 30), p: _Band(30, 80, 20), k: _Band(80, 200, 60), ec: _Band(200, 1500, 400));

/// Tanaman alternatif yang dekat dengan tomat (famili/cara budidaya serupa).
const _alternatives = [
  _CropProfile('Cabai',
      ph: _Band(5.5, 7.0, 1.0), temp: _Band(21, 30, 5), moist: _Band(55, 75, 15),
      n: _Band(40, 100, 30), p: _Band(25, 70, 20), k: _Band(70, 180, 60), ec: _Band(200, 1500, 400)),
  _CropProfile('Terong',
      ph: _Band(5.5, 6.8, 1.0), temp: _Band(22, 32, 5), moist: _Band(60, 80, 15),
      n: _Band(40, 100, 30), p: _Band(25, 70, 20), k: _Band(80, 180, 60), ec: _Band(200, 1500, 400)),
  _CropProfile('Paprika',
      ph: _Band(6.0, 7.0, 1.0), temp: _Band(18, 27, 5), moist: _Band(60, 80, 15),
      n: _Band(50, 120, 30), p: _Band(30, 80, 20), k: _Band(90, 220, 60), ec: _Band(300, 1500, 400)),
  _CropProfile('Mentimun',
      ph: _Band(5.5, 7.0, 1.0), temp: _Band(20, 32, 5), moist: _Band(60, 85, 15),
      n: _Band(30, 90, 30), p: _Band(20, 60, 20), k: _Band(60, 160, 60), ec: _Band(150, 1200, 400)),
  _CropProfile('Kacang Panjang',
      ph: _Band(5.5, 7.0, 1.0), temp: _Band(20, 32, 5), moist: _Band(50, 75, 15),
      n: _Band(20, 60, 30), p: _Band(20, 60, 20), k: _Band(50, 150, 60), ec: _Band(100, 1200, 400)),
];

double _cropScore(_CropProfile c, SensorData d) {
  final s = _wPh * c.ph.score(d.pH) +
      _wTemp * c.temp.score(d.temperature) +
      _wMoist * c.moist.score(d.humidity) +
      _wN * c.n.score(d.n) +
      _wP * c.p.score(d.p) +
      _wK * c.k.score(d.k) +
      _wEc * c.ec.score(d.ec);
  return s.roundToDouble();
}

/// Rekomendasi: Tomat + 2 alternatif yang skornya paling mendekati tomat,
/// lalu diurutkan dari persentase tertinggi — yang tertinggi jadi pilihan
/// utama (Tomat menang bila seri). Persentase = seberapa dekat kondisi tanah
/// dengan rentang ideal tiap tanaman (bukan probabilitas model).
PredictionResult recommendTomatoFirst(SensorData d) {
  final t = _cropScore(_tomato, d);
  final tomato = CropRecommendation(crop: _tomato.name, probability: t);
  final alts = [for (final c in _alternatives) CropRecommendation(crop: c.name, probability: _cropScore(c, d))]
    ..sort((a, b) => (a.probability - t).abs().compareTo((b.probability - t).abs()));
  final ranked = [tomato, ...alts.take(2)]
    ..sort((a, b) {
      final byScore = b.probability.compareTo(a.probability);
      if (byScore != 0) return byScore;
      if (a.crop == _tomato.name) return -1;
      if (b.crop == _tomato.name) return 1;
      return 0;
    });
  return PredictionResult(crop: ranked.first.crop, confidence: ranked.first.probability, topCrops: ranked);
}

/// Probabilitas model → label "Indeks Kesesuaian Lahan".
/// Ambang 60 / 35 adalah awal; sesuaikan setelah kalibrasi probabilitas.
({String label, Color color}) suitability(double percent) {
  if (percent >= 60) return (label: 'Sangat Sesuai', color: SA.ok);
  if (percent >= 35) return (label: 'Cukup Sesuai', color: SA.warn);
  return (label: 'Kurang Sesuai', color: SA.bad);
}

// ─────────────────────────────────────────────────────────────────────────────
// Format
// ─────────────────────────────────────────────────────────────────────────────

String fmt(double v, [int decimals = 0]) => v.toStringAsFixed(decimals).replaceAll('.', ',');

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const _days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

String fmtDate(DateTime t) => '${t.day} ${_months[t.month - 1]} ${t.year}';
String fmtDay(DateTime t) => '${_days[t.weekday - 1]}, ${fmtDate(t)}';
String fmtTime(DateTime t) => '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

String timeAgo(DateTime t) {
  final d = DateTime.now().difference(t);
  if (d.inSeconds < 60) return 'baru saja';
  if (d.inMinutes < 60) return '${d.inMinutes} mnt lalu';
  if (d.inHours < 24) return '${d.inHours} jam lalu';
  return '${d.inDays} hari lalu';
}

String greeting() {
  final h = DateTime.now().hour;
  if (h < 11) return 'Selamat pagi';
  if (h < 15) return 'Selamat siang';
  if (h < 18) return 'Selamat sore';
  return 'Selamat malam';
}

DateTime readingTime(SensorData d) => DateTime.fromMillisecondsSinceEpoch((d.timestamp * 1000).round()).toLocal();

String titleCase(String s) => s.split(RegExp(r'[\s_]+')).where((w) => w.isNotEmpty).map((w) => w[0].toUpperCase() + w.substring(1)).join(' ');

// ─────────────────────────────────────────────────────────────────────────────
// Pemandangan: bukit pagi + siluet kota (urban farming)
// ─────────────────────────────────────────────────────────────────────────────

class MorningScenePainter extends CustomPainter {
  final double horizon;
  const MorningScenePainter({this.horizon = .5});

  double _ridge(double x, double w, int i) {
    final t = x / w;
    return math.sin(t * math.pi * (1.3 + i * .5) + i * 1.9) * (16 - i * 2) + math.sin(t * math.pi * (3.1 + i) + i) * (6 + i);
  }

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final hy = h * horizon;
    final full = Rect.fromLTWH(0, 0, w, h);

    // Langit
    canvas.drawRect(
      full,
      Paint()
        ..shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: const [SA.skyTop, SA.skyLow, SA.skyLow],
          stops: [0, horizon, 1],
        ).createShader(full),
    );

    // Matahari pagi
    final sun = Offset(w * .78, hy * .42);
    canvas.drawCircle(
      sun,
      w * .45,
      Paint()
        ..shader = RadialGradient(colors: [SA.a(const Color(0xFFFFF3C4), .9), SA.a(const Color(0xFFFFF3C4), 0)])
            .createShader(Rect.fromCircle(center: sun, radius: w * .45)),
    );
    canvas.drawCircle(sun, 22, Paint()..color = const Color(0xFFFFF7DA));

    // Awan
    final cloud = Paint()..color = SA.a(Colors.white, .75);
    for (final c in const [Offset(.18, .22), Offset(.55, .12)]) {
      final o = Offset(w * c.dx, hy * c.dy * 2);
      canvas.drawOval(Rect.fromCenter(center: o, width: 90, height: 22), cloud);
      canvas.drawOval(Rect.fromCenter(center: o.translate(-14, -9), width: 46, height: 26), cloud);
      canvas.drawOval(Rect.fromCenter(center: o.translate(16, -7), width: 38, height: 20), cloud);
    }

    // Siluet kota di cakrawala
    final rnd = math.Random(5);
    final cityPaint = Paint()..color = SA.city;
    double x = w * .30;
    while (x < w * .92) {
      final bw = 10.0 + rnd.nextDouble() * 16;
      final bh = 18.0 + rnd.nextDouble() * 46;
      canvas.drawRect(Rect.fromLTWH(x, hy - bh + 6, bw, bh), cityPaint);
      if (rnd.nextDouble() > .7) canvas.drawRect(Rect.fromLTWH(x + bw / 2 - 1, hy - bh - 6, 2, 12), cityPaint);
      x += bw + 2 + rnd.nextDouble() * 3;
    }

    // Bukit berlapis + terasering
    for (var i = 0; i < SA.hills.length; i++) {
      final base = hy + i * (h - hy) * .14;
      final ridge = Path()..moveTo(0, base + _ridge(0, w, i));
      for (double px = 4; px <= w + 4; px += 4) {
        ridge.lineTo(px, base + _ridge(px, w, i));
      }
      canvas.drawPath(
        Path.from(ridge)
          ..lineTo(w, h)
          ..lineTo(0, h)
          ..close(),
        Paint()..color = SA.hills[i],
      );
      if (i >= 1) {
        final terrace = Paint()
          ..color = SA.a(Colors.white, .16)
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.2;
        for (var k = 1; k <= 5; k++) {
          final off = k * (8.0 + i * 3) + k * k * .8;
          final row = Path()..moveTo(0, base + _ridge(0, w, i) + off);
          for (double px = 6; px <= w + 6; px += 6) {
            row.lineTo(px, base + _ridge(px, w, i) * (1 - k * .07) + off);
          }
          canvas.drawPath(row, terrace);
        }
      }
    }

    // Pohon
    final tree = Paint()..color = const Color(0xFF3D6E36);
    final front = hy + (SA.hills.length - 2) * (h - hy) * .14;
    for (final tx in const [.10, .20, .86]) {
      final px = w * tx;
      final py = front + _ridge(px, w, SA.hills.length - 2);
      final r = tx == .20 ? 8.0 : 12.0;
      canvas.drawRect(Rect.fromLTWH(px - 1.5, py - r - 4, 3, r + 6), Paint()..color = const Color(0xFF5A4630));
      canvas.drawCircle(Offset(px, py - r - 6), r, tree);
      canvas.drawCircle(Offset(px - r * .6, py - r - 1), r * .7, tree);
      canvas.drawCircle(Offset(px + r * .6, py - r - 2), r * .65, tree);
    }
  }

  @override
  bool shouldRepaint(covariant MorningScenePainter o) => o.horizon != horizon;
}

class SceneBackdrop extends StatelessWidget {
  final Widget child;
  final double horizon;
  const SceneBackdrop({super.key, required this.child, this.horizon = .5});

  @override
  Widget build(BuildContext context) => Stack(fit: StackFit.expand, children: [
        RepaintBoundary(child: CustomPaint(painter: MorningScenePainter(horizon: horizon))),
        child,
      ]);
}

/// Hiasan bawah form auth (wireframe): gedung kota tipis + tunas tanaman.
class UrbanSproutsPainter extends CustomPainter {
  const UrbanSproutsPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final rnd = math.Random(3);
    final city = Paint()..color = SA.a(SA.forest, .08);
    double x = w * .18;
    while (x < w * .82) {
      final bw = 12.0 + rnd.nextDouble() * 14;
      final bh = h * (.35 + rnd.nextDouble() * .45);
      canvas.drawRect(Rect.fromLTWH(x, h - bh, bw, bh), city);
      x += bw + 3;
    }
    final leaf = Paint()..color = SA.a(SA.leaf, .55);
    final leaf2 = Paint()..color = SA.a(SA.forest, .45);
    void sprout(double cx, double s, bool flip) {
      final stem = Paint()
        ..color = SA.a(SA.forest, .5)
        ..strokeWidth = 2
        ..style = PaintingStyle.stroke;
      canvas.drawPath(Path()..moveTo(cx, h)..quadraticBezierTo(cx + (flip ? -6 : 6), h - s * .6, cx, h - s), stem);
      for (var i = 0; i < 3; i++) {
        final y = h - s * (.35 + i * .25);
        final dir = (i.isEven ^ flip) ? 1 : -1;
        final p = Path()
          ..moveTo(cx, y)
          ..quadraticBezierTo(cx + dir * s * .35, y - s * .22, cx + dir * s * .45, y - s * .05)
          ..quadraticBezierTo(cx + dir * s * .2, y + s * .05, cx, y)
          ..close();
        canvas.drawPath(p, i == 1 ? leaf2 : leaf);
      }
    }

    sprout(w * .07, h * .95, false);
    sprout(w * .15, h * .6, true);
    sprout(w * .88, h * .9, true);
    sprout(w * .95, h * .55, false);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

// ─────────────────────────────────────────────────────────────────────────────
// Komponen dasar
// ─────────────────────────────────────────────────────────────────────────────

/// Kartu kaca buram putih — dipakai di atas pemandangan (Welcome/Login).
class FrostGlass extends StatelessWidget {
  final Widget child;
  final EdgeInsetsGeometry padding;
  final double radius;
  const FrostGlass({super.key, required this.child, this.padding = const EdgeInsets.all(20), this.radius = 28});

  @override
  Widget build(BuildContext context) {
    final r = BorderRadius.circular(radius);
    return ClipRRect(
      borderRadius: r,
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: 22, sigmaY: 22),
        child: Container(
          padding: padding,
          decoration: BoxDecoration(
            borderRadius: r,
            border: Border.all(color: SA.a(Colors.white, .85), width: 1.2),
            gradient: LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [SA.a(Colors.white, .78), SA.a(Colors.white, .55)],
            ),
          ),
          child: child,
        ),
      ),
    );
  }
}

/// Kartu kaca transparan untuk semua layar aplikasi.
///
/// [tint] memberi warna pada kaca (mis. pastel parameter), [dark] membuat
/// kaca hijau tua dengan teks putih. Jika [onTap] diisi, kartu otomatis
/// mengecil sedikit saat ditekan ([Pressable]).
class Panel extends StatelessWidget {
  final Widget child;
  final EdgeInsetsGeometry padding;
  final VoidCallback? onTap;
  final double radius;
  final Color? tint;
  final bool dark;
  final double blur;
  const Panel({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.onTap, this.radius = 22, this.tint, this.dark = false, this.blur = 20});

  @override
  Widget build(BuildContext context) {
    final r = BorderRadius.circular(radius);
    final t = tint;
    final colors = dark
        ? [SA.a(SA.forest, .82), SA.a(SA.forestDeep, .70)]
        : t != null
            ? [SA.a(t, .72), SA.a(t, .42)]
            : [SA.a(Colors.white, .66), SA.a(Colors.white, .36)];
    final card = Container(
      decoration: BoxDecoration(
        borderRadius: r,
        boxShadow: [BoxShadow(color: SA.a(dark ? SA.forestDeep : const Color(0xFF2E5E3A), dark ? .22 : .07), blurRadius: 22, offset: const Offset(0, 8))],
      ),
      child: ClipRRect(
        borderRadius: r,
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: blur, sigmaY: blur),
          child: Container(
            padding: padding,
            decoration: BoxDecoration(
              borderRadius: r,
              border: Border.all(color: SA.a(Colors.white, dark ? .22 : .75), width: 1.1),
              gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: colors),
            ),
            child: child,
          ),
        ),
      ),
    );
    return onTap == null ? card : Pressable(onTap: onTap!, child: card);
  }
}

/// Efek tekan: mengecil sedikit + getaran halus, lalu kembali.
class Pressable extends StatefulWidget {
  final Widget child;
  final VoidCallback onTap;
  final double scale;
  const Pressable({super.key, required this.child, required this.onTap, this.scale = .97});

  @override
  State<Pressable> createState() => _PressableState();
}

class _PressableState extends State<Pressable> {
  bool _down = false;

  void _set(bool v) {
    if (_down != v) setState(() => _down = v);
  }

  @override
  Widget build(BuildContext context) => MouseRegion(
        cursor: SystemMouseCursors.click,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTapDown: (_) => _set(true),
          onTapCancel: () => _set(false),
          onTapUp: (_) => _set(false),
          onTap: () {
            HapticFeedback.selectionClick();
            widget.onTap();
          },
          child: AnimatedScale(
            scale: _down ? widget.scale : 1,
            duration: const Duration(milliseconds: 140),
            curve: Curves.easeOut,
            child: widget.child,
          ),
        ),
      );
}

/// Muncul bertahap: memudar + naik sedikit, dengan jeda [delay].
class FadeSlideIn extends StatefulWidget {
  final Widget child;
  final Duration delay;
  final double offset;
  const FadeSlideIn({super.key, required this.child, this.delay = Duration.zero, this.offset = 18});

  @override
  State<FadeSlideIn> createState() => _FadeSlideInState();
}

class _FadeSlideInState extends State<FadeSlideIn> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 520));
  late final Animation<double> _a = CurvedAnimation(parent: _c, curve: Curves.easeOutCubic);
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    if (widget.delay == Duration.zero) {
      _c.forward();
    } else {
      _timer = Timer(widget.delay, () {
        if (mounted) _c.forward();
      });
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _a,
        child: widget.child,
        builder: (_, child) => Opacity(
          opacity: _a.value,
          child: Transform.translate(offset: Offset(0, (1 - _a.value) * widget.offset), child: child),
        ),
      );
}

/// Angka yang menghitung naik/turun saat nilainya berubah.
class CountUp extends StatelessWidget {
  final double value;
  final int decimals;
  final TextStyle style;
  final String suffix;
  const CountUp({super.key, required this.value, required this.style, this.decimals = 0, this.suffix = ''});

  @override
  Widget build(BuildContext context) => TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: value),
        duration: const Duration(milliseconds: 900),
        curve: Curves.easeOutCubic,
        builder: (_, v, __) => Text('${fmt(v, decimals)}$suffix', style: style),
      );
}

/// Latar hidup: dedaunan hijau buram (bokeh) yang bergerak pelan.
class GreeneryBackdrop extends StatefulWidget {
  final Widget child;
  const GreeneryBackdrop({super.key, required this.child});

  @override
  State<GreeneryBackdrop> createState() => _GreeneryBackdropState();
}

class _GreeneryBackdropState extends State<GreeneryBackdrop> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(seconds: 26))..repeat();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Stack(fit: StackFit.expand, children: [
        RepaintBoundary(child: CustomPaint(painter: _BokehPainter(_c))),
        widget.child,
      ]);
}

class _BokehPainter extends CustomPainter {
  final Animation<double> t;
  _BokehPainter(this.t) : super(repaint: t);

  static const _blobs = [
    // x, y, radius, warna, fase
    (.10, .08, .42, Color(0xFF8FBF6E), 0.0),
    (.92, .18, .38, Color(0xFFB7D98F), 1.3),
    (.75, .55, .46, Color(0xFF9CCB84), 2.1),
    (.05, .62, .40, Color(0xFFCFE6B0), 3.4),
    (.50, .95, .50, Color(0xFF7FB060), 4.2),
    (.40, .30, .30, Color(0xFFE6F0C8), 5.0),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final full = Offset.zero & size;
    canvas.drawRect(
      full,
      Paint()
        ..shader = const LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0xFFE4EFD9), Color(0xFFF3F1E4), Color(0xFFE8F0DC)],
        ).createShader(full),
    );
    final phase = t.value * math.pi * 2;
    for (final (x, y, r, c, p) in _blobs) {
      final dx = math.sin(phase + p) * w * .05;
      final dy = math.cos(phase * .8 + p) * h * .03;
      canvas.drawCircle(
        Offset(w * x + dx, h * y + dy),
        w * r,
        Paint()
          ..color = SA.a(c, .55)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 60),
      );
    }
    // Daun besar yang buram di sudut, seperti foto tanaman yang tidak fokus.
    _leaf(canvas, Offset(w * -.02, h * .20), w * .42, -.6 + math.sin(phase) * .04, const Color(0xFF5E9C4C));
    _leaf(canvas, Offset(w * 1.02, h * .72), w * .48, 2.5 + math.cos(phase) * .04, const Color(0xFF4F8343));
  }

  void _leaf(Canvas canvas, Offset at, double len, double angle, Color color) {
    canvas.save();
    canvas.translate(at.dx, at.dy);
    canvas.rotate(angle);
    final p = Path()
      ..moveTo(0, 0)
      ..quadraticBezierTo(len * .5, -len * .32, len, 0)
      ..quadraticBezierTo(len * .5, len * .32, 0, 0)
      ..close();
    canvas.drawPath(
      p,
      Paint()
        ..color = SA.a(color, .38)
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 14),
    );
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _BokehPainter oldDelegate) => false;
}

// ─────────────────────────────────────────────────────────────────────────────
// Responsif
// ─────────────────────────────────────────────────────────────────────────────

/// Lebar maksimum konten. Di tablet/desktop konten tampil di tengah selebar
/// HP besar, sementara latar tetap memenuhi layar.
const double kMaxContentWidth = 480;

/// Membatasi lebar [child] dan menaruhnya di tengah.
class ContentWidth extends StatelessWidget {
  final Widget child;
  final double maxWidth;
  const ContentWidth({super.key, required this.child, this.maxWidth = kMaxContentWidth});

  @override
  Widget build(BuildContext context) => Align(
        alignment: Alignment.topCenter,
        child: ConstrainedBox(constraints: BoxConstraints(maxWidth: maxWidth), child: child),
      );
}

/// Bottom sheet berlatar kaca.
Future<T?> showGlassSheet<T>(BuildContext context, WidgetBuilder builder) => showModalBottomSheet<T>(
      context: context,
      constraints: const BoxConstraints(maxWidth: kMaxContentWidth + 40),
      backgroundColor: Colors.transparent,
      barrierColor: SA.a(SA.forestDeep, .18),
      isScrollControlled: true,
      builder: (c) => Padding(
        padding: EdgeInsets.fromLTRB(10, 0, 10, 10 + MediaQuery.of(c).padding.bottom),
        child: Panel(
          radius: 30,
          blur: 28,
          padding: const EdgeInsets.fromLTRB(20, 10, 20, 18),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Center(
              child: Container(
                width: 40,
                height: 4,
                margin: const EdgeInsets.only(bottom: 14),
                decoration: BoxDecoration(color: SA.a(SA.ink, .2), borderRadius: BorderRadius.circular(4)),
              ),
            ),
            builder(c),
          ]),
        ),
      ),
    );

/// Lembar penjelasan satu parameter — muncul saat kartu sensor diketuk.
Future<void> showMetricSheet(BuildContext context, MetricSpec spec, double value, {VoidCallback? onSeeAll}) {
  final level = spec.levelOf(value);
  final meaning = switch (level) {
    Level.ideal => 'Nilai ini berada di rentang ideal untuk sebagian besar tanaman pangan.',
    Level.low => 'Nilai ini di bawah rentang ideal.',
    Level.high => 'Nilai ini di atas rentang ideal.',
  };
  return showGlassSheet<void>(
    context,
    (c) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        Container(
          width: 46,
          height: 46,
          decoration: BoxDecoration(color: spec.tone.bg, borderRadius: BorderRadius.circular(14)),
          child: Icon(spec.icon, color: spec.tone.fg),
        ),
        const SizedBox(width: 12),
        Expanded(child: Text(spec.label, style: Theme.of(c).textTheme.titleLarge)),
        levelText(spec, value, size: 13),
      ]),
      const SizedBox(height: 16),
      Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
        CountUp(value: value, decimals: spec.decimals, style: numStyle(size: 44, color: spec.tone.fg)),
        const SizedBox(width: 6),
        Padding(padding: const EdgeInsets.only(bottom: 6), child: Text(spec.unit, style: const TextStyle(color: SA.muted))),
      ]),
      const SizedBox(height: 12),
      RangeGauge(spec: spec, value: value),
      const SizedBox(height: 4),
      Row(children: [
        Text(fmt(spec.min, spec.decimals), style: const TextStyle(fontSize: 11, color: SA.muted)),
        const Spacer(),
        Text(spec.idealText(), style: TextStyle(fontSize: 11, color: spec.tone.fg, fontWeight: FontWeight.w600)),
        const Spacer(),
        Text(fmt(spec.max, spec.decimals), style: const TextStyle(fontSize: 11, color: SA.muted)),
      ]),
      const SizedBox(height: 16),
      Text(meaning, style: const TextStyle(fontWeight: FontWeight.w600)),
      const SizedBox(height: 6),
      Text(spec.desc, style: const TextStyle(color: SA.muted, height: 1.45)),
      if (onSeeAll != null) ...[
        const SizedBox(height: 10),
        Align(
          alignment: Alignment.centerRight,
          child: TextButton.icon(
            onPressed: () {
              Navigator.pop(c);
              onSeeAll();
            },
            icon: const Icon(Icons.arrow_forward_rounded, size: 18),
            label: const Text('Lihat semua parameter'),
          ),
        ),
      ],
    ]),
  );
}

/// Logo Smartic Agro (vektor): dua daun, tunas, lengkung tanah + daun kecil.
class LeafLogo extends StatelessWidget {
  final double size;
  final Color color;

  /// Warna urat daun — samakan dengan warna latar di belakang logo.
  final Color ribColor;
  const LeafLogo({super.key, this.size = 48, this.color = SA.logo, this.ribColor = SA.cream});

  @override
  Widget build(BuildContext context) => SizedBox(
        width: size,
        height: size,
        child: CustomPaint(painter: _LeafLogoPainter(color, ribColor)),
      );
}

class _LeafLogoPainter extends CustomPainter {
  final Color color;
  final Color rib;
  _LeafLogoPainter(this.color, this.rib);

  @override
  void paint(Canvas canvas, Size size) {
    // Digambar di kotak 200×200 lalu diskalakan.
    canvas.save();
    canvas.scale(size.width / 200, size.height / 200);
    final fill = Paint()..color = color;
    final ribPaint = Paint()
      ..color = rib
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3
      ..strokeCap = StrokeCap.round;

    // Daun kiri
    canvas.drawPath(
      Path()
        ..moveTo(97, 130)
        ..cubicTo(58, 128, 26, 98, 32, 46)
        ..cubicTo(72, 52, 98, 84, 97, 130)
        ..close(),
      fill,
    );
    canvas.drawPath(Path()..moveTo(93, 122)..cubicTo(78, 100, 60, 80, 42, 60), ribPaint);

    // Daun kanan
    canvas.drawPath(
      Path()
        ..moveTo(105, 130)
        ..cubicTo(108, 80, 140, 44, 184, 38)
        ..cubicTo(186, 98, 148, 130, 105, 130)
        ..close(),
      fill,
    );
    canvas.drawPath(Path()..moveTo(110, 122)..cubicTo(128, 100, 150, 76, 172, 52), ribPaint);

    // Tunas
    canvas.drawCircle(const Offset(101, 40), 12, fill);

    // Lengkung tanah
    canvas.drawPath(
      Path()
        ..moveTo(34, 134)
        ..cubicTo(36, 176, 170, 178, 182, 132)
        ..cubicTo(166, 160, 54, 160, 34, 134)
        ..close(),
      fill,
    );

    // Daun kecil
    canvas.drawPath(
      Path()
        ..moveTo(74, 146)
        ..cubicTo(62, 134, 44, 134, 34, 144)
        ..cubicTo(46, 154, 62, 154, 74, 146)
        ..close(),
      fill,
    );
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _LeafLogoPainter o) => o.color != color || o.rib != rib;
}

/// Tulisan "Smartic Agro" dengan font merek.
TextStyle brandStyle(double size, {Color color = SA.logo}) =>
    SAFonts.brand(TextStyle(fontSize: size, fontWeight: FontWeight.w900, color: color, height: .95, letterSpacing: .3));

class BrandMark extends StatelessWidget {
  final double size;
  final bool tagline;
  final bool center;
  final Color ribColor;
  const BrandMark({super.key, this.size = 36, this.tagline = true, this.center = false, this.ribColor = SA.cream});

  @override
  Widget build(BuildContext context) {
    final logo = LeafLogo(size: size * (center ? 1.4 : 1.1), ribColor: ribColor);
    final words = Column(
      crossAxisAlignment: center ? CrossAxisAlignment.center : CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text('Smartic Agro', style: brandStyle(size * .78)),
        if (tagline)
          Padding(
            padding: const EdgeInsets.only(top: 3),
            child: Text('TANAH SEHAT, PANGAN TEPAT',
                style: SAFonts.text(TextStyle(fontSize: size * .22, letterSpacing: size * .06, fontWeight: FontWeight.w500, color: SA.muted))),
          ),
      ],
    );
    if (center) return Column(mainAxisSize: MainAxisSize.min, children: [logo, const SizedBox(height: 6), words]);
    return Row(mainAxisSize: MainAxisSize.min, children: [logo, SizedBox(width: size * .2), words]);
  }
}

class PrimaryButton extends StatelessWidget {
  final String label;
  final VoidCallback? onPressed;
  final bool busy;
  final IconData? icon;
  const PrimaryButton({super.key, required this.label, this.onPressed, this.busy = false, this.icon});

  @override
  Widget build(BuildContext context) => SizedBox(
        width: double.infinity,
        height: 54,
        child: FilledButton(
          onPressed: busy ? null : onPressed,
          style: FilledButton.styleFrom(
            backgroundColor: SA.forest,
            foregroundColor: Colors.white,
            disabledBackgroundColor: SA.a(SA.forest, .4),
            disabledForegroundColor: SA.a(Colors.white, .9),
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            textStyle: SAFonts.text(const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
          ),
          child: busy
              ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
              : Row(mainAxisSize: MainAxisSize.min, children: [
                  Text(label),
                  if (icon != null) ...[const SizedBox(width: 8), Icon(icon, size: 20)],
                ]),
        ),
      );
}

class FieldInput extends StatefulWidget {
  final TextEditingController controller;
  final String label;
  final IconData icon;
  final bool secret;
  final TextInputType? keyboardType;
  final TextInputAction action;
  final String? Function(String?)? validator;
  final Iterable<String>? autofill;
  final VoidCallback? onSubmit;
  final String? helper;
  const FieldInput({
    super.key,
    required this.controller,
    required this.label,
    required this.icon,
    this.secret = false,
    this.keyboardType,
    this.action = TextInputAction.next,
    this.validator,
    this.autofill,
    this.onSubmit,
    this.helper,
  });

  @override
  State<FieldInput> createState() => _FieldInputState();
}

class _FieldInputState extends State<FieldInput> {
  late bool _hidden = widget.secret;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: TextFormField(
          controller: widget.controller,
          obscureText: _hidden,
          keyboardType: widget.keyboardType,
          textInputAction: widget.action,
          validator: widget.validator,
          autofillHints: widget.autofill,
          onFieldSubmitted: widget.onSubmit == null ? null : (_) => widget.onSubmit!(),
          decoration: InputDecoration(
            labelText: widget.label,
            helperText: widget.helper,
            helperMaxLines: 2,
            prefixIcon: Icon(widget.icon, size: 20),
            suffixIcon: widget.secret
                ? IconButton(
                    tooltip: _hidden ? 'Tampilkan password' : 'Sembunyikan password',
                    onPressed: () => setState(() => _hidden = !_hidden),
                    icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
                  )
                : null,
          ),
        ),
      );
}

class StatusPill extends StatelessWidget {
  final String label;
  final Color color;
  final IconData? icon;
  final Color? background;
  const StatusPill({super.key, required this.label, required this.color, this.icon, this.background});

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(color: background ?? SA.a(color, .12), borderRadius: BorderRadius.circular(99)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          if (icon != null) Icon(icon, size: 13, color: color) else Container(width: 7, height: 7, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
          const SizedBox(width: 6),
          Text(label, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: color)),
        ]),
      );
}

class SectionHeader extends StatelessWidget {
  final String title;
  final Widget? trailing;
  const SectionHeader({super.key, required this.title, this.trailing});

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 10, left: 2),
        child: Row(children: [
          Expanded(child: Text(title, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontSize: 18))),
          if (trailing != null) trailing!,
        ]),
      );
}

// ─────────────────────────────────────────────────────────────────────────────
// Kartu sensor, gauge, cincin
// ─────────────────────────────────────────────────────────────────────────────

Widget levelText(MetricSpec spec, double v, {double size = 11}) {
  final (text, color) = switch (spec.levelOf(v)) {
    Level.low => ('Rendah', SA.warn),
    Level.high => ('Tinggi', SA.warn),
    Level.ideal => ('Ideal', SA.ok),
  };
  return Row(mainAxisSize: MainAxisSize.min, children: [
    Container(width: 6, height: 6, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
    const SizedBox(width: 4),
    Text(text, style: TextStyle(fontSize: size, fontWeight: FontWeight.w600, color: color)),
  ]);
}

/// Kartu pastel 3×2 di Home (sesuai wireframe).
class MetricTile extends StatelessWidget {
  final MetricSpec spec;

  /// null = belum ada data, tampil "—".
  final double? value;
  final VoidCallback? onTap;
  const MetricTile({super.key, required this.spec, required this.value, this.onTap});

  @override
  Widget build(BuildContext context) => Panel(
        tint: spec.tone.bg,
        radius: 20,
        onTap: onTap,
        padding: const EdgeInsets.fromLTRB(10, 12, 10, 10),
        child: Column(children: [
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 2),
            decoration: BoxDecoration(color: SA.a(Colors.white, .7), borderRadius: BorderRadius.circular(99)),
            child: Text(spec.short, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: spec.tone.fg)),
          ),
          const Spacer(),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: value == null
                ? Text('—', style: numStyle(size: 26, color: spec.tone.fg))
                : CountUp(value: value!, decimals: spec.decimals, style: numStyle(size: 26, color: spec.tone.fg)),
          ),
          const SizedBox(height: 2),
          Text(spec.unit.isEmpty ? 'pH' : spec.unit, style: TextStyle(fontSize: 11, color: SA.a(spec.tone.fg, .75))),
          const Spacer(),
          value == null
              ? const Text('Belum ada data', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: SA.muted))
              : levelText(spec, value!, size: 10.5),
        ]),
      );
}

/// Bar horizontal: zona ideal diarsir, penanda menunjukkan nilai saat ini.
class RangeGauge extends StatelessWidget {
  final MetricSpec spec;
  final double value;
  const RangeGauge({super.key, required this.spec, required this.value});

  @override
  Widget build(BuildContext context) => SizedBox(height: 16, width: double.infinity, child: CustomPaint(painter: _GaugePainter(spec, value)));
}

class _GaugePainter extends CustomPainter {
  final MetricSpec s;
  final double v;
  _GaugePainter(this.s, this.v);

  double _x(double val, double w) => ((val - s.min) / (s.max - s.min)).clamp(0.0, 1.0) * w;

  @override
  void paint(Canvas canvas, Size size) {
    const h = 8.0;
    final cy = size.height / 2;
    final track = RRect.fromRectAndRadius(Rect.fromLTWH(0, cy - h / 2, size.width, h), const Radius.circular(h));
    canvas.drawRRect(track, Paint()..color = s.tone.bg);
    canvas.save();
    canvas.clipRRect(track);
    canvas.drawRect(Rect.fromLTRB(_x(s.idealLo, size.width), cy - h / 2, _x(s.idealHi, size.width), cy + h / 2), Paint()..color = SA.a(s.tone.fg, .35));
    canvas.restore();
    final mx = _x(v, size.width).clamp(h, size.width - h).toDouble();
    canvas.drawCircle(Offset(mx, cy), 7, Paint()..color = Colors.white);
    canvas.drawCircle(Offset(mx, cy), 5, Paint()..color = s.tone.fg);
  }

  @override
  bool shouldRepaint(covariant _GaugePainter o) => o.v != v || o.s != s;
}

/// Baris lebar untuk halaman detail.
class MetricRow extends StatelessWidget {
  final MetricSpec spec;
  final double value;
  const MetricRow({super.key, required this.spec, required this.value});

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 12),
        child: Column(children: [
          Row(children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(color: spec.tone.bg, borderRadius: BorderRadius.circular(12)),
              child: Icon(spec.icon, size: 19, color: spec.tone.fg),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(spec.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                Text(spec.idealText(), style: const TextStyle(fontSize: 11.5, color: SA.muted)),
              ]),
            ),
            Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Text.rich(TextSpan(children: [
                TextSpan(text: fmt(value, spec.decimals), style: numStyle(size: 20, color: spec.tone.fg)),
                if (spec.unit.isNotEmpty) TextSpan(text: ' ${spec.unit}', style: const TextStyle(fontSize: 11, color: SA.muted)),
              ])),
              const SizedBox(height: 2),
              levelText(spec, value),
            ]),
          ]),
          const SizedBox(height: 10),
          RangeGauge(spec: spec, value: value),
        ]),
      );
}

/// Cincin persentase (indeks kesesuaian).
class ScoreRing extends StatelessWidget {
  final double percent;
  final Color color;
  final double size;
  const ScoreRing({super.key, required this.percent, required this.color, this.size = 120});

  @override
  Widget build(BuildContext context) => TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: percent),
        duration: const Duration(milliseconds: 1200),
        curve: Curves.easeOutCubic,
        builder: (_, v, __) => SizedBox(
          width: size,
          height: size,
          child: CustomPaint(
            painter: _RingPainter(v / 100, color),
            child: Center(
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                Text('${fmt(v)}%', style: numStyle(size: size * .22, color: Colors.white)),
                Text('kesesuaian', style: TextStyle(fontSize: size * .095, color: SA.a(Colors.white, .75))),
              ]),
            ),
          ),
        ),
      );
}

class _RingPainter extends CustomPainter {
  final double v;
  final Color color;
  _RingPainter(this.v, this.color);

  @override
  void paint(Canvas canvas, Size size) {
    final stroke = size.width * .09;
    final rect = Rect.fromLTWH(stroke / 2, stroke / 2, size.width - stroke, size.height - stroke);
    final base = Paint()
      ..color = SA.a(Colors.white, .18)
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke;
    canvas.drawArc(rect, 0, math.pi * 2, false, base);
    canvas.drawArc(
      rect,
      -math.pi / 2,
      math.pi * 2 * v.clamp(0.0, 1.0),
      false,
      Paint()
        ..color = color
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = stroke,
    );
  }

  @override
  bool shouldRepaint(covariant _RingPainter o) => o.v != v || o.color != color;
}

/// Banner peringatan untuk data yang tidak valid.
class WarningBanner extends StatelessWidget {
  final DataCheck check;
  const WarningBanner({super.key, required this.check});

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: const Color(0xFFFCEAE6),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: SA.a(SA.bad, .25)),
        ),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Icon(Icons.error_outline_rounded, color: SA.bad, size: 22),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(check.title, style: const TextStyle(fontWeight: FontWeight.w700, color: SA.bad)),
              const SizedBox(height: 2),
              Text(check.message, style: const TextStyle(fontSize: 13, height: 1.4)),
            ]),
          ),
        ]),
      );
}
