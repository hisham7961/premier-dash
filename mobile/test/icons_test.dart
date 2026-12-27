/// Icons whose shape carries meaning must not be mirrored in Arabic, and all of them have one door.
///
/// A chevron, a back arrow and a "send" point the way the reader is going, and the reader is mirrored. An icon
/// that depicts a thing is not: a rising line reversed is a line that falls, on a tab above charts that still
/// plot time from left to right, and a reversed sigma is no sigma. `lib/ui/kit/signs.dart` is the one file that
/// says which icon is which, so the rule is held there and nowhere else is an icon named.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';

const kit = 'lib/ui/kit/signs.dart';

/// Source with its comments taken out, so a rule explained in prose is not read as a breach of itself.
String withoutComments(String source) => source
    .replaceAll(RegExp(r'/\*.*?\*/', dotAll: true), '')
    .replaceAll(RegExp(r'^\s*///?.*$', multiLine: true), '');

void main() {
  test('only what points the reader\'s way turns round with the reader', () {
    final names = RegExp(r'static const IconData (\w+) =\s*LucideIcons300\.(\w+);')
        .allMatches(File(kit).readAsStringSync())
        .toList();
    expect(names.length, greaterThan(90));
    // What the package mirrors is what it names with `Dir`, and those are the ones listed.
    expect(
      {
        for (final one in names)
          if (one.group(2)!.endsWith('Dir')) one.group(1)!,
      },
      {'onward', 'back', 'goBack', 'goOn', 'openIn', 'send', 'openOut', 'leave'},
    );
    expect(Signs.onwards, hasLength(8));
    expect(Signs.onwards.every((one) => one.matchTextDirection), isTrue);
    expect(
      [Signs.trendUp, Signs.sum, Signs.help, Signs.clock].any((one) => one.matchTextDirection),
      isFalse,
    );
  });

  test('every icon of the app comes through the kit', () {
    final elsewhere = [
      for (final file in Directory('lib').listSync(recursive: true).whereType<File>())
        if (file.path.endsWith('.dart') && file.path != kit)
          for (final one in RegExp(
            r'(?<![\w.])(Icons|LucideIcons\d*|CupertinoIcons)\.\w+|\bIconData\(',
          ).allMatches(withoutComments(file.readAsStringSync())))
            '${file.path}: ${one.group(0)}',
    ];
    expect(elsewhere, isEmpty, reason: 'node design/phone/signs.mjs turns the Material ones');
  });
}
