/// The Legal & Compliance Center is built of the parts the rest of the app is built of.
///
/// Read from the source: a second table or a second place that remembers what somebody chose looks
/// exactly like the first until the day one of the two is repaired. The web's own half is
/// `resources/js/pages/legal/sharedParts.test.mjs`.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The files of the center, by name.
final Map<String, String> sources = {
  for (final file in Directory('lib/ui/screens/legal').listSync().whereType<File>())
    if (file.path.endsWith('.dart')) file.uri.pathSegments.last: file.readAsStringSync(),
};

List<String> holding(String pattern) => [
  for (final MapEntry(key: name, value: source) in sources.entries)
    if (RegExp(pattern).hasMatch(source)) name,
]..sort();

void main() {
  test('the sources are being read', () => expect(sources.length, greaterThan(140)));

  test('what a reader narrowed the center to is kept in one place', () {
    expect(holding(r'\bChangeNotifier\b'), isEmpty, reason: 'it belongs in state/legal_scope.dart');
    expect(holding(r'\bSharedPreferences\b|\bFlutterSecureStorage\b'), isEmpty);
    expect(holding(r'\bLegalScope\('), isEmpty, reason: 'the app makes the one there is');
  });

  test('a list of records is rows, and only what is compared is a grid', () {
    // A risk by how likely and how grave it is, the subjects an auditor asks about side by side,
    // and the places somebody thinks of selling to.
    expect(holding(r'\bTable\('), [
      'audit_pieces.dart',
      'expansion_study_screen.dart',
      'risk_grid.dart',
    ]);
    expect(holding(r'\bDataTable\(|\bPaginatedDataTable\('), isEmpty);
  });

  test('waiting, refused, offline and empty are drawn by the shared states', () {
    expect(holding(r'\bCircularProgressIndicator\b|\bRefreshProgressIndicator\b'), isEmpty);
    // A bar along a sheet that is being sent, or a list that is being looked through.
    expect(holding(r'\bLinearProgressIndicator\b'), ['act_sheet.dart', 'company_forms.dart']);
    expect(holding(r'\bclass \w*(?:Skeleton|StateBlock|ErrorView)\b'), isEmpty);
  });

  test('colours and charts are the app’s', () {
    expect(holding(r'\bColor\(0x|\bColor\.from|\bColors\.(?!transparent\b)'), isEmpty);
    expect(holding(r'\bCustomPaint(?:er)?\b|package:fl_chart'), isEmpty);
  });

  /// Longer than this, one object draws several pages: its parts belong in files of their own, as
  /// those of a letter, a paper and a duty are.
  const longest = 520;

  test('nothing in the center is longer than $longest lines', () {
    final long = <String>[];

    for (final MapEntry(key: name, value: source) in sources.entries) {
      // The formatter closes a class with a brace at the start of a line.
      for (final found in RegExp(
        r'^(?:abstract |final |sealed |base )*(?:class|mixin|extension) (\w+)[\s\S]*?^\}',
        multiLine: true,
      ).allMatches(source)) {
        final lines = '\n'.allMatches(found[0]!).length + 1;
        if (lines > longest) long.add('$name: ${found[1]} has $lines');
      }
    }

    expect(long, isEmpty);
  });
}
