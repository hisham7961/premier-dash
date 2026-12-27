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

  test('the licences of the app hold the one the typeface asks to go with it', () async {
    final ours = await LicenseRegistry.licenses
        .where((entry) => entry.packages.contains('Alexandria'))
        .toList();

    expect(ours, isNotEmpty);
    expect(
      ours.first.paragraphs.map((one) => one.text).join(' '),
      contains('SIL OPEN FONT LICENSE Version 1.1'),
    );
  });
}
