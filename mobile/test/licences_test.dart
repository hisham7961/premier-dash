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
}
