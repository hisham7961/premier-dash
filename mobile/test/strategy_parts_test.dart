import 'dart:async';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/segments.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/charts.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/compare.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/facts.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/figures.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/narrowed.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/narrowing.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/project.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/said.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/score.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/standing_of.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/statement.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart' show money, unavailable;
import 'strategy_screen.dart' show centerAnswer;

Map<String, dynamic> said(String en, [String ar = 'جملة']) => {
  'key': 'a.sentence',
  'text': en,
  'text_ar': ar,
};

Future<void> draw(
  WidgetTester tester,
  Widget part, {
  String locale = 'en',
  double textScale = 1,
  double width = 360,
  bool settles = true,
}) async {
  tester.view.physicalSize = Size(width, 4000);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      locale: Locale(locale),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
        child: child!,
      ),
      home: Scaffold(
        body: SingleChildScrollView(padding: const EdgeInsets.all(16), child: part),
      ),
    ),
  );
  settles ? await tester.pumpAndSettle() : await tester.pump();
}

String _plain(Text text) =>
    (text.data ?? text.textSpan?.toPlainText() ?? '').replaceAll(RegExp('[\u2066-\u2069]'), '');

List<String> _lines(WidgetTester tester) =>
    tester.widgetList<Text>(find.byType(Text)).map(_plain).toList();

bool says(WidgetTester tester, String words) => _lines(tester).any((line) => line.contains(words));

final _score = {
  'model': 'market.readiness',
  'value': 64,
  'coverage': 80,
  'parts': [
    {'key': 'demand', 'weight': 30, 'value': 70, 'contribution': 21, 'missing': null},
    {'key': 'law', 'weight': 20, 'value': null, 'missing': said('Nobody looked into the law.')},
  ],
  'blockers': [said('A licence is missing.', 'ينقص ترخيص.')],
  'why_none': null,
};

/// A row of evidence with nothing in it, as `EvidenceAnswer` of the server sends one.
const _evidence = <String, dynamic>{
  'id': 1,
  'kind': 'statement',
  'role': null,
  'said': null,
  'source': null,
  'quote': null,
  'page': null,
  'address': null,
  'standing': 'estimated',
  'confidence': null,
  'value': null,
  'unit': null,
  'currency': null,
  'parts': <Object>[],
  'place': null,
  'happened_from': null,
  'happened_to': null,
  'published_on': null,
  'observed_at': null,
  'fresh_until': null,
  'limitations': <Object>[],
  'stale': null,
};

/// Every part once, as a page would hold them.
Widget _all() => Column(
  children: [
    const StandingChip('conflicting'),
    ConfidenceNote({
      'level': 'medium',
      'because': [said('Only one source says it.', 'لا يقوله إلا مصدر واحد.')],
    }),
    ScoreCard(score: _score, title: 'النتيجة', partName: (key) => 'جزء'),
    CenterFigure(
      label: 'المبيعات',
      figure: {
        'metric': money('1200.500'),
        'days': {'start': '2026-11-01', 'end': '2026-11-30'},
        'parts': <Object>[],
      },
    ),
    const StageBar(steps: ['فكرة', 'دراسة', 'قرار'], at: 1),
    LawCard({
      'state': 'blocked',
      'said': said('Something stands in the way.', 'في السجلات ما يمنع.'),
      'blockers': [said('A licence is missing.', 'ينقص ترخيص.')],
      'conditions': <Object>[],
      'costs': <Object>[],
      'as_of': '2026-12-01',
    }),
    ScatterField(
      across: const ScatterAxis('الأثر', isPercent: true),
      up: const ScatterAxis('الجهد', line: 20, lineLabel: 'الوسط'),
      groups: const [(key: 'a', label: 'لنا'), (key: 'b', label: 'لغيرنا')],
      points: const [
        ScatterPoint(name: 'أولى', across: '80.50', up: 30, group: 'b'),
        ScatterPoint(name: 'ثانية', across: null, up: 30, group: 'a'),
      ],
    ),
    StepMatrix(
      across: 'الأثر',
      up: 'الاحتمال',
      acrossSteps: const ['قليل', 'متوسط', 'كبير'],
      upSteps: const ['نادر', 'ممكن', 'مرجّح'],
      entries: [(name: 'توقف المورّد', across: 2, up: 1, onTap: null)],
    ),
    CompareCards(
      items: [
        for (final name in ['أولى', 'ثانية']) Compared(title: name, lines: [ComparedLine('السعر')]),
      ],
    ),
  ],
);

void main() {
  testWidgets('a score shows what it is made of, and what is not known is no nought', (
    tester,
  ) async {
    await draw(
      tester,
      ScoreCard(score: _score, title: 'Readiness', partName: (key) => 'Part $key'),
    );
    expect(says(tester, '64 of 100'), isTrue);
    expect(says(tester, '80% of what counts is known'), isTrue);
    expect(says(tester, 'A licence is missing.'), isTrue);

    await tester.tap(find.text('What the score is made of'));
    await tester.pumpAndSettle();
    expect(says(tester, 'Part law'), isTrue);
    expect(says(tester, 'Nobody looked into the law.'), isTrue);
    expect(_lines(tester), isNot(contains('0')));
  });

  testWidgets('a score is written as on the web: what comes after its one decimal is left out', (
    tester,
  ) async {
    for (final (sent, told) in [
      ('58.75', '58.7'),
      ('59.96', '59.9'),
      ('99.95', '99.9'),
      ('12.50', '12.5'),
      ('64.00', '64'),
    ]) {
      await draw(
        tester,
        ScoreCard(
          score: {..._score, 'value': sent},
          title: 'Readiness',
          partName: (key) => 'Part $key',
        ),
      );
      expect(says(tester, '$told of 100'), isTrue, reason: sent);
    }
  });

  testWidgets('a score that cannot be worked out says why', (tester) async {
    await draw(
      tester,
      ScoreCard(
        score: {
          'value': null,
          'coverage': 20,
          'parts': <Object>[],
          'blockers': <Object>[],
          'why_none': said('Too little is known.'),
        },
        title: 'Readiness',
        partName: (key) => key,
      ),
    );
    expect(says(tester, 'Too little is known.'), isTrue);
    expect(says(tester, 'of 100'), isFalse);
  });

  testWidgets(
    'evidence stands under what it does to the statement, and what is withheld is named',
    (tester) async {
      await draw(
        tester,
        EvidenceList({
          'rows': [
            {
              ..._evidence,
              'role': 'supports',
              'kind': 'public_observation',
              'said': said('The price is on the page.'),
              'quote': 'Now only 4.500',
              'address': 'https://shop.example.test/cream',
              'standing': 'observed_public',
              'value': '4.500',
              'currency': 'KWD',
              'published_on': '2026-11-20',
              'observed_at': '2026-11-30T08:00:00+00:00',
              'limitations': [said('The page names no size.')],
              'confidence': {'level': 'low', 'because': <Object>[]},
              'stale': 'out_of_date',
            },
            {
              ..._evidence,
              'role': 'contradicts',
              'kind': 'internal_figure',
              'source': {'text': 'Net sales', 'text_ar': 'صافي المبيعات'},
              'standing': 'verified_internal',
              'value': '12.5',
              'unit': 'percent',
              'happened_from': '2026-10-01',
              'happened_to': '2026-10-31',
              'observed_at': '2026-11-30T08:00:00+00:00',
              'parts': [
                {'name': 'First Trading', 'value': '10.000', 'currency': 'KWD', 'why': null},
                {
                  'name': 'Second Retail',
                  'value': null,
                  'currency': null,
                  'why': said('Not read.'),
                },
              ],
              'stale': 'corrected',
            },
          ],
          'withheld': true,
        }),
      );
      expect(says(tester, 'What speaks for it'), isTrue);
      expect(says(tester, 'What speaks against it'), isTrue);
      // How it is known, its figure, what was written there and that it is old are seen before anything is opened.
      expect(says(tester, 'Seen on a public page, shop.example.test'), isTrue);
      expect(says(tester, '4.500 KWD'), isTrue);
      expect(says(tester, 'Now only 4.500'), isTrue);
      expect(says(tester, 'out of date'), isTrue);
      expect(says(tester, 'corrected since'), isTrue);
      await tester.tap(find.textContaining('The price is on the page.'));
      await tester.pumpAndSettle();
      await tester.tap(find.textContaining('Net sales'));
      await tester.pumpAndSettle();
      expect(says(tester, 'The page names no size.'), isTrue);
      expect(find.text('https://shop.example.test/cream'), findsOneWidget);
      expect(says(tester, 'out of date'), isTrue);

      // What the server calls its source is two languages, and is no map on the screen.
      expect(says(tester, 'Net sales'), isTrue);
      expect(says(tester, 'text_ar'), isFalse);
      expect(says(tester, '12.5%'), isTrue);
      expect(says(tester, 'corrected since'), isTrue);
      expect(says(tester, '10.000 KWD'), isTrue);
      expect(says(tester, 'Second Retail'), isFalse);
      expect(says(tester, 'Part of what it rests on is not open to you.'), isTrue);
    },
  );

  testWidgets('how all of a side are known is said once over them, and by each where they differ', (
    tester,
  ) async {
    Future<int> times(List<String> standings) async {
      await draw(
        tester,
        EvidenceList({
          'rows': [
            for (final (at, one) in standings.indexed)
              {
                ..._evidence,
                'id': 70 + at,
                'standing': one,
                'quote': null,
                'said': said('Line $at'),
              },
          ],
        }, key: UniqueKey()),
      );

      return _lines(tester).where((line) => line.contains('Seen on a public page')).length;
    }

    expect(await times(['observed_public', 'observed_public', 'observed_public']), 1);
    expect(await times(['observed_public', 'owner_stated', 'observed_public']), 2);
  });

  testWidgets('a part that waited for its answer is as high as what it says', (tester) async {
    await draw(
      tester,
      SizedBox(
        height: 900,
        child: Align(
          alignment: Alignment.bottomCenter,
          child: AsyncSection<String>(
            load: () async => 'x',
            builder: (_, _) => const SizedBox(height: 200),
          ),
        ),
      ),
    );

    expect(tester.getSize(find.byType(AsyncSection<String>)).height, 200);
  });

  testWidgets('evidence names its day or its days inside the sentence', (tester) async {
    for (final (locale, to, sentence) in const [
      ('en', '2026-01-31', 'About 1 Jan 2026 – 31 Jan 2026'),
      ('en', null, 'About 1 Jan 2026'),
      ('ar', '2026-01-31', 'عن 1 يناير 2026 – 31 يناير 2026'),
      ('ar', '2026-01-01', 'عن 1 يناير 2026'),
    ]) {
      await draw(
        tester,
        EvidenceList({
          'rows': [
            {..._evidence, 'happened_from': '2026-01-01', 'happened_to': to},
          ],
          'withheld': false,
        }),
        locale: locale,
      );
      expect(_lines(tester), contains(sentence));
    }
  });

  testWidgets('evidence that holds is not called old, and an address of no page is none', (
    tester,
  ) async {
    await draw(
      tester,
      EvidenceList({
        'rows': [
          {..._evidence, 'kind': 'estimate', 'address': 'javascript:alert(1)', 'stale': null},
        ],
        'withheld': false,
      }),
    );
    expect(says(tester, 'An estimate'), isTrue);
    expect(says(tester, 'The day it is from is not known'), isTrue);
    expect(says(tester, 'out of date'), isFalse);
    expect(find.byType(SelectableText), findsNothing);
    expect(says(tester, 'not open to you'), isFalse);
  });

  testWidgets('a fact that is not known says so and why, and never a nought', (tester) async {
    await draw(
      tester,
      Column(
        children: [
          FactValue({'standing': 'unknown', 'why_none': said('Nobody was asked.')}),
          const FactValue({'count': 0}),
          const FactValue({'value': '71.26', 'coverage': '79.9', 'stale': 'out_of_date'}),
          FactValue({
            'figure': {
              'kind': 'percent',
              'metric': {'state': 'ok', 'value': '12.50'},
            },
          }),
          FactValue({
            'figure': {
              'kind': 'count',
              'metric': unavailable('not_synced', 'The books have not been read yet.'),
            },
          }),
        ],
      ),
    );
    expect(_lines(tester).where((line) => line == 'Not known'), hasLength(1));
    expect(says(tester, 'Nobody was asked.'), isTrue);
    expect(_lines(tester).where((line) => line == '0'), hasLength(1));
    expect(says(tester, '71.2'), isTrue);
    // Cut off, because all of it is known only where all of it is.
    expect(says(tester, '79% of what counts is known'), isTrue);
    expect(says(tester, 'The day it is from is not known, out of date'), isTrue);
    expect(says(tester, '12.5'), isTrue);
    expect(says(tester, 'The books have not been read yet.'), isTrue);
  });

  testWidgets('two sources that disagree both stand, and only what has evidence offers it', (
    tester,
  ) async {
    final opened = <Object?>[];
    await draw(
      tester,
      StatementTile(
        title: 'Origin',
        says: const [
          {'text': 'France', 'standing': 'owner_stated', 'evidence': true},
          {'text': 'Italy', 'standing': 'observed_public', 'evidence': false, 'place': 'KW'},
        ],
        onEvidence: (fact) => opened.add(fact['text']),
      ),
    );
    expect(says(tester, 'Sources disagree'), isTrue);
    expect(says(tester, 'France'), isTrue);
    expect(says(tester, 'Italy'), isTrue);
    expect(says(tester, 'Kuwait'), isTrue);
    await tester.tap(find.text('What it rests on'));
    expect(opened, ['France']);
  });

  testWidgets('a card of the tower writes a count as one and says how much is known', (
    tester,
  ) async {
    await draw(
      tester,
      TowerTile({
        'key': 'orders',
        'title': said('Orders'),
        'state': 'watch',
        'said': said('Fewer than last month.'),
        'figure': {
          'kind': 'count',
          'metric': {'state': 'ok', 'value': 41},
          'days': {'start': '2026-11-01', 'end': '2026-11-30'},
        },
        'count': null,
        'as_of': null,
        'coverage': 60,
      }),
    );
    expect(_lines(tester), contains('41'));
    expect(says(tester, 'Fewer than last month.'), isTrue);
    expect(says(tester, '60% of what counts is known'), isTrue);
  });

  testWidgets('what the law says names where it is written, and links only what is theirs', (
    tester,
  ) async {
    var opened = 0;
    await draw(
      tester,
      LawCard({
        'state': 'partly_known',
        'costs': [
          {'what': said('The licence'), 'metric': money('150')},
          {'what': said('The label'), 'metric': unavailable('none', 'Nobody asked for a price.')},
        ],
        'references': [
          {
            'type': 'record',
            'id': 1,
            'title': 'Trade licence',
            'title_ar': 'رخصة',
            'link': '/legal/1',
          },
          {'type': 'record', 'id': 2, 'title': 'A rule', 'title_ar': 'قاعدة', 'link': null},
        ],
      }, opens: (link) => link == null ? null : () => opened++),
    );
    await tester.tap(find.text('Costs that are known'));
    await tester.pumpAndSettle();
    expect(says(tester, 'Nobody asked for a price.'), isTrue);
    await tester.tap(find.text('Where it is written down'));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('A rule'));
    expect(opened, 0);
    await tester.tap(find.textContaining('Trade licence'));
    expect(opened, 1);
  });

  testWidgets('a record that was stopped says so, and a step that is none draws nothing', (
    tester,
  ) async {
    await draw(
      tester,
      const Column(
        children: [
          StageBar(steps: ['Idea', 'Study'], at: 1, isStopped: true),
          StageBar(steps: ['Idea', 'Study'], at: -1),
        ],
      ),
    );
    expect(says(tester, 'Stopped at: Study'), isTrue);
    expect(says(tester, 'step'), isFalse);
  });

  testWidgets('the numbers of a picture rise from left to right in Arabic as well', (tester) async {
    // More than half of the picture is on one side of the only point, on the same side in both languages.
    for (final locale in ['en', 'ar']) {
      await draw(
        tester,
        const ScatterField(
          across: ScatterAxis('Impact', min: 0, max: 100),
          up: ScatterAxis('Effort', min: 0, max: 100),
          points: [ScatterPoint(name: 'Open a shop', across: 100, up: 50)],
        ),
        locale: locale,
      );
      final picture = find.byWidgetPredicate(
        (widget) => widget is CustomPaint && widget.size == Size.infinite,
      );
      final width = tester.getSize(picture).width;
      expect(
        picture,
        paints..something(
          (method, arguments) =>
              method == #drawPath && (arguments[0] as Path).getBounds().center.dx > width * 0.9,
        ),
      );
      await tester.pumpWidget(const SizedBox());
    }
  });

  testWidgets('a figure says its days, its companies, and why there is none', (tester) async {
    await draw(
      tester,
      CenterFigure(
        label: 'Sales',
        figure: {
          'metric': unavailable('not_synced', 'The books have not been read yet.'),
          'days': {'start': '2026-11-01', 'end': '2026-11-30'},
          'parts': [
            {'company_id': 1, 'name': 'First Trading', 'metric': money('10')},
            {'company_id': 2, 'name': 'Second Retail', 'metric': money('20')},
          ],
        },
      ),
    );
    expect(_lines(tester).any((line) => line.contains('Nov') && line.contains('30')), isTrue);
    expect(_lines(tester), isNot(contains('0')));

    await tester.tap(find.text('Company by company'));
    await tester.pumpAndSettle();
    expect(says(tester, 'Second Retail'), isTrue);
  });

  testWidgets('a picture is a sentence and a list for whoever cannot see it', (tester) async {
    final semantics = tester.ensureSemantics();
    var opened = '';
    await draw(
      tester,
      ScatterField(
        across: const ScatterAxis('Impact', isPercent: true, max: 100),
        up: const ScatterAxis('Effort'),
        points: [
          ScatterPoint(name: 'Open a shop', across: '80', up: 30, onTap: () => opened = 'shop'),
          const ScatterPoint(name: 'Sell online', across: null, up: 10),
        ],
      ),
    );
    expect(find.bySemanticsLabel(RegExp('^2 on two axes: Impact')), findsOneWidget);
    expect(says(tester, 'Impact: Not known'), isTrue);
    await tester.tap(find.textContaining('Open a shop'));
    expect(opened, 'shop');
    semantics.dispose();
  });

  testWidgets('a cell of the matrix lists what stands in it', (tester) async {
    final semantics = tester.ensureSemantics();
    await draw(
      tester,
      StepMatrix(
        across: 'Impact',
        up: 'Chance',
        acrossSteps: const ['Low', 'High'],
        upSteps: const ['Rare', 'Likely'],
        entries: [
          (name: 'Late supplier', across: 1, up: 1, onTap: null),
          (name: 'New rule', across: 0, up: 1, onTap: null),
        ],
      ),
    );
    await tester.tap(find.bySemanticsLabel('Likely, High: 1'));
    await tester.pumpAndSettle();
    expect(says(tester, 'Late supplier'), isTrue);
    expect(says(tester, 'New rule'), isFalse);
    semantics.dispose();
  });

  testWidgets('things compared are swiped or stepped to by name, one card each', (tester) async {
    await draw(
      tester,
      CompareCards(
        items: [
          for (final name in ['First', 'Second', 'Third'])
            Compared(title: name, lines: [ComparedLine('Price')]),
        ],
      ),
    );
    String inView() => tester
        .widgetList<Segments<int>>(find.byType(Segments<int>))
        .map((one) => one.choices.firstWhere((choice) => choice.$1 == one.chosen).$2)
        .single;
    // The name of every one is in sight from the start.
    for (final name in ['First', 'Second', 'Third']) {
      expect(says(tester, name), isTrue);
    }
    expect(inView(), contains('First'));

    await tester.fling(find.text('Price').first, const Offset(-200, 0), 800);
    await tester.pumpAndSettle();
    expect(inView(), contains('Second'));

    await tester.tap(find.textContaining('Third').first);
    await tester.pumpAndSettle();
    expect(inView(), contains('Third'));
  });

  for (final (name, scale, width) in [('ordinary', 1.0, 360.0), ('large', 2.0, 320.0)]) {
    testWidgets('in Arabic and $name text every part is whole', (tester) async {
      await draw(tester, _all(), locale: 'ar', textScale: scale, width: width);
      expect(tester.takeException(), isNull);
      expect([
        for (final line in _lines(tester))
          if (RegExp('[a-z]{3}').hasMatch(line)) line,
      ], isEmpty);
    });
  }

  group('what a plan comes to', () {
    Object figures() =>
        ((centerAnswer('market-entries-one')['data'] as Map)['newest'] as Map)['figures'] as Object;

    testWidgets('stands case by case, and what is not known gives its reason', (tester) async {
      await draw(tester, ProjectFigures((figures() as Map).cast()));

      expect(_lines(tester), containsAll(['As planned', 'If it goes worse', 'If it goes better']));
      expect(
        _lines(tester),
        contains('The money does not come back within the months of this plan.'),
      );
      expect(_lines(tester), isNot(contains('0')));
    });

    testWidgets('fits a narrow phone with large text in Arabic', (tester) async {
      await draw(
        tester,
        ProjectFigures((figures() as Map).cast()),
        locale: 'ar',
        textScale: 1.6,
        width: 320,
      );
      expect(tester.takeException(), isNull);
    });
  });

  testWidgets('an answer that is narrowed drops the one asked for before', (tester) async {
    final asked = <Map<String, String>>[];
    final waits = <Completer<Map<String, dynamic>>>[];
    await draw(
      tester,
      NarrowedAnswer(
        // A choice that is none of the filter's is not asked for; what is no filter is kept.
        start: const {'kind': 'gone', 'among': '1,2'},
        filters: const [
          FormAsk.choice('kind', 'Kind', [('one', 'One', null)]),
        ],
        ask: (filters) {
          asked.add(filters);
          waits.add(Completer());

          return waits.last.future;
        },
        builder: (context, answer, filters, narrow) =>
            TextButton(onPressed: () => narrow('among', null), child: Text('${answer['says']}')),
      ),
      settles: false,
    );
    expect(asked, [
      {'among': '1,2'},
    ]);
    waits.first.complete({'says': 'first'});
    await tester.pumpAndSettle();
    await tester.tap(find.text('first'));
    await tester.pump();
    expect(asked.last, isEmpty);
    waits.last.complete({'says': 'second'});
    await tester.pumpAndSettle();
    expect(find.text('second'), findsOneWidget);
    expect(find.text('first'), findsNothing);
  });

  testWidgets('short answers of a filter lie in sight, a few long names are a field that opens', (
    tester,
  ) async {
    final names = [
      for (final one in ['serum', 'cream', 'shampoo', 'fluid', 'collagen'])
        'An invented $one with a long name, 50 ml',
    ];
    late Strings strings;
    await draw(
      tester,
      Builder(
        builder: (context) {
          strings = Strings.of(context);

          return FormSheet(
            title: 'Filters',
            action: 'Apply',
            send: (answers) async => answers,
            asks: (_) => askedInSight(strings, [
              FormAsk.choice('offer', 'Offer', [for (final name in names) (name, name, null)]),
              const FormAsk.choice('kind', 'Kind', [('a', 'Country', null), ('b', 'Niche', null)]),
            ]),
          );
        },
      ),
    );

    expect(find.widgetWithText(Choice, 'Country'), findsOneWidget);
    expect(find.widgetWithText(Choice, 'Niche'), findsOneWidget);
    expect(find.text(names.first), findsNothing);

    await tester.tap(find.text('Show everything').first);
    await tester.pumpAndSettle();
    for (final name in names) {
      expect(find.text(name), findsWidgets);
    }
  });
}
