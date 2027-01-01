/// Another company, or another office, is chosen while a page of a center stands open.
///
/// The choice is pressed on every page a center has, and what the page says after it is held word for word
/// against the same page opened with that choice from the start: while nothing about it has come yet, after each
/// answer, when all of them are here, and where the server has nothing but refusals. A page that keeps something of
/// the company before says more than the fresh one, and a list that never asked says less. Each address the
/// fresh page asks about the chosen company is asked after the choice too.
///
/// The pages come from the lists the menus are made of, so that a new page is held to this by being there. The
/// answers are those of the other tests, and where those have none in `another_choice.json`; what is about the second company is the same answer, with a mark
/// behind each of its sentences. The pages of the shell, which follow the companies of the bar at the top, are
/// held to the same in `company_switch_test.dart`.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_modules.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';
import 'strategy_screen.dart';
import 'workforce_screen.dart';

typedef _Opens = Widget Function(AuthController auth, FiltersController filters);

const _first = 'First Trading';
const _second = 'Second Retail';

/// Behind every sentence about the second company.
const _mark = ' of the second';

final Map<String, dynamic> _kept =
    jsonDecode(File('test/another_choice.json').readAsStringSync()) as Map<String, dynamic>;

/// The answer to [address]: the one the other tests of the page are given where the tree has one, and else the
/// one kept for this test.
Object? _answerTo(String address) {
  if (_kept[address] case final known?) return known;
  final path = address.split('?').first;
  if (_ofTheWorkforce[path] case final known?) return _onOnePage(known);
  final company = RegExp(r'^/strategy/companies/1/(.+)$').firstMatch(path);
  if (company == null) return null;
  final name = company[1]!.replaceAll(RegExp(r'/\d+'), '/one').replaceAll('/', '-');
  final file = File('../tools/screens/fixtures/strategy/$name.json');

  return file.existsSync() ? _onOnePage(jsonDecode(file.readAsStringSync())) : null;
}

final _ofTheWorkforce = <String, dynamic>{
  for (final file in Directory('../tools/screens/fixtures').listSync().whereType<File>())
    if (file.uri.pathSegments.last.startsWith('workforce-'))
      ...jsonDecode(file.readAsStringSync()) as Map<String, dynamic>,
};

/// The same rows would come again as the second page of them.
Object? _onOnePage(Object? answer) => switch (answer) {
  {'meta': final Map<String, dynamic> meta} => {
    ...answer as Map<String, dynamic>,
    'meta': {
      ...meta,
      for (final last in const ['last_page', 'pages'])
        if (meta[last] is int) last: 1,
    },
  },
  _ => answer,
};

final _ofTheSecond = RegExp(r'/(companies|entities)/2(?=/|$)|/offices/22(?=/|$)');
const _named = {'entity', 'company', 'company_id', 'entity_id', 'legal_entity_id'};

bool _isOfTheSecond(Asked one) =>
    _ofTheSecond.hasMatch(one.path) || _named.any((name) => one.query[name] == '2');

/// The address as it is about the first company, with all that is asked for beside it but the days, which move.
String _plain(Asked one) {
  final beside = [
    for (final MapEntry(:key, :value) in one.query.entries)
      if (!_named.contains(key) && !_day.hasMatch(value)) '$key=$value',
  ]..sort();

  return '${one.method == 'GET' ? '' : '${one.method} '}'
      '${one.path.replaceAllMapped(_ofTheSecond, (found) => found[1] == null ? '/offices/21' : '/${found[1]}/1')}'
      '${beside.isEmpty ? '' : '?${beside.join('&')}'}';
}

final _day = RegExp(r'^\d{4}-\d\d');

Object? _marked(Object? answer) => switch (answer) {
  final Map<String, dynamic> one => {
    for (final MapEntry(:key, :value) in one.entries) key: _marked(value),
  },
  final List<dynamic> every => [for (final one in every) _marked(one)],
  final String said when said.contains(' ') => '$said$_mark',
  _ => answer,
};

/// What was asked for and is not among the kept answers. `ANOTHER_CHOICE_MISSING` names a file they are written
/// to, so that they can be taken from a server with invented records and kept.
final _missing = <String>{};
final _written = Platform.environment['ANOTHER_CHOICE_MISSING'];

/// A server that knows both companies and holds back what is about the second one, until it is told to give one
/// answer after the other. Where the test is about that it [refuses] them.
class _Answers {
  _Answers({required this.refuses});

  final bool refuses;
  final _waiting = <(String, Completer<void>)>[];

  /// What has come, which is what a page that says something says it after.
  final _come = <String>[];

  Future<Object> call(Asked one) async {
    final address = _plain(one);
    final known = _answerTo(address);
    if (known == null) _missing.add(address);
    if (!_isOfTheSecond(one)) return known ?? 404;
    final turn = Completer<void>();
    _waiting.add((address, turn));
    await turn.future;
    if (refuses) return 500;

    return _marked(known) ?? 404;
  }

  /// What the page says with nothing, with one answer, with two of them, and so on to the last, by what has
  /// come until then.
  Future<Map<String, List<String>>> oneAfterTheOther(LegalScreen screen) async {
    final said = <String, List<String>>{_soFar: _readOn(screen)};
    while (_waiting.isNotEmpty) {
      final (address, turn) = _waiting.removeAt(0);
      _come.add(address);
      turn.complete();
      await screen.settle();
      said[_soFar] = _readOn(screen);
    }

    return said;
  }

  String get _soFar => _come.isEmpty ? 'nothing' : (_come.toList()..sort()).join(', ');
}

typedef _Center = ({
  String name,
  Map<String, _Opens> pages,
  Future<LegalScreen> Function(WidgetTester tester, _Opens page, Object otherwise) open,
});

const _size = Size(390, 9000);

final _permissions = [for (final one in _kept['permissions'] as List) one as String];

final _centers = <_Center>[
  (
    name: 'connectivity',
    pages: {
      for (final one in enterprisePages)
        if (!one.address.contains(':')) one.page: one.screen,
    },
    open: (tester, page, otherwise) => openEnterprise(
      tester,
      page: page,
      pages: {for (final one in enterprisePages) one.page: 'open', 'enterprise.settings': 'open'},
      permissions: _permissions,
      size: _size,
      otherwise: otherwise,
    ),
  ),
  (
    name: 'strategic',
    pages: {
      for (final one in strategyPages)
        if (!one.address.contains(':')) one.page: one.screen,
    },
    open: (tester, page, otherwise) => openStrategy(
      tester,
      page: page,
      pages: {for (final one in strategyPages) one.page: 'open', 'strategy.settings': 'open'},
      permissions: _permissions,
      size: _size,
      otherwise: otherwise,
    ),
  ),
  (
    name: 'workforce',
    pages: {
      for (final one in workforcePages)
        if (!one.address.contains(':')) one.page: one.screen,
    },
    open: (tester, page, otherwise) => openWorkforce(
      tester,
      page: page,
      pages: {for (final one in workforcePages) one.page: 'open', 'workforce.settings': 'open'},
      permissions: _permissions,
      size: _size,
      // What the helper answers by itself is about the first office alone.
      answers: {
        for (final address in ['messages', 'academy/feedback'])
          '/workforce/offices/21/$address': otherwise,
      },
      otherwise: otherwise,
    ),
  ),
  (
    name: 'legal',
    pages: {for (final one in LegalModule.values) one.page: one.screen},
    open: (tester, page, otherwise) => openLegalScreen(
      tester,
      LegalModule.overview,
      page: page,
      answers: const {},
      entities: legalEntities([
        {'name': _first},
        {
          'name': _second,
          'name_ar': 'الثانية للتجزئة',
          'companies': [
            {'id': 2, 'company_id': 2, 'company_name': _second, 'link_state': 'verified'},
          ],
        },
      ]),
      permissions: _permissions,
      size: _size,
      otherwise: otherwise,
    ),
  ),
];

/// What the page says, and the choices its lists offer once their filters are opened.
List<String> _readOn(LegalScreen screen) => [
  ...screen.lines,
  for (final list in screen.tester.widgetList<CenterList>(find.byType(CenterList)))
    for (final ask in list.filters)
      for (final (_, name, _) in ask.choices) '${ask.label}: $name',
];

/// What is asked about the second company.
Set<String> _asked(LegalScreen screen) => {
  for (final one in screen.asked)
    if (one.method == 'GET' && _isOfTheSecond(one)) one.path,
};

void main() {
  for (final center in _centers) {
    group('the ${center.name} center', () {
      for (final MapEntry(key: name, value: page) in center.pages.entries) {
        testWidgets('$name says of another choice what it says when opened with it', (
          tester,
        ) async {
          for (final refuses in [false, true]) {
            final fresh = _Answers(refuses: refuses);
            var screen = await center.open(tester, (auth, filters) {
              filters.legal.chooseEntity(2);

              return page(auth, filters);
            }, fresh.call);
            final opened = await fresh.oneAfterTheOther(screen);
            final asked = _asked(screen);

            final late = _Answers(refuses: refuses);
            screen = await center.open(tester, page, late.call);
            // A page about no company has nothing to choose.
            if (asked.isEmpty || !screen.says(_first)) return;
            screen.asked.clear();
            await screen.tap(_first);
            await screen.tap(_second);
            final chosen = await late.oneAfterTheOther(screen);
            final reason = refuses ? 'refused' : 'answered';
            expect(chosen.keys, contains(opened.keys.last));
            for (final MapEntry(key: come, value: said) in opened.entries) {
              if (chosen[come] case final after?) {
                expect(after, said, reason: '$reason so far: $come');
              }
            }
            expect(_asked(screen), containsAll(asked));
            if (_written == null) expect(_missing, isEmpty, reason: 'no answer is kept for these');
          }
        });
      }
    });
  }

  testWidgets('what was ticked among the events of a company is not played again for another', (
    tester,
  ) async {
    final answers = _Answers(refuses: false);
    final screen = await openEnterprise(
      tester,
      page: enterpriseModule('enterprise.events')!.screen,
      permissions: _permissions,
      size: _size,
      otherwise: answers.call,
    );
    await tester.tap(find.byType(Checkbox).first);
    await screen.settle();
    expect(screen.says('1 event chosen'), isTrue);
    await screen.tap(_first);
    await screen.tap(_second);
    for (final MapEntry(key: come, value: said) in (await answers.oneAfterTheOther(
      screen,
    )).entries) {
      expect(said, isNot(contains('1 event chosen')), reason: come);
    }
  });

  tearDownAll(() {
    if (_written case final path?) {
      File(path).writeAsStringSync((_missing.toList()..sort()).join('\n'));
    }
  });
}
