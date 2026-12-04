import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:smartic/main.dart';
import 'package:smartic/ui/smartic_theme.dart';

/// Memastikan layar Welcome tidak overflow di berbagai ukuran layar.
void main() {
  const sizes = {
    'HP kecil (iPhone SE 1st)': Size(320, 568),
    'HP besar (Pixel 7)': Size(412, 915),
    'HP mendatar': Size(915, 412),
    'Tablet (iPad)': Size(820, 1180),
  };

  for (final entry in sizes.entries) {
    testWidgets('Welcome tanpa overflow — ${entry.key}', (tester) async {
      SAFonts.enabled = false;
      tester.view.physicalSize = entry.value;
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(const SmarticFlow());
      await tester.pump(const Duration(seconds: 2));

      // Overflow memicu exception di test; pastikan tidak ada.
      expect(tester.takeException(), isNull);
      expect(find.text('Mulai'), findsOneWidget);

      // Di layar lebar, tombol tidak boleh melebihi lebar konten maksimum.
      final button = tester.getSize(find.widgetWithText(FilledButton, 'Mulai'));
      expect(button.width, lessThanOrEqualTo(480));
    });
  }
}
