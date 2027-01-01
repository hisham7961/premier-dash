/// What the parts of whole pages hold: a swipe does what its button does and no more, a form goes on only when it can
/// and shows everything before it is sent, a statement keeps its figures under one another, a long page is built as it
/// is read and its sections can be gone to.
library;

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';

import 'fonts.dart';
import 'kit_pages.dart';

Future<void> _show(
  WidgetTester tester,
  Widget home, {
  String language = 'en',
  Size size = const Size(390, 844),
  double text = 1,
}) async {
  tester.view
    ..physicalSize = size
    ..devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.dark(),
      locale: Locale(language),
      supportedLocales: const [Locale('en'), Locale('ar')],
      localizationsDelegates: const [
        Strings.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(text)),
        child: child!,
      ),
      home: home,
    ),
  );
  await tester.pump();
}

void main() {
  setUpAll(loadTestFonts);

  for (final language in ['en', 'ar']) {
    for (final (size, text) in const [
      (Size(320, 640), 1.0),
      (Size(390, 844), 1.5),
      (Size(1024, 768), 1.0),
    ]) {
      for (final page in wholePages.entries) {
        testWidgets('${page.key} stands whole at ${size.width} and $text, $language', (
          tester,
        ) async {
          await _show(
            tester,
            page.value(language == 'ar'),
            language: language,
            size: size,
            text: text,
          );
          await tester.pump(const Duration(seconds: 1));
          expect(tester.takeException(), isNull);
        });
      }
    }
  }

  group('a matter', () {
    late List<String> given;
    late bool isSettled;

    Widget page() => Scaffold(
      body: Matters(title: 'Waits for you', emptySays: 'Nothing waits', [
        for (final what in ['First', 'Second'])
          Matter(
            key: what,
            what: what,
            yes: Answer('Approve', Signs.check, () async {
              given.add('yes $what');
              return isSettled;
            }),
            no: Answer('Refuse', Signs.close, () async {
              given.add('no $what');
              return isSettled;
            }, harms: true),
          ),
      ]),
    );

    setUp(() {
      given = [];
      isSettled = true;
    });

    for (final (language, way) in [('en', 1.0), ('ar', -1.0)]) {
      testWidgets('is answered towards the end of the line, and the next steps up, $language', (
        tester,
      ) async {
        await _show(tester, page(), language: language);
        await tester.drag(find.text('First'), Offset(180 * way, 0));
        await tester.pumpAndSettle();
        expect(given, ['yes First']);
        expect(find.text('First'), findsNothing);

        await tester.drag(find.text('Second'), Offset(-180 * way, 0));
        await tester.pumpAndSettle();
        expect(given, ['yes First', 'no Second']);
        expect(find.text('Nothing waits'), findsOneWidget);
      });
    }

    testWidgets('stays where a short pull lets it go, and where the answer was not taken', (
      tester,
    ) async {
      await _show(tester, page());
      final place = tester.getTopLeft(find.text('First'));
      await tester.drag(find.text('First'), const Offset(70, 0));
      await tester.pumpAndSettle();
      expect(given, isEmpty);
      expect(tester.getTopLeft(find.text('First')), place);

      isSettled = false;
      await tester.drag(find.text('First'), const Offset(180, 0));
      await tester.pumpAndSettle();
      expect(given, ['yes First']);
      expect(tester.getTopLeft(find.text('First')), place);
    });

    testWidgets('has a button for each swipe, and an act for whoever hears the page', (
      tester,
    ) async {
      final heard = tester.ensureSemantics();
      await _show(tester, page());
      await tester.tap(find.text('Approve'));
      await tester.pumpAndSettle();
      expect(given, ['yes First']);
      expect(
        find.semantics.byPredicate(
          (node) => node.getSemanticsData().customSemanticsActionIds?.length == 2,
        ),
        findsOne,
      );
      heard.dispose();
    });
  });

  group('a form in steps', () {
    testWidgets('goes on when it can, shows what was said, and leads back to it', (tester) async {
      await _show(tester, wholePages['form']!(false));
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      expect(find.text('Choose a kind'), findsOneWidget);

      await tester.tap(find.text('Supply'));
      await tester.pump();
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      expect(find.text('With whom?'), findsOneWidget);

      await tester.enterText(find.byType(TextField), 'Rimal');
      await tester.pump();
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      expect(find.text('Check it before it is sent'), findsOneWidget);
      expect(find.text('Rimal'), findsOneWidget);
      expect(find.text('Record the contract'), findsOneWidget);

      await tester.tap(find.text('Supply'));
      await tester.pumpAndSettle();
      expect(find.text('What kind of contract is it?'), findsOneWidget);
    });

    testWidgets('stays with the reason where it was refused', (tester) async {
      await _show(tester, wholePages['form']!(false));
      await tester.tap(find.text('Lease'));
      await tester.pump();
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField), 'no');
      await tester.pump();
      await tester.tap(find.text('Continue'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Record the contract'));
      await tester.pumpAndSettle();
      expect(find.text('It was refused'), findsOneWidget);
      expect(find.text('Record the contract'), findsOneWidget);
    });

    testWidgets('asks before what was written is lost', (tester) async {
      await _show(tester, wholePages['form']!(false));
      await tester.tap(find.text('Lease'));
      await tester.pump();
      await tester.tap(find.byTooltip('Close'));
      await tester.pumpAndSettle();
      expect(find.text('Leave without saving'), findsOneWidget);
      await tester.tap(find.text('Keep writing'));
      await tester.pumpAndSettle();
      expect(find.text('What kind of contract is it?'), findsOneWidget);
    });
  });

  for (final language in ['en', 'ar']) {
    testWidgets('the figures of a statement end under one another, $language', (tester) async {
      await _show(tester, wholePages['statement']!(language == 'ar'), language: language);
      double endOf(String figure) => tester.getTopRight(find.textContaining(figure).first).dx;
      expect(endOf('270,391.095'), closeTo(endOf('74,204.300'), 0.5));
      expect(endOf('10,008.905'), closeTo(endOf('74,204.300'), 0.5));

      // Its parts come when they are asked for.
      final part = language == 'ar' ? 'أجهزة' : 'Devices';
      expect(find.text(part), findsNothing);
      await tester.tap(find.textContaining(language == 'ar' ? 'المبيعات' : 'Sales').first);
      await tester.pumpAndSettle();
      expect(find.textContaining(part), findsOneWidget);
    });
  }

  testWidgets('a statement has its periods beside each other where there is room', (tester) async {
    await _show(tester, wholePages['statement']!(false), size: const Size(1024, 768));
    expect(find.byType(Segments<int>), findsNothing);
    expect(
      tester.getTopLeft(find.textContaining('280,400').first).dy,
      closeTo(tester.getTopLeft(find.textContaining('261,000').first).dy, 0.5),
    );
  });

  for (final language in ['en', 'ar']) {
    testWidgets('a lead with nothing to say leaves no empty half on a tablet, $language', (
      tester,
    ) async {
      final says = ValueNotifier(false);
      addTearDown(says.dispose);
      await _show(
        tester,
        language: language,
        size: const Size(1024, 768),
        Scaffold(
          body: SingleChildScrollView(
            child: Sides.led([
              ValueListenableBuilder(
                valueListenable: says,
                builder: (context, isThere, _) => isThere
                    ? const SizedBox(height: 80, key: Key('lead'))
                    : const SizedBox.shrink(),
              ),
              const SizedBox(height: 40, key: Key('list')),
            ]),
          ),
        ),
      );
      final list = find.byKey(const Key('list'));
      expect(tester.getSize(list).width, 1024);

      says.value = true;
      await tester.pump();
      final lead = tester.getRect(find.byKey(const Key('lead')));
      final beside = tester.getRect(list);
      expect(lead.width, greaterThan(beside.width));
      expect(beside.top, lead.top);
      expect(language == 'ar' ? lead.left > beside.right : lead.right < beside.left, isTrue);
    });
  }

  testWidgets('a list beside the lead is not begun again when a piece comes before it', (
    tester,
  ) async {
    final comes = ValueNotifier(false);
    addTearDown(comes.dispose);
    var begun = 0;
    await _show(
      tester,
      size: const Size(1024, 768),
      Scaffold(
        body: SingleChildScrollView(
          child: ValueListenableBuilder(
            valueListenable: comes,
            builder: (context, isThere, _) => Sides.led([
              const SizedBox(height: 80),
              if (isThere) const SizedBox(height: 40, key: Key('picks')),
              _Begun(key: const Key('list'), onBegin: () => begun++),
            ]),
          ),
        ),
      ),
    );
    comes.value = true;
    await tester.pump();
    expect(find.byKey(const Key('picks')), findsOneWidget);
    expect(begun, 1);
  });

  testWidgets('a register builds the rows that are in sight', (tester) async {
    await _show(tester, wholePages['register']!(false));
    expect(find.text('INV/2026/1200'), findsOneWidget);
    expect(find.text('INV/2026/1100'), findsNothing);
    expect(find.byType(EntryRow).evaluate().length, lessThan(40));
  });

  testWidgets('a long page leads to its sections and says which one is read', (tester) async {
    await _show(tester, wholePages['record']!(false));
    final names = find.byType(Segments<String>);
    String chosen() => tester.widget<Segments<String>>(names).chosen;
    expect(chosen(), 'Known');

    await tester.tap(find.descendant(of: names, matching: find.text('Papers')));
    await tester.pumpAndSettle();
    expect(chosen(), 'Papers');
    // The names stay at the top, and the section stands under them.
    expect(tester.getTopLeft(names).dy, lessThan(90));
    expect(tester.getTopLeft(find.text('Paper 1')).dy, greaterThan(tester.getBottomLeft(names).dy));
  });

  testWidgets('what else can be done waits behind one button, with why it cannot be done now', (
    tester,
  ) async {
    await _show(tester, wholePages['record']!(false));
    expect(find.text('Approve the contract'), findsOneWidget);
    expect(find.text('End it'), findsNothing);
    await tester.tap(find.byTooltip('More that can be done'));
    await tester.pumpAndSettle();
    expect(find.text('End it'), findsOneWidget);
    expect(find.text('Only after it is signed'), findsOneWidget);
  });

  testWidgets('the finger on the lead puts the day in the place of the whole', (tester) async {
    await _show(tester, wholePages['home']!(false), size: const Size(390, 1100));
    expect(find.textContaining('964,402'), findsOneWidget);
    final box = tester.getRect(find.byType(Finger).first);
    await tester.tapAt(Offset(box.left + 4, box.center.dy));
    await tester.pumpAndSettle();
    expect(find.text('1 December'), findsOneWidget);
    expect(find.textContaining('964,402'), findsNothing);
    await tester.tap(find.text('Whole period'));
    await tester.pumpAndSettle();
    expect(find.textContaining('964,402'), findsOneWidget);
  });
}

/// Says when it begins, as a list does that asks for its rows then.
class _Begun extends StatefulWidget {
  const _Begun({super.key, required this.onBegin});

  final VoidCallback onBegin;

  @override
  State<_Begun> createState() => _BegunState();
}

class _BegunState extends State<_Begun> {
  @override
  void initState() {
    super.initState();
    widget.onBegin();
  }

  @override
  Widget build(BuildContext context) => const SizedBox(height: 40);
}
