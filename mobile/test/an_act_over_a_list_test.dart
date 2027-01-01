/// The one press that belongs to a register stands whether or not there is a note beside it, while its rows are awaited,
/// and where they do not come.
library;

import 'dart:async';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/kit/page/register.dart';
import 'package:premier_dashboard/ui/kit/said.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart';
import 'package:premier_dashboard/ui/kit/mark.dart';

Widget _app(Widget child) => MaterialApp(
  localizationsDelegates: const [
    Strings.delegate,
    ...GlobalMaterialLocalizations.delegates,
    GlobalWidgetsLocalizations.delegate,
  ],
  supportedLocales: const [Locale('en')],
  home: Material(child: SingleChildScrollView(child: child)),
);

const _answer = <String, dynamic>{
  'data': [
    {'id': 1, 'name': 'A case'},
  ],
  'meta': {'total': 1, 'current_page': 1, 'last_page': 1},
};

void main() {
  final act = TextButton(onPressed: () {}, child: const Text('Look again'));

  Widget cases(
    Future<Json> Function() ask, {
    List<String> notes = const [],
    Widget? Function({required bool isMissing})? stays,
  }) => CenterList(
    title: '',
    act: act,
    stays: stays,
    notes: (_) => notes,
    ask: (_, _) => ask(),
    none: (_, {required isNarrowed}) => 'None',
    row: (Json one) => Text('${one['name']}'),
  );

  testWidgets('a line of a register draws its press with a caution and without one', (
    tester,
  ) async {
    for (final cautions in [
      const <Caution>[],
      const [Caution(title: 'Only one of them is here', body: '', news: News.calm)],
    ]) {
      await tester.pumpWidget(
        _app(RegisterLine(shown: 1, total: 1, counts: '1 case', cautions: cautions, act: act)),
      );
      await tester.pump();
      expect(find.text('Look again'), findsOneWidget, reason: '${cautions.length} cautions');
    }
  });

  testWidgets('a list draws its press once, with a note and without one', (tester) async {
    for (final notes in const [
      <String>[],
      ['Each pair is looked at every night'],
    ]) {
      await tester.pumpWidget(_app(cases(() async => _answer, notes: notes)));
      await tester.pumpAndSettle();
      expect(find.text('A case'), findsOneWidget);
      expect(find.text('Look again'), findsOneWidget, reason: '$notes');
      await tester.pumpWidget(const SizedBox.shrink());
    }
  });

  testWidgets('it stands while the rows are awaited, and where they do not come', (tester) async {
    final gate = Completer<Json>();
    await tester.pumpWidget(_app(cases(() => gate.future)));
    await tester.pump(const Duration(milliseconds: 400));
    expect(find.text('Look again'), findsOneWidget);

    gate.completeError(ApiException(status: 503, code: 'down', message: 'It did not come.'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 600));
    expect(find.text('A case'), findsNothing);
    expect(find.text('Look again'), findsOneWidget);
  });

  testWidgets('a page that hands it over for that by itself draws it once', (tester) async {
    await tester.pumpWidget(
      _app(
        cases(
          () async => throw ApiException(status: 503, code: 'down', message: 'It did not come.'),
          stays: ({required isMissing}) => isMissing ? act : null,
        ),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 600));
    expect(find.text('Look again'), findsOneWidget);
  });
}
