import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/places.dart' show AreaSwitch, WaysList;
import 'package:premier_dashboard/ui/screens/center/center.dart';
import 'package:premier_dashboard/ui/screens/center/purposes.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_nav.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_modules.dart';

import 'strategy_screen.dart';

const _web = '../backend/resources/js';

String _english(String key) => const Strings(Locale('en'))(key);

/// The components of the web by the id of their page, out of the lists of three centers and the router.
Map<String, File> _components() {
  final found = <String, File>{};
  for (final center in ['strategy', 'workforce', 'enterprise']) {
    for (final list in Directory('$_web/lib/$center/pages').listSync().whereType<File>()) {
      final source = list.readAsStringSync();
      final names = {
        for (final one in RegExp(r"const (\w+) = '([\w.]+)';").allMatches(source)) one[1]!: one[2]!,
      };
      for (final row in RegExp(
        r"\bid: (?:'([\w.]+)'|(\w+)),(?:(?!\bid: )[\s\S])*?import\('(?:\.\./)+(pages/[^']+\.vue)'\)",
      ).allMatches(source)) {
        found[row[1] ?? names[row[2]] ?? '?'] = File('$_web/${row[3]}');
      }
    }
  }
  final router = File('$_web/router.js').readAsStringSync();
  for (final page in LegalModule.values) {
    final row = RegExp(
      "path: '${RegExp.escape(page.address)}',(?:(?!path: )[\\s\\S])*?import\\('\\./(pages/legal/[^']+\\.vue)'\\)",
    ).allMatches(router).where((row) => !row[1]!.endsWith('LegalCenter.vue')).firstOrNull;
    if (row != null) found[page.page] = File('$_web/${row[1]}');
  }

  return found;
}

/// What a component of the web gives the frame as the purpose of its page: the whole key, where it is one sentence.
String? _purposeOnTheWeb(File component) {
  final source = component.readAsStringSync();
  final tag = RegExp(r'<(?:Strategy|Workforce|Enterprise|Legal)Page\b((?:=>|[^>])*)>')
      .firstMatch(source)?[1];
  final said = RegExp('(?:^|\\s):?(?:subtitle|purpose)="(\\w+)\\(\'([\\w.]+)\'\\)"')
      .firstMatch(tag ?? '');
  if (said == null) return null;
  if (said[1] == 't') return said[2];

  // The words of a page stand under one name, which the page or what it takes in gives them.
  final near = [
    source,
    for (final one in RegExp(r"from '(\.[^']+\.js)'").allMatches(source))
      if (File('${component.parent.path}/${one[1]}') case final file when file.existsSync())
        file.readAsStringSync(),
  ];
  for (final text in near) {
    final under = RegExp('\\b(?:${said[1]}|useWord|words) = [^`]{0,60}`([\\w.]+)\\.\\\$\\{')
        .firstMatch(text)?[1];
    if (under != null) return '$under.${said[2]}';
  }

  return null;
}

void main() {
  final pages = <CenterPage>[
    ...LegalModule.values,
    ...strategyPages,
    ...workforcePages,
    ...enterprisePages,
  ];

  test('every sentence belongs to a page and stands in both languages', () {
    expect(purposes.keys.toSet().difference({for (final page in pages) page.page}), isEmpty);
    for (final MapEntry(key: page, value: key) in purposes.entries) {
      for (final code in ['en', 'ar']) {
        final words = Strings(Locale(code)).or(key, '');
        expect(words, isNotEmpty, reason: '$page: $key in $code');
        expect(
          words,
          isNot(contains('{')),
          reason: '$page: $key names something of the page itself',
        );
      }
    }
  });

  test('a page is for the same on the web', () {
    if (!Directory(_web).existsSync()) return markTestSkipped('the web is not in this tree');
    final components = _components();
    final here = {for (final page in pages) page.page};
    var held = 0;
    for (final MapEntry(key: page, value: component) in components.entries) {
      final key = _purposeOnTheWeb(component);
      if (key == null || !here.contains(page)) continue;
      // One that names a company or counts something is said by the page, which knows it.
      if (_english(key).contains('{')) continue;
      expect(purposes[page], key, reason: page);
      held += 1;
    }
    expect(held, greaterThan(140));
  });

  testWidgets(
    'the sheet of the pages says what this one is for, and so does its button to whoever hears it',
    (tester) async {
      final handle = tester.ensureSemantics();
      final screen = await openStrategy(
        tester,
        pages: const {'strategy.health': 'open', 'strategy.plans': 'open', 'strategy.plan': 'open'},
        page: (auth, filters) => Scaffold(
          body: StrategyNav(
            current: strategyModule('strategy.health')!,
            auth: auth,
            filters: filters,
          ),
        ),
      );
      const said = 'How sound the company is, out of what its records say.';
      final button = find.descendant(of: find.byType(AreaSwitch), matching: find.byType(InkWell));
      expect(tester.getSemantics(button.first).hint, said);
      expect(screen.says(said), isFalse);

      await tester.tap(find.byType(AreaSwitch));
      await screen.settle();
      expect(find.descendant(of: find.byType(WaysList), matching: find.text(said)), findsOneWidget);
      handle.dispose();
    },
  );

  testWidgets('whoever has one page alone reads what it is for over it', (tester) async {
    final screen = await openStrategy(
      tester,
      pages: const {'strategy.health': 'open'},
      page: (auth, filters) => Scaffold(
        body: StrategyNav(
          current: strategyModule('strategy.health')!,
          auth: auth,
          filters: filters,
        ),
      ),
    );
    expect(find.byType(AreaSwitch), findsNothing);
    expect(screen.says('How sound the company is, out of what its records say.'), isTrue);
  });

  test('a page behind another says its own name before what it is for', () {
    final (versions, rooms) = (
      workforceModule('workforce.rooms.versions')!,
      workforceModule('workforce.rooms')!,
    );
    const strings = Strings(Locale('en'));
    expect(purposeOf(strings, versions, under: rooms), startsWith('${strings(versions.label)}: '));
    expect(purposeOf(strings, rooms, under: rooms), strings(purposes['workforce.rooms']!));
  });
}
