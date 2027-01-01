/// What somebody typed in a sheet is not put away with it without a question.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart';
import 'package:premier_dashboard/ui/screens/legal/form_asks.dart';

void main() {
  Object? answered = 'nothing yet';

  Future<void> open(
    WidgetTester tester, {
    List<FormAsk> asks = const [FormAsk.words('title', 'Title')],
    String? Function(String name, Json answers)? wrong,
    Json held = const {},
    List<AskFold> folds = const [],
  }) async {
    answered = 'nothing yet';
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        locale: const Locale('en'),
        supportedLocales: const [Locale('en'), Locale('ar')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: Builder(
          builder: (context) => Scaffold(
            body: TextButton(
              onPressed: () async => answered = await showSheet<Object>(
                context,
                FormSheet(
                  title: 'Open a case',
                  action: 'Open it',
                  asks: (_) => asks,
                  wrong: wrong,
                  held: held,
                  folds: folds,
                  send: (answers) async => answers['title'],
                ),
              ),
              child: const Text('begin'),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('begin'));
    await tester.pumpAndSettle();
  }

  Future<void> beside(WidgetTester tester) async {
    await tester.tapAt(const Offset(200, 10));
    await tester.pumpAndSettle();
  }

  testWidgets('a fold says what it holds, and never hides what is needed or wrong', (tester) async {
    await open(
      tester,
      asks: const [
        FormAsk.words('title', 'Title', required: true),
        FormAsk.words('other', 'Title, in Arabic', required: true),
        FormAsk.words('plan', 'Plan'),
        FormAsk.words('sure', 'How sure'),
        FormAsk.words('why', 'Why', required: true),
      ],
      held: {'title': 'Late', 'other': 'متأخر', 'sure': '80'},
      folds: const [
        (name: 'Its words', asks: {'other', 'why'}),
        (name: 'The rest', asks: {'plan', 'sure'}),
      ],
    );

    // What has to be answered and is not stands in sight, whatever fold names it.
    expect(find.byType(TextField), findsNWidgets(2));
    expect(find.textContaining('Title, in Arabic: '), findsOneWidget);
    expect(find.textContaining('How sure: '), findsOneWidget);
    expect(find.textContaining('Plan'), findsOneWidget);

    await tester.tap(find.text('Its words'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).at(1), '');
    await tester.enterText(find.byType(TextField).last, 'It was wrong');
    await tester.tap(find.text('Its words'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Open it'));
    await tester.pumpAndSettle();
    expect(answered, 'nothing yet');
    expect(
      find.byType(TextField),
      findsNWidgets(3),
      reason: 'the fold with what is missing opened',
    );
  });

  testWidgets('a number goes as the server reads it, and words go as they were typed', (
    tester,
  ) async {
    const number = [FormAsk.words('title', 'Title', number: true)];
    for (final (asks, typed, sent) in [
      (number, '٤٥٠٠٠', '45000'),
      (number, '۱۲٫۵', '12.5'),
      (number, '1,234,567', '1234567'),
      // It can be a hundred and a half or a thousand and five, so the server is left to refuse it.
      (number, '100,5', '100,5'),
      (const [FormAsk.words('title', 'Title')], 'المادة ٥', 'المادة ٥'),
    ]) {
      final seen = <Object?>{};
      await open(
        tester,
        asks: asks,
        wrong: (name, answers) {
          seen.add(answers[name]);
          return null;
        },
      );
      await tester.enterText(find.byType(TextField), typed);
      await tester.tap(find.text('Open it'));
      await tester.pumpAndSettle();
      expect(answered, sent, reason: typed);
      expect(seen, {sent}, reason: 'it is judged as it is sent');
    }
  });

  testWidgets('a sheet somebody wrote in asks before it goes', (tester) async {
    await open(tester);
    await tester.enterText(find.byType(TextField), 'What the letter says');
    await tester.pump();
    await beside(tester);
    expect(find.text('Leave without saving?'), findsOneWidget);

    await tester.tap(find.text('Keep writing'));
    await tester.pumpAndSettle();
    expect(find.text('What the letter says'), findsOneWidget);
    expect(answered, 'nothing yet');
  });

  testWidgets('so it does when it is pulled down', (tester) async {
    await open(tester);
    await tester.enterText(find.byType(TextField), 'What the letter says');
    await tester.pump();
    final top = tester.getRect(find.byType(BottomSheet));
    await tester.flingFrom(top.topCenter + const Offset(0, 12), const Offset(0, 500), 2000);
    await tester.pumpAndSettle();
    expect(find.text('Leave without saving?'), findsOneWidget);
    expect(find.text('What the letter says'), findsOneWidget);
  });

  testWidgets('a sheet nobody wrote in goes at once, and one that was sent as well', (
    tester,
  ) async {
    await open(tester);
    await beside(tester);
    expect(find.text('Open a case'), findsNothing);

    await open(tester);
    await tester.enterText(find.byType(TextField), 'What the letter says');
    await tester.pump();
    await tester.tap(find.text('Open it'));
    await tester.pumpAndSettle();
    expect(find.text('Open a case'), findsNothing);
    expect(answered, 'What the letter says');
    await tester.pump();
  });

  testWidgets(
    'an amount and its currency keep their boxes on one line, however large the letters',
    (tester) async {
      for (final scale in [1.0, 1.5]) {
        await tester.pumpWidget(
          MaterialApp(
            theme: AppTheme.light(),
            locale: const Locale('en'),
            supportedLocales: const [Locale('en'), Locale('ar')],
            localizationsDelegates: const [
              Strings.delegate,
              ...GlobalMaterialLocalizations.delegates,
              GlobalWidgetsLocalizations.delegate,
            ],
            home: MediaQuery(
              data: MediaQueryData(textScaler: TextScaler.linear(scale)),
              child: Scaffold(
                body: Align(
                  alignment: Alignment.topLeft,
                  child: SizedBox(
                    width: 320,
                    child: AmountField(
                      label: 'Fee',
                      amount: const {'amount': '12', 'currency': 'KWD'},
                      currency: 'KWD',
                      onChanged: (_) {},
                    ),
                  ),
                ),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        final boxes = find.byType(TextField);
        expect(boxes, findsNWidgets(2));
        expect(tester.getTopLeft(boxes.first).dy, tester.getTopLeft(boxes.last).dy);
        expect(tester.getSize(boxes.first).height, tester.getSize(boxes.last).height);
        // With large letters the name of the currency has no room in its box, and both stand over theirs.
        if (scale > 1) expect(tester.getTopLeft(boxes.first).dy, greaterThan(0));
      }
    },
  );
}
