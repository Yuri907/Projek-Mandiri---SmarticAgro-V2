import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart' show TargetPlatform, ValueListenable, defaultTargetPlatform;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'models/prediction_models.dart';
import 'pages/forgot_password_page.dart';
import 'platform/pwa_install.dart';
import 'services/auth_service.dart';
import 'services/land_service.dart';
import 'services/live_sensor_service.dart';
import 'services/recommendation_history_service.dart';
import 'services/sensor_service.dart';
import 'ui/smartic_theme.dart';
import 'ui/soil_kit.dart';

/// Smartic Agro V2 — alur aplikasi mengikuti wireframe proposal (Bab 5.2.4):
/// Welcome → Login / Daftar → Home (kondisi tanah) → Rekomendasi, dan Riwayat.
class SmarticFlow extends StatelessWidget {
  const SmarticFlow({super.key});

  @override
  Widget build(BuildContext context) => AnnotatedRegion<SystemUiOverlayStyle>(
        value: SystemUiOverlayStyle.dark,
        child: MaterialApp(
          title: 'Smartic Agro',
          debugShowCheckedModeBanner: false,
          theme: smarticTheme(),
          // Ukuran teks dari pengaturan HP tetap dihormati, tapi dibatasi
          // agar kartu sensor dan riwayat tidak terpotong.
          builder: (context, child) {
            final mq = MediaQuery.of(context);
            return MediaQuery(
              data: mq.copyWith(textScaler: mq.textScaler.clamp(minScaleFactor: .9, maxScaleFactor: 1.3)),
              child: child!,
            );
          },
          home: const FlowWelcome(),
        ),
      );
}

// ═════════════════════════════════════════════════════════════════════════════
// WELCOME
// ═════════════════════════════════════════════════════════════════════════════

/// Layar pembuka: latar krem, logo daun di tengah, tulisan merek
/// Big Shoulders Display, lalu sapaan selamat datang dan tombol Mulai.
class FlowWelcome extends StatefulWidget {
  const FlowWelcome({super.key});

  @override
  State<FlowWelcome> createState() => _FlowWelcomeState();
}

class _FlowWelcomeState extends State<FlowWelcome> with TickerProviderStateMixin {
  // Logo muncul membesar sekali, lalu lingkaran cahaya di belakangnya berdenyut pelan.
  late final AnimationController _intro = AnimationController(vsync: this, duration: const Duration(milliseconds: 1100))..forward();
  late final AnimationController _pulse = AnimationController(vsync: this, duration: const Duration(milliseconds: 2800))..repeat();

  @override
  void dispose() {
    _intro.dispose();
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final logoIn = CurvedAnimation(parent: _intro, curve: const Interval(0, .75, curve: Curves.easeOutBack));
    final fadeIn = CurvedAnimation(parent: _intro, curve: const Interval(0, .5, curve: Curves.easeOut));
    return Scaffold(
      backgroundColor: SA.cream,
      body: SafeArea(
        child: ContentWidth(child: LayoutBuilder(builder: (context, c) {
          // Logo mengecil di layar pendek (HP kecil / mendatar).
          final box = (c.maxHeight * .30).clamp(140.0, 220.0);
          final k = box / 220;
          return SingleChildScrollView(
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: c.maxHeight),
              child: IntrinsicHeight(
                  child: Padding(
          padding: const EdgeInsets.fromLTRB(24, 16, 24, 16),
          child: Column(children: [
            const Spacer(flex: 3),

            // Logo di tengah + halo berdenyut
            SizedBox(
              width: box,
              height: box,
              child: AnimatedBuilder(
                animation: Listenable.merge([_intro, _pulse]),
                builder: (_, __) => Stack(alignment: Alignment.center, children: [
                  for (final shift in [0.0, .5])
                    Builder(builder: (_) {
                      final t = (_pulse.value + shift) % 1;
                      return Opacity(
                        opacity: fadeIn.value * (1 - t) * .5,
                        child: Container(
                          width: (130 + 90 * t) * k,
                          height: (130 + 90 * t) * k,
                          decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: SA.a(SA.leaf, .45), width: 1.5)),
                        ),
                      );
                    }),
                  Opacity(
                    opacity: fadeIn.value,
                    child: Transform.scale(
                      scale: .6 + .4 * logoIn.value,
                      child: Container(
                        width: 150 * k,
                        height: 150 * k,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: SA.a(Colors.white, .75),
                          boxShadow: [BoxShadow(color: SA.a(SA.logo, .12), blurRadius: 30, offset: const Offset(0, 12))],
                        ),
                        alignment: Alignment.center,
                        child: LeafLogo(size: 104 * k, ribColor: Colors.white),
                      ),
                    ),
                  ),
                ]),
              ),
            ),
            const SizedBox(height: 18),

            FadeSlideIn(
              delay: const Duration(milliseconds: 450),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text('Smartic Agro', textAlign: TextAlign.center, style: brandStyle(54 * (.8 + .2 * k))),
              ),
            ),
            const SizedBox(height: 8),
            FadeSlideIn(
              delay: const Duration(milliseconds: 600),
              child: Text(
                'TANAH SEHAT, PANGAN TEPAT',
                textAlign: TextAlign.center,
                style: SAFonts.text(const TextStyle(fontSize: 12, letterSpacing: 4, fontWeight: FontWeight.w500, color: SA.muted)),
              ),
            ),

            const Spacer(flex: 3),

            FadeSlideIn(
              delay: const Duration(milliseconds: 800),
              child: Column(children: [
                Text('Selamat Datang!', style: Theme.of(context).textTheme.titleLarge),
                const SizedBox(height: 6),
                const Text(
                  'Kenali kondisi tanah pekaranganmu dan temukan tanaman pangan yang paling cocok.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: SA.muted, height: 1.45),
                ),
                const SizedBox(height: 22),
                PrimaryButton(
                  label: 'Mulai',
                  icon: Icons.arrow_forward_rounded,
                  onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const FlowRegister())),
                ),
                const SizedBox(height: 4),
                TextButton(
                  onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const FlowLogin())),
                  child: const Text.rich(TextSpan(children: [
                    TextSpan(text: 'Sudah punya akun? ', style: TextStyle(fontWeight: FontWeight.w400, color: SA.muted)),
                    TextSpan(text: 'Masuk'),
                  ])),
                ),
              ]),
            ),
          ]),
                  ),
              ),
            ),
          );
        })),
      ),
    );
  }
}

// ═════════════════════════════════════════════════════════════════════════════
// AUTH
// ═════════════════════════════════════════════════════════════════════════════

class _AuthLayout extends StatelessWidget {
  final String title;
  final String subtitle;
  final Widget form;
  const _AuthLayout({required this.title, required this.subtitle, required this.form});

  @override
  Widget build(BuildContext context) {
    final canPop = Navigator.canPop(context);
    return Scaffold(
      body: SceneBackdrop(
        horizon: .30,
        child: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(18, 8, 18, 24),
            child: ContentWidth(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              SizedBox(
                height: 44,
                child: canPop
                    ? IconButton.filledTonal(
                        tooltip: 'Kembali',
                        onPressed: () => Navigator.pop(context),
                        style: IconButton.styleFrom(backgroundColor: SA.a(Colors.white, .7)),
                        icon: const Icon(Icons.arrow_back_rounded, color: SA.forest),
                      )
                    : null,
              ),
              const SizedBox(height: 90),
              FrostGlass(
                padding: const EdgeInsets.fromLTRB(20, 24, 20, 8),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Center(child: BrandMark(size: 40, center: true)),
                  const SizedBox(height: 22),
                  Text(title, style: Theme.of(context).textTheme.headlineSmall),
                  const SizedBox(height: 4),
                  Text(subtitle, style: const TextStyle(color: SA.muted, height: 1.45)),
                  const SizedBox(height: 20),
                  form,
                ]),
              ),
            ])),
          ),
        ),
      ),
    );
  }
}

String? _required(String? v, String what) => (v == null || v.trim().isEmpty) ? '$what wajib diisi' : null;

String? _validateEmail(String? v) {
  final r = _required(v, 'Email');
  if (r != null) return r;
  return RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(v!.trim()) ? null : 'Format email belum benar';
}

Widget _switchLink(BuildContext context, String question, String action, Widget target) => Center(
      child: TextButton(
        onPressed: () => Navigator.pushReplacement(context, MaterialPageRoute(builder: (_) => target)),
        child: Text.rich(TextSpan(children: [
          TextSpan(text: '$question ', style: const TextStyle(fontWeight: FontWeight.w400, color: SA.muted)),
          TextSpan(text: action, style: const TextStyle(decoration: TextDecoration.underline)),
        ])),
      ),
    );

class FlowLogin extends StatefulWidget {
  const FlowLogin({super.key});

  @override
  State<FlowLogin> createState() => _FlowLoginState();
}

class _FlowLoginState extends State<FlowLogin> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _pass = TextEditingController();
  bool _busy = false;

  @override
  void dispose() {
    _email.dispose();
    _pass.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => _busy = true);
    final r = await AuthService().login(_email.text.trim(), _pass.text);
    if (!mounted) return;
    setState(() => _busy = false);
    if (r['success'] == true) {
      Navigator.pushAndRemoveUntil(context, MaterialPageRoute(builder: (_) => const FlowHome()), (_) => false);
    } else {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(r['message']?.toString() ?? 'Login gagal')));
    }
  }

  @override
  Widget build(BuildContext context) => _AuthLayout(
        title: 'Selamat Datang!',
        subtitle: 'Masuk ke akun Anda untuk melanjutkan ke aplikasi Smartic Agro.',
        form: Form(
          key: _form,
          child: AutofillGroup(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              FieldInput(
                controller: _email,
                label: 'Email',
                icon: Icons.mail_outline_rounded,
                keyboardType: TextInputType.emailAddress,
                validator: _validateEmail,
                autofill: const [AutofillHints.email],
              ),
              FieldInput(
                controller: _pass,
                label: 'Password',
                icon: Icons.lock_outline_rounded,
                secret: true,
                action: TextInputAction.done,
                validator: (v) => _required(v, 'Password'),
                autofill: const [AutofillHints.password],
                onSubmit: _submit,
              ),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ForgotPasswordPage())),
                  child: const Text('Lupa password?'),
                ),
              ),
              const SizedBox(height: 4),
              PrimaryButton(label: 'Masuk', busy: _busy, onPressed: _submit),
              const SizedBox(height: 4),
              _switchLink(context, 'Belum punya akun?', 'Daftar', const FlowRegister()),
            ]),
          ),
        ),
      );
}

class FlowRegister extends StatefulWidget {
  const FlowRegister({super.key});

  @override
  State<FlowRegister> createState() => _FlowRegisterState();
}

class _FlowRegisterState extends State<FlowRegister> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _land = TextEditingController();
  final _email = TextEditingController();
  final _pass = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;

  @override
  void dispose() {
    for (final c in [_name, _land, _email, _pass, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => _busy = true);
    final r = await AuthService().register(_name.text.trim(), _email.text.trim(), _pass.text, landName: _land.text.trim());
    if (!mounted) return;
    setState(() => _busy = false);
    if (r['success'] == true) {
      Navigator.pushAndRemoveUntil(context, MaterialPageRoute(builder: (_) => const FlowHome()), (_) => false);
    } else {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(r['message']?.toString() ?? 'Registrasi gagal')));
    }
  }

  @override
  Widget build(BuildContext context) => _AuthLayout(
        title: 'Daftar Akun',
        subtitle: 'Bergabung dengan Smartic Agro untuk mendapatkan rekomendasi tanaman terbaik berdasarkan kondisi tanahmu.',
        form: Form(
          key: _form,
          child: AutofillGroup(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              FieldInput(
                controller: _name,
                label: 'Nama lengkap',
                icon: Icons.person_outline_rounded,
                validator: (v) => _required(v, 'Nama'),
                autofill: const [AutofillHints.name],
              ),
              FieldInput(
                controller: _land,
                label: 'Nama lahan',
                icon: Icons.place_outlined,
                helper: 'Contoh: Pekarangan rumah. Lahan lain bisa ditambah nanti.',
                validator: (v) {
                  final t = v?.trim() ?? '';
                  if (t.isEmpty) return 'Nama lahan harus diisi';
                  return t.length > 60 ? 'Maksimal 60 karakter' : null;
                },
              ),
              FieldInput(
                controller: _email,
                label: 'Email',
                icon: Icons.mail_outline_rounded,
                keyboardType: TextInputType.emailAddress,
                validator: _validateEmail,
                autofill: const [AutofillHints.email],
              ),
              FieldInput(
                controller: _pass,
                label: 'Password',
                icon: Icons.lock_outline_rounded,
                secret: true,
                validator: (v) => (v == null || v.length < 6) ? 'Minimal 6 karakter' : null,
                autofill: const [AutofillHints.newPassword],
              ),
              FieldInput(
                controller: _confirm,
                label: 'Konfirmasi password',
                icon: Icons.lock_outline_rounded,
                secret: true,
                action: TextInputAction.done,
                validator: (v) => v != _pass.text ? 'Password tidak sama' : null,
                onSubmit: _submit,
              ),
              const SizedBox(height: 4),
              PrimaryButton(label: 'Daftar', busy: _busy, onPressed: _submit),
              const SizedBox(height: 4),
              _switchLink(context, 'Sudah punya akun?', 'Masuk', const FlowLogin()),
            ]),
          ),
        ),
      );
}

// ═════════════════════════════════════════════════════════════════════════════
// HOME SHELL (Home + Riwayat)
// ═════════════════════════════════════════════════════════════════════════════

/// Jenis notifikasi hasil pembacaan.
enum _NoticeKind { success, invalid }

/// Satu notifikasi hasil pembacaan (disimpan di panel Notifikasi).
class _Notice {
  final _NoticeKind kind;
  final String title;
  final String body;
  final DateTime time;
  const _Notice(this.kind, this.title, this.body, this.time);
}

/// Warna & ikon notifikasi per hasil.
(Color, IconData) _noticeStyle(_NoticeKind kind) => switch (kind) {
      _NoticeKind.success => (SA.ok, Icons.check_circle_rounded),
      _NoticeKind.invalid => (SA.warn, Icons.warning_amber_rounded),
    };

class FlowHome extends StatefulWidget {
  // Bisa diganti saat test; default memakai server sungguhan.
  final SensorService? sensorService;
  final PredictionService? predictionService;
  final LiveSensorService? liveService;
  final LandService? landService;
  const FlowHome({super.key, this.sensorService, this.predictionService, this.liveService, this.landService});

  @override
  State<FlowHome> createState() => _FlowHomeState();
}

class _FlowHomeState extends State<FlowHome> {
  late final _sensorService = widget.sensorService ?? SensorService();
  late final _predictionService = widget.predictionService ?? PredictionService();

  String _user = 'Pengguna';
  String _role = 'petani';
  int _tab = 0;
  List<Map<String, dynamic>> _records = [];
  bool _recordsLoading = true;
  Object? _userId;
  final _recHistoryService = RecommendationHistoryService();
  List<RecommendationRecord> _recHistory = [];

  /// Lahan akun. Pengukuran & rekomendasi baru dicatat ke lahan aktif.
  late final _landService = widget.landService ?? LandService();
  List<Land> _lands = [];
  int? _landId;
  int? _sensorLandId; // lahan asal angka yang sedang tampil di Home
  int? _unsavedLandId;
  Land? get _activeLand {
    for (final l in _lands) {
      if (l.id == _landId) return l;
    }
    return null;
  }

  /// Pengukuran valid terakhir milik akun ini (null = belum pernah mengukur).
  SensorData? _sensor;
  SensorData? _unsaved; // belum dikirim ke riwayat akun
  double? _deviceTime; // waktu data alat yang terakhir diketahui
  PredictionResult? _recommendation;
  SensorData? _recommendationBasis;
  bool _loading = false;
  bool _predicting = false;
  Timer? _timer;

  // Notifikasi hasil pembacaan (terbaru di atas)
  final List<_Notice> _notices = [];
  int _unread = 0;

  // Data real-time dari ESP32 (WebSocket).
  late final _liveService = widget.liveService ?? LiveSensorService();
  StreamSubscription<LiveReading>? _liveSub;
  LiveReading? _live;
  bool? _liveValid; // validitas data live sebelumnya, untuk notifikasi saat berubah

  /// Data live dianggap masih berjalan jika datang < 25 detik lalu
  /// (firmware Mode Monitoring mengirim otomatis tiap 5 detik).
  bool get _liveFresh => _live != null && DateTime.now().difference(_live!.receivedAt) < const Duration(seconds: 25);

  /// Simpan notifikasi + tampilkan alert singkat di bawah layar.
  void _pushNotice(_NoticeKind kind, String title, String body) {
    setState(() {
      _notices.insert(0, _Notice(kind, title, body, DateTime.now()));
      if (_notices.length > 20) _notices.removeLast();
      _unread++;
    });
    final (color, icon) = _noticeStyle(kind);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(
        backgroundColor: color,
        duration: const Duration(seconds: 5),
        content: Row(children: [
          Icon(icon, color: Colors.white),
          const SizedBox(width: 12),
          Expanded(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title, style: const TextStyle(fontWeight: FontWeight.w700, color: Colors.white)),
              Text(body, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 13)),
            ]),
          ),
        ]),
        action: SnackBarAction(label: 'Lihat', textColor: Colors.white, onPressed: _notifications),
      ));
  }

  @override
  void initState() {
    super.initState();
    _loadProfileAndHistory();
    _refreshSensor();
    _timer = Timer.periodic(const Duration(seconds: 5), (_) => _refreshSensor());
    _liveSub = _liveService.readings.listen((r) {
      if (!mounted) return;
      setState(() => _live = r);
      // Halaman Detail yang sedang terbuka ikut diperbarui (realtime).
      _detailData?.value = _withAir(r.data);
      if (r.sensorsOk) _measured(r.data);
      // Beri tahu hanya saat status berubah (tidak tiap 5 detik).
      final check = checkReading(r.data);
      if (_liveValid != null && _liveValid != check.valid) {
        if (check.valid) {
          _pushNotice(_NoticeKind.success, 'Data sensor kembali normal', 'Rekomendasi tanaman bisa dianalisis lagi.');
        } else {
          _pushNotice(_NoticeKind.invalid, check.title, check.message);
        }
      }
      _liveValid = check.valid;
    });
    _liveService.start();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _liveSub?.cancel();
    _liveService.dispose();
    super.dispose();
  }

  Future<void> _loadProfileAndHistory() async {
    final profile = await AuthService().getProfile();
    List<Map<String, dynamic>> parsed;
    try {
      parsed = await _sensorService.fetchSensorHistory();
    } catch (_) {
      parsed = [];
    }
    if (!mounted) return;
    setState(() {
      final data = profile['data'];
      final name = data is Map ? (data['username'] ?? data['name']) : null;
      if (profile['success'] == true && name != null && '$name'.trim().isNotEmpty) _user = '$name'.trim();
      _role = profile['success'] == true && data is Map && data['role'] == 'admin' ? 'admin' : 'petani';
      _records = parsed;
      _recordsLoading = false;
      _sensor ??= _lastOfAccount(parsed, data is Map ? data['id'] : null);
      if (data is Map) _userId = data['id'];
    });
    final recs = await _recHistoryService.load(_userId);
    if (mounted) setState(() => _recHistory = recs);
    await _loadLands();
  }

  Future<void> _loadLands() async {
    final lands = await _landService.load();
    final saved = await _landService.activeId(_userId);
    if (!mounted) return;
    setState(() {
      _lands = lands;
      _landId = lands.any((l) => l.id == saved) ? saved : (lands.isEmpty ? null : lands.first.id);
      // Home menampilkan pengukuran terakhir di lahan yang dipilih.
      if (lands.isNotEmpty && (_sensor == null || _sensorLandId != _landId)) {
        _sensor = _lastOfAccount(_records, _userId, landId: _landId);
        _sensorLandId = _landId;
      }
    });
  }

  Future<void> _chooseLand(Land l) async {
    if (l.id == _landId) return;
    setState(() {
      _landId = l.id;
      _sensor = _lastOfAccount(_records, _userId, landId: l.id);
      _sensorLandId = null; // hitung ulang dari riwayat terbaru
      _recommendation = null; // rekomendasi lahan sebelumnya tidak berlaku
      _recommendationBasis = null;
    });
    await _landService.setActive(_userId, l.id);
    await _loadProfileAndHistory();
  }

  /// Pilih lahan aktif atau tambah lahan baru.
  void _landSheet() {
    final name = TextEditingController();
    String? error;
    bool busy = false;
    showGlassSheet<void>(
      context,
      (c) => StatefulBuilder(
        builder: (c, setSheet) {
          Future<void> add() async {
            final t = name.text.trim();
            if (t.isEmpty) {
              setSheet(() => error = 'Isi nama lahan dulu');
              return;
            }
            setSheet(() {
              busy = true;
              error = null;
            });
            final (land, message) = await _landService.add(t);
            if (land == null) {
              setSheet(() {
                busy = false;
                error = message;
              });
              return;
            }
            setState(() => _lands = [..._lands, land]);
            await _chooseLand(land);
            if (c.mounted) Navigator.pop(c);
          }

          return SingleChildScrollView(
            padding: EdgeInsets.only(bottom: MediaQuery.of(c).viewInsets.bottom),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Pilih Lahan', style: Theme.of(c).textTheme.titleLarge),
              const SizedBox(height: 4),
              const Text('Pengukuran dan rekomendasi baru akan dicatat ke lahan yang dipilih.', style: TextStyle(color: SA.muted)),
              const SizedBox(height: 14),
              for (final l in _lands)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Panel(
                    radius: 16,
                    tint: l.id == _landId ? SA.a(SA.mint, .7) : null,
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                    onTap: () {
                      _chooseLand(l);
                      Navigator.pop(c);
                    },
                    child: Row(children: [
                      const Icon(Icons.place_rounded, color: SA.forest, size: 20),
                      const SizedBox(width: 10),
                      Expanded(child: Text(l.name, style: const TextStyle(fontWeight: FontWeight.w600))),
                      if (l.id == _landId) const Icon(Icons.check_circle_rounded, color: SA.ok),
                    ]),
                  ),
                ),
              const SizedBox(height: 6),
              Text(_lands.isEmpty ? 'Tambah lahan pertama' : 'Tambah lahan lain', style: const TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              TextField(
                controller: name,
                maxLength: 60,
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => add(),
                decoration: InputDecoration(
                  hintText: 'Contoh: Kebun belakang',
                  prefixIcon: const Icon(Icons.add_location_alt_outlined, size: 20),
                  errorText: error,
                  counterText: '',
                ),
              ),
              const SizedBox(height: 10),
              PrimaryButton(label: 'Simpan Lahan', busy: busy, onPressed: add),
            ]),
          );
        },
      ),
    );
  }

  /// Suhu & kelembapan udara terakhir dari alat (monitoring).
  (double, double)? _deviceAir;

  /// Pengukuran lama tidak menyimpan data udara: pakai data udara terakhir
  /// dari alat (sama seperti yang dipakai backend untuk model AI).
  SensorData _withAir(SensorData d) {
    final air = _deviceAir;
    if (air == null || (d.airTemperature != null && d.airHumidity != null)) return d;
    return SensorData(
      n: d.n, p: d.p, k: d.k, temperature: d.temperature, humidity: d.humidity, pH: d.pH, ec: d.ec,
      latitude: d.latitude, longitude: d.longitude, altitude: d.altitude, satellites: d.satellites,
      timestamp: d.timestamp, mqttStatus: d.mqttStatus,
      airTemperature: d.airTemperature ?? air.$1,
      airHumidity: d.airHumidity ?? air.$2,
    );
  }

  Future<void> _refreshSensor() async {
    if (_loading) return;
    setState(() => _loading = true);
    final latest = await _sensorService.fetchLatestSensorData();
    if (!mounted) return;
    setState(() => _loading = false);
    if (latest != null) {
      if (latest.airTemperature != null && latest.airHumidity != null) {
        _deviceAir = (latest.airTemperature!, latest.airHumidity!);
      }
      // Data yang sudah ada sebelum aplikasi dibuka bukan pengukuran akun ini.
      final isNew = _deviceTime != null && latest.timestamp > _deviceTime!;
      _deviceTime = latest.timestamp;
      if (isNew && !_liveFresh) _measured(latest);
    }
    // Coba lagi pengukuran yang sebelumnya gagal tersimpan.
    _saveUnsaved();
  }

  /// Pembacaan alat selama akun ini membuka aplikasi = pengukuran akun ini.
  void _measured(SensorData d) {
    if (!checkReading(d).valid) return;
    setState(() {
      _sensor = _unsaved = d;
      _sensorLandId = _unsavedLandId = _landId;
    });
    _saveUnsaved(); // tiap data valid baru (alat mengirim tiap 5 detik)
  }

  Future<void> _saveUnsaved() async {
    final d = _unsaved;
    if (d == null) return;
    _unsaved = null;
    final landId = _unsavedLandId;
    _unsavedLandId = null;
    if (!await _sensorService.saveReading(d, landId: landId)) {
      // gagal: coba lagi nanti
      _unsaved ??= d;
      _unsavedLandId ??= landId;
    }
  }

  /// Pengukuran terakhir milik akun ini. Admin juga menerima data akun lain
  /// dan data alat, jadi harus disaring.
  /// Jika [landId] diisi, hanya pengukuran di lahan itu.
  static SensorData? _lastOfAccount(List<Map<String, dynamic>> records, Object? userId, {int? landId}) {
    (DateTime, Map<String, dynamic>)? last;
    for (final x in records) {
      final mine = x['source'] == 'account' &&
          (userId == null ? x['account_username'] == null : '${x['user_id']}' == '$userId') &&
          (landId == null || '${x['land_id']}' == '$landId');
      final t = DateTime.tryParse('${x['created_at'] ?? ''}')?.toLocal();
      if (!mine || t == null) continue;
      if (last == null || t.isAfter(last.$1)) last = (t, x);
    }
    return last == null ? null : _HistoryViewState._toSensor(last.$2, last.$1);
  }

  Future<void> _analyze() async {
    if (_predicting) return;
    // Rekomendasi hanya dari data live alat yang sedang tertancap dan valid,
    // tidak memakai pengukuran lama.
    final live = _live;
    if (!_liveFresh || live == null || !live.sensorsOk || !checkReading(live.data).valid) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(content: Text('Tancapkan alat ke tanah dulu, lalu tunggu data sensor masuk.')));
      return;
    }
    final picked = live.data;
    final s = _withAir(picked);
    _saveUnsaved();
    setState(() => _predicting = true);
    // Rekomendasi dari model AI di server (top 3, sudah disaring altitude).
    final result = await _predictionService.predict({
      'N': s.n,
      'P': s.p,
      'K': s.k,
      'temperature': s.temperature,
      'humidity': s.humidity,
      'pH': s.pH,
      'altitude': s.altitude,
      'ec': s.ec,
      // Model 9 parameter. Jika kosong, backend memakai kiriman terakhir alat.
      if (s.airTemperature != null) 'air_temperature': s.airTemperature!,
      if (s.airHumidity != null) 'air_humidity': s.airHumidity!,
    });
    if (!mounted) return;
    final ok = result != null && result.topCrops.isNotEmpty;
    setState(() {
      _predicting = false;
      if (ok) {
        _recommendation = result;
        _recommendationBasis = s;
      }
    });
    if (ok) {
      final recs = await _recHistoryService.add(_userId, RecommendationRecord(
        time: DateTime.now(),
        result: result,
        basis: s,
        landId: _activeLand?.id,
        landName: _activeLand?.name,
      ));
      if (mounted) setState(() => _recHistory = recs);
    }
    if (!mounted) return;
    if (!ok) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(content: Text('Rekomendasi belum bisa diambil dari model AI. Coba lagi, atau login ulang.')));
      return;
    }
    _openRecommendation();
  }

  /// "Analisis ulang": kembali ke kartu awal dengan tombol Analisis Tanah.
  void _resetRecommendation() => setState(() {
        _recommendation = null;
        _recommendationBasis = null;
      });

  void _openRecommendation() {
    final r = _recommendation, b = _recommendationBasis;
    if (r == null || b == null) return;
    Navigator.push(context, MaterialPageRoute(builder: (_) => FlowRecommendation(result: r, basis: b)));
  }

  void _openPastRecommendation(RecommendationRecord r) =>
      Navigator.push(context, MaterialPageRoute(builder: (_) => FlowRecommendation(result: r.result, basis: r.basis)));

  /// Data untuk halaman Detail yang sedang terbuka; diisi ulang tiap data live masuk.
  ValueNotifier<SensorData>? _detailData;

  Future<void> _openDetail(SensorData d) async {
    final notifier = ValueNotifier(d);
    _detailData = notifier;
    await Navigator.push(context, MaterialPageRoute(builder: (_) => FlowSoilDetail(data: notifier)));
    if (identical(_detailData, notifier)) _detailData = null;
    notifier.dispose();
  }

  void _notifications() {
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    setState(() => _unread = 0);
    final s = _sensor;
    final check = s == null ? null : checkReading(s);
    showGlassSheet<void>(
      context,
      (c) => Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Text('Notifikasi', style: Theme.of(c).textTheme.titleLarge),
          const Spacer(),
          if (_notices.isNotEmpty)
            TextButton(
              onPressed: () {
                setState(() => _notices.clear());
                Navigator.pop(c);
              },
              child: const Text('Hapus semua'),
            ),
        ]),
        const SizedBox(height: 10),
        // Peringatan kondisi data terakhir tetap ditampilkan paling atas.
        if (check != null && !check.valid) ...[WarningBanner(check: check), const SizedBox(height: 12)],
        if (_notices.isEmpty)
          Row(children: [
            Icon(check == null || check.valid ? Icons.check_circle_outline_rounded : Icons.notifications_none_rounded,
                color: check == null || check.valid ? SA.ok : SA.muted),
            const SizedBox(width: 10),
            Expanded(
              child: Text(check == null || check.valid
                  ? 'Tidak ada peringatan. Pembacaan sensor terakhir dalam rentang wajar.'
                  : 'Belum ada notifikasi. Data alat masuk otomatis tiap 5 detik.'),
            ),
          ])
        else
          ConstrainedBox(
            constraints: const BoxConstraints(maxHeight: 380),
            child: ListView.separated(
              shrinkWrap: true,
              padding: EdgeInsets.zero,
              itemCount: _notices.length,
              separatorBuilder: (_, __) => const SizedBox(height: 8),
              itemBuilder: (_, i) => _NoticeTile(notice: _notices[i]),
            ),
          ),
      ]),
    );
  }

  /// Pasang aplikasi: pakai dialog bawaan browser jika tersedia (hanya di HTTPS),
  /// kalau tidak tampilkan panduan "Tambahkan ke layar utama".
  Future<void> _installApp() async {
    if (pwaCanPrompt()) {
      final outcome = await pwaPrompt();
      if (!mounted) return;
      if (outcome == 'accepted') {
        setState(() {});
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Smartic Agro dipasang. Buka dari ikon di layar utama.')),
        );
        return;
      }
      if (outcome == 'dismissed') return;
    }
    if (!mounted) return;
    _installGuide();
  }

  /// Relatif terhadap base href (/app/), jadi menjadi https://smarticagro-v2.duckdns.org/app/smartic-agro.apk.
  static const _apkUrl = 'smartic-agro.apk';

  void _installGuide() {
    final android = (
      Icons.android_rounded,
      'HP Android (Chrome)',
      ['Ketuk menu ⋮ di kanan atas Chrome.', 'Pilih "Tambahkan ke layar utama" (Add to Home screen).', 'Ketuk "Tambahkan". Ikon Smartic Agro muncul di layar utama.'],
    );
    final ios = (
      Icons.phone_iphone_rounded,
      'iPhone (Safari)',
      ['Ketuk tombol Bagikan (kotak dengan panah ke atas).', 'Pilih "Tambahkan ke Layar Utama" (Add to Home Screen).', 'Ketuk "Tambah".'],
    );
    final desktop = (
      Icons.laptop_rounded,
      'Laptop (Chrome / Edge)',
      ['Klik menu ⋮ di kanan atas browser.', 'Pilih "Simpan dan bagikan" → "Buat pintasan…" (Create shortcut).', 'Centang "Buka sebagai jendela", lalu klik "Buat".'],
    );
    final guides = switch (defaultTargetPlatform) {
      TargetPlatform.iOS || TargetPlatform.macOS => [ios, android, desktop],
      TargetPlatform.android => [android, ios, desktop],
      _ => [desktop, android, ios],
    };
    // APK hanya bisa dipasang di Android; iPhone tetap lewat "Tambahkan ke Layar Utama".
    final showApk = defaultTargetPlatform != TargetPlatform.iOS;

    showGlassSheet<void>(
      context,
      (c) => SingleChildScrollView(
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('Pasang Smartic Agro', style: Theme.of(c).textTheme.titleLarge),
        const SizedBox(height: 6),
        const Text(
          'Setelah dipasang, Smartic Agro punya ikon sendiri di layar utama dan terbuka layar penuh seperti aplikasi biasa.',
          style: TextStyle(color: SA.muted),
        ),
        const SizedBox(height: 14),
        if (showApk) ...[
          Panel(
            dark: true,
            radius: 16,
            padding: const EdgeInsets.fromLTRB(14, 14, 14, 14),
            onTap: () => pwaOpenUrl(_apkUrl),
            child: const Row(children: [
              Icon(Icons.download_rounded, color: Colors.white),
              SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('Download aplikasi Android (APK)', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)),
                  SizedBox(height: 2),
                  Text('Aplikasi asli untuk HP Android', style: TextStyle(color: Colors.white70, fontSize: 13)),
                ]),
              ),
            ]),
          ),
          const SizedBox(height: 8),
          const Text(
            'Setelah terunduh, buka file smartic-agro.apk lalu ketuk "Instal". Jika diminta, izinkan Chrome '
            'memasang aplikasi dari sumber tidak dikenal (Install unknown apps).',
            style: TextStyle(color: SA.muted, fontSize: 13),
          ),
          const SizedBox(height: 16),
          const Text('Atau tambahkan ke layar utama:', style: TextStyle(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
        ],
        for (final (i, g) in guides.indexed) ...[
          if (i > 0) const SizedBox(height: 10),
          Panel(
            radius: 16,
            tint: i == 0 ? SA.a(SA.mint, .55) : null,
            padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Icon(g.$1, color: SA.forest, size: 20),
                const SizedBox(width: 8),
                Text(g.$2, style: const TextStyle(fontWeight: FontWeight.w700, color: SA.forest)),
              ]),
              const SizedBox(height: 8),
              for (final (n, step) in g.$3.indexed)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    SizedBox(width: 20, child: Text('${n + 1}.', style: const TextStyle(fontWeight: FontWeight.w700))),
                    Expanded(child: Text(step)),
                  ]),
                ),
            ]),
          ),
        ],
        ]),
      ),
    );
  }

  Future<void> _accountSheet() async {
    final logout = await showGlassSheet<bool>(
      context,
      (c) => Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          CircleAvatar(
            radius: 24,
            backgroundColor: SA.mint,
            child: Text(_user.characters.first.toUpperCase(), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: SA.forest)),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(_user, style: Theme.of(c).textTheme.titleLarge),
              Text(_role == 'admin' ? 'Admin · melihat histori semua akun' : 'Petani · histori akun pribadi', style: const TextStyle(color: SA.muted)),
            ]),
          ),
        ]),
        const SizedBox(height: 14),
        Panel(
          tint: const Color(0xFFFCEAE6),
          radius: 16,
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          onTap: () => Navigator.pop(c, true),
          child: const Row(children: [
            Icon(Icons.logout_rounded, color: SA.bad),
            SizedBox(width: 10),
            Text('Keluar', style: TextStyle(color: SA.bad, fontWeight: FontWeight.w700)),
          ]),
        ),
      ]),
    );
    if (logout == true) {
      await _saveUnsaved().timeout(const Duration(seconds: 3), onTimeout: () {});
      await AuthService().logout();
      if (!mounted) return;
      Navigator.pushAndRemoveUntil(context, MaterialPageRoute(builder: (_) => const FlowWelcome()), (_) => false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        extendBody: true,
        body: GreeneryBackdrop(
          child: SafeArea(
            bottom: false,
            child: AnimatedSwitcher(
              duration: const Duration(milliseconds: 280),
              switchInCurve: Curves.easeOut,
              switchOutCurve: Curves.easeIn,
              transitionBuilder: (child, a) => FadeTransition(
                opacity: a,
                child: SlideTransition(position: Tween(begin: const Offset(0, .02), end: Offset.zero).animate(a), child: child),
              ),
              child: KeyedSubtree(key: ValueKey(_tab), child: ContentWidth(child: _tab == 0 ? _home() : _history())),
            ),
          ),
        ),
        bottomNavigationBar: _BottomNav(
          index: _tab,
          onTap: (i) {
            if (i == 1) _loadProfileAndHistory();
            setState(() => _tab = i);
          },
        ),
      );

  // ── Home ──────────────────────────────────────────────────────────────────

  Widget _home() {
    // Tampilkan data live jika sedang mengalir; kalau tidak, pengukuran terakhir akun ini.
    final streaming = _liveFresh;
    final measured = streaming ? _live!.data : _sensor;
    final s = measured == null ? _noReading : _withAir(measured); // belum pernah mengukur: semua 0
    final check = checkReading(s);
    return RefreshIndicator(
      onRefresh: () async {
        await _refreshSensor();
        await _loadProfileAndHistory();
      },
      child: ListView(
        padding: EdgeInsets.fromLTRB(18, 10, 18, 110 + MediaQuery.of(context).padding.bottom),
        children: [
          FadeSlideIn(
            child: Row(children: [
              const BrandMark(size: 28, tagline: false),
              const Spacer(),
              if (pwaSupported && !pwaIsStandalone()) ...[
                _GlassIconButton(tooltip: 'Pasang aplikasi', icon: Icons.install_mobile_rounded, onTap: _installApp),
                const SizedBox(width: 8),
              ],
              _GlassIconButton(
                tooltip: 'Notifikasi',
                icon: Icons.notifications_none_rounded,
                badge: _unread > 0 || (measured != null && !check.valid),
                onTap: _notifications,
              ),
              const SizedBox(width: 8),
              Pressable(
                onTap: _accountSheet,
                child: CircleAvatar(
                  radius: 20,
                  backgroundColor: SA.a(Colors.white, .7),
                  child: Text(_user.characters.first.toUpperCase(), style: const TextStyle(fontWeight: FontWeight.w700, color: SA.forest)),
                ),
              ),
            ]),
          ),
          const SizedBox(height: 16),
          FadeSlideIn(
            delay: const Duration(milliseconds: 60),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${greeting()},', style: const TextStyle(color: SA.muted, fontSize: 15)),
              Text(_user, style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 8),
              _LandPill(land: _activeLand, onTap: _landSheet),
            ]),
          ),
          const SizedBox(height: 16),
          if (measured == null && _recordsLoading)
            const _LoadingCard()
          else ...[
            if (measured == null)
              FadeSlideIn(child: _EmptySensorCard(onRetry: _refreshSensor))
            else
              FadeSlideIn(
                delay: const Duration(milliseconds: 120),
                child: _FieldCard(data: s, live: !_loading, streaming: streaming),
              ),
            const SizedBox(height: 22),
            FadeSlideIn(
              delay: const Duration(milliseconds: 180),
              child: SectionHeader(
                title: 'Kondisi Tanah',
                trailing: measured == null ? null : TextButton(onPressed: () => _openDetail(s), child: const Text('Lihat Detail')),
              ),
            ),
            if (measured != null && !check.valid) ...[FadeSlideIn(child: WarningBanner(check: check)), const SizedBox(height: 12)],
            // Grid adaptif: 2 kolom di HP sangat kecil, 3 kolom selebihnya.
            // Tinggi kartu tetap (ikut skala teks), jadi isi tidak terpotong.
            LayoutBuilder(builder: (context, c) => GridView(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              padding: EdgeInsets.zero,
              gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: c.maxWidth < 300 ? 2 : 3,
                mainAxisSpacing: 10,
                crossAxisSpacing: 10,
                mainAxisExtent: MediaQuery.textScalerOf(context).scale(122),
              ),
              children: [
                for (var i = 0; i < Metrics.home.length; i++)
                  FadeSlideIn(
                    delay: Duration(milliseconds: 220 + i * 60),
                    child: MetricTile(
                      spec: Metrics.home[i],
                      value: Metrics.home[i].valueOrNull(s),
                      onTap: Metrics.home[i].valueOrNull(s) == null
                          ? null
                          : () => showMetricSheet(context, Metrics.home[i], Metrics.home[i].valueOf(s)),
                    ),
                  ),
              ],
            )),
            const SizedBox(height: 6),
            const Center(child: Text('Ketuk kartu untuk penjelasan', style: TextStyle(fontSize: 11.5, color: SA.muted))),
            const SizedBox(height: 20),
            const FadeSlideIn(delay: Duration(milliseconds: 600), child: SectionHeader(title: 'Tanaman Rekomendasi')),
            FadeSlideIn(
              delay: const Duration(milliseconds: 660),
              child: _RecommendationTeaser(
                result: _recommendation,
                busy: _predicting,
                check: check,
                onAnalyze: _analyze,
                onReset: _resetRecommendation,
                onOpen: _openRecommendation,
              ),
            ),
          ],
        ],
      ),
    );
  }

  // ── Riwayat ───────────────────────────────────────────────────────────────

  Widget _history() => _HistoryView(
        records: _records,
        recommendations: _recHistory,
        lands: _lands,
        onOpenRecommendation: _openPastRecommendation,
        loading: _recordsLoading,
        onRefresh: _loadProfileAndHistory,
        onOpen: _openDetail,
        onGoHome: () => setState(() => _tab = 0),
      );
}

/// Lahan aktif di Home. Ketuk untuk ganti atau tambah lahan.
class _LandPill extends StatelessWidget {
  final Land? land;
  final VoidCallback onTap;
  const _LandPill({required this.land, required this.onTap});

  @override
  Widget build(BuildContext context) => Align(
        alignment: Alignment.centerLeft,
        child: Pressable(
          onTap: onTap,
          child: Container(
            padding: const EdgeInsets.fromLTRB(10, 6, 8, 6),
            decoration: BoxDecoration(
              color: SA.a(Colors.white, .6),
              borderRadius: BorderRadius.circular(99),
              border: Border.all(color: SA.a(Colors.white, .9)),
            ),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(land == null ? Icons.add_location_alt_outlined : Icons.place_rounded, size: 16, color: SA.forest),
              const SizedBox(width: 6),
              ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 220),
                child: Text(
                  land == null ? 'Tambah lahan' : 'Lahan: ${land!.name}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontWeight: FontWeight.w600, color: SA.forest, fontSize: 13),
                ),
              ),
              const Icon(Icons.expand_more_rounded, size: 18, color: SA.forest),
            ]),
          ),
        ),
      );
}

/// Satu baris di panel Notifikasi.
class _NoticeTile extends StatelessWidget {
  final _Notice notice;
  const _NoticeTile({required this.notice});

  @override
  Widget build(BuildContext context) {
    final (color, icon) = _noticeStyle(notice.kind);
    return Panel(
      radius: 16,
      padding: const EdgeInsets.all(12),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Container(
          width: 36,
          height: 36,
          decoration: BoxDecoration(color: SA.a(color, .14), shape: BoxShape.circle),
          child: Icon(icon, color: color, size: 20),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Expanded(child: Text(notice.title, style: TextStyle(fontWeight: FontWeight.w700, color: color))),
              Text(fmtTime(notice.time), style: const TextStyle(color: SA.muted, fontSize: 12)),
            ]),
            const SizedBox(height: 2),
            Text(notice.body, style: const TextStyle(fontSize: 13, height: 1.35)),
          ]),
        ),
      ]),
    );
  }
}

class _BottomNav extends StatelessWidget {
  final int index;
  final ValueChanged<int> onTap;
  const _BottomNav({required this.index, required this.onTap});

  @override
  Widget build(BuildContext context) {
    Widget item(int i, IconData icon, IconData active, String label) {
      final on = i == index;
      return Expanded(
        child: Pressable(
          onTap: () => onTap(i),
          scale: .94,
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 280),
            curve: Curves.easeOutCubic,
            height: 50,
            decoration: BoxDecoration(
              color: on ? SA.forest : Colors.transparent,
              borderRadius: BorderRadius.circular(99),
              boxShadow: on ? [BoxShadow(color: SA.a(SA.forest, .3), blurRadius: 12, offset: const Offset(0, 4))] : null,
            ),
            child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
              Icon(on ? active : icon, size: 22, color: on ? Colors.white : SA.muted),
              AnimatedSize(
                duration: const Duration(milliseconds: 280),
                curve: Curves.easeOutCubic,
                child: on
                    ? Padding(
                        padding: const EdgeInsets.only(left: 8),
                        child: Text(label, style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: Colors.white)),
                      )
                    : const SizedBox.shrink(),
              ),
            ]),
          ),
        ),
      );
    }

    return SafeArea(
      top: false,
      child: Align(
        alignment: Alignment.bottomCenter,
        heightFactor: 1,
        child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 360),
        child: Padding(
        padding: const EdgeInsets.fromLTRB(40, 0, 40, 14),
        child: Panel(
          radius: 99,
          blur: 24,
          padding: const EdgeInsets.all(6),
          child: Row(children: [
            item(0, Icons.home_outlined, Icons.home_rounded, 'Home'),
            const SizedBox(width: 6),
            item(1, Icons.history_rounded, Icons.history_rounded, 'Riwayat'),
          ]),
        ),
      ),
        ),
      ),
    );
  }
}

/// Tombol ikon bulat dari kaca, dengan titik merah opsional.
class _GlassIconButton extends StatelessWidget {
  final IconData icon;
  final String tooltip;
  final bool badge;
  final VoidCallback onTap;
  const _GlassIconButton({required this.icon, required this.tooltip, required this.onTap, this.badge = false});

  @override
  Widget build(BuildContext context) => Tooltip(
        message: tooltip,
        child: Stack(clipBehavior: Clip.none, children: [
          Panel(radius: 99, padding: const EdgeInsets.all(9), onTap: onTap, child: Icon(icon, size: 22, color: SA.ink)),
          if (badge)
            Positioned(
              right: 2,
              top: 2,
              child: Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(color: SA.bad, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 1.5)),
              ),
            ),
        ]),
      );
}

/// Kartu lahan hijau (wireframe "Lahan 1") — lokasi, waktu, status.
class _FieldCard extends StatelessWidget {
  final SensorData data;
  final bool live;
  final bool streaming;
  const _FieldCard({required this.data, required this.live, required this.streaming});

  @override
  Widget build(BuildContext context) {
    final t = readingTime(data);
    final check = checkReading(data);
    return Panel(
      dark: true,
      radius: 24,
      padding: EdgeInsets.zero,
      child: Stack(children: [
            const Positioned(right: 0, bottom: 0, width: 170, height: 70, child: CustomPaint(painter: _CardHillsPainter())),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 16, 10, 16),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(color: SA.a(Colors.white, .14), borderRadius: BorderRadius.circular(12)),
                    child: const Icon(Icons.location_on_rounded, color: Color(0xFFCDEBA8)),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(
                        streaming ? 'Pembacaan langsung' : 'Titik ukur terakhir',
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 16),
                      ),
                      FittedBox(
                        fit: BoxFit.scaleDown,
                        alignment: Alignment.centerLeft,
                        child: Text(
                          '${data.latitude.toStringAsFixed(5)}, ${data.longitude.toStringAsFixed(5)} · ${fmt(data.altitude)} mdpl',
                          style: TextStyle(color: SA.a(Colors.white, .75), fontSize: 12.5),
                        ),
                      ),
                    ]),
                  ),
                ]),
                const SizedBox(height: 14),
                Wrap(spacing: 8, runSpacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: [
                  if (!streaming) ...[
                    StatusPill(label: fmtDate(t), color: Colors.white, icon: Icons.calendar_today_rounded, background: SA.a(Colors.white, .14)),
                    StatusPill(label: fmtTime(t), color: Colors.white, icon: Icons.schedule_rounded, background: SA.a(Colors.white, .14)),
                  ],
                  StatusPill(
                    label: !check.valid ? 'Perlu ukur ulang' : (live ? 'Terdeteksi' : 'Memuat…'),
                    color: check.valid ? SA.forest : SA.bad,
                    icon: check.valid ? Icons.sensors_rounded : Icons.error_outline_rounded,
                    background: check.valid ? const Color(0xFFDDF0CF) : const Color(0xFFFCEAE6),
                  ),
                ]),
              ]),
            ),
          ]),
    );
  }
}

class _CardHillsPainter extends CustomPainter {
  const _CardHillsPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    for (var i = 0; i < 2; i++) {
      final p = Path()..moveTo(0, h);
      for (double x = 0; x <= w; x += 4) {
        p.lineTo(x, h * (.45 + i * .25) + math.sin(x / w * math.pi * (1.5 + i) + i) * 8);
      }
      p
        ..lineTo(w, h)
        ..close();
      canvas.drawPath(p, Paint()..color = SA.a(Colors.white, .06 + i * .04));
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _LoadingCard extends StatelessWidget {
  const _LoadingCard();

  @override
  Widget build(BuildContext context) => const Panel(
        padding: EdgeInsets.symmetric(vertical: 40),
        child: Center(
          child: Column(children: [
            CircularProgressIndicator(),
            SizedBox(height: 14),
            Text('Mengambil pembacaan sensor…', style: TextStyle(color: SA.muted)),
          ]),
        ),
      );
}

/// Nilai 0 untuk akun yang belum pernah mengukur.
final _noReading = SensorData.fromJson(const {});

class _EmptySensorCard extends StatelessWidget {
  final VoidCallback onRetry;
  const _EmptySensorCard({required this.onRetry});

  @override
  Widget build(BuildContext context) => Panel(
        padding: const EdgeInsets.all(20),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Container(
            width: 48,
            height: 48,
            decoration: BoxDecoration(color: SA.mint, borderRadius: BorderRadius.circular(14)),
            child: const Icon(Icons.sensors_off_rounded, color: SA.forest),
          ),
          const SizedBox(height: 14),
          Text('Belum ada pembacaan', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 4),
          const Text(
            'Nyalakan alat, tancapkan probe tegak lurus ke tanah, dan pastikan alat terhubung ke Wi-Fi. Data akan muncul otomatis di sini.',
            style: TextStyle(color: SA.muted, height: 1.45),
          ),
          const SizedBox(height: 14),
          OutlinedButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh_rounded, size: 18),
            label: const Text('Periksa lagi'),
            style: OutlinedButton.styleFrom(
              foregroundColor: SA.forest,
              side: const BorderSide(color: SA.line),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
            ),
          ),
        ]),
      );
}

/// Kartu "Tanaman Rekomendasi" di Home (wireframe: Cabai · Cocok untuk kondisi tanah saat ini).
class _RecommendationTeaser extends StatelessWidget {
  final PredictionResult? result;
  final bool busy;
  final DataCheck check;
  final VoidCallback onAnalyze;
  final VoidCallback onReset;
  final VoidCallback onOpen;
  const _RecommendationTeaser({required this.result, required this.busy, required this.check, required this.onAnalyze, required this.onReset, required this.onOpen});

  @override
  Widget build(BuildContext context) {
    final r = result;
    if (r == null) {
      return Panel(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            const _CropBadge(size: 52),
            const SizedBox(width: 14),
            Expanded(
              child: Text(
                check.valid
                    ? 'Analisis kondisi tanah terbaru untuk melihat tanaman pangan yang paling cocok.'
                    : 'Rekomendasi ditahan sampai data valid, supaya hasilnya tidak menyesatkan.',
                style: const TextStyle(height: 1.4),
              ),
            ),
          ]),
          const SizedBox(height: 14),
          PrimaryButton(label: busy ? 'Menganalisis…' : 'Analisis Tanah', icon: Icons.auto_awesome_rounded, busy: busy, onPressed: check.valid ? onAnalyze : null),
        ]),
      );
    }
    final top = r.topCrops.isNotEmpty ? r.topCrops.first : CropRecommendation(crop: r.crop, probability: r.confidence);
    return Column(children: [
      Panel(
        onTap: onOpen,
        padding: const EdgeInsets.all(12),
        child: Row(children: [
          const _CropBadge(size: 56),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(titleCase(top.crop), style: Theme.of(context).textTheme.titleLarge?.copyWith(fontSize: 18)),
              const SizedBox(height: 2),
              const Text('Pilihan utama', style: TextStyle(fontSize: 12.5, color: SA.muted, fontWeight: FontWeight.w600)),
            ]),
          ),
          Text('${fmt(top.probability)}%', style: numStyle(size: 16, color: SA.forest)),
          const Icon(Icons.chevron_right_rounded, color: SA.muted),
        ]),
      ),
      Align(
        alignment: Alignment.centerRight,
        child: TextButton.icon(
          onPressed: onReset,
          icon: const Icon(Icons.refresh_rounded, size: 18),
          label: const Text('Analisis ulang'),
        ),
      ),
    ]);
  }
}

class _CropBadge extends StatelessWidget {
  final double size;
  final bool onDark;
  const _CropBadge({this.size = 52, this.onDark = false});

  @override
  Widget build(BuildContext context) => Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          color: onDark ? SA.a(Colors.white, .15) : SA.mint,
          borderRadius: BorderRadius.circular(size * .3),
        ),
        child: Icon(Icons.eco_rounded, color: onDark ? const Color(0xFFCDEBA8) : SA.leaf, size: size * .52),
      );
}

// ═════════════════════════════════════════════════════════════════════════════
// REKOMENDASI
// ═════════════════════════════════════════════════════════════════════════════

class FlowRecommendation extends StatelessWidget {
  final PredictionResult result;
  final SensorData basis;
  const FlowRecommendation({super.key, required this.result, required this.basis});

  @override
  Widget build(BuildContext context) {
    final crops = result.topCrops.isNotEmpty ? result.topCrops : [CropRecommendation(crop: result.crop, probability: result.confidence)];
    final top = crops.first;
    final others = crops.skip(1).take(2).toList(); // tampil 3: utama + 2 alternatif
    final t = readingTime(basis);

    return _GlassPage(
      title: 'Rekomendasi Tanaman',
      children: [
          // Kartu utama
          FadeSlideIn(child: Panel(
            dark: true,
            radius: 26,
            padding: const EdgeInsets.all(20),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const _CropBadge(size: 44, onDark: true),
                  const SizedBox(height: 14),
                  Text('PILIHAN UTAMA', style: TextStyle(fontSize: 11, letterSpacing: 1.2, fontWeight: FontWeight.w600, color: SA.a(Colors.white, .7))),
                  const SizedBox(height: 2),
                  Text(titleCase(top.crop), style: SAFonts.text(const TextStyle(fontSize: 26, fontWeight: FontWeight.w700, color: Colors.white, height: 1.1))),
                ]),
              ),
              const SizedBox(width: 12),
              ScoreRing(percent: top.probability, color: const Color(0xFFCDEBA8), size: 118),
            ]),
          )),
          const SizedBox(height: 14),

          // Dasar perhitungan
          FadeSlideIn(delay: const Duration(milliseconds: 100), child: Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Berdasarkan pengukuran ${fmtDate(t)}, ${fmtTime(t)}', style: const TextStyle(fontSize: 12.5, color: SA.muted)),
              const SizedBox(height: 12),
              Row(children: [
                for (final m in [Metrics.n, Metrics.p, Metrics.k, Metrics.ph]) ...[
                  Expanded(
                    child: Container(
                      padding: const EdgeInsets.symmetric(vertical: 10),
                      decoration: BoxDecoration(color: m.tone.bg, borderRadius: BorderRadius.circular(14)),
                      child: Column(children: [
                        Text(m.short, style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: m.tone.fg)),
                        const SizedBox(height: 2),
                        Text(fmt(m.valueOf(basis), m.decimals), style: numStyle(size: 17, color: m.tone.fg)),
                      ]),
                    ),
                  ),
                  if (m != Metrics.ph) const SizedBox(width: 8),
                ],
              ]),
            ]),
          )),

          if (others.isNotEmpty) ...[
            const SizedBox(height: 22),
            const FadeSlideIn(delay: Duration(milliseconds: 180), child: SectionHeader(title: 'Alternatif lainnya')),
            for (var i = 0; i < others.length; i++)
              FadeSlideIn(
                delay: Duration(milliseconds: 240 + i * 80),
                child: Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Panel(
                  padding: const EdgeInsets.all(12),
                  child: Row(children: [
                    const _CropBadge(size: 44),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Row(children: [
                          Expanded(child: Text(titleCase(others[i].crop), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15))),
                          Text('${fmt(others[i].probability)}%', style: numStyle(size: 14, color: SA.forest)),
                        ]),
                        const SizedBox(height: 8),
                        TweenAnimationBuilder<double>(
                          tween: Tween(begin: 0, end: (others[i].probability / 100).clamp(0.0, 1.0).toDouble()),
                          duration: Duration(milliseconds: 900 + i * 120),
                          curve: Curves.easeOutCubic,
                          builder: (_, v, __) => ClipRRect(
                            borderRadius: BorderRadius.circular(6),
                            child: LinearProgressIndicator(
                              value: v,
                              minHeight: 6,
                              backgroundColor: SA.a(Colors.white, .6),
                              valueColor: AlwaysStoppedAnimation(suitability(others[i].probability).color),
                            ),
                          ),
                        ),
                      ]),
                    ),
                  ]),
                ),
              )),
          ],
          const SizedBox(height: 12),
          const Panel(
            tint: SA.mint,
            radius: 16,
            padding: EdgeInsets.all(14),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Icon(Icons.info_outline_rounded, size: 18, color: SA.forest),
              SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Indeks kesesuaian adalah perkiraan kecocokan lahan untuk tiap tanaman — bukan kepastian mutlak. Gunakan sebagai bahan pertimbangan sebelum menanam.',
                  style: TextStyle(fontSize: 12.5, height: 1.45),
                ),
              ),
            ]),
          ),
      ],
    );
  }
}

/// Kerangka halaman sekunder: latar dedaunan + bilah judul kaca.
class _GlassPage extends StatelessWidget {
  final String title;
  final List<Widget> children;
  const _GlassPage({required this.title, required this.children});

  @override
  Widget build(BuildContext context) => Scaffold(
        body: GreeneryBackdrop(
          child: SafeArea(
            bottom: false,
            child: ContentWidth(child: Column(children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(14, 8, 14, 6),
                child: Row(children: [
                  _GlassIconButton(tooltip: 'Kembali', icon: Icons.arrow_back_rounded, onTap: () => Navigator.pop(context)),
                  const SizedBox(width: 12),
                  Expanded(child: Text(title, style: Theme.of(context).textTheme.titleLarge)),
                ]),
              ),
              Expanded(
                child: ListView(
                  padding: EdgeInsets.fromLTRB(18, 8, 18, 28 + MediaQuery.of(context).padding.bottom),
                  children: children,
                ),
              ),
            ])),
          ),
        ),
      );
}

// ═════════════════════════════════════════════════════════════════════════════
// RIWAYAT
// ═════════════════════════════════════════════════════════════════════════════

enum _Range { all, today, week }

enum _HistoryKind { recommendation, measurement }

class _HistoryView extends StatefulWidget {
  final List<Map<String, dynamic>> records;
  final List<RecommendationRecord> recommendations;
  final List<Land> lands;
  final ValueChanged<RecommendationRecord> onOpenRecommendation;
  final bool loading;
  final Future<void> Function() onRefresh;
  final ValueChanged<SensorData> onOpen;
  final VoidCallback onGoHome;
  const _HistoryView({
    required this.records,
    required this.recommendations,
    required this.lands,
    required this.onOpenRecommendation,
    required this.loading,
    required this.onRefresh,
    required this.onOpen,
    required this.onGoHome,
  });

  @override
  State<_HistoryView> createState() => _HistoryViewState();
}

class _HistoryViewState extends State<_HistoryView> {
  _HistoryKind? _kind; // null = halaman pilihan riwayat
  _Range _range = _Range.all;
  bool _validOnly = false;
  int? _landFilter; // null = semua lahan

  /// Filter lahan hanya muncul jika akun punya lebih dari satu lahan.
  bool get _multiLand => widget.lands.length > 1;
  bool _inLand(Object? landId) => !_multiLand || _landFilter == null || '$landId' == '$_landFilter';

  static double _n(dynamic v) => v is num ? v.toDouble() : double.tryParse('$v') ?? 0;

  static SensorData _toSensor(Map<String, dynamic> x, DateTime t) => SensorData.fromJson({
        'N': _n(x['nitrogen']),
        'P': _n(x['phosphorus']),
        'K': _n(x['potassium']),
        'temperature': _n(x['temperature']),
        'humidity': _n(x['humidity']),
        'pH': _n(x['ph']),
        'ec': _n(x['ec']),
        'lat': _n(x['latitude']),
        'lon': _n(x['longitude']),
        'alt': _n(x['altitude']),
        'sat': 0,
        'timestamp': t.millisecondsSinceEpoch / 1000,
        'status_mqtt': 'HISTORY',
      });

  void _filterSheet() => showGlassSheet<void>(
        context,
        (c) => StatefulBuilder(
          builder: (c, setSheet) => Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Filter', style: Theme.of(c).textTheme.titleLarge),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Hanya data valid'),
              subtitle: const Text('Sembunyikan pengukuran yang perlu diukur ulang'),
              value: _validOnly,
              onChanged: (v) {
                setSheet(() {});
                setState(() => _validOnly = v);
              },
            ),
          ]),
        ),
      );

  bool _inRange(DateTime t) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    if (_range == _Range.today) return !t.isBefore(today);
    if (_range == _Range.week) return !t.isBefore(today.subtract(const Duration(days: 6)));
    return true;
  }

  void _open(_HistoryKind k) => setState(() {
        _kind = k;
        _range = _Range.all;
        _landFilter = null;
      });

  @override
  Widget build(BuildContext context) {
    final kind = _kind;
    if (kind == null) return _menu();
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) setState(() => _kind = null);
      },
      child: kind == _HistoryKind.recommendation ? _recommendationList() : _measurementList(),
    );
  }

  /// Halaman histori: pilih Riwayat Rekomendasi atau Riwayat Pengukuran.
  Widget _menu() {
    Widget option(_HistoryKind k, IconData icon, String title, String subtitle, int count) => Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Panel(
            onTap: () => _open(k),
            radius: 20,
            padding: const EdgeInsets.all(16),
            child: Row(children: [
              Container(
                width: 52,
                height: 52,
                decoration: BoxDecoration(color: SA.mint, borderRadius: BorderRadius.circular(16)),
                child: Icon(icon, color: SA.forest, size: 26),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 2),
                  Text(subtitle, style: const TextStyle(color: SA.muted, fontSize: 12.5)),
                ]),
              ),
              Text('$count', style: numStyle(size: 16, color: SA.forest)),
              const Icon(Icons.chevron_right_rounded, color: SA.muted),
            ]),
          ),
        );
    return RefreshIndicator(
      onRefresh: widget.onRefresh,
      child: ListView(padding: const EdgeInsets.fromLTRB(18, 14, 18, 110), children: [
        Row(children: [
          const Icon(Icons.calendar_month_rounded, color: SA.forest),
          const SizedBox(width: 8),
          Text('Riwayat', style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontSize: 22)),
        ]),
        const SizedBox(height: 16),
        option(_HistoryKind.recommendation, Icons.eco_rounded, 'Riwayat Rekomendasi', 'Hasil analisis tanaman sebelumnya', widget.recommendations.length),
        option(_HistoryKind.measurement, Icons.sensors_rounded, 'Riwayat Pengukuran', 'Data sensor yang tercatat', widget.records.length),
      ]),
    );
  }

  Widget _header(String title, {Widget? action}) => Padding(
        padding: const EdgeInsets.fromLTRB(6, 14, 8, 0),
        child: Row(children: [
          IconButton(tooltip: 'Kembali', icon: const Icon(Icons.arrow_back_rounded, color: SA.forest), onPressed: () => setState(() => _kind = null)),
          Expanded(child: Text(title, style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontSize: 22))),
          if (action != null) ...[action, const SizedBox(width: 10)],
        ]),
      );

  Widget _chips() => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        if (_multiLand)
          SizedBox(
            height: 52,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.fromLTRB(18, 10, 18, 2),
              children: [
                _landChip('Semua lahan', null),
                for (final l in widget.lands) _landChip(l.name, l.id),
              ],
            ),
          ),
        SizedBox(
          height: 58,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(18, 10, 18, 8),
            children: [_chip('Semua', _Range.all), _chip('Hari ini', _Range.today), _chip('7 hari', _Range.week)],
          ),
        ),
      ]);

  Widget _landChip(String label, int? id) {
    final on = _landFilter == id;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        avatar: Icon(id == null ? Icons.layers_outlined : Icons.place_rounded, size: 16, color: on ? Colors.white : SA.forest),
        label: Text(label),
        selected: on,
        showCheckmark: false,
        onSelected: (_) => setState(() => _landFilter = id),
        labelStyle: TextStyle(fontWeight: FontWeight.w600, color: on ? Colors.white : SA.forest),
        selectedColor: SA.leaf,
        backgroundColor: SA.a(SA.mint, .6),
        side: BorderSide(color: on ? SA.leaf : SA.a(Colors.white, .9)),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        padding: const EdgeInsets.symmetric(horizontal: 6),
      ),
    );
  }

  Widget _empty(String title, String body) => ListView(padding: const EdgeInsets.all(18), children: [
        Panel(
          padding: EdgeInsets.zero,
          child: Column(children: [
            const SizedBox(height: 28),
            Container(
              width: 56,
              height: 56,
              decoration: const BoxDecoration(color: SA.mint, shape: BoxShape.circle),
              child: const Icon(Icons.history_rounded, color: SA.forest, size: 28),
            ),
            const SizedBox(height: 12),
            Text(title, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 4),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 24),
              child: Text(body, textAlign: TextAlign.center, style: const TextStyle(color: SA.muted)),
            ),
            TextButton(onPressed: widget.onGoHome, child: const Text('Kembali ke Home')),
            const SizedBox(height: 60, width: double.infinity, child: CustomPaint(painter: UrbanSproutsPainter())),
          ]),
        ),
      ]);

  Widget _recommendationList() {
    final items = widget.recommendations.where((r) => _inRange(r.time) && _inLand(r.landId)).toList()..sort((a, b) => b.time.compareTo(a.time));
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _header('Riwayat Rekomendasi'),
      _chips(),
      Expanded(
        child: items.isEmpty
            ? _empty('Belum ada rekomendasi', 'Tekan Analisis Tanah di Home untuk mendapatkan rekomendasi tanaman.')
            : ListView.separated(
                key: ValueKey('rec$_range$_landFilter'),
                padding: EdgeInsets.fromLTRB(18, 4, 18, 110 + MediaQuery.of(context).padding.bottom),
                itemCount: items.length,
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (_, i) => FadeSlideIn(
                  delay: Duration(milliseconds: math.min(i, 8) * 50),
                  child: _RecommendationTile(record: items[i], showLand: _multiLand, onTap: () => widget.onOpenRecommendation(items[i])),
                ),
              ),
      ),
    ]);
  }

  Widget _measurementList() {
    final items = <(DateTime, SensorData, String)>[];
    for (final x in widget.records) {
      final t = DateTime.tryParse('${x['created_at'] ?? ''}')?.toLocal();
      if (t == null || !_inRange(t) || !_inLand(x['land_id'])) continue;
      final d = _toSensor(x, t);
      if (_validOnly && !checkReading(d).valid) continue;
      final land = x['land_name'] == null ? null : 'Lahan · ${x['land_name']}';
      final source = x['source'] == 'device'
          ? 'Data ESP32 · ${x['device_id'] ?? 'Sensor'}'
          : x['account_username'] != null
              ? ['Akun · ${x['account_username']}', if (land != null) land].join('   ')
              : land ?? 'Histori akun';
      items.add((t, d, source));
    }
    items.sort((a, b) => b.$1.compareTo(a.$1));

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      _header('Riwayat Pengukuran', action: _GlassIconButton(tooltip: 'Filter', icon: Icons.filter_alt_outlined, badge: _validOnly, onTap: _filterSheet)),
      _chips(),
      Expanded(
        child: RefreshIndicator(
          onRefresh: widget.onRefresh,
          child: widget.loading
              ? ListView(children: const [SizedBox(height: 120), Center(child: CircularProgressIndicator())])
              : items.isEmpty
                  ? _empty('Belum ada pengukuran', 'Setiap pembacaan dari alat akan tercatat otomatis di sini.')
                  : ListView.separated(
                      key: ValueKey('$_range$_validOnly$_landFilter'),
                      padding: EdgeInsets.fromLTRB(18, 4, 18, 110 + MediaQuery.of(context).padding.bottom),
                      itemCount: items.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 10),
                      itemBuilder: (_, i) => FadeSlideIn(
                        delay: Duration(milliseconds: math.min(i, 8) * 50),
                        child: _HistoryTile(time: items[i].$1, data: items[i].$2, source: items[i].$3, onTap: () => widget.onOpen(items[i].$2)),
                      ),
                    ),
        ),
      ),
    ]);
  }

  Widget _chip(String label, _Range r) {
    final on = _range == r;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: on,
        showCheckmark: false,
        onSelected: (_) => setState(() => _range = r),
        labelStyle: TextStyle(fontWeight: FontWeight.w600, color: on ? Colors.white : SA.ink),
        selectedColor: SA.forest,
        backgroundColor: SA.a(Colors.white, .55),
        side: BorderSide(color: on ? SA.forest : SA.a(Colors.white, .9)),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(99)),
        padding: const EdgeInsets.symmetric(horizontal: 10),
      ),
    );
  }
}

class _RecommendationTile extends StatelessWidget {
  final RecommendationRecord record;
  final bool showLand;
  final VoidCallback onTap;
  const _RecommendationTile({required this.record, required this.onTap, this.showLand = false});

  @override
  Widget build(BuildContext context) {
    final crops = record.result.topCrops;
    final top = crops.first;
    final others = crops.skip(1).take(2).map((c) => '${titleCase(c.crop)} ${fmt(c.probability)}%').join(' · ');
    return Panel(
      onTap: onTap,
      radius: 18,
      padding: const EdgeInsets.fromLTRB(12, 12, 6, 12),
      child: Row(children: [
        const _CropBadge(size: 46),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text.rich(TextSpan(children: [
              TextSpan(text: fmtDate(record.time), style: const TextStyle(fontWeight: FontWeight.w700, color: SA.forest)),
              TextSpan(text: '   ${fmtTime(record.time)}', style: const TextStyle(color: SA.muted, fontSize: 12.5)),
            ])),
            const SizedBox(height: 4),
            Row(children: [
              Expanded(child: Text(titleCase(top.crop), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15), maxLines: 1, overflow: TextOverflow.ellipsis)),
              Text('${fmt(top.probability)}%', style: numStyle(size: 14, color: SA.forest)),
            ]),
            if (others.isNotEmpty) ...[
              const SizedBox(height: 3),
              Text(others, style: const TextStyle(fontSize: 12, color: SA.muted), maxLines: 1, overflow: TextOverflow.ellipsis),
            ],
            if (showLand && record.landName != null) ...[
              const SizedBox(height: 3),
              Text('Lahan · ${record.landName}', style: const TextStyle(fontSize: 10.5, color: SA.forest, fontWeight: FontWeight.w600), maxLines: 1, overflow: TextOverflow.ellipsis),
            ],
          ]),
        ),
        const Icon(Icons.chevron_right_rounded, color: SA.muted),
      ]),
    );
  }
}

class _HistoryTile extends StatelessWidget {
  final DateTime time;
  final SensorData data;
  final String source;
  final VoidCallback onTap;
  const _HistoryTile({required this.time, required this.data, required this.source, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final check = checkReading(data);
    return Panel(
      onTap: onTap,
      radius: 18,
      padding: const EdgeInsets.fromLTRB(12, 12, 6, 12),
      child: Row(children: [
        Container(
          width: 46,
          height: 46,
          decoration: BoxDecoration(color: check.valid ? SA.mint : const Color(0xFFFCEAE6), borderRadius: BorderRadius.circular(14)),
          child: Icon(check.valid ? Icons.eco_rounded : Icons.error_outline_rounded, color: check.valid ? SA.leaf : SA.bad),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text.rich(TextSpan(children: [
              TextSpan(text: fmtDate(time), style: const TextStyle(fontWeight: FontWeight.w700, color: SA.forest)),
              TextSpan(text: '   ${fmtTime(time)}', style: const TextStyle(color: SA.muted, fontSize: 12.5)),
            ])),
            const SizedBox(height: 4),
            Text(
              'N ${fmt(data.n)} · P ${fmt(data.p)} · K ${fmt(data.k)} · pH ${fmt(data.pH, 1)}',
              style: const TextStyle(fontSize: 12.5, color: SA.muted, fontFeatures: [FontFeature.tabularFigures()]),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            const SizedBox(height: 3),
            Text(source, style: const TextStyle(fontSize: 10.5, color: SA.forest, fontWeight: FontWeight.w600), maxLines: 1, overflow: TextOverflow.ellipsis),
          ]),
        ),
        const Icon(Icons.chevron_right_rounded, color: SA.muted),
      ]),
    );
  }
}

// ═════════════════════════════════════════════════════════════════════════════
// DETAIL KONDISI LAHAN
// ═════════════════════════════════════════════════════════════════════════════

class FlowSoilDetail extends StatelessWidget {
  /// Berubah otomatis saat data live dari alat masuk.
  final ValueListenable<SensorData> data;
  const FlowSoilDetail({super.key, required this.data});

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<SensorData>(
        valueListenable: data,
        builder: (context, data, _) => _build(context, data),
      );

  Widget _build(BuildContext context, SensorData data) {
    final t = readingTime(data);
    final check = checkReading(data);
    // Parameter yang ada datanya (data udara tidak ada di pengukuran lama).
    final metrics = Metrics.all.where((m) => m.valueOrNull(data) != null).toList();
    final idealCount = metrics.where((m) => m.levelOf(m.valueOf(data)) == Level.ideal).length;

    return _GlassPage(
      title: 'Detail Kondisi Lahan',
      children: [
          Panel(
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(fmtDay(t), style: const TextStyle(color: SA.muted, fontSize: 13)),
                  const SizedBox(height: 4),
                  Text.rich(
                    TextSpan(children: [
                      TextSpan(text: '$idealCount', style: numStyle(size: 26, color: SA.leaf)),
                      TextSpan(text: ' / ${metrics.length} parameter ideal'),
                    ]),
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  const SizedBox(height: 10),
                  Wrap(spacing: 8, runSpacing: 8, children: [
                    StatusPill(label: 'Pukul ${fmtTime(t)}', color: SA.forest, icon: Icons.schedule_rounded),
                    StatusPill(label: check.valid ? 'Tervalidasi' : 'Perlu ukur ulang', color: check.valid ? SA.ok : SA.bad),
                  ]),
                ]),
              ),
            ]),
          ),
          if (!check.valid) ...[const SizedBox(height: 12), WarningBanner(check: check)],
          const SizedBox(height: 14),
          Panel(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
            child: Column(children: [
              for (var i = 0; i < metrics.length; i++) ...[
                if (i > 0) const Divider(),
                MetricRow(spec: metrics[i], value: metrics[i].valueOf(data)),
              ],
            ]),
          ),
          const SizedBox(height: 14),
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Row(children: [
                Icon(Icons.location_on_outlined, color: SA.forest),
                SizedBox(width: 6),
                Text('Lokasi pengukuran', style: TextStyle(fontWeight: FontWeight.w700)),
              ]),
              const SizedBox(height: 10),
              _kv('Latitude', data.latitude.toStringAsFixed(6)),
              _kv('Longitude', data.longitude.toStringAsFixed(6)),
              _kv('Ketinggian', '${fmt(data.altitude)} mdpl'),
            ]),
          ),
          const SizedBox(height: 14),
          const Text(
            'Rentang ideal adalah acuan umum tanaman pangan dan dapat berbeda per komoditas. Rekomendasi akhir tetap ditentukan oleh model.',
            style: TextStyle(fontSize: 12, color: SA.muted, height: 1.45),
          ),
      ],
    );
  }

  Widget _kv(String k, String v) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(children: [
          SizedBox(width: 100, child: Text(k, style: const TextStyle(color: SA.muted))),
          Expanded(child: Text(v, style: const TextStyle(fontWeight: FontWeight.w600, fontFeatures: [FontFeature.tabularFigures()]))),
        ]),
      );
}
