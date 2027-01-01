/// The one widget every data screen in this app is built on.
///
/// It had a defect that no screen test caught and that no compiler could: the state started
/// as `const Loadable()`, a constant cannot carry the state's own `T`, so Dart inferred
/// `Loadable<Never>` — a subtype of `Loadable<T>`, so it compiled cleanly — and the first
/// answer to arrive was handed to a method whose parameter was `Never`. Every screen that
/// loads anything showed the error card over a perfectly good response.
///
/// So this test does the only thing that would have caught it: it loads something, and
/// looks at what is on the screen.
///
/// It now holds two more properties of the same widget, both of them about a screen showing
/// one scope's figures under another scope's label:
///
/// FLT-002 — `refresh()` committed whichever answer finished last rather than whichever
/// question was current, so a slow superseded request painted its figures over the answer to
/// the question the reader had actually asked.
///
/// FLT-003 — a failed or refused refresh keeps the figures already on screen, which is right,
/// and said nothing about it, which is not. Four of twenty-eight call sites read the state the
/// builder is handed; the other twenty-four drew the previous scope's revenue under the new
/// scope's heading with nothing to say the refresh never happened.
library;

import 'dart:async';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' as api show Page;
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

void main() {
  /// A pump that lets a completed future's continuation run before the frame is built.
  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 60));
    }
  }

  Widget host<T>({required Future<T> Function() load, required Widget Function(T) show}) =>
      MaterialApp(
        home: Scaffold(
          body: AsyncView<T>(load: load, builder: (context, value, state) => show(value)),
        ),
      );

  testWidgets('shows the answer it loaded, not an error', (tester) async {
    await tester.pumpWidget(
      host<Map<String, dynamic>>(
        load: () async => {'headline': 'KWD 1,234.500'},
        show: (value) => Text('${value['headline']}'),
      ),
    );
    await tester.pump();

    expect(find.text('KWD 1,234.500'), findsOneWidget);
  });

  testWidgets('carries a list through just as happily', (tester) async {
    await tester.pumpWidget(
      host<List<String>>(
        load: () async => ['first', 'second'],
        show: (value) => Text(value.join(' / ')),
      ),
    );
    await tester.pump();

    expect(find.text('first / second'), findsOneWidget);
  });

  testWidgets('a refusal is shown as a refusal, and the figures are not invented', (tester) async {
    await tester.pumpWidget(
      host<Map<String, dynamic>>(
        load: () async => throw ApiException(status: 403, code: 'forbidden', message: 'not yours'),
        show: (value) => const Text('should not be built'),
      ),
    );
    await tester.pump();

    expect(find.text('should not be built'), findsNothing);
  });

  test('a loaded state keeps its value, whatever the type', () {
    expect(Loadable<Map<String, dynamic>>().ready(const {'a': 1}).value, const {'a': 1});
    expect(Loadable<int>().ready(7).value, 7);
    expect(Loadable<List<int>>().ready(const [1, 2]).isReady, isTrue);
  });

  // ── FLT-002: whichever question is current, not whichever answer is last ───────────────

  group('an answer that has been superseded', () {
    /// An AsyncView whose answers are handed out one at a time, so a test can land them in
    /// an order the network is free to produce and a reader cannot control.
    ({GlobalKey<AsyncViewState<String>> key, List<Completer<String>> answers, Widget widget})
    controllable() {
      final answers = <Completer<String>>[];
      final key = GlobalKey<AsyncViewState<String>>();

      return (
        key: key,
        answers: answers,
        widget: MaterialApp(
          home: Scaffold(
            body: AsyncView<String>(
              key: key,
              load: () {
                final answer = Completer<String>();
                answers.add(answer);
                return answer.future;
              },
              builder: (context, value, state) => Text(value),
            ),
          ),
        ),
      );
    }

    testWidgets('does not win because it arrived last', (tester) async {
      final view = controllable();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].complete('one company');
      await settle(tester);
      expect(find.text('one company'), findsOneWidget);

      // The reader narrows the scope, then narrows it again before the first answer lands.
      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      unawaited(view.key.currentState!.refresh());
      await settle(tester);

      view.answers[2].complete('the scope that is on the label');
      await settle(tester);
      view.answers[1].complete('a scope the reader has left');
      await settle(tester);

      expect(find.text('the scope that is on the label'), findsOneWidget);
      expect(
        find.text('a scope the reader has left'),
        findsNothing,
        reason: 'the answer to a question nobody is asking is not the answer on the screen',
      );
    });

    testWidgets('does not refuse the answer that replaced it', (tester) async {
      // The same race with the failure the other way round: a superseded request that is
      // refused must not put a refusal over figures that arrived perfectly well.
      final view = controllable();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].complete('first');
      await settle(tester);

      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      unawaited(view.key.currentState!.refresh());
      await settle(tester);

      view.answers[2].complete('current');
      await settle(tester);
      view.answers[1].completeError(
        ApiException(status: 403, code: 'forbidden', message: 'not yours'),
      );
      await settle(tester);

      expect(find.text('current'), findsOneWidget);
      expect(find.text('These figures were not refreshed'), findsNothing);
    });

    testWidgets('does not reach onLoaded either', (tester) async {
      // Several screens key a queued job, a chart's axis or a stored question off this
      // callback, so a superseded value reaching it is the same defect one layer up.
      final answers = <Completer<String>>[];
      final seen = <String>[];
      final key = GlobalKey<AsyncViewState<String>>();

      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: AsyncView<String>(
              key: key,
              load: () {
                final answer = Completer<String>();
                answers.add(answer);
                return answer.future;
              },
              onLoaded: seen.add,
              builder: (context, value, state) => Text(value),
            ),
          ),
        ),
      );
      await settle(tester);

      answers[0].complete('first');
      await settle(tester);

      unawaited(key.currentState!.refresh());
      await settle(tester);
      unawaited(key.currentState!.refresh());
      await settle(tester);

      answers[2].complete('current');
      await settle(tester);
      answers[1].complete('superseded');
      await settle(tester);

      expect(seen, ['first', 'current']);
    });
  });

  group('a paged list whose question moved', () {
    testWidgets('keeps the rows of the question it is showing', (tester) async {
      // PagedListState._load has the same shape as AsyncViewState.refresh and the same hole:
      // `refresh()` replaces the rows, so a superseded first page landing after a newer one
      // emptied the list and refilled it with the previous period's records.
      final pages = <Completer<api.Page<String>>>[];
      final key = GlobalKey<PagedListState<String>>();

      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: PagedList<String>(
              key: key,
              fetch: (page) {
                final answer = Completer<api.Page<String>>();
                pages.add(answer);
                return answer.future;
              },
              emptyText: 'nothing',
              itemBuilder: (context, row) => SizedBox(height: 60, child: Text(row)),
            ),
          ),
        ),
      );
      await settle(tester);

      pages[0].complete(api.Page<String>(rows: const ['old row'], total: 1, page: 1, lastPage: 1));
      await settle(tester);

      unawaited(key.currentState!.refresh());
      await settle(tester);
      unawaited(key.currentState!.refresh());
      await settle(tester);

      pages[2].complete(api.Page<String>(rows: const ['new row'], total: 1, page: 1, lastPage: 1));
      await settle(tester);
      pages[1].complete(
        api.Page<String>(rows: const ['superseded row'], total: 1, page: 1, lastPage: 1),
      );
      await settle(tester);

      expect(find.text('new row'), findsOneWidget);
      expect(find.text('superseded row'), findsNothing);
    });
  });

  // ── FLT-003: a refresh that did not happen says so ────────────────────────────────────

  group('a refresh that failed over figures already on screen', () {
    ({GlobalKey<AsyncViewState<String>> key, List<Completer<String>> answers, Widget widget})
    localised() {
      final answers = <Completer<String>>[];
      final key = GlobalKey<AsyncViewState<String>>();

      return (
        key: key,
        answers: answers,
        widget: MaterialApp(
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: Scaffold(
            body: AsyncView<String>(
              key: key,
              load: () {
                final answer = Completer<String>();
                answers.add(answer);
                return answer.future;
              },
              // The twenty-four sites that ignore the state they are handed, in one line.
              builder: (context, value, state) => ListView(children: [Text(value)]),
            ),
          ),
        ),
      );
    }

    testWidgets('a refusal is on the screen in place of figures that may no longer be read', (
      tester,
    ) async {
      final view = localised();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].complete('KWD 1,234.500');
      await settle(tester);
      expect(find.text('KWD 1,234.500'), findsOneWidget);

      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      view.answers[1].completeError(
        ApiException(status: 403, code: 'forbidden', message: 'not yours'),
      );
      await settle(tester);

      expect(find.text('KWD 1,234.500'), findsNothing);
      expect(find.text('These figures were not refreshed'), findsNothing);
      expect(find.text('Try again'), findsNothing, reason: 'it would be refused again');
    });

    testWidgets(
      'what is not there is said in the words of the server, and nothing is asked again',
      (tester) async {
        final view = localised();
        await tester.pumpWidget(view.widget);
        await settle(tester);
        view.answers[0].completeError(
          ApiException(
            status: 404,
            code: 'not_found',
            message: 'There is no such term, or it is not one you may read.',
            payload: const {'message_ar': 'لا يوجد هذا الشرط، أو ليس لك أن تطلع عليه.'},
          ),
        );
        await settle(tester);

        expect(find.text('There is no such term, or it is not one you may read.'), findsOneWidget);
        expect(find.text('Something went wrong'), findsNothing);
        expect(find.text('Try again'), findsNothing, reason: 'the answer would be the same');
      },
    );

    test('questions asked together end with the answer that decides what may stay', () async {
      ApiException answer(int status, [String code = 'x']) =>
          ApiException(status: status, code: code, message: code);
      Future<ApiException?> ended(Future<Object?> asked) =>
          asked.then<ApiException?>((_) => null, onError: (Object cause) => refusalIn(cause));
      Future<int> no(Object cause) => Future.error(cause);
      final yes = Future.value(1);

      expect((await ended((yes, no(answer(403))).wait))!.isForbidden, isTrue);
      expect((await ended((no(answer(500)), no(answer(403))).wait))!.isForbidden, isTrue);
      expect((await ended((no(answer(422)), yes, yes).wait))!.isValidation, isTrue);
      expect((await ended([yes, no(answer(404))].wait))!.status, 404);
      expect(await ended((no(StateError('ours')), no(answer(500))).wait), isNull);
      expect(await ended(no(StateError('ours'))), isNull);
    });

    testWidgets('they go on saying that they were not refreshed while it is tried again', (
      tester,
    ) async {
      final view = localised();
      await tester.pumpWidget(view.widget);
      await settle(tester);
      view.answers[0].complete('KWD 1,234.500');
      await settle(tester);
      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      view.answers[1].completeError(ApiException(status: 500, code: 'server_error', message: ''));
      await settle(tester);

      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      expect(find.text('KWD 1,234.500'), findsOneWidget);
      expect(find.text('These figures were not refreshed'), findsOneWidget);

      view.answers[2].complete('KWD 2,000.000');
      await settle(tester);
      expect(find.text('KWD 2,000.000'), findsOneWidget);
      expect(find.text('These figures were not refreshed'), findsNothing);
    });

    testWidgets('a failure says so, and offers the retry', (tester) async {
      final view = localised();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].complete('KWD 1,234.500');
      await settle(tester);

      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      view.answers[1].completeError(
        ApiException(status: 500, code: 'server_error', message: 'boom'),
      );
      await settle(tester);

      expect(find.text('KWD 1,234.500'), findsOneWidget);
      expect(find.text('These figures were not refreshed'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
    });

    testWidgets('an offline refresh is named as a connection, not a refusal', (tester) async {
      final view = localised();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].complete('KWD 1,234.500');
      await settle(tester);

      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      view.answers[1].completeError(ApiException(status: 0, code: 'network', message: 'network'));
      await settle(tester);

      expect(find.text('There is no connection. This is the previous answer.'), findsOneWidget);
      expect(find.text('This account may not read what was asked for.'), findsNothing);
    });

    testWidgets('the notice goes when the refresh succeeds', (tester) async {
      final view = localised();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].complete('old');
      await settle(tester);
      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      view.answers[1].completeError(
        ApiException(status: 500, code: 'server_error', message: 'boom'),
      );
      await settle(tester);
      expect(find.text('These figures were not refreshed'), findsOneWidget);

      unawaited(view.key.currentState!.refresh());
      await settle(tester);
      view.answers[2].complete('new');
      await settle(tester);

      expect(find.text('new'), findsOneWidget);
      expect(find.text('These figures were not refreshed'), findsNothing);
    });

    testWidgets('a first load that fails is still the whole screen, not a banner', (tester) async {
      // There is nothing to label when nothing arrived: the reader gets the state block and
      // its retry, exactly as before.
      final view = localised();
      await tester.pumpWidget(view.widget);
      await settle(tester);

      view.answers[0].completeError(
        ApiException(status: 500, code: 'server_error', message: 'boom'),
      );
      await settle(tester);

      expect(find.text('Something went wrong'), findsOneWidget);
      expect(find.text('These figures were not refreshed'), findsNothing);
    });
  });

  group('a page of several parts the phone reaches nobody for', () {
    /// Two parts under one that only asks whose they are; what each answers is said by [answers].
    Widget page(Map<String, Object Function()> answers, List<String> asked) => MaterialApp(
      locale: const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      home: Scaffold(
        body: SectionedPage(
          child: AsyncSection<String>(
            isFrame: true,
            initial: 'First Trading',
            load: () async => 'First Trading',
            builder: (context, whose) => Column(
              children: [
                for (final name in answers.keys)
                  AsyncSection<String>(
                    called: name,
                    load: () async {
                      asked.add(name);
                      final said = answers[name]!();
                      if (said is Exception) throw said;

                      return '$said';
                    },
                    builder: (context, said) => Text(said),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
    final cutOff = ApiException(status: 0, code: 'network', message: 'No connection');

    testWidgets('says it once, and its one press asks for every part again', (tester) async {
      Object said = cutOff;
      final asked = <String>[];
      await tester.pumpWidget(page({'Decisions': () => said, 'Owners': () => said}, asked));
      await settle(tester);

      expect(find.byType(StateBlock), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
      expect(find.text('Decisions'), findsNothing);
      expect(find.text('Owners'), findsNothing);

      said = 'on record';
      asked.clear();
      await tester.tap(find.text('Try again'));
      await settle(tester);
      expect(asked, ['Decisions', 'Owners']);
      expect(find.text('on record'), findsNWidgets(2));
      expect(find.byType(StateBlock), findsNothing);
    });

    testWidgets('names the part that is missing where another one came', (tester) async {
      await tester.pumpWidget(
        page({'Decisions': () => 'on record', 'Owners': () => cutOff}, <String>[]),
      );
      await settle(tester);

      expect(find.text('on record'), findsOneWidget);
      expect(find.text('Owners'), findsOneWidget);
      expect(find.byType(StateBlock), findsOneWidget);
    });

    testWidgets('names each part where it is the server that failed', (tester) async {
      final broke = ApiException(status: 500, code: 'server_error', message: 'boom');
      await tester.pumpWidget(page({'Decisions': () => broke, 'Owners': () => broke}, <String>[]));
      await settle(tester);

      expect(find.text('Decisions'), findsOneWidget);
      expect(find.text('Owners'), findsOneWidget);
      expect(find.byType(StateBlock), findsNWidgets(2));
    });
  });
}
