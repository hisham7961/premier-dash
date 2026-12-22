/// Opening and reading the pages of the compliance registers, controls and tools in a test.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/compliance.dart' show rowsOf;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_area_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'compliance_answers.dart';
import 'layout_fit.dart';
import 'legal_screen.dart';

typedef PageOf = Widget Function(AuthController auth, FiltersController filters);

/// The entity these pages are about, as the start of a path.
const of = '/legal/entities/1';

/// Somebody who keeps the registers, sees whom they name and decides what waits for a decision.
const writer = [
  'legal.view',
  'legal.manage_obligations',
  'legal.approve_actions',
  'legal.view_sensitive_parties',
  'legal.view_financial_exposure',
];

/// The page of one area.
PageOf areaOf(String key) =>
    (auth, filters) => ComplianceAreaScreen(
      auth: auth,
      filters: filters,
      workspace: LegalModule.controls,
      area: key,
    );

/// A page about one record of the entity, as a list opens it.
PageOf about(Widget Function(ComplianceDesk desk) page) =>
    (auth, filters) => page(
      ComplianceDesk(
        auth: auth,
        filters: filters,
        workspace: LegalModule.controls,
        entity: rowsOf(legalEntities()['data']).first,
      ),
    );

/// What an area answers that keeps no register of its own: its page, and [answers] for its panels.
Map<String, Object> panelOf(Json area, Map<String, Object> answers) => {
  ...choices,
  '$of/compliance-modules/${area['key']}': areaPage(over: area),
  '$of/compliance-due-items': dueItems(),
  '$of/compliance-requirements': requirements(const []),
  ...answers,
};

/// What the page asked the server to write.
Iterable<Asked> writesOf(LegalScreen page) => page.asked.where((one) => one.method != 'GET');

extension Choosing on LegalScreen {
  /// Presses [label], and then [choice] on the sheet it opens.
  Future<void> choose(String label, String choice) async {
    await tap(label);
    await tap(choice);
  }
}

/// Holds the page to these words standing below one another in this order.
void inOrder(LegalScreen page, List<String> words) {
  final places = [for (final one in words) page.lines.indexWhere((line) => line.contains(one))];

  expect(places, isNot(contains(-1)), reason: '$words in ${page.lines}');
  expect(places, [...places]..sort(), reason: '$words in ${page.lines}');
}

/// Whether what says [words] can be pressed.
bool leads(WidgetTester tester, String words) => find
    .ancestor(
      of: find.byWidgetPredicate(
        (widget) =>
            widget is Text && (widget.data ?? widget.textSpan?.toPlainText() ?? '').contains(words),
      ),
      matching: find.byWidgetPredicate((widget) => widget is InkWell && widget.onTap != null),
    )
    .evaluate()
    .isNotEmpty;

/// Two tests of one page: that Arabic says all of it with every figure in its place, and that
/// neither language cuts a word at one and a half times the text size.
///
/// [names] are names, numbers and what somebody typed, which stay as they were written.
void readsInBothLanguages(
  String name,
  PageOf? page,
  Map<String, Object> answers, {
  required RegExp names,
}) {
  testWidgets('$name keeps its figures in place and says everything in Arabic', (tester) async {
    final screen = await openLegalScreen(
      tester,
      LegalModule.controls,
      page: page,
      answers: answers,
      permissions: [...writer, 'reports.export', 'legal.manage_settings'],
      locale: 'ar',
    );

    expect(screen.driftingFigures(), isEmpty);
    expect(screen.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(
      screen.lines.where((line) => RegExp('[A-Za-z]').hasMatch(line.replaceAll(names, ''))),
      isEmpty,
      reason: 'a word nobody translated',
    );
  });

  testWidgets('$name cuts nothing at one and a half times the text size', (tester) async {
    for (final locale in const ['ar', 'en']) {
      await openLegalScreen(
        tester,
        LegalModule.controls,
        page: page,
        answers: answers,
        permissions: [...writer, 'reports.export', 'legal.manage_settings'],
        locale: locale,
        size: const Size(360, 12000),
        textScale: 1.5,
      );

      expect(clippedIn(tester, find.byType(Overlay).first), isEmpty, reason: locale);
      expect(tester.takeException(), isNull, reason: locale);
    }
  });
}
