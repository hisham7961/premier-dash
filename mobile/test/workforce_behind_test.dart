/// What the pages of the law, the strategy and the assistant say of the workforce behind them.
library;

import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/compliance_pieces.dart' show LinkLine;
import 'package:premier_dashboard/ui/screens/workforce/parts/behind_it.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;

import 'legal_screen.dart' show Asked;
import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _layla = {
  'id': 'd12',
  'being': 'ai',
  'name': 'Layla',
  'name_ar': 'ليلى',
  'title': 'Analyst',
  'title_ar': 'محللة',
  'to': '/workforce/employees/12',
};
const _work = {
  'id': 44,
  'title': null,
  'title_ar': null,
  'stage': 'completed',
  'to': '/workforce/work/44',
  'result': '/workforce/results/9',
};

void main() {
  testWidgets(
    'a list of tasks says which an employee has, with the ways to the work and its result',
    (tester) async {
      final screen = await openWorkforce(
        tester,
        pages: everyPage,
        page: (auth, filters) => Scaffold(
          body: BehindIt.tasks(
            const [
              {'id': 1, 'title': 'Read the notice'},
              {'id': 4, 'title': 'Send the papers'},
            ],
            auth: auth,
            filters: filters,
            child: const Text('The list'),
          ),
        ),
        answers: {
          '/workforce/mine/work-behind': {
            'data': [
              {'task': 4, 'who': _layla, 'office_id': 21, 'work': _work},
            ],
          },
        },
      );
      for (final words in [
        'The list',
        'In the hands of the AI workforce',
        'Layla',
        'Send the papers',
        'Open the work',
        'Open the result',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }
      expect(screen.says('Read the notice'), isFalse);
    },
  );

  testWidgets('a record names who opened it, and asks nothing where the workforce is closed', (
    tester,
  ) async {
    Widget page(auth, filters) => Scaffold(
      body: BehindIt.of('plan', 3, auth: auth, filters: filters, child: const Text('The plan')),
    );
    final answers = {
      '/workforce/mine/who-works-on': {
        'data': [
          {
            ..._layla,
            'office': {'id': 21, 'name': 'First Trading', 'name_ar': 'الأولى'},
            'work': _work,
          },
        ],
      },
    };
    final screen = await openWorkforce(tester, pages: everyPage, page: page, answers: answers);
    expect(screen.says('AI employees on this'), isTrue);
    expect(screen.says('Open the work'), isTrue);
    expect(
      screen.asked.last.query,
      allOf(containsPair('kind', 'plan'), containsPair('which', '3')),
    );

    final closed = await openWorkforce(tester, page: page, answers: answers);
    expect(closed.says('The plan'), isTrue);
    expect(closed.says('AI employees on this'), isFalse);
    expect(closed.asked.where((one) => one.path.startsWith('/workforce/mine')), isEmpty);
  });

  testWidgets('one employee of the product in several offices is one row that names each of them', (
    tester,
  ) async {
    Json at(int id, String office) => {
      ..._layla,
      'id': 'd$id',
      'to': '/workforce/employees/$id',
      'office': {'id': id, 'name': office, 'name_ar': office},
      'work': null,
    };
    await openWorkforce(
      tester,
      pages: everyPage,
      page: (auth, filters) => Scaffold(
        body: BehindIt.of(
          'officer',
          'legal',
          auth: auth,
          filters: filters,
          child: const Text('The officer'),
        ),
      ),
      answers: {
        '/workforce/mine/who-works-on': {
          // The third is of a company the page does not look at, and its office comes without a name.
          'data': [at(1, 'First Trading'), at(2, 'Second Holding'), at(907, '')],
        },
      },
    );
    expect(find.textContaining('Layla'), findsOneWidget);
    for (final office in ['First Trading', 'Second Holding', 'An office']) {
      expect(find.widgetWithText(LinkLine, isolated(office)), findsOneWidget, reason: office);
    }
  });

  testWidgets('a page of another center stands whole while the workforce does not answer', (
    tester,
  ) async {
    final later = Completer<Object>();

    for (final Object answer in [(Asked _) => later.future, 503]) {
      final screen = await openWorkforce(
        tester,
        pages: everyPage,
        page: (auth, filters) => Scaffold(
          body: BehindIt.of('plan', 3, auth: auth, filters: filters, child: const Text('The plan')),
        ),
        answers: {'/workforce/mine/who-works-on': answer},
      );
      expect(screen.asked.where((one) => one.path.startsWith('/workforce/mine')), hasLength(1));
      expect(screen.says('The plan'), isTrue);
      expect(screen.says('AI employees on this'), isFalse);
    }

    later.complete({'data': <Object>[]});
    await tester.pumpAndSettle();
  });

  test('no page outside the center reaches it by another way than these', () {
    final of = RegExp(
      r"^import '[^']*(?:data/workforce|screens/workforce|(?<=/|')workforce)/([\w/]+)\.dart'",
      multiLine: true,
    );
    final own = RegExp(
      r'^lib/(?:ui/screens/workforce|ui/office|data/workforce|l10n|state|models)/',
    );
    final ways = <String, Set<String>>{};

    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (own.hasMatch(file.path) || !file.path.endsWith('.dart')) continue;
      for (final way in of.allMatches(file.readAsStringSync())) {
        (ways[way[1]!] ??= {}).add(file.path.split('/').last);
      }
    }

    expect(ways.keys.toSet(), {
      // What is tried above: it asks nothing where the center is closed.
      'parts/behind_it',
      // The entry of the menu, the names of its pages in the search, and where its addresses lead. They ask nothing.
      'workforce_modules', 'workforce_nav', 'workforce_links',
      // Gives work that an answer of the assistant offers, once somebody presses it.
      'workforce_desk',
    });
    expect(ways['workforce_desk'], {'answer_offer.dart'});
    expect(ways['parts/behind_it']!.length, greaterThan(7));
  });
}
