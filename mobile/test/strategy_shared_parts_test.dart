/// The strategic center is built of the parts the rest of the app is built of, on the one frame.
///
/// Read from the source, as `legal_shared_parts_test.dart` reads the legal center.
library;

import 'dart:io';

import 'package:flutter/rendering.dart' show RenderParagraph;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart' show CenterTabs;

/// The files of the center, by their path in it.
final Map<String, String> sources = {
  for (final file in Directory(
    'lib/ui/screens/strategy',
  ).listSync(recursive: true).whereType<File>())
    if (file.path.endsWith('.dart'))
      file.path.split('screens/strategy/').last: file.readAsStringSync(),
};

List<String> holding(String pattern) => [
  for (final MapEntry(key: name, value: source) in sources.entries)
    if (RegExp(pattern).hasMatch(source)) name,
]..sort();

void main() {
  testWidgets(
    'the parts of a page keep every word of their names on a narrow screen with doubled text',
    (tester) async {
      tester.view.physicalSize = const Size(320, 1600);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      const names = [
        'What was asked of the office and has not been answered yet',
        'ما طُلب من المكتب ولم يُجب عنه حتى الآن من أي من الموظفين',
      ];

      for (final (i, name) in names.indexed) {
        await tester.pumpWidget(
          MaterialApp(
            home: MediaQuery(
              data: const MediaQueryData(textScaler: TextScaler.linear(2)),
              child: Directionality(
                textDirection: i == 0 ? TextDirection.ltr : TextDirection.rtl,
                child: Scaffold(
                  body: CenterTabs(tabs: [('a', name), ('b', 'B')], value: 'a', onChanged: (_) {}),
                ),
              ),
            ),
          ),
        );
        final words = tester.renderObject<RenderParagraph>(find.text(name));
        expect(words.didExceedMaxLines, isFalse);
        expect(words.size.width, lessThanOrEqualTo(320));
        // Every word has room of its own.
        final said = [
          for (final word in RegExp(r'\S+').allMatches(name))
            ...words.getBoxesForSelection(
              TextSelection(baseOffset: word.start, extentOffset: word.end),
            ),
        ];
        expect(said.every((one) => one.left >= 0 && one.right <= words.size.width), isTrue);
        expect(said.every((one) => one.bottom <= words.size.height), isTrue);
        expect(words.size.height, greaterThan(2 * 28));
        expect(
          tester.getBottomLeft(find.byType(ChoiceChip).first).dy,
          greaterThanOrEqualTo(tester.getBottomLeft(find.text(name)).dy),
        );
      }
    },
  );

  test('what a reader narrowed the center to is kept in one place', () {
    expect(
      holding(r'\bChangeNotifier\b'),
      isEmpty,
      reason: 'it belongs in state/strategy_view.dart',
    );
    expect(holding(r'\bSharedPreferences\b|\bFlutterSecureStorage\b'), isEmpty);
    expect(holding(r'\bStrategyView\('), isEmpty, reason: 'the app makes the one there is');
  });

  test('a page asks through the desk the frame hands it', () {
    // A repository takes the desk, so that nobody can ask for a company the frame does not name.
    expect(holding(r"'/strategy/(?:companies|group)/"), isEmpty);
    expect(holding(r'\bStrategyDesk\.of(?:Company|Group)\('), [
      'saved_views.dart',
      'strategy_nav.dart',
      'strategy_page.dart',
      'view_bar.dart',
    ]);
  });

  test('nothing is a grid that does not fit a phone', () {
    expect(holding(r'\bTable\(|\bDataTable\(|\bPaginatedDataTable\('), isEmpty);
  });

  test('waiting, refused, offline and empty are drawn by the shared states', () {
    expect(holding(r'\b(?:Circular|Refresh|Linear)ProgressIndicator\b'), isEmpty);
    expect(holding(r'\bclass \w*(?:Skeleton|StateBlock|ErrorView)\b'), isEmpty);
  });

  test('colours are the app’s, and what is painted is painted once', () {
    expect(holding(r'\bColor\(0x|\bColor\.from|\bColors\.(?!transparent\b)'), isEmpty);
    expect(holding(r'\bCustomPaint(?:er)?\b|package:fl_chart'), ['parts/charts.dart']);
  });
}
