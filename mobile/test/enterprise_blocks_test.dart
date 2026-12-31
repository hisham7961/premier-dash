/// Every part a page of the center can be made of, on the answers the server keeps and the web is built on, in both
/// languages, both appearances, on a narrow phone and in letters twice as large; and the parts and states a newer
/// server knows and this app does not.
library;

import 'dart:io';
import 'dart:math';

import 'package:flutter/rendering.dart' show RenderParagraph;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/enterprise_view.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/enterprise/views/opening.dart';
import 'package:premier_dashboard/ui/screens/enterprise/views/figures.dart';
import 'package:premier_dashboard/ui/screens/enterprise/views/view_block.dart';
import 'package:premier_dashboard/ui/screens/enterprise/views/view_page.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/charts.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

import 'enterprise_views.dart';

final _fixtures =
    Directory('../backend/tests/Fixtures/enterprise/blocks')
        .listSync()
        .whereType<File>()
        .map((one) => one.uri.pathSegments.last.replaceAll('.json', ''))
        .toList()
      ..sort();
final _kinds = [
  for (final one in _fixtures)
    if (!one.startsWith('state_')) one,
];

void main() {
  test('the kinds are those the server keeps an answer of', () {
    for (final kind in _kinds) {
      final told = ViewAnswer(viewTold(kind)['data'] as Map<String, dynamic>);
      expect(told.blocks, isNotEmpty, reason: kind);
      expect(
        told.blocks.where((one) => one is UnknownBlock || one is UnreadBlock),
        isEmpty,
        reason: kind,
      );
    }
    expect(_kinds, hasLength(16));
  });

  for (final (locale, brightness, textScale) in const [
    ('ar', Brightness.light, 1.0),
    ('en', Brightness.dark, 1.0),
    ('ar', Brightness.dark, 2.0),
    ('en', Brightness.light, 2.0),
  ]) {
    final how = '$locale, ${brightness.name}, letters times $textScale';

    // What runs over the edge of a phone 360 points wide fails the test by itself.
    Future<void> isWhole(WidgetTester tester, Map<String, dynamic> answer) async {
      final screen = await openView(
        tester,
        answer,
        locale: locale,
        brightness: brightness,
        size: const Size(360, 40000),
        textScale: textScale,
      );

      expect(tester.takeException(), isNull);
      // A change is one run laid out from left to right in both languages (`change_semantics_test.dart`).
      final changes = [
        for (final one in tester.widgetList<RichText>(
          find.descendant(of: find.byType(ChangeBadge), matching: find.byType(RichText)),
        ))
          if (one.textDirection == TextDirection.ltr) one.text.toPlainText(),
      ];
      expect(
        screen.driftingFigures().where((one) => !changes.any((change) => change.contains(one))),
        isEmpty,
      );
      // A key without its words is written as the key.
      final key = RegExp(r'^[a-z_]+(\.[a-zA-Z_]+)+$');
      expect(screen.lines.where(key.hasMatch), isEmpty);
      for (final block in partsOf(answer).cast<Map<String, dynamic>>()) {
        final words = wordsOf(block['title'], locale);
        expect(screen.says(words), isTrue, reason: words);
        final other = wordsOf(block['title'], locale == 'ar' ? 'en' : 'ar');
        expect(screen.says(other), isFalse, reason: other);
      }
      // No line of any text is dropped or cut with dots.
      final texts = find.descendant(of: find.byType(ViewPage), matching: find.byType(RichText));
      expect(texts, findsWidgets);
      for (final line in tester.renderObjectList<RenderParagraph>(texts)) {
        expect(line.didExceedMaxLines, isFalse, reason: line.text.toPlainText());
      }
    }

    testWidgets('all sixteen kinds are whole in $how', (tester) async {
      final answer = viewTold('figures');
      partsOf(answer).clear();
      for (final kind in _kinds) {
        for (final block in partsOf(viewTold(kind)).cast<Map<String, dynamic>>()) {
          partsOf(answer).add({...block, 'key': '${kind}_${block['key']}'});
        }
      }
      await isWhole(tester, answer);
    });

    testWidgets('every state is whole in $how', (tester) async {
      for (final one in _fixtures.where((one) => one.startsWith('state_'))) {
        final answer = viewTold(one);
        // A page without anything leaves out the parts that would say so again.
        if (const {'state_empty', 'state_unavailable'}.contains(one)) partsOf(answer).clear();
        await isWhole(tester, answer);
      }
    });
  }

  testWidgets(
    'a part of a kind that is not known says so and shows its rows, and the rest stands',
    (tester) async {
      final answer = viewTold('figures');
      final table = partOf(viewTold('table'));
      partsOf(answer)
        ..insert(0, {
          'kind': 'sky_map',
          'key': 'sky',
          'title': {'key': 'x', 'text': 'A map of the sky', 'text_ar': 'خريطة السماء'},
          for (final key in ['columns', 'rows', 'page', 'pages', 'all', 'sums']) key: table[key],
        })
        ..insert(1, {
          'kind': 'sound',
          'key': 'sound',
          'title': {'key': 'x', 'text': 'How it sounds', 'text_ar': 'كيف يبدو صوته'},
        });
      final screen = await openView(tester, answer);

      expect(screen.says('A map of the sky'), isTrue);
      expect(screen.says('How it sounds'), isTrue);
      // The figures lead the page, and every other part stands by itself.
      expect(find.byType(ViewOpening), findsOneWidget);
      expect(find.byType(ViewBlockCard), findsNWidgets(partsOf(answer).length - 1));
      expect(screen.says('Its figures stand here as rows'), isTrue);
      expect(screen.says('A newer version of the app shows it'), isTrue);
      expect(screen.says('Ordered'), isTrue);
    },
  );

  testWidgets('a part that cannot be read harms itself alone', (tester) async {
    final answer = viewTold('figures');
    partsOf(answer).insert(0, {
      'kind': 'bars',
      'key': 'broken',
      'title': {'key': 'x', 'text': 'By shop', 'text_ar': 'حسب المتجر'},
      'bars': 'seven',
    });
    final screen = await openView(tester, answer);

    expect(screen.says('By shop'), isTrue);
    expect(screen.says('in a form this app cannot read'), isTrue);
    expect(screen.says('Ordered'), isTrue);
  });

  testWidgets('a state that is not known is named as such, and hides nothing', (tester) async {
    final answer = viewTold('figures');
    (answer['data'] as Map<String, dynamic>)['state'] = 'half_a_moon';
    final screen = await openView(tester, answer);

    expect(screen.says('half_a_moon'), isFalse);
    expect(screen.says('State not known to this app'), isTrue);
    expect(screen.says('Ordered'), isTrue);
  });

  testWidgets('an amount of eighteen digits keeps every one of them', (tester) async {
    final answer = viewTold('figures');
    final tiles = partOf(answer)['tiles'] as List;
    (tiles.first as Map<String, dynamic>)['value'] = {
      'state': 'ok',
      'value': '987654321012345.678',
      'currency': 'KWD',
      'decimals': 3,
    };
    for (final (locale, size) in [('en', 1.0), ('ar', 2.0)]) {
      final screen = await openView(
        tester,
        answer,
        locale: locale,
        size: const Size(360, 9000),
        textScale: size,
      );
      expect(screen.lines.any((line) => line.contains('987,654,321,012,345.678')), isTrue);
    }
  });

  testWidgets('an amount that is missing is not known, says why, and is never a nought', (
    tester,
  ) async {
    final answer = viewTold('bars');
    final bars = partOf(answer)['bars'] as List;
    (bars.first as Map<String, dynamic>)['value'] = {
      'state': 'unavailable',
      'value': null,
      'reason': 'not_connected',
      'detail': 'The shop was never connected.',
      'detail_ar': 'لم يُربط المتجر.',
    };
    // Something that is no amount at all is not one either.
    (bars[1] as Map<String, dynamic>)['value'] = {
      'state': 'ok',
      'value': 'plenty',
      'currency': 'KWD',
    };
    final screen = await openView(tester, answer);

    expect(screen.says('The shop was never connected.'), isTrue);
    expect(screen.says('plenty'), isFalse);
    expect(
      screen.lines.where((line) => RegExp(r'^(KWD )?0(\.0+)?( KWD)?$').hasMatch(line)),
      isEmpty,
    );
  });

  testWidgets('a way with a step nobody knows is told and not drawn', (tester) async {
    final answer = viewTold('steps');
    final screen = await openView(tester, answer);
    final drawn = find.byType(FractionallySizedBox).evaluate().length;
    expect(screen.says(wordsOf(partOf(answer)['title'], 'en')), isTrue);

    (((partOf(answer)['steps'] as List).first) as Map<String, dynamic>)['value'] = {
      'state': 'unavailable',
      'value': null,
      'reason': 'not_connected',
      'detail': 'No bill has come.',
      'detail_ar': 'لم تصل فاتورة.',
    };
    final other = await openView(tester, answer);
    expect(other.says('No bill has come.'), isTrue);
    expect(find.byType(FractionallySizedBox).evaluate().length, lessThanOrEqualTo(max(0, drawn)));
  });

  testWidgets('the ends of a field are written as the figures they are', (tester) async {
    await openView(tester, viewTold('points'));
    final field = tester.widget<ScatterField>(find.byType(ScatterField));

    expect(field.across.write, isNotNull);
    expect(field.up.write, isNotNull);
    expect(tester.takeException(), isNull);
  });

  for (final brightness in Brightness.values) {
    testWidgets(
      'who cannot see a part, or not its colours, is told all of it, ${brightness.name}',
      (tester) async {
        final semantics = tester.ensureSemantics();
        // The guideline reads a colour out of the pixels. A thin letter of 12 is mostly its own soft edge there, so it is
        // read as somebody has it who asked the phone for heavier letters: the colours are the same and so is the rule.
        tester.platformDispatcher.accessibilityFeaturesTestValue = const FakeAccessibilityFeatures(
          boldText: true,
        );
        addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);
        final answer = viewTold('figures');
        partsOf(answer).clear();
        for (final kind in _kinds) {
          partsOf(answer).add({...partOf(viewTold(kind)), 'key': kind});
        }
        await openView(tester, answer, brightness: brightness, size: const Size(390, 12000));

        await expectLater(tester, meetsGuideline(textContrastGuideline));
        await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
        await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
        // The mark of a sentence is a shape with a word, and not a colour alone.
        expect(find.bySemanticsLabel(RegExp('Needs somebody|Worth watching')), findsWidgets);
        semantics.dispose();
      },
    );
  }

  testWidgets('a movement is written in its own unit', (tester) async {
    final answer = viewTold('figures');
    final tiles = partOf(answer)['tiles'] as List;
    (tiles[1] as Map)['change'] = {
      'state': 'ok',
      'value': '2010.400',
      'currency': 'KWD',
      'decimals': 3,
    };
    (tiles[2] as Map)['change'] = {'state': 'ok', 'value': 91};
    final screen = await openView(tester, answer);

    expect(screen.says('+15.09%'), isTrue);
    expect(screen.says('+0.51 pts'), isTrue);
    expect(screen.says('+2,010.400 KWD'), isTrue);
    expect(screen.says('+91'), isTrue);
    expect(screen.lines.where((line) => line.contains(RegExp('2,010.*%|91.*%'))), isEmpty);
  });

  testWidgets('a figure that is very small is not written as nought', (tester) async {
    final answer = viewTold('figures');
    final tiles = partOf(answer)['tiles'] as List;
    (tiles[1] as Map)['value'] = {'state': 'ok', 'value': '0'};
    (tiles[2] as Map)['value'] = {'state': 'ok', 'value': '0.0042'};
    (tiles[4] as Map)['value'] = {
      'state': 'ok',
      'value': '-0.0004',
      'meta': {'unit': 'percent'},
    };
    final screen = await openView(tester, answer);

    expect(screen.lines, containsAll(['0', '0.004', '\u22120.0004%']));
    expect(screen.lines.where((line) => line.startsWith('0.00') && line != '0.004'), isEmpty);
  });

  testWidgets('the ends of a course are written as the figures they are', (tester) async {
    final answer = viewTold('course');
    final line = (partOf(answer)['lines'] as List).first as Map;
    final values = line['values'] as List;
    Map<String, Object> kwd(String value) => {
      'state': 'ok',
      'value': value,
      'currency': 'KWD',
      'decimals': 3,
    };
    partOf(answer)
      ..['lines'] = [line]
      ..['band'] = null;
    values.fillRange(0, values.length, kwd('100.000'));
    values[0] = kwd('38200.500');
    values[1] = kwd('-1900.250');
    final screen = await openView(tester, answer);

    // The step that is read is the last one, so that each of these stands at the edge of the picture alone.
    expect(screen.lines.where((one) => one == '38,200.500 KWD'), hasLength(1));
    expect(screen.lines.where((one) => one == '\u22121,900.250 KWD'), hasLength(1));
    expect(screen.lines.where((one) => one == '0'), hasLength(1));
  });

  testWidgets('equal figures have bars of one length, also where one of them leads on', (
    tester,
  ) async {
    for (final (kind, rows) in [('bars', 'bars'), ('funnel', 'stages')]) {
      final answer = viewTold(kind);
      final all = partOf(answer)[rows] as List;
      for (final (at, one) in all.indexed) {
        (one as Map)
          ..['value'] = (all.first as Map)['value']
          ..['link'] = at == 0 ? '/enterprise/commerce?view=example.sales' : null;
      }
      await openView(tester, answer);

      expect(find.byIcon(Signs.onward), findsWidgets, reason: kind);
      final bars = find.byType(LengthBar).evaluate();
      expect(bars.length, greaterThan(1));
      expect({for (final one in bars) one.size!.width}, hasLength(1), reason: kind);
    }
  });

  testWidgets('activities that follow the same one are the same step', (tester) async {
    final block =
        ViewAnswer(viewTold('paths')['data'] as Map<String, dynamic>).blocks.single as PathsBlock;
    expect(block.steps, {'placed': 0, 'packed': 1, 'called_off': 1, 'sent': 2, 'delivered': 3});

    final screen = await openView(tester, viewTold('paths'));
    expect(
      [
        for (final line in screen.lines)
          if (line.startsWith('Step ')) line.split(',').first,
      ],
      ['Step 1', 'Step 2', 'Step 2', 'Step 3', 'Step 4'],
    );
  });

  testWidgets('a table says how many rows there are', (tester) async {
    final answer = viewTold('table');
    partOf(answer)
      ..['all'] = 5173
      ..['pages'] = 207;
    final screen = await openView(tester, answer);

    expect(screen.says('5,173 in total'), isTrue);
  });

  testWidgets('two names beside one another are held apart as Arabic does', (tester) async {
    final screen = await openView(tester, viewTold('beside'), locale: 'ar');

    expect(screen.lines.where((line) => line.contains('لم يصل، ')), isNotEmpty);
    expect(screen.lines.where((line) => line.contains(', ')), isEmpty);
  });

  testWidgets('every step of a course is told to who cannot see it', (tester) async {
    final semantics = tester.ensureSemantics();
    final screen = await openView(tester, viewTold('course'));
    final course = ViewAnswer(viewTold('course')['data'] as Map<String, dynamic>).blocks
        .whereType<CourseBlock>()
        .first;

    expect(course.steps, isNotEmpty);
    await screen.tap('All of these figures');
    for (final line in course.lines) {
      expect(screen.says(line.title.en!), isTrue);
    }
    semantics.dispose();
  });

  test('no figure is worked out on the phone', () {
    // An amount leaves the answer as the text it came as. A machine number is made of it for its place in a picture
    // alone, by `placeOf`, and none is ever written.
    for (final file in Directory('lib/ui/screens/enterprise/views').listSync().whereType<File>()) {
      final source = file.readAsStringSync();
      expect(source, isNot(contains('toStringAsFixed')), reason: file.path);
      expect(source, isNot(contains('.toDouble()')), reason: file.path);
      expect(RegExp(r'\$\{?placeOf').hasMatch(source), isFalse, reason: file.path);
    }
  });
}
