// Versi non-web: aplikasi native sudah terpasang, jadi tombol pasang tidak perlu.

/// Apakah tombol "Pasang aplikasi" relevan di platform ini.
bool get pwaSupported => false;

/// Sudah dibuka sebagai aplikasi terpasang (bukan tab browser)?
bool pwaIsStandalone() => true;

/// Browser siap menampilkan dialog pasang bawaan?
bool pwaCanPrompt() => false;

/// Buka alamat di browser (tidak dipakai di aplikasi native).
void pwaOpenUrl(String url) {}

/// Tampilkan dialog pasang bawaan. Hasil: 'accepted', 'dismissed', atau 'unavailable'.
Future<String> pwaPrompt() async => 'unavailable';
