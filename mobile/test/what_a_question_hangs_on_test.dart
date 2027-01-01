/// A list or a part of a page asks anew when what its question hangs on is another, whatever key it carries; and every one
/// that stands under a key that outlives a choice says what that is.
library;

import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/models/records.dart' as api show Page;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;

/// Those under a key that outlives a choice of which the source says that no choice leaves them standing with the answer to
/// another: what they ask for hangs on no choice at all, on the company of the bar at the top that each of them follows by
/// itself, or on a page that is another page for another choice. A new one says `of:` instead of being written here.
const _hangOnNothing = <String>{
  'center/kept_views.dart: AsyncSection _list',
  'customers_screen.dart: PagedList _list',
  'enterprise/files/file_screen.dart: AsyncSection _now',
  'enterprise/files/files_screen.dart: AsyncSection _now',
  'enterprise/settings_screen.dart: AsyncSection _switches',
  r"enterprise/trust/questions_screen.dart: AsyncSection _keyOf('${subject.desk}drifts$_isSettled')",
  r"enterprise/trust/questions_screen.dart: CenterList _keyOf('${subject.desk}conflicts$_isSettled')",
  'files_set_aside_screen.dart: AsyncSection _list',
  'legal/assigned_pieces.dart: AsyncSection _list',
  'legal/case_papers.dart: AsyncSection _section',
  'legal/compliance_lists.dart: AsyncSection _section',
  'legal/compliance_register.dart: AsyncSection _section',
  'legal/compliance_reports.dart: AsyncSection _answer',
  'legal/compliance_reports.dart: AsyncSection _entries',
  'legal/contract_texts_screen.dart: AsyncSection _listOf(desk, kind)',
  'legal/correspondence_screen.dart: AsyncSection _list',
  'legal/data_rooms_screen.dart: AsyncSection _rooms',
  'legal/entity_file_screen.dart: AsyncSection _needs[holds]',
  'legal/onboarding_screen.dart: AsyncSection _start',
  'legal/onboarding_steps_screen.dart: AsyncSection _section',
  'legal/paper_pieces.dart: AsyncSection _section',
  'legal/portal_screen.dart: AsyncSection _section',
  'legal/product_markets_card.dart: AsyncSection _files',
  'legal/products_first.dart: AsyncSection _section',
  'legal/workspace_screen.dart: AsyncSection _earlier',
  'list_screens.dart: PagedList _list',
  'notifications_screen.dart: PagedList _view',
  'planned_cash.dart: AsyncSection widget.plans',
  'recoveries_screen.dart: AsyncSection _list',
  'strategy/settings_screen.dart: AsyncSection _switches',
  'suppliers_screen.dart: PagedList _list',
  'workforce/office/figure_card.dart: AsyncSection _asked',
  'workforce/people/employees_screen.dart: AsyncSection asked',
};

Widget _app(Widget child) => MaterialApp(
  localizationsDelegates: const [
    Strings.delegate,
    ...GlobalMaterialLocalizations.delegates,
    GlobalWidgetsLocalizations.delegate,
  ],
  supportedLocales: const [Locale('en')],
  home: Material(child: child),
);

/// What answers, for one company each, when it is told to.
class _Desk {
  final asked = <String>[];
  final _gates = <String, Completer<void>>{};

  Future<String> ask(String company) async {
    asked.add(company);
    await (_gates[company] = Completer<void>()).future;

    return 'Rent of $company';
  }

  Future<void> answers(WidgetTester tester, String company) async {
    await tester.pump();
    _gates[company]!.complete();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
  }
}

/// The places in [source] where a list or a part stands under a key that outlives a choice and does not say what it
/// hangs on, each by what it is and by its key.
List<String> outliving(String source) {
  final found = <String>{};
  final section = RegExp(r'\b(AsyncSection|PagedList|CenterList)(<[^(;{]*>)?\(');
  for (final begin in section.allMatches(source)) {
    final said = _named(source, begin.end);
    if (said.containsKey('of') ||
        !said.containsKey('load') && !said.containsKey('fetch') && !said.containsKey('ask')) {
      continue;
    }
    final own = said['key'];
    if (own != null && _isOfAChoice(own)) continue;
    if (own != null) {
      found.add('${begin[1]} $own');
      continue;
    }
    // Without a key of its own it lives as long as what holds it.
    for (final held in RegExp(r'\bKeyedSubtree\(').allMatches(source)) {
      if (held.start > begin.start || _endOf(source, held.end) < begin.start) continue;
      final key = _named(source, held.end)['key'] ?? '';
      if (!_isOfAChoice(key)) found.add('${begin[1]} in $key');
    }
  }

  return found.toList();
}

bool _isOfAChoice(String key) =>
    RegExp(r'^(const )?(ValueKey|ObjectKey|PageStorageKey|UniqueKey)\b').hasMatch(key);

/// Where the brackets that are open at [at] are closed.
int _endOf(String source, int at) {
  var depth = 1;
  for (var i = at; i < source.length; i++) {
    if ('([{'.contains(source[i])) depth++;
    if (')]}'.contains(source[i]) && --depth == 0) return i;
  }

  return source.length;
}

/// What is handed over by name between the brackets that open at [at].
Map<String, String> _named(String source, int at) {
  final end = _endOf(source, at);
  final parts = <String>[];
  var depth = 0;
  var from = at;
  for (var i = at; i <= end; i++) {
    final one = source[i];
    if (i == end || one == ',' && depth == 0) {
      parts.add(source.substring(from, i).trim());
      from = i + 1;
    } else if ('([{'.contains(one)) {
      depth++;
    } else if (')]}'.contains(one)) {
      depth--;
    }
  }

  return {
    for (final part in parts)
      if (RegExp(r'^(\w+):\s*(.*)$', dotAll: true).firstMatch(part) case final it?) it[1]!: it[2]!,
  };
}

String _withoutRemarks(String source) =>
    source.replaceAll(RegExp(r'^\s*//.*$', multiLine: true), '');

void main() {
  final key = GlobalKey();
  final kinds = <String, Widget Function(_Desk desk, String company)>{
    'a part': (desk, company) => AsyncSection<String>(
      key: key,
      of: company,
      load: () => desk.ask(company),
      builder: (_, said) => Text(said),
    ),
    'a register': (desk, company) => PagedList<String>(
      key: key,
      of: company,
      fetch: (page) async => api.Page<String>(
        rows: [await desk.ask(company)],
        page: 1,
        lastPage: 1,
        total: 1,
        meta: const {},
      ),
      itemBuilder: (_, said) => Text(said),
      emptyText: 'None',
    ),
    'a list of a center': (desk, company) => CenterList(
      key: key,
      of: company,
      title: 'Lines',
      ask: (_, page) async {
        final said = await desk.ask(company);

        return <String, dynamic>{
          'data': [
            {'id': 1, 'name': said},
          ],
          'meta': {'total': 1, 'current_page': 1, 'last_page': 1},
        };
      },
      none: (_, {required isNarrowed}) => 'None',
      row: (Json one) => Text('${one['name']}'),
    ),
  };

  for (final MapEntry(key: name, value: of) in kinds.entries) {
    testWidgets('$name under a key that stays asks for the company that was chosen', (
      tester,
    ) async {
      final desk = _Desk();
      await tester.pumpWidget(_app(of(desk, 'the first')));
      await desk.answers(tester, 'the first');
      expect(find.text('Rent of the first'), findsOneWidget);

      await tester.pumpWidget(_app(of(desk, 'the first')));
      expect(desk.asked, ['the first'], reason: 'nothing else was chosen');

      await tester.pumpWidget(_app(of(desk, 'the second')));
      await tester.pump();
      expect(find.text('Rent of the first'), findsNothing);
      expect(desk.asked, ['the first', 'the second']);

      // One company more, and the answer about the one before comes last.
      await tester.pumpWidget(_app(of(desk, 'the third')));
      await desk.answers(tester, 'the third');
      await desk.answers(tester, 'the second');
      expect(find.text('Rent of the third'), findsOneWidget);
      expect(find.text('Rent of the second'), findsNothing);
    });
  }

  test('whatever stands under a key that outlives a choice says what it hangs on', () {
    final found = <String>{};
    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (!file.path.endsWith('.dart')) continue;
      final path = file.path.replaceFirst('lib/ui/screens/', '');
      for (final one in outliving(_withoutRemarks(file.readAsStringSync()))) {
        found.add('$path: $one');
      }
    }
    expect(
      found.difference(_hangOnNothing),
      isEmpty,
      reason: 'hand them `of:`, the company or the office their answer is about',
    );
    expect(_hangOnNothing.difference(found), isEmpty, reason: 'these are not there any more');
  });

  test('the reading of the sources sees what it is there for', () {
    expect(outliving('AsyncSection<Json>(key: _list, load: () => ask(1))'), ['AsyncSection _list']);
    expect(outliving('AsyncSection<Json>(key: _list, of: desk, load: ask)'), isEmpty);
    expect(outliving(r"PagedList<Json>(key: ValueKey('$desk'), fetch: ask)"), isEmpty);
    expect(outliving('KeyedSubtree(key: _list, child: CenterList(ask: ask))'), [
      'CenterList in _list',
    ]);
    expect(outliving('KeyedSubtree(key: _list, child: CenterList(of: desk, ask: ask))'), isEmpty);
  });
}
