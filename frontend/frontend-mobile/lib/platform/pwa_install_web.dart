// Versi web: memanggil fungsi saPwa* yang didefinisikan di web/index.html.
import 'dart:js_interop';

@JS('saPwaCanPrompt')
external bool _canPrompt();

@JS('saPwaStandalone')
external bool _standalone();

@JS('saPwaPrompt')
external JSPromise<JSString> _prompt();

/// Apakah tombol "Pasang aplikasi" relevan di platform ini.
bool get pwaSupported => true;

/// Sudah dibuka sebagai aplikasi terpasang (bukan tab browser)?
bool pwaIsStandalone() {
  try {
    return _standalone();
  } catch (_) {
    return false;
  }
}

/// Browser siap menampilkan dialog pasang bawaan?
/// Catatan: browser hanya menyediakannya di halaman HTTPS.
bool pwaCanPrompt() {
  try {
    return _canPrompt();
  } catch (_) {
    return false;
  }
}

/// Tampilkan dialog pasang bawaan. Hasil: 'accepted', 'dismissed', atau 'unavailable'.
Future<String> pwaPrompt() async {
  try {
    return (await _prompt().toDart).toDart;
  } catch (_) {
    return 'unavailable';
  }
}
