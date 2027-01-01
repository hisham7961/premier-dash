/// A page of the center from its area to its file: which page is read, what it is asked, which state it is in, what
/// stays when nobody can be reached and what is gone with the right to it, and where its rows and links lead.
library;

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/enterprise/enterprise_desk.dart';
import 'package:premier_dashboard/data/enterprise/views_repository.dart';
import 'package:premier_dashboard/data/last_answers.dart';
import 'package:premier_dashboard/models/dashboards.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/enterprise/views/dashboard_part.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Signs;
import 'package:premier_dashboard/ui/screens/enterprise/views/opening.dart' show ViewOpening;
import 'package:premier_dashboard/ui/screens/enterprise/views/table.dart' show TableRowTile;
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart' show PressField;
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart' show legalLink;
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'enterprise_screen.dart';
import 'enterprise_views.dart';
import 'legal_screen.dart';

Asked lastOf(LegalScreen screen, [String path = pagePath]) =>
    screen.asked.lastWhere((one) => one.path == path);

int timesAsked(LegalScreen screen, [String path = pagePath]) =>
    screen.asked.where((one) => one.path == path).length;

const second = {
  'key': 'example.returns',
  'title': {'key': 'x', 'text': 'What came back', 'text_ar': 'ما عاد'},
};

void main() {
  group('an area', () {
    testWidgets('reads its first page for the company in view and the days of the app', (
      tester,
    ) async {
      final screen = await openView(tester, viewTold('figures'));

      expect(lastOf(screen, pagesPath).query, containsPair('area', 'commerce'));
      final asked = lastOf(screen).query;
      expect(asked, containsPair('companies', '1'));
      expect(asked, containsPair('range', 'last_30_days'));
      expect(asked, containsPair('tax_basis', 'excluding_tax'));
      expect(asked.keys, isNot(contains('currency')));
      expect(screen.says('How do the shops do'), isTrue);
      // With one page there is nothing to choose among.
      expect(screen.says('Page of this area'), isFalse);
    });

    testWidgets('opens the page a link names, and another by its name with nothing narrowed', (
      tester,
    ) async {
      final figures = viewTold('figures');
      final screen = await openView(
        tester,
        figures,
        views: [
          headOf(figures, second),
          headOf(figures),
          headOf(figures, {'key': 'example.rare', 'fits': false}),
        ],
        said: const {'view': 'example.sales', 'source': '5', 'against': 'last_year'},
        answers: {'$pagesPath/example.returns': viewTold('bars')},
      );
      expect(lastOf(screen).query, containsPair('source', '5'));
      expect(lastOf(screen).query, containsPair('against', 'last_year'));

      await screen.tap('Page of this area');
      expect(screen.says('Unusual for this kind of business'), isTrue);
      await screen.tap('What came back');

      final asked = lastOf(screen, '$pagesPath/example.returns').query;
      expect(asked.keys, isNot(contains('source')));
      expect(asked, containsPair('against', 'last_year'));
      expect(screen.says('Products by contribution'), isTrue);
    });

    testWidgets('has none for this company, and says so', (tester) async {
      final screen = await openView(tester, viewTold('figures'), views: const []);

      expect(timesAsked(screen), 0);
      expect(screen.lines, isNotEmpty);
    });
  });

  group('one sheet', () {
    testWidgets('holds the days, the comparison, what narrows the page and the money', (
      tester,
    ) async {
      final screen = await openView(tester, viewTold('figures'));
      final before = timesAsked(screen);

      await screen.tap('Filters');
      for (final words in ['Days', 'Compare', 'Source', 'Channel', 'Currency', 'Tax']) {
        expect(screen.says(words), isTrue, reason: words);
      }
      final open = find.text('All').evaluate().length;
      await screen.tap('Source');
      await screen.tap('Example Shop');
      // "All" stands under a field that is empty, and under none that is filled.
      expect(find.text('All').evaluate().length, open - 1);
      // Nothing is asked until the whole of it is chosen.
      expect(timesAsked(screen), before);
      await screen.tap('Show these figures');

      expect(timesAsked(screen), before + 1);
      expect(lastOf(screen).query, containsPair('source', '5'));
      expect(screen.lines.any((line) => line.contains('1 filter set')), isTrue);
    });

    testWidgets('does not take days whose end is before their beginning', (tester) async {
      final screen = await openView(tester, viewTold('figures'));
      final before = timesAsked(screen);

      await screen.tap('Filters');
      await screen.tap('Days');
      await screen.tap('Custom');
      await screen.tap('Show these figures');

      expect(timesAsked(screen), before);
    });
  });

  group('the rows', () {
    testWidgets('turn a page and are put in order by the server, with the old ones in sight', (
      tester,
    ) async {
      final screen = await openView(tester, viewTold('table'));

      await tester.tap(find.byTooltip('The rows after'));
      await screen.settle();
      expect(lastOf(screen).query, containsPair('page', '2'));

      await screen.tap('Order');
      final column = screen.lines.firstWhere((line) => line.contains('from the top'));
      await screen.tap(column);
      final asked = lastOf(screen).query;
      expect(asked['sort'], isNotEmpty);
      expect(asked['sort'], isNot(startsWith('-')));
      expect(asked.keys, isNot(contains('page')));
    });

    testWidgets('open on everything there is in one', (tester) async {
      final screen = await openView(tester, viewTold('table'));
      final before = screen.lines.length;
      final folds = find.byIcon(Signs.down);
      final closed = folds.evaluate().length;
      // The row itself opens, and says that it does.
      await tester.tap(find.descendant(of: find.byType(TableRowTile), matching: folds).first);
      await tester.pumpAndSettle();

      expect(screen.lines.length, greaterThan(before));
      expect(folds.evaluate().length, closed - 1);
      expect(find.byIcon(Signs.up), findsOneWidget);
    });

    testWidgets('keep a whole paragraph for whoever opens one of them', (tester) async {
      final answer = viewTold('table');
      final column = (partOf(answer)['columns'] as List)[1] as Map<String, dynamic>;
      column['type'] = 'words';
      final rows = (partOf(answer)['rows'] as List).cast<Map<String, dynamic>>();
      for (final row in rows) {
        (row['cells'] as Map<String, dynamic>)['placed_on'] =
            'Meaning of ${row['key']}. ${'It is said at length. ' * 10}';
      }
      final screen = await openView(tester, answer);

      expect(screen.says('Meaning of o3'), isFalse);
      await tester.tap(
        find.descendant(of: find.byType(TableRowTile).last, matching: find.byIcon(Signs.down)),
      );
      await tester.pumpAndSettle();
      expect(screen.says('Meaning of o3'), isTrue);
    });
  });

  group('a state is told apart:', () {
    for (final (name, answer, said, words) in [
      (
        'nothing there',
        viewTold('state_empty'),
        const <String, String>{},
        'Nothing happened in these days',
      ),
      (
        'nothing that fits',
        viewTold('state_empty'),
        const {'source': '5'},
        'Nothing fits what is chosen',
      ),
      (
        'never connected',
        viewTold('state_unavailable'),
        const <String, String>{},
        'Nothing is connected for this yet',
      ),
      (
        'closed as a whole',
        viewTold('state_withheld'),
        const <String, String>{},
        'This page needs further access',
      ),
      ('gone', 404, const <String, String>{}, 'page'),
      ('not to be read', 422, const {'source': '5'}, 'Show the page without it'),
      ('closed', 403, const <String, String>{}, ''),
      ('failed', 500, const <String, String>{}, ''),
    ]) {
      testWidgets(name, (tester) async {
        final screen = await openView(tester, answer, said: said);

        expect(screen.says(words), isTrue, reason: screen.lines.join('\n'));
        expect(screen.says('Ordered'), isFalse);
        // What there is to choose stays above every one of them.
        expect(screen.says('Filters'), isTrue);
      });
    }

    testWidgets('what narrows a page to nothing can be left', (tester) async {
      final screen = await openView(
        tester,
        (Asked one) => one.query.containsKey('source') ? 404 : viewTold('figures'),
        said: const {'source': '99'},
      );
      expect(screen.says('Ordered'), isFalse);
      await screen.tap('Clear what is chosen');

      expect(screen.says('Ordered'), isTrue);
    });

    testWidgets('an estimate that leads says what it rests on, and so does one beside it', (
      tester,
    ) async {
      final answer = viewTold('figures');
      Map<String, dynamic> tile(String key) => (partOf(answer)['tiles'] as List)
          .cast<Map<String, dynamic>>()
          .firstWhere((one) => one['key'] == key);
      (tile('ordered')['value'] as Map<String, dynamic>).addAll({
        'state': 'estimated',
        'basis': 'One shop told only half of its days.',
      });
      (tile('return_rate')['value'] as Map<String, dynamic>).addAll({
        'state': 'estimated',
        'basis': 'At least this much.',
      });
      final screen = await openView(tester, answer);

      // The word of it stands beside the figure and on the line that opens.
      await screen.tap('Estimate, range');
      expect(screen.says('One shop told only half of its days.'), isTrue);
      expect(screen.says('At least this much.'), isTrue);
    });

    testWidgets('what advertising brought is what is left of the way the money falls', (
      tester,
    ) async {
      final answer = viewTold('figures');
      ((answer['data'] as Map)['view'] as Map)['key'] = 'marketing.overview';
      // As the server tells it: sentences first, what was spent, the way, and a register by account.
      partsOf(answer)
        ..insert(0, {
          'kind': 'said',
          'key': 'look',
          'title': {'text': 'What to look at first', 'text_ar': 'ما يستحق النظر أولاً'},
          'sentences': [
            for (final one in ['The budget was moved.', 'Nobody matched its campaigns.'])
              {
                'said': {'text': one, 'text_ar': one},
                'tone': 'watch',
                'link': null,
              },
          ],
        })
        ..add({...partOf(viewTold('steps')), 'key': 'left'})
        ..add(partOf(viewTold('table')));
      final screen = await openView(tester, answer);

      final lead = find.byType(ViewOpening);
      final said = screen.lines.join('\n');
      Finder inLead(String words) =>
          find.descendant(of: lead, matching: find.textContaining(words, findRichText: true));
      expect(inLead('Contribution'), findsWidgets, reason: said);
      expect(inLead('Net sales'), findsWidgets, reason: said);
    });

    testWidgets('figures nobody knows are named under a register that leads, with why', (
      tester,
    ) async {
      final answer = viewTold('table');
      partsOf(answer).add({
        'kind': 'figures',
        'key': 'of_them',
        'title': {'text': 'Of all of them', 'text_ar': 'منها كلها'},
        'says': {'text': 'Counted once a night.', 'text_ar': 'تُعد كل ليلة.'},
        'tiles': [
          {
            'key': 'held_back',
            'title': {'text': 'Held back', 'text_ar': 'محتجز'},
            'value': {
              'state': 'unavailable',
              'value': null,
              'reason': 'no_cost_basis',
              'detail': 'No store told it.',
            },
          },
        ],
      });
      final screen = await openView(tester, answer);

      expect(screen.says('Held back'), isTrue, reason: screen.lines.join('\n'));
      expect(screen.says('Counted once a night.'), isTrue);
      await screen.tap('Held back');
      expect(screen.says('No store told it.'), isTrue, reason: screen.lines.join('\n'));
    });

    testWidgets('never connected, with what it would say by name and the first step', (
      tester,
    ) async {
      final answer = viewTold('figures');
      (answer['data'] as Map)['state'] = 'unavailable';
      for (final one in (partOf(answer)['tiles'] as List).cast<Map<String, dynamic>>()) {
        one['value'] = {
          'state': 'unavailable',
          'value': null,
          'reason': 'no_source_tells_it',
          'detail': 'No source tells it.',
        };
      }
      final screen = await openView(tester, answer);

      expect(screen.says('Not known'), isTrue, reason: screen.lines.join('\n'));
      expect(screen.says('Ordered'), isTrue);
      expect(screen.says('No source tells it.'), isTrue);
      // A row for each of them would say the same once more.
      expect(screen.lines.where((one) => one.contains('Not available')), isEmpty);
    });

    testWidgets('a sum nobody knows leads with its days, and no nought beside it does', (
      tester,
    ) async {
      final answer = viewTold('figures');
      ((answer['data'] as Map)['view'] as Map)['key'] = 'technology.clouds';
      partOf(answer)['tiles'] = [
        {
          'key': 'credits',
          'title': {'text': 'Credits', 'text_ar': 'أرصدة'},
          'value': {'state': 'ok', 'value': '0.000', 'currency': 'KWD', 'decimals': 3},
        },
        {
          'key': 'cost',
          'title': {'text': 'Cost of services', 'text_ar': 'تكلفة الخدمات'},
          'value': {
            'state': 'unavailable',
            'value': null,
            'reason': 'missing_exchange_rate',
            'detail': 'No rate was written down.',
          },
        },
      ];
      partsOf(answer).add(partOf(viewTold('course')));
      final screen = await openView(tester, answer);

      int at(String words) => screen.lines.indexWhere((one) => one.contains(words));
      expect(at('Cost of services'), isNonNegative, reason: screen.lines.join('\n'));
      expect(at('No rate was written down.'), lessThan(at('Credits')));
      expect(at('Cost of services'), lessThan(at('Credits')));
    });

    testWidgets('the only row of a register keeps what is said of the register', (tester) async {
      final answer = viewTold('figures');
      final table = partOf(viewTold('table'));
      final row = ((table['rows'] as List).first as Map<String, dynamic>)..['tone'] = 'act';
      final figure = (table['columns'] as List).cast<Map<String, dynamic>>().firstWhere(
        (one) => one['type'] == 'figure',
      );
      (row['cells'] as Map<String, dynamic>)[figure['key'] as String] = {
        'state': 'unavailable',
        'value': null,
        'reason': 'no_cost_basis',
        'detail': 'Its bill has not come.',
      };
      // The treasury names the register that waits.
      ((answer['data'] as Map)['view'] as Map)['key'] = 'treasury.position';
      partsOf(answer).add({
        ...table,
        'key': 'companies',
        'says': {'text': 'Only what the banks told.', 'text_ar': 'ما قالته البنوك فقط.'},
        'rows': [row],
        'page': 1,
        'pages': 1,
        'all': 1,
      });
      final screen = await openView(tester, answer);

      expect(screen.says('Only what the banks told.'), isTrue, reason: screen.lines.join('\n'));
      await screen.tap('Not available');
      expect(screen.says('Its bill has not come.'), isTrue, reason: screen.lines.join('\n'));
    });

    // The one row of a register, at the head of a page whose [view] names it as what waits.
    Map<String, dynamic> waitingIn(String view, Map<String, dynamic> row) {
      final answer = viewTold('figures');
      ((answer['data'] as Map)['view'] as Map)['key'] = view;
      partsOf(answer).add({
        ...partOf(viewTold('table')),
        'key': 'companies',
        'rows': [row],
        'page': 1,
        'pages': 1,
        'all': 1,
      });

      return answer;
    }

    testWidgets('a register of one row names the figure at its end', (tester) async {
      final answer = viewTold('table');
      final table = partOf(answer);
      for (final column in (table['columns'] as List).cast<Map<String, dynamic>>()) {
        column['sort'] = null;
      }
      table
        ..['rows'] = [(table['rows'] as List).first]
        ..['sums'] = <String, dynamic>{}
        ..['pages'] = 1
        ..['all'] = 1;
      final screen = await openView(tester, answer);

      expect(find.text('Amount'), findsOneWidget, reason: screen.lines.join('\n'));
    });

    testWidgets('the row that waits says how it stands, and what of it nobody knows', (
      tester,
    ) async {
      final row = (partOf(viewTold('table'))['rows'] as List).first as Map<String, dynamic>;
      (row['cells'] as Map<String, dynamic>)
        ..['placed_on'] = null
        ..['amount'] = null;
      final screen = await openView(
        tester,
        waitingIn('treasury.position', {...row, 'tone': 'act'}),
      );

      expect(screen.says('Needs somebody'), isTrue, reason: screen.lines.join('\n'));
      expect(screen.says('Placed on: Not known'), isTrue);
      expect(screen.says('Amount: Not known'), isTrue);
    });

    testWidgets('the question that leads says which of them does better', (tester) async {
      final answer = viewTold('beside');
      ((answer['data'] as Map)['view'] as Map)['key'] = 'commerce.channels';
      ((partOf(answer)['questions'] as List).first as Map<String, dynamic>)['key'] = 'left';
      final screen = await openView(tester, answer);

      // The two questions beneath have one that does better between them, and the one that leads has its own.
      expect(
        screen.lines.where((one) => one.contains('Better')),
        hasLength(2),
        reason: screen.lines.join('\n'),
      );
    });

    testWidgets('closed as a whole, it says so before what it does not know', (tester) async {
      final answer = viewTold('state_withheld');
      (answer['data'] as Map)['gaps'] = [
        {'text': 'No bank told of this month.', 'text_ar': 'لم يقل مصرف شيئاً عن هذا الشهر.'},
      ];
      final screen = await openView(tester, answer);

      expect(
        screen.says('This page needs further access'),
        isTrue,
        reason: screen.lines.join('\n'),
      );
    });

    testWidgets('a first step is not followed by the words that there is none', (tester) async {
      final answer = viewTold('leads');
      (answer['data'] as Map)['gaps'] = [
        {'text': 'No shop is connected.', 'text_ar': 'لا متجر مربوط.'},
      ];
      partsOf(answer).insert(0, {
        'kind': 'figures',
        'key': 'of_it',
        'title': {'text': 'Of it', 'text_ar': 'منه'},
        'tiles': [
          {
            'key': 'sold',
            'title': {'text': 'Sold', 'text_ar': 'المبيع'},
            'value': {'state': 'unavailable', 'value': null, 'reason': 'no_source_tells_it'},
          },
        ],
      });
      // The second step leads to the planned reports, which this reader may not open.
      final screen = await openView(tester, answer, pages: allOfTheCenter);

      expect(screen.says('Connect a shop'), isTrue, reason: screen.lines.join('\n'));
      expect(screen.says('Nothing can be done from here'), isFalse);
    });

    testWidgets('sources say from when they tell, and how well, where no two agree', (
      tester,
    ) async {
      Map<String, dynamic> source(String name, String state, String until) => {
        'company': null,
        'dataset': name,
        'source': null,
        'name': {'text': name, 'text_ar': name},
        'state': state,
        'from': '2026-01-01',
        'to': until,
        'seen_at': null,
        'share': null,
        'why': null,
      };
      final answer = viewTold('trust');
      partOf(answer)['sources'] = [
        source('Shop', 'verified', '2026-12-19'),
        source('Gateway', 'complete', '2026-12-20'),
      ];
      final screen = await openView(tester, answer);

      expect(screen.says('Checked'), isTrue, reason: screen.lines.join('\n'));
      expect(screen.says('Complete'), isTrue);
      expect(screen.lines.where((one) => one.contains('1 Jan')), hasLength(2));
    });

    testWidgets('partly there: which parts are closed, what is missing and whose', (tester) async {
      final screen = await openView(tester, viewTold('state_partial'));

      expect(screen.says('Partly there'), isTrue);
      await screen.tap('Partly there');
      expect(screen.says('The center is off for this company.'), isTrue);
      expect(screen.says('22 Nov 2026'), isTrue);
      // In the middle of a line it begins small.
      expect(screen.says('without tax'), isTrue);
    });
  });

  group('an answer that comes late', () {
    Map<String, dynamic> ofCompany(String? id) {
      final answer = viewTold('figures');
      ((answer['data'] as Map)['choices'] as Map)['source'] = [
        {'value': 11, 'title': 'Shop of company $id'},
      ];
      return answer;
    }

    testWidgets('of the company before leaves its shops out of the filters of the next', (
      tester,
    ) async {
      final late = Completer<void>();
      final screen = await openView(tester, (Asked asked) async {
        final company = asked.query['companies'];
        if (company == '1') await late.future;
        return ofCompany(company);
      });
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      await screen.settle();
      late.complete();
      await screen.settle();
      await screen.settle();

      await screen.tap('Filters');
      await screen.tap('Source');
      expect(screen.says('Shop of company 2'), isTrue);
      expect(screen.says('Shop of company 1'), isFalse);
    });

    testWidgets('with the pages of the company before offers none of them to the next', (
      tester,
    ) async {
      final late = Completer<void>();
      final screen = await openView(
        tester,
        viewTold('figures'),
        answers: {
          pagesPath: (Asked asked) async {
            final isFirst = asked.query['companies'] == '1';
            if (isFirst) await late.future;
            return offeredViews([headOf(viewTold('figures')), if (isFirst) second]);
          },
        },
      );
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      await screen.settle();
      late.complete();
      await screen.settle();
      await screen.settle();

      expect(screen.says('184,250.750'), isTrue);
      expect(screen.says('Page of this area'), isFalse);
    });

    testWidgets('of another page leaves the page in view its own sentence and filters', (
      tester,
    ) async {
      final late = Completer<void>();
      final other = viewTold('bars');
      ((other['data'] as Map)['view'] as Map<String, dynamic>).addAll({
        ...second,
        'about': {'text': 'About what came back', 'text_ar': 'عمّا عاد'},
        'filters': ['channel'],
      });
      final screen = await openView(
        tester,
        (Asked _) async {
          await late.future;
          return viewTold('figures');
        },
        views: [headOf(viewTold('figures')), headOf(other)],
        answers: {'$pagesPath/example.returns': other},
      );
      await screen.tap('Page of this area');
      await screen.tap('What came back');
      late.complete();
      await screen.settle();
      await screen.settle();

      expect(screen.says('About what came back'), isTrue);
      expect(screen.says('How do the shops do'), isFalse);
      await screen.tap('Filters');
      expect(screen.says('Channel'), isTrue);
      expect(screen.says('Source'), isFalse);
    });
  });

  group('without a connection', () {
    testWidgets('the last answer stays with its age, and nothing can be made of it', (
      tester,
    ) async {
      var isOut = false;
      Object heard(Asked _) =>
          isOut ? throw http.ClientException('out of reach') : viewTold('table');
      final screen = await openView(tester, heard);
      expect(screen.says('Make a file'), isTrue);

      isOut = true;
      await tester.drag(find.byType(Scrollable).first, const Offset(0, 600));
      await screen.settle();
      await screen.settle();

      expect(screen.says('No connection'), isTrue);
      expect(screen.says('1001'), isTrue);
      expect(screen.says('Make a file'), isFalse);
      expect(find.byTooltip('The rows after'), findsNothing);
    });

    testWidgets('nothing is left of a page whose right was taken away', (tester) async {
      Object answer = viewTold('figures');
      Object heard(Asked _) => answer == 0 ? throw http.ClientException('out of reach') : answer;
      final screen = await openView(tester, heard);
      expect(screen.says('184,250.750'), isTrue);

      Future<void> pull() async {
        await tester.drag(find.byType(Scrollable).first, const Offset(0, 600));
        await screen.settle();
        await screen.settle();
      }

      answer = 403;
      await pull();
      expect(screen.says('184,250.750'), isFalse);

      expect(screen.says('How do the shops do'), isFalse);

      answer = 0;
      await pull();
      expect(screen.says('184,250.750'), isFalse);
      await screen.tap('Filters');
      expect(screen.says('Source'), isFalse);
    });

    testWidgets('a page whose right was taken away is gone for every choice of companies', (
      tester,
    ) async {
      Object page = viewTold('figures');
      Object pages = offeredViews([headOf(viewTold('figures'))]);
      Object heard(Object answer) =>
          answer == 0 ? throw http.ClientException('out of reach') : answer;
      late ApiClient api;
      await openEnterprise(
        tester,
        page: (auth, _) {
          api = auth.api;
          return const SizedBox();
        },
        answers: {pagePath: (Asked _) => heard(page), pagesPath: (Asked _) => heard(pages)},
      );
      final kept = LastAnswers();
      ViewsRepository of(List<int> companies) =>
          ViewsRepository(EnterpriseDesk.ofCompanies(api, companies), kept);
      Future<bool> has(List<int> companies) async {
        final before = page;
        page = 0;
        try {
          return await of(companies).told('example.sales', const {}) is Answered;
        } on ApiException {
          return false;
        } finally {
          page = before;
        }
      }

      final fresh = page;
      final withheld = viewTold('state_withheld');
      (withheld['data'] as Map<String, dynamic>)['withheld'] = [
        {'block': partOf(viewTold('figures'))['key'], 'key': 'x', 'text': 'x', 'text_ar': 'x'},
      ];
      await tester.runAsync(() async {
        for (final (what, gone) in [
          ('refused', () => page = 403),
          ('closed in part', () => page = withheld),
          ('offered no longer', () => pages = offeredViews(const [])),
          ('no list of pages', () => pages = 403),
        ]) {
          page = fresh;
          await of([1]).told('example.sales', const {});
          expect(await has([1]), isTrue, reason: what);
          gone();
          try {
            page == fresh
                ? await of([1, 2]).offered('example')
                : await of([1, 2]).told('example.sales', const {});
          } on ApiException catch (cause) {
            expect(cause.status, 403);
          }
          expect(await has([1]), isFalse, reason: what);
        }
      });
    });
  });

  group('a file', () {
    testWidgets('is asked of the same question, and one of many rows is written later', (
      tester,
    ) async {
      final screen = await openView(
        tester,
        viewTold('table'),
        said: const {'source': '5'},
        answers: {
          'POST $pagePath/file': {
            'data': {'id': 7, 'format': 'pdf', 'status': 'queued', 'download_url': null},
          },
        },
      );
      await tester.tap(find.byTooltip('The rows after'));
      await screen.settle();
      await screen.tap('Make a file');
      await screen.tap('Make a file');

      final asked = screen.asked.lastWhere((one) => one.method == 'POST');
      // The server reads out of the address which companies a file is about, as it does for the page.
      expect(asked.query, containsPair('companies', '1'));
      final sent = asked.body as Map;
      expect(sent, containsPair('companies', '1'));
      expect(sent, containsPair('format', 'pdf'));
      expect(sent, containsPair('locale', 'en'));
      expect(sent, containsPair('source', '5'));
      expect(sent, containsPair('range', 'last_30_days'));
      // A file has every row.
      expect(sent.keys, isNot(contains('page')));
    });

    testWidgets('is planned with the question, and only by whoever may plan', (tester) async {
      final screen = await openView(
        tester,
        viewTold('figures'),
        answers: {
          'POST /reports/schedules': (
            201,
            {
              'data': {'id': 4},
            },
          ),
        },
      );
      await screen.tap('Make it regularly');
      await screen.tap('Save');

      final sent = screen.asked.lastWhere((one) => one.method == 'POST').body as Map;
      expect(sent['report'], 'enterprise_view');
      expect(sent['view'], 'example.sales');
      expect(sent['companies'], [3]);
      expect(sent['question'], containsPair('range', 'last_30_days'));

      final other = await openView(
        tester,
        viewTold('figures'),
        answers: {
          '/auth/me': {
            'data': {
              ...signedIn(permissions: const ['enterprise.view'])['data'] as Map<String, dynamic>,
              'pages': {
                for (final page in allOfTheCenter.keys) page: {'state': 'open'},
                'reports': {
                  'state': 'open',
                  'parts': [
                    {
                      'part': 'schedules',
                      'name': {'en': 'Planned reports', 'ar': 'التقارير المجدولة'},
                    },
                  ],
                },
              },
            },
          },
        },
      );
      expect(other.says('Make a file'), isTrue);
      expect(other.says('Make it regularly'), isFalse);
    });
  });

  group('a link', () {
    Future<LegalScreen> follow(
      WidgetTester tester,
      String address, {
      void Function(FiltersController filters)? then,
    }) => openEnterprise(
      tester,
      pages: allOfTheCenter,
      center: centerWithPages,
      answers: {
        pagesPath: offeredViews([headOf(viewTold('figures'))]),
        pagePath: viewTold('figures'),
      },
      page: (auth, filters) => ListenableBuilder(
        listenable: filters,
        builder: (context, _) {
          then?.call(filters);

          return Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: legalLink(context, address, auth: auth, filters: filters),
                child: const Text('Go'),
              ),
            ),
          );
        },
      ),
    );

    testWidgets('of a notice, a search or an answer opens the page with all it says', (
      tester,
    ) async {
      late FiltersController filters;
      final screen = await follow(
        tester,
        '/enterprise/commerce?entity=2&view=example.sales&range=last_7_days&source=5&sort=-amount'
        '&page=3&currency=USD&tax_basis=including_tax',
        then: (one) => filters = one,
      );
      await screen.tap('Go');

      final asked = lastOf(screen).query;
      expect(asked, containsPair('companies', '2'));
      expect(asked, containsPair('range', 'last_7_days'));
      expect(asked, containsPair('source', '5'));
      expect(asked, containsPair('sort', '-amount'));
      expect(asked, containsPair('page', '3'));
      expect(asked, containsPair('currency', 'USD'));
      expect(asked, containsPair('tax_basis', 'including_tax'));
      expect(filters.currency, 'USD');
    });

    testWidgets('to a page that is not theirs is no link at all', (tester) async {
      final screen = await openView(tester, viewTold('leads'), pages: allOfTheCenter);
      // One leads to the planned reports, which this reader may not open.
      expect(screen.says('Connect a shop'), isTrue);
      expect(screen.says('See planned reports'), isFalse);
    });
  });

  group('a part on a dashboard', () {
    BuiltWidget built(Map<String, dynamic> over) => BuiltWidget.from({
      'id': 'w1',
      'kind': 'enterprise_view',
      'source': 'enterprise.view',
      'state': 'panel',
      'companies': [11],
      'range': {'start': '2026-12-01', 'end': '2026-12-07'},
      'view': 'example.sales',
      'block': 'sales',
      ...over,
    });
    Future<LegalScreen> show(WidgetTester tester, BuiltWidget one, {Object? answer}) =>
        openEnterprise(
          tester,
          pages: allOfTheCenter,
          center: enterpriseCenterAnswer(
            companies: [
              {
                'books': [11],
              },
              {
                'name': 'Second Retail',
                'books': [11, 12],
              },
            ],
          ),
          answers: {pagePath: answer ?? viewTold('figures')},
          page: (auth, filters) => Scaffold(
            body: SingleChildScrollView(
              child: PartOfAView(one, auth: auth, filters: filters),
            ),
          ),
        );

    testWidgets('is that part, for the days of the dashboard and the companies that are whole', (
      tester,
    ) async {
      final screen = await show(tester, built(const {}));

      final asked = lastOf(screen).query;
      expect(asked, containsPair('companies', '1'));
      expect(asked, containsPair('start', '2026-12-01'));
      expect(asked, containsPair('end', '2026-12-07'));
      expect(screen.says('184,250.750'), isTrue);
      expect(screen.says('Second Retail'), isTrue);
    });

    testWidgets('says of a table how many rows there are', (tester) async {
      final answer = viewTold('table');
      partOf(answer)
        ..['all'] = 5173
        ..['pages'] = 207;
      final screen = await show(tester, built({'block': partOf(answer)['key']}), answer: answer);
      expect(screen.says('5,173 in total'), isTrue);
    });

    testWidgets('says how old it is where nobody can be reached', (tester) async {
      var isOut = false;
      final screen = await show(
        tester,
        built(const {}),
        answer: (Asked _) =>
            isOut ? throw http.ClientException('out of reach') : viewTold('figures'),
      );
      expect(screen.says('No connection'), isFalse);

      isOut = true;
      tester
          .state<AsyncSectionState<dynamic>>(find.byWidgetPredicate((one) => one is AsyncSection))
          .refresh();
      await screen.settle();
      await screen.settle();
      expect(screen.says('184,250.750'), isTrue);
      expect(screen.says('No connection'), isTrue);
    });

    testWidgets('says when it is closed, gone, or not chosen yet', (tester) async {
      final closed = viewTold('figures');
      (closed['data'] as Map<String, dynamic>)
        ..['blocks'] = <Object>[]
        ..['withheld'] = [
          {'block': 'sales', 'key': 'x', 'text': 'Sales of the shops', 'text_ar': 'مبيعات المتاجر'},
        ];
      final lines = [
        (await show(tester, built(const {}), answer: closed)).lines,
        (await show(tester, built(const {'block': 'other'}))).lines,
        (await show(tester, built(const {}), answer: 404)).lines,
        (await show(tester, built(const {'block': null}))).lines,
      ];

      expect(lines.map((one) => one.join('|')).toSet(), hasLength(4));
      for (final one in lines) {
        expect(one.any((line) => line.contains('184,250.750')), isFalse);
      }
    });

    testWidgets('is chosen by its page and its name, among those that fit a dashboard', (
      tester,
    ) async {
      final page = viewTold('figures');
      partsOf(page).addAll([partOf(viewTold('paths')), partOf(viewTold('bars'))]);
      ({String view, String block})? chosen;
      final screen = await openEnterprise(
        tester,
        pages: allOfTheCenter,
        answers: {
          pagesPath: offeredViews([headOf(page), headOf(page, second)]),
          pagePath: page,
        },
        page: (auth, filters) => Scaffold(
          body: Builder(
            builder: (context) => TextButton(
              onPressed: () async => chosen = await choosePart(context, auth, filters),
              child: const Text('Go'),
            ),
          ),
        ),
      );
      await screen.tap('Go');
      await screen.tap('Page');
      await screen.tap('Sales of the shops');
      await tester.tap(find.byType(PressField).last);
      await screen.settle();
      expect(screen.says('The way of an order'), isFalse);
      await screen.tap('Products by contribution');
      await screen.tap('Save');

      expect(chosen, (view: 'example.sales', block: partOf(viewTold('bars'))['key']));
    });
  });
}
