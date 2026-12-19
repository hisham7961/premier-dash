/// Icons whose shape carries meaning must not be mirrored in Arabic.
///
/// Flutter marks around three hundred Material icons `matchTextDirection: true`, and in an
/// RTL layout draws them reversed. For most of them that is right — a chevron, a back arrow
/// and a "send" point the way the reader is going, and the reader is mirrored. For an icon
/// that depicts a thing, it is not. `Icons.trending_up` reversed is a line that falls; it sat
/// on the Sales tab of the Arabic bottom bar, above charts that still plot time from left to
/// right, for three cycles before anyone looked at the bar in Arabic. `Icons.functions`
/// reversed is a backwards Σ.
///
/// This reads the SDK's own icon table and holds two rules over `lib/`:
///
///  1. A mirroring icon is never handed straight to `Icon(...)`. It goes to `UprightIcon`,
///     or it is named below as a glyph that really does point the reader's way.
///  2. A file that carries mirroring icons as data — a menu, a list of destinations — never
///     renders an icon with the bare `Icon(...)`, because the test cannot follow the value
///     to the place it is drawn. Such a file draws through `UprightIcon` throughout.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'fonts.dart';

/// Icons that point the way the reader is going, and so should follow the reader.
const readerDirection = <String>{
  'chevron_left',
  'chevron_left_rounded',
  'chevron_left_outlined',
  'chevron_right',
  'chevron_right_rounded',
  'chevron_right_outlined',
  'arrow_back',
  'arrow_back_rounded',
  'arrow_back_outlined',
  'arrow_back_ios',
  'arrow_forward',
  'arrow_forward_rounded',
  'arrow_forward_outlined',
  'arrow_forward_ios',
  'keyboard_arrow_left',
  'keyboard_arrow_right',
  'navigate_before',
  'navigate_next',
  'send',
  'send_rounded',
  'send_outlined',
  'reply',
  'login',
  'login_rounded',
  'logout',
  'logout_rounded',
  'logout_outlined',
};

/// Source with its comments taken out, so a rule explained in prose is not read as a breach
/// of itself. (The first version of this test failed on its own documentation.)
String withoutComments(String source) => source
    .replaceAll(RegExp(r'/\*.*?\*/', dotAll: true), '')
    .replaceAll(RegExp(r'^\s*///?.*$', multiLine: true), '');

void main() {
  late Set<String> mirroring;
  late Map<String, String> sources;

  setUpAll(() {
    final root = flutterRoot();
    if (root == null) return;
    final table = File('$root/packages/flutter/lib/src/material/icons.dart').readAsStringSync();
    mirroring = RegExp(
      r'static const IconData ([A-Za-z0-9_]+) = IconData\((?:[^;]*?)matchTextDirection:\s*true',
    ).allMatches(table).map((m) => m.group(1)!).toSet();

    sources = {
      for (final file in Directory('lib').listSync(recursive: true).whereType<File>())
        if (file.path.endsWith('.dart')) file.path: withoutComments(file.readAsStringSync()),
    };
  });

  bool unresolvable() {
    if (flutterRoot() != null) return false;
    markTestSkipped('The Flutter SDK is not resolvable from here.');
    return true;
  }

  test('the SDK icon table parses', () {
    if (unresolvable()) return;
    expect(mirroring, isNotEmpty);
    expect(mirroring, contains('trending_up_rounded'));
    expect(mirroring, contains('chevron_right_rounded'));
  });

  test('no icon that depicts something is handed straight to Icon()', () {
    if (unresolvable()) return;
    final offenders = <String>[];
    for (final entry in sources.entries) {
      for (final use in RegExp(
        r'(?<![A-Za-z])Icon\(\s*Icons\.([A-Za-z0-9_]+)',
      ).allMatches(entry.value)) {
        final name = use.group(1)!;
        if (mirroring.contains(name) && !readerDirection.contains(name)) {
          offenders.add('${entry.key}: Icons.$name');
        }
      }
    }
    expect(
      offenders,
      isEmpty,
      reason:
          'Mirrored in Arabic, and their shape is what they mean. Draw them with '
          'UprightIcon, or name them in readerDirection if they really do point the way '
          'the reader is going:\n  ${offenders.join("\n  ")}',
    );
  });

  test('a file holding mirroring icons as data draws them with UprightIcon', () {
    if (unresolvable()) return;
    final offenders = <String>[];
    for (final entry in sources.entries) {
      final carries = RegExp(r'Icons\.([A-Za-z0-9_]+)')
          .allMatches(entry.value)
          .map((m) => m.group(1)!)
          .any((name) => mirroring.contains(name) && !readerDirection.contains(name));
      if (!carries) continue;
      // `Icon(` taking anything but a literal icon: the value could be any of them.
      final renders = RegExp(r'(?<![A-Za-z])Icon\(\s*(?!Icons\.)[a-z_]')
          .allMatches(entry.value)
          .length;
      if (renders > 0) {
        offenders.add('${entry.key}: $renders bare Icon(variable) with mirroring icons in scope');
      }
    }
    expect(
      offenders,
      isEmpty,
      reason:
          'An icon passed around as data cannot be followed to where it is drawn, so a file '
          'that holds one draws every icon with UprightIcon:\n  ${offenders.join("\n  ")}',
    );
  });
}
