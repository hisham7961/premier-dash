/// The workforce center is built of the parts the rest of the app is built of, on the one frame.
///
/// Read from the source, as `strategy_shared_parts_test.dart` reads the strategic center.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The files of the center, by their path in it.
final Map<String, String> sources = {
  for (final file in Directory(
    'lib/ui/screens/workforce',
  ).listSync(recursive: true).whereType<File>())
    if (file.path.endsWith('.dart'))
      file.path.split('screens/workforce/').last: file.readAsStringSync(),
};

List<String> holding(String pattern) => [
  for (final MapEntry(key: name, value: source) in sources.entries)
    if (RegExp(pattern).hasMatch(source)) name,
]..sort();

void main() {
  test('what a reader narrowed the center to is kept in one place', () {
    expect(
      holding(r'\bChangeNotifier\b'),
      isEmpty,
      reason: 'it belongs in state/workforce_view.dart',
    );
    expect(holding(r'\bSharedPreferences\b|\bFlutterSecureStorage\b'), isEmpty);
    expect(holding(r'\bWorkforceView\('), isEmpty, reason: 'the app makes the one there is');
  });

  test('a page asks through the desk the frame hands it', () {
    // A repository takes the desk, so that nobody can ask for an office the frame does not name.
    expect(holding(r"'/workforce/(?:offices|mine|center)/"), isEmpty);
    expect(holding(r'\bWorkforceDesk\.of(?:Office|Mine)\('), [
      'office_bar.dart',
      'workforce_nav.dart',
      'workforce_page.dart',
    ]);
  });

  test('every page is made on the one frame', () {
    expect(holding(r'\bCenterFrame\('), ['workforce_page.dart']);
    expect(holding(r'\bCenterNav\('), ['workforce_nav.dart']);
  });

  test('nothing is a grid that does not fit a phone', () {
    expect(holding(r'\bTable\(|\bDataTable\(|\bPaginatedDataTable\('), isEmpty);
  });

  test('waiting, refused, offline and empty are drawn by the shared states', () {
    expect(holding(r'\b(?:Circular|Refresh|Linear)ProgressIndicator\b'), isEmpty);
    expect(holding(r'\bclass \w*(?:Skeleton|StateBlock|ErrorView)\b'), isEmpty);
  });

  test('colours are the app’s', () {
    expect(holding(r'\bColor\(0x|\bColor\.from|\bColors\.(?!transparent\b)'), isEmpty);
  });

  test('what an AI employee is called is said in one place', () {
    expect(holding(r"workforce\.parts\.being\."), ['parts/who.dart']);
  });
}
