import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/charts.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/compare.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/figures.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/said.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/score.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/standing_of.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/statement.dart';

import 'legal_screen.dart' show money, unavailable;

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
  await tester.pumpAndSettle();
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
      across: 'الأثر',
      up: 'الجهد',
      points: [
        (name: 'أولى', across: 80, up: 30, onTap: null),
        (name: 'ثانية', across: null, up: 30, onTap: null),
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
        for (final name in ['أولى', 'ثانية'])
          Compared(title: name, lines: [(label: 'السعر', value: null)]),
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
        EvidenceList(
          rows: [
            {
              'role': 'supports',
              'source': 'example.test',
              'standing': 'observed_public',
              'said': said('The price is on the page.'),
              'value': '4.500',
              'currency': 'KWD',
              'observed_at': '2026-11-30T08:00:00+00:00',
              'stale': true,
            },
            {'role': 'contradicts', 'source': 'other.test', 'standing': 'estimated'},
          ],
          isWithheld: true,
        ),
      );
      expect(says(tester, 'What speaks for it'), isTrue);
      expect(says(tester, 'What speaks against it'), isTrue);
      expect(says(tester, '4.500 KWD'), isTrue);
      expect(says(tester, 'out of date'), isTrue);
      expect(says(tester, 'Part of what it rests on is not open to you.'), isTrue);
    },
  );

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
        across: 'Impact',
        up: 'Effort',
        points: [
          (name: 'Open a shop', across: 80, up: 30, onTap: () => opened = 'shop'),
          (name: 'Sell online', across: null, up: 10, onTap: null),
        ],
      ),
    );
    expect(find.bySemanticsLabel(RegExp('^1 on two axes: Impact')), findsOneWidget);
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

  testWidgets('things compared are swiped or stepped through, one card each', (tester) async {
    await draw(
      tester,
      CompareCards(
        items: [
          for (final name in ['First', 'Second', 'Third'])
            Compared(title: name, lines: [(label: 'Price', value: null)]),
        ],
      ),
    );
    expect(says(tester, '1 of 3'), isTrue);

    await tester.fling(find.byType(CompareCards), const Offset(-200, 0), 800);
    await tester.pumpAndSettle();
    expect(says(tester, '2 of 3'), isTrue);

    await tester.tap(find.byTooltip('The next one'));
    await tester.pumpAndSettle();
    expect(says(tester, '3 of 3'), isTrue);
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
}
