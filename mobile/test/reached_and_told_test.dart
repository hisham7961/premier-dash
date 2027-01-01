/// What stands on a page can be reached and is told, whoever reads it: a press that is heard is a press, a part that did not come
/// says so, a register brings all of its rows, the system's own windows speak with the words of the app, and an amount is never
/// parted from its currency nor a name from its full stop.
library;

import 'dart:io';

import 'package:flutter/rendering.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' as api show Page;
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tech/skyline.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

Future<void> _show(WidgetTester tester, Widget page, {String locale = 'en', Size? size}) async {
  tester.view.physicalSize = size ?? const Size(390, 844);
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
      home: page,
    ),
  );
  await tester.pumpAndSettle();
}

/// Every call of [name] in the app with what stands at its own level between its brackets, and with all of it.
Iterable<(String, String, String)> _calls(String name) sync* {
  final call = RegExp('(?<![A-Za-z])$name(?:<[^(;{]*>)?\\(');
  for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
    if (!file.path.endsWith('.dart')) continue;
    final source = file.readAsStringSync();
    for (final found in call.allMatches(source)) {
      final own = StringBuffer();
      var (deep, at) = (1, found.end);
      for (; deep > 0 && at < source.length; at++) {
        final one = source[at];
        if (')]}'.contains(one)) deep--;
        if (deep == 1) own.write(one);
        if ('([{'.contains(one)) deep++;
      }
      final line = '\n'.allMatches(source.substring(0, found.start)).length + 1;
      yield ('${file.path.substring(4)}:$line', '$own', source.substring(found.end, at));
    }
  }
}

void main() {
  test('what is heard as a button answers whoever presses it by ear', () {
    final silent = [
      for (final (where, own, all) in _calls('Semantics'))
        if (own.contains('button:') &&
            !own.contains('onTap:') &&
            (own.contains('excludeSemantics: true') || _isShut(all)))
          where,
    ];

    expect(silent, isEmpty, reason: 'its own press is kept from the reader: it takes an onTap');
  });

  test('a part that is asked for after the page says where it did not come', () {
    expect([
      for (final (where, own, all) in _calls('Later'))
        if (own.contains('load:') && !own.contains('failed:') && all.isNotEmpty) where,
    ], isEmpty);
  });

  test('no window of days or hours opens with the words of the system', () {
    expect(
      [
        for (final name in const ['showDatePicker', 'showDateRangePicker', 'showTimePicker'])
          for (final (where, _, _) in _calls(name))
            if (!where.startsWith('ui/kit/sheet.dart')) where,
      ],
      isEmpty,
      reason: 'pickDay, pickDays and pickHour of the kit say it in the words of the app',
    );
  });

  test('a window that ends, removes or takes back something names it', () {
    // Named by what they are given: the title of a place, a text or a site, both sides of a pair; or there is one of it alone.
    const named = {
      'structure_body.dart',
      'places_of_profit.dart',
      'source_texts.dart',
      'sources_screens.dart',
      'second_factor_screen.dart',
    };
    final says = RegExp(r'\{|named\(|isolated\(|\bname\b|\btitle,|\blabel,');
    final told = RegExp(r'\b(title|body):(.*?)(?=,\s*\n\s*\w+:)', dotAll: true);

    expect(
      [
        for (final sheet in const ['AskSheet', 'FormSheet'])
          for (final (where, own, all) in _calls(sheet))
            if (own.contains('danger:') &&
                !own.contains('this.') &&
                !RegExp(r'\b(about|head):').hasMatch(own) &&
                !told.allMatches(all).take(2).any((one) => says.hasMatch(one[2]!)) &&
                !named.contains(where.split('/').last.split(':').first))
              where,
      ],
      isEmpty,
      reason: 'the row it was opened from lies under the window: about: says what it is',
    );
  });

  testWidgets('a place in the street opens for whoever hears it', (tester) async {
    final semantics = tester.ensureSemantics();
    var opened = 0;
    await _show(
      tester,
      Scaffold(
        body: Street([
          Site('Cedar', says: 'Cedar, half way', hasPlan: false, open: () => opened++),
        ]),
      ),
    );

    final place = tester.getSemantics(find.bySemanticsLabel('Cedar, half way'));
    expect(place.getSemanticsData().hasAction(SemanticsAction.tap), isTrue);
    place.owner!.performAction(place.id, SemanticsAction.tap);
    expect(opened, 1);
    semantics.dispose();
  });

  Widget register(List<int> asked, {bool breaks = false}) => Scaffold(
    body: PagedList<int>(
      emptyText: '-',
      fetch: (page) async {
        asked.add(page);
        if (breaks && page == 3) {
          throw ApiException(status: 500, code: 'x', message: 'boom');
        }
        return api.Page<int>(rows: [page * 2 - 1, page * 2], page: page, lastPage: 4, total: 8);
      },
      itemBuilder: (context, n) => SizedBox(height: 60, child: Text('row $n')),
    ),
  );

  testWidgets('a register brings all of its rows where nothing is left to scroll', (tester) async {
    final asked = <int>[];
    await _show(tester, register(asked), size: const Size(1024, 2400));

    expect(asked, [1, 2, 3, 4]);
    expect(find.text('row 8'), findsOneWidget);
  });

  testWidgets('and asks no more once a page of it did not come, until somebody asks', (
    tester,
  ) async {
    final asked = <int>[];
    await _show(tester, register(asked, breaks: true), size: const Size(1024, 2400));

    expect(asked, [1, 2, 3]);
    expect(find.text('Try again'), findsOneWidget);
  });

  for (final (locale, which, take, hour, takeHour) in [
    ('en', 'Which days', 'Take these days', 'The call begins', 'Take this hour'),
    ('ar', 'أي أيام', 'اختر هذه الأيام', 'تبدأ المكالمة', 'اختر هذه الساعة'),
  ]) {
    testWidgets('days and hours are asked for in the words of the app ($locale)', (tester) async {
      late BuildContext page;
      await _show(
        tester,
        Scaffold(
          body: Builder(
            builder: (context) {
              page = context;
              return const SizedBox();
            },
          ),
        ),
        locale: locale,
      );

      final days = pickDays(
        page,
        first: DateTime(2026),
        last: DateTime(2026, 12, 31),
        held: DateTimeRange(start: DateTime(2026, 11, 3), end: DateTime(2026, 11, 9)),
      );
      await tester.pumpAndSettle();
      expect(find.text(which), findsOneWidget);
      await tester.tap(find.text(take));
      await tester.pumpAndSettle();
      expect((await days)?.end, DateTime(2026, 11, 9));

      final at = pickHour(page, title: hour, opensOn: const TimeOfDay(hour: 17, minute: 5));
      await tester.pumpAndSettle();
      expect(find.text(hour), findsOneWidget);
      // Written with 24 hours, whatever the device is set to.
      expect(find.text('17'), findsWidgets);
      await tester.tap(find.text(takeHour));
      await tester.pumpAndSettle();
      expect(await at, const TimeOfDay(hour: 17, minute: 5));
    });
  }

  for (final (locale, words) in [
    ('en', 'Of the plan 8,300.000 KWD are spent'),
    ('ar', 'أُنفق من الخطة \u20668,300.000 KWD\u2069 حتى الآن'),
  ]) {
    testWidgets('an amount and its currency stay on one line ($locale)', (tester) async {
      final semantics = tester.ensureSemantics();
      for (final drawn in <Widget>[
        ProseText(words),
        NameText(words),
        EntryRow(name: 'Plan', about: words),
        Headline('Plan', about: words),
      ]) {
        // Narrower and narrower: at no width does the line end between the two.
        for (var wide = 340.0; wide > 200; wide -= 9) {
          await _show(
            tester,
            Scaffold(
              body: Align(
                child: SizedBox(width: wide, child: drawn),
              ),
            ),
            locale: locale,
          );
          final text = find.text(words);
          expect(text, findsOneWidget, reason: 'it says of itself what it was given');
          final lines = tester.renderObject<RenderParagraph>(
            find.descendant(of: text, matching: find.byType(RichText)),
          );
          final whole = lines.text.toPlainText();
          final code = whole.indexOf('KWD');
          double top(int at) => lines
              .getBoxesForSelection(TextSelection(baseOffset: at, extentOffset: at + 1))
              .first
              .top;
          expect(top(code), moreOrLessEquals(top(code - 2), epsilon: 1), reason: '$wide wide');
        }
      }
      expect(find.bySemanticsLabel(RegExp(RegExp.escape('8,300.000 KWD'))), findsOneWidget);
      semantics.dispose();
    });
  }

  for (final (locale, comma) in [('en', ','), ('ar', '،')]) {
    testWidgets('facts beside each other take the comma of the language ($locale)', (tester) async {
      await _show(tester, const Scaffold(body: FactsLine(['INV-7', 'Cedar', '3'])), locale: locale);

      expect(find.text(comma), findsNWidgets(2));
      expect(find.text('Cedar'), findsOneWidget);
    });
  }

  testWidgets('a name in the other script keeps its full stop at its end in the head of a page', (
    tester,
  ) async {
    await _show(
      tester,
      const Scaffold(appBar: HeadBar(title: Text('Cedarline Trading Co.'))),
      locale: 'ar',
    );
    final name = tester.widget<Text>(find.text('Cedarline Trading Co.'));
    expect(name.textDirection, TextDirection.ltr);

    await _show(
      tester,
      const Scaffold(appBar: HeadBar(title: Text('الطلبات'))),
      locale: 'ar',
    );
    expect(tester.widget<Text>(find.text('الطلبات')).textDirection, isNull);
  });
}

/// Whether the first thing inside keeps all that stands in it from whoever hears the page.
bool _isShut(String all) =>
    RegExp(r'\bchild:\s*ExcludeSemantics\(').hasMatch(all) &&
    !RegExp(r'\bchild:\s*(?!ExcludeSemantics\()\w').hasMatch(all.split('ExcludeSemantics(').first);
