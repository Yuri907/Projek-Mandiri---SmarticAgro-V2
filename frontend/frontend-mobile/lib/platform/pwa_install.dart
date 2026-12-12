/// Pasang aplikasi (PWA) dari browser.
///
/// Di web memakai fungsi JavaScript di `web/index.html`; di Android/iOS
/// native semuanya no-op karena aplikasinya sudah terpasang.
library;

export 'pwa_install_stub.dart' if (dart.library.js_interop) 'pwa_install_web.dart';
