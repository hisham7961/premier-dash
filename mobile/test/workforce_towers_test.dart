/// The towers of all offices of a reader beside each other on the phone: each number leads to its list in its own office,
/// what is off, withheld or not counted is said in words, and nobody with one office is asked about others.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/last_answers.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/ops/tower_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_links.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _mine = '/workforce/mine/tower';
const _here = [
  {'name': 'The office in view', 'name_ar': 'المكتب المعروض'},
  {'id': 22, 'name': 'Gulf Harbour', 'name_ar': 'ميناء الخليج', 'state': 'stopped'},
];

Json _answer() => mapOf(kept('ops')[_mine]);
List<Json> _offices() => [
  for (final one in listOf(mapOf(_answer()['data'])['offices'])) mapOf(one),
];
Json _told(List<Json> offices, {Object? clock, Json meta = const {}}) => {
  'data': {
    'clock': clock ?? {'late': false, 'last': null},
    'offices': offices,
  },
  'meta': {...mapOf(_answer()['meta']), ...meta},
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester, {
    Object? answer,
    List<Json> offices = _here,
    String locale = 'en',
    double textScale = 1,
    Widget Function(AuthController, FiltersController)? page,
  }) => openWorkforce(
    tester,
    page: page ?? (auth, filters) => TowerScreen(auth: auth, filters: filters, isOfAll: true),
    pages: everyPage,
    offices: workforceOffices(offices: offices),
    answers: {
      ...kept('ops'),
      '$office/now': kept('office')['$office/now']!,
      for (final key in const ['schedules.stopped', 'schedules.proposed'])
        '$office/tower/$key': kept('ops')['$office/tower/work.stuck']!,
      '/workforce/offices/22/tower/work.stuck': kept('ops')['$office/tower/work.stuck']!,
      _mine: ?answer,
    },
    locale: locale,
    textScale: textScale,
    size: const Size(390, 9000),
  );

  testWidgets(
    'has a card for each office in the order of the server, and says what it does not know',
    (tester) async {
      final screen = await open(tester);
      final names = [for (final one in _offices()) '${one['name']}'];

      expect(screen.lines.where(names.contains).toSet().toList(), names);
      expect(screen.says('Nothing wrong'), isTrue);
      expect(screen.says('Stopped'), isTrue);
      expect(screen.says('The office is turned off.'), isTrue);
      expect(screen.says('You may not see what this office costs.'), isTrue);
      // Nothing is told of two offices together.
      expect(screen.asked.where((one) => one.path == _mine), hasLength(1));
      expect(screen.asked.any((one) => one.path == '$office/tower'), isFalse);
    },
  );

  testWidgets('leads a number to its list in the office it was counted in', (tester) async {
    final other = _offices().firstWhere((one) => one['id'] == 22);
    final screen = await open(tester, answer: _told([other]));

    await screen.tap('Stuck');
    expect(screen.asked.last.path, '/workforce/offices/22/tower/work.stuck');
  });

  testWidgets('is one choice of two on the tower, and none for whoever has one office', (
    tester,
  ) async {
    Widget plain(AuthController auth, FiltersController filters) =>
        TowerScreen(auth: auth, filters: filters);
    final screen = await open(tester, page: plain);
    expect(screen.asked.any((one) => one.path == _mine), isFalse);
    await screen.tap('All my offices');
    expect(screen.says('Gulf Harbour'), isTrue);
    await screen.tap('This office');
    expect(screen.says('Needs somebody now'), isTrue);

    // An office that is off is none to look into, so one is left.
    final alone = await open(
      tester,
      offices: [
        _here.first,
        {..._here.last, 'state': 'off'},
      ],
    );
    expect(alone.says('All my offices'), isFalse);
    expect(alone.asked.any((one) => one.path == _mine), isFalse);
  });

  testWidgets('opens by its address', (tester) async {
    late AuthController auth;
    late FiltersController filters;
    final screen = await open(
      tester,
      page: (a, f) {
        (auth, filters) = (a, f);
        return Builder(
          builder: (context) => TextButton(
            onPressed: () => workforceLink(
              context,
              '/workforce/tower?view=all',
              auth: auth,
              filters: filters,
            )!(),
            child: const Text('Go'),
          ),
        );
      },
    );
    await screen.tap('Go');
    expect(screen.asked.any((one) => one.path == _mine), isTrue);
  });

  testWidgets('says once that the clock stands, and calls nothing well meanwhile', (tester) async {
    final well = _offices().first;
    final screen = await open(
      tester,
      answer: _told(
        [
          well,
          {...well, 'id': 21},
        ],
        clock: {'late': true, 'last': '2026-12-22T06:00:00+00:00'},
      ),
    );

    expect(screen.says('Nothing wrong'), isFalse);
    expect(screen.lines.where((line) => line == 'Not known'), hasLength(2));
  });

  testWidgets('brings the next offices under the first, each once', (tester) async {
    final [first, second, ...] = _offices();
    final screen = await open(
      tester,
      answer: (Asked one) => _told(
        one.query['page'] == '2' ? [first, second] : [first],
        meta: {'current_page': int.parse('${one.query['page'] ?? 1}'), 'last_page': 2, 'total': 2},
      ),
    );
    expect(screen.lines, isNot(contains('${second['name']}')));

    await screen.tap('Load more');
    // Once beside the others in what leads, and once over what is its own.
    expect(screen.lines.where((line) => line == '${first['name']}'), hasLength(2));
    expect(screen.lines, contains('${second['name']}'));
    expect(screen.says('Load more'), isFalse);
  });

  testWidgets('keeps the last answer while the server is out of reach, and says how old it is', (
    tester,
  ) async {
    addTearDown(() => LastAnswers.now = DateTime.now);
    var isAway = false;
    final screen = await open(
      tester,
      answer: (Asked _) async => isAway ? throw http.ClientException('No connection') : _answer(),
    );
    isAway = true;
    LastAnswers.now = () => DateTime.now().add(const Duration(minutes: 20));
    SectionedPage.refresh(tester.element(find.byWidgetPredicate((one) => one is AsyncSection).last))
        .ignore();
    await screen.settle();

    expect(screen.lines.any((line) => line.startsWith('No connection.')), isTrue);
    expect(screen.says('Gulf Harbour'), isTrue);
  });

  testWidgets('reads in Arabic with large letters', (tester) async {
    final screen = await open(tester, locale: 'ar', textScale: 1.6);

    expect(screen.says('كل مكاتبي'), isTrue);
    expect(screen.says('ميناء الخليج'), isTrue);
    expect(screen.says('لا تملك الاطلاع على تكلفة هذا المكتب.'), isTrue);
    expect(screen.driftingFigures(), isEmpty);
    expect(tester.takeException(), isNull);
  });
}
