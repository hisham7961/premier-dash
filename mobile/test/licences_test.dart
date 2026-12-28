import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/notices.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('the licences of the app name where the pictures of the office come from', () async {
    registerNotices();
    final ours = await LicenseRegistry.licenses
        .where((entry) => entry.packages.contains('Premier Virtual Office'))
        .toList();

    expect(ours, hasLength(1));
    final words = ours.single.paragraphs.map((one) => one.text).join(' ');
    expect(words, contains('Copyright (c) 2020 Microsoft'));
    expect(words, contains('Permission is hereby granted'));
    expect(words, contains('Poly Haven'));
  });

  test(
    'the licences of the app hold those the typefaces and the icons ask to go with them',
    () async {
      for (final (whose, said) in [
        ('Alexandria', 'SIL OPEN FONT LICENSE Version 1.1'),
        ('Geist', 'SIL OPEN FONT LICENSE Version 1.1'),
        ('Lucide', 'Lucide Icons and Contributors'),
      ]) {
        final ours = await LicenseRegistry.licenses
            .where((entry) => entry.packages.contains(whose))
            .toList();

        expect(ours, isNotEmpty, reason: whose);
        expect(ours.first.paragraphs.map((one) => one.text).join(' '), contains(said));
      }
    },
  );
}
