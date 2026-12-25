import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Token desain Smartic Agro V2 — tema "Kebun Pagi".
///
/// Mengikuti wireframe proposal (Bab 5.2.4): latar krem, hijau tua untuk
/// aksi, kartu sensor pastel per parameter. Kaca buram hanya dipakai di
/// Welcome & Login, di atas pemandangan bukit + siluet kota (urban farming).
class SA {
  SA._();

  // Permukaan
  static const cream = Color(0xFFF5F3EA);
  static const surface = Color(0xFFFFFFFF);
  static const line = Color(0xFFE7E3D6);

  // Teks
  static const ink = Color(0xFF1E2B22);
  static const muted = Color(0xFF6B7469);

  // Merek
  static const forest = Color(0xFF2E5E3A);
  static const forestDeep = Color(0xFF1F4529);
  static const leaf = Color(0xFF5E9C4C);
  static const mint = Color(0xFFE3F0DC);
  static const logo = Color(0xFF1F5A2E); // warna logo daun & tulisan merek

  // Pemandangan
  static const skyTop = Color(0xFFCFE3EC);
  static const skyLow = Color(0xFFF4F1E2);
  static const hills = [Color(0xFFB9D3A4), Color(0xFF94BC7C), Color(0xFF6E9F5A), Color(0xFF4F8343)];
  static const city = Color(0xFFA9C2B4);

  // Status
  static const ok = Color(0xFF3E8E41);
  static const warn = Color(0xFFC98A12);
  static const bad = Color(0xFFC8493A);

  static Color a(Color c, double opacity) => c.withAlpha((opacity * 255).round());

  static List<BoxShadow> get softShadow => [
        BoxShadow(color: a(const Color(0xFF2E5E3A), .07), blurRadius: 18, offset: const Offset(0, 6)),
      ];
}

/// Pasangan warna pastel per parameter (latar kartu, warna teks/angka).
class Tone {
  final Color bg;
  final Color fg;
  const Tone(this.bg, this.fg);

  static const n = Tone(Color(0xFFE4F1DC), Color(0xFF3E7B2E));
  static const p = Tone(Color(0xFFFBF0D2), Color(0xFFB07A10));
  static const k = Tone(Color(0xFFFBE3DE), Color(0xFFC0483A));
  static const ph = Tone(Color(0xFFE1ECF8), Color(0xFF2F6EA8));
  static const temp = Tone(Color(0xFFFBE4EC), Color(0xFFC2456E));
  static const moist = Tone(Color(0xFFDDF1F2), Color(0xFF22818A));
  static const ec = Tone(Color(0xFFECE5F8), Color(0xFF6E4FB0));
  static const airTemp = Tone(Color(0xFFFCEBDD), Color(0xFFC0641F));
  static const airHum = Tone(Color(0xFFE0EEFA), Color(0xFF2B78B8));
}

/// Font: Outfit. [enabled] dimatikan di widget test agar tidak mengunduh font.
class SAFonts {
  SAFonts._();
  static bool enabled = true;

  static TextStyle text(TextStyle s) => enabled ? GoogleFonts.outfit(textStyle: s) : s;

  /// Font merek untuk tulisan "Smartic Agro" (Big Shoulders Display).
  static TextStyle brand(TextStyle s) => enabled ? GoogleFonts.bigShouldersDisplay(textStyle: s) : s;
}

/// Gaya angka sensor: tebal, angka tabular.
TextStyle numStyle({double size = 22, Color color = SA.ink, FontWeight weight = FontWeight.w700}) =>
    SAFonts.text(TextStyle(fontSize: size, fontWeight: weight, color: color, height: 1.05, letterSpacing: -.4, fontFeatures: const [FontFeature.tabularFigures()]));

ThemeData smarticTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: SA.forest,
    primary: SA.forest,
    secondary: SA.leaf,
    surface: SA.surface,
    onSurface: SA.ink,
    error: SA.bad,
  );

  const base = TextTheme(
    displaySmall: TextStyle(fontSize: 34, fontWeight: FontWeight.w700, height: 1.08, letterSpacing: -.8, color: SA.ink),
    headlineSmall: TextStyle(fontSize: 26, fontWeight: FontWeight.w700, letterSpacing: -.5, color: SA.ink),
    titleLarge: TextStyle(fontSize: 20, fontWeight: FontWeight.w700, letterSpacing: -.3, color: SA.ink),
    titleMedium: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: SA.ink),
    bodyLarge: TextStyle(fontSize: 16, height: 1.45, color: SA.ink),
    bodyMedium: TextStyle(fontSize: 14, height: 1.45, color: SA.ink),
    bodySmall: TextStyle(fontSize: 12, height: 1.4, color: SA.muted),
    labelLarge: TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
    labelSmall: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, letterSpacing: 1.1, color: SA.muted),
  );

  OutlineInputBorder border(Color c, [double w = 1]) => OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: BorderSide(color: c, width: w),
      );

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: SA.cream,
    textTheme: SAFonts.enabled ? GoogleFonts.outfitTextTheme(base) : base,
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: SA.a(Colors.white, .85),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      labelStyle: const TextStyle(color: SA.muted),
      floatingLabelStyle: const TextStyle(color: SA.forest, fontWeight: FontWeight.w600),
      prefixIconColor: SA.muted,
      suffixIconColor: SA.muted,
      border: border(SA.line),
      enabledBorder: border(SA.line),
      focusedBorder: border(SA.forest, 1.6),
      errorBorder: border(SA.bad),
      focusedErrorBorder: border(SA.bad, 1.6),
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: SA.forestDeep,
      contentTextStyle: const TextStyle(color: Colors.white),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(foregroundColor: SA.forest, textStyle: const TextStyle(fontWeight: FontWeight.w600)),
    ),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: SA.forest),
    dividerTheme: const DividerThemeData(color: SA.line, space: 1, thickness: 1),
    bottomSheetTheme: const BottomSheetThemeData(backgroundColor: SA.surface, surfaceTintColor: Colors.transparent),
    appBarTheme: const AppBarTheme(backgroundColor: SA.cream, surfaceTintColor: Colors.transparent, foregroundColor: SA.ink, elevation: 0),
  );
}
