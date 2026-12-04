import 'package:flutter_test/flutter_test.dart';
import 'package:smartic/main.dart';
import 'package:smartic/ui/smartic_theme.dart';

void main() {
  testWidgets('Smartic app loads welcome screen', (WidgetTester tester) async {
    // Jangan unduh Google Fonts saat test.
    SAFonts.enabled = false;

    await tester.pumpWidget(const SmarticFlow());
    // Tunggu animasi masuk (logo, tulisan, tombol) selesai.
    await tester.pump(const Duration(seconds: 2));

    expect(find.text('Smartic Agro'), findsOneWidget);
    expect(find.text('Selamat Datang!'), findsOneWidget);
    expect(find.text('Mulai'), findsOneWidget);
  });
}
