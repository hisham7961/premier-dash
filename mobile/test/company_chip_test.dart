/// The company label — note 6 — and the control that says which companies the figures cover.
///
/// The owner picked a colour per company years ago; it has been stored, validated and served to
/// this handset the whole time, and `Company.color` had zero usages. These tests hold the two
/// things that had to be decided before it could be drawn: what colour a chip is actually
/// painted in, and when it is painted at all.
///
/// ## Why the colour arithmetic is written out again here
///
/// The ratios below are computed from the WCAG formula spelled out in this file rather than
/// from `contrastRatio` in the widget library, following the precedent in `palette_parity_test`
/// and the web's `lib/contrast.test.mjs`. A test that imports the function it is measuring
/// agrees with itself whatever that function does; the point of these is to catch the
/// derivation being wrong, not to catch it being inconsistent.
library;

import 'dart:math' as math;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/filter_sheet.dart';
import 'package:premier_dashboard/ui/widgets/company_chip.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show ScreenTitle, isolated;

import 'fonts.dart';
import 'layout_fit.dart';

// ── The arithmetic, restated ──────────────────────────────────────────────────────────────

/// WCAG 2.1 relative luminance, written out rather than taken from `Color.computeLuminance`.
double _luminance(Color color) {
  double channel(double unit) =>
      unit <= 0.03928 ? unit / 12.92 : math.pow((unit + 0.055) / 1.055, 2.4).toDouble();

  return 0.2126 * channel(color.r) + 0.7152 * channel(color.g) + 0.0722 * channel(color.b);
}

/// The ratio of two opaque colours.
double _ratio(Color a, Color b) {
  final first = _luminance(a);
  final second = _luminance(b);
  final hi = first > second ? first : second;
  final lo = first > second ? second : first;

  return (hi + 0.05) / (lo + 0.05);
}

Color _blend(Color from, Color to, double share) => Color.from(
  alpha: 1,
  red: from.r + (to.r - from.r) * share,
  green: from.g + (to.g - from.g) * share,
  blue: from.b + (to.b - from.b) * share,
);

/// What a chip's fill actually resolves to on [surface]: the ink at [chipTint] over it.
Color _fillOver(Color surface, Color ink) => _blend(surface, ink, chipTint);

/// A spread of accents: the eight fallbacks, the extremes, both themes' own surfaces as
/// accents, a pastel nobody could read, and four brand-ish colours.
const List<Color> _accents = [
  ...fallbackAccents,
  Color(0xFF000000),
  Color(0xFFFFFFFF),
  Color(0xFFFDE047), // the pale yellow that measures 1.26:1 on white
  Color(0xFFF8FAFC), // the light theme's own scaffold
  Color(0xFF0B1220), // the dark theme's own scaffold
  Color(0xFF1F2937),
  Color(0xFFE11D48),
  Color(0xFF06B6D4),
  Color(0xFF22C55E),
  Color(0xFF7F1D1D),
];

Company _company(int id, String name, {String? color}) =>
    Company(id: id, name: name, displayName: name, color: color);

FiltersController _granted(List<Company> companies, {Set<int> selected = const {}}) =>
    FiltersController()
      ..available = companies
      ..companyIds = {...selected};

const _two = [
  Company(id: 1, name: 'Cedarline', displayName: 'Cedarline', color: '#1D4ED8'),
  Company(id: 2, name: 'شركة النهضة', displayName: 'شركة النهضة', color: '#B45309'),
];

Future<void> _pump(WidgetTester tester, Widget child, {Locale? locale, bool dark = false}) async {
  await tester.pumpWidget(
    MaterialApp(
      locale: locale ?? const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      theme: withTestFont(dark ? AppTheme.dark() : AppTheme.light()),
      home: child,
    ),
  );
  // The Strings delegate resolves asynchronously, so the first frame is empty.
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(loadTestFonts);

  // ── The surfaces the derivation is measured against ────────────────────────────────────

  group('the surfaces', () {
    test('are still the ones the theme declares', () {
      for (final brightness in Brightness.values) {
        final scheme =
            (brightness == Brightness.dark ? AppTheme.dark() : AppTheme.light()).colorScheme;
        final named = chipSurfaces[brightness]!;

        // Every surface a card, a sheet or a screen is painted in has to be in the list the
        // ink was measured against. A theme that gains a surface and a derivation that does
        // not hear about it is exactly how a readable colour stops being readable.
        for (final surface in [
          scheme.surface,
          scheme.surfaceContainer,
          scheme.surfaceContainerHigh,
        ]) {
          expect(
            named,
            contains(surface),
            reason: '$brightness surface $surface is not among the measured ones',
          );
        }
      }
    });
  });

  // ── The contrast floor ─────────────────────────────────────────────────────────────────

  group('the ink the owner\'s colour becomes', () {
    test('clears 4.5:1 on every surface, in both themes, for every accent', () {
      var worst = 99.0;

      for (final accent in _accents) {
        for (final brightness in Brightness.values) {
          final ink = companyChipInk(accent, brightness);

          for (final surface in chipSurfaces[brightness]!) {
            final measured = _ratio(ink, _fillOver(surface, ink));
            worst = measured < worst ? measured : worst;

            expect(
              measured,
              greaterThanOrEqualTo(4.5),
              reason:
                  'accent $accent in $brightness became $ink and measured '
                  '${measured.toStringAsFixed(2)}:1 on $surface',
            );
          }
        }
      }

      // Stated so a change that scrapes the floor is visible in the diff rather than only in
      // a pass. 4.505 was the worst of these 18 accents when this was written.
      expect(worst, greaterThanOrEqualTo(4.5));
      expect(worst, lessThan(4.7), reason: 'the search stops at the first colour that passes');
    });

    test('is the accent itself when the accent is already readable', () {
      // Two colours the owner could plausibly have chosen, one per theme, each measured and
      // found to pass unchanged.
      expect(companyChipInk(const Color(0xFF1E40AF), Brightness.light), const Color(0xFF1E40AF));
      expect(companyChipInk(const Color(0xFF06B6D4), Brightness.dark), const Color(0xFF06B6D4));
    });

    test('moves an unreadable accent, and keeps its hue while it moves', () {
      const pale = Color(0xFFFDE047);

      // On white, the raw accent is 1.26:1 — the chip the owner would have got.
      expect(_ratio(pale, const Color(0xFFFFFFFF)), lessThan(1.5));

      final ink = companyChipInk(pale, Brightness.light);
      expect(ink, isNot(pale));

      // Towards black is a multiplication of the channels, so the proportions — which is what
      // a reader recognises as the colour — survive. Compared as ratios rather than as
      // differences, because the whole claim is that it is the same hue darkened.
      final scale = ink.r / pale.r;
      expect(ink.g / pale.g, closeTo(scale, 0.01));
      expect(ink.b / pale.b, closeTo(scale, 0.02));
      expect(scale, lessThan(1.0), reason: 'it darkened rather than lightened');
    });

    test('keeps a dark accent recognisable when it has to lighten it', () {
      // Towards white desaturates as it lightens, so the proportions cannot survive. What has
      // to survive is which channel dominates: a red accent must not come back as a blue one.
      const deepRed = Color(0xFF7F1D1D);
      final ink = companyChipInk(deepRed, Brightness.dark);

      expect(ink, isNot(deepRed));
      expect(ink.r, greaterThan(ink.g));
      expect(ink.r, greaterThan(ink.b));
    });

    test('is deterministic', () {
      for (final accent in _accents) {
        for (final brightness in Brightness.values) {
          expect(companyChipInk(accent, brightness), companyChipInk(accent, brightness));
        }
      }
    });
  });

  // ── The fallback for a company the owner has not coloured ──────────────────────────────

  group('a company with no colour of its own', () {
    test('still gets one, and always the same one', () {
      final company = _company(7, 'Cedarline');

      expect(fallbackAccents, contains(companyAccent(company)));
      expect(companyAccent(company), companyAccent(_company(7, 'Cedarline')));
    });

    test('is seeded on the id, so a rename never moves the colour', () {
      // The owner renames a company for display without touching Odoo — `CompanySummaryResource`
      // serves that override as `name`. A colour that moved with the name would undo the one
      // thing the mark is for, which is that the reader has learned it.
      expect(companyAccent(_company(7, 'Cedarline')), companyAccent(_company(7, 'Care Co')));
      expect(
        companyAccent(_company(7, 'Cedarline')),
        isNot(companyAccent(_company(8, 'Cedarline'))),
      );
    });

    test('spreads a handful of companies across the palette', () {
      final picked = {for (var id = 1; id <= 5; id += 1) companyAccent(_company(id, 'C$id'))};

      expect(
        picked.length,
        greaterThanOrEqualTo(4),
        reason: 'five uncoloured companies that share a colour are five companies with no mark',
      );
    });

    test('agrees with the web client on which fallback a company takes', () {
      // FNV-1a over the id as a string, masked to 32 bits, exactly as `companyChips.js` does
      // it — the constants restated rather than imported for the reason at the top of this
      // file. A company must not be blue on the web and green on the phone.
      int fnv(String seed) {
        var value = 0x811c9dc5;
        for (final unit in seed.codeUnits) {
          value ^= unit;
          value = (value * 0x01000193) & 0xffffffff;
        }
        return value;
      }

      for (var id = 1; id <= 40; id += 1) {
        expect(
          companyAccent(_company(id, 'C$id')),
          fallbackAccents[fnv('$id') % fallbackAccents.length],
        );
      }
    });

    test('treats a stored value that is not a valid hex as no colour at all', () {
      for (final stored in ['', '  ', 'blue', '#abc', '#12345g', '1D4ED8']) {
        expect(
          fallbackAccents,
          contains(companyAccent(_company(3, 'Cedarline', color: stored))),
          reason: '"$stored" should not have been read as a colour',
        );
      }
    });

    test('reads a colour the owner stored in capitals', () {
      expect(companyAccent(_company(3, 'C', color: '#1D4ED8')), const Color(0xFF1D4ED8));
      expect(companyAccent(_company(3, 'C', color: ' #1d4ed8 ')), const Color(0xFF1D4ED8));
    });
  });

  // ── When a chip is drawn at all ────────────────────────────────────────────────────────

  group('the visibility rule', () {
    test('never chips a reader who holds fewer than two companies', () {
      expect(companyChipsVisible(const [], const {}), isFalse);
      expect(companyChipsVisible([_company(1, 'Only')], const {}), isFalse);
      expect(companyChipsVisible([_company(1, 'Only')], const {1}), isFalse);
    });

    test('reads an empty selection as the whole grant', () {
      expect(companyChipsVisible(_two, const {}), isTrue);
    });

    test('stops chipping when the reader narrows to one company', () {
      expect(companyChipsVisible(_two, const {1}), isFalse);
      expect(companyChipsVisible(_two, const {1, 2}), isTrue);
    });

    test('leaves the control in place where it takes the chips away', () {
      // The weaker rule, and deliberately so: a reader narrowed to one company has to be able
      // to widen again, so the control stays while the chips go.
      expect(companyScopeControlVisible(_two), isTrue);
      expect(companyChipsVisible(_two, const {1}), isFalse);
      expect(companyScopeControlVisible([_company(1, 'Only')]), isFalse);
    });
  });

  // ── What the control says ──────────────────────────────────────────────────────────────

  group('the scope', () {
    test('a selection that is not known yet is not called all of them', () {
      final scope = companyScope(_two, const {});
      expect(scope.kind, CompanyScopeKind.none);
      expect(scope.count, 0);
    });

    test('every company ticked is all of them', () {
      final scope = companyScope(_two, const {1, 2});
      expect(scope.kind, CompanyScopeKind.all);
      expect(scope.count, 2);
    });

    test('one is one, and names it', () {
      final scope = companyScope(_two, const {2});
      expect(scope.kind, CompanyScopeKind.one);
      expect(scope.id, 2);
    });

    test('several is counted', () {
      final three = [..._two, _company(3, 'Third')];
      final scope = companyScope(three, const {1, 3});
      expect(scope.kind, CompanyScopeKind.several);
      expect(scope.count, 2);
    });

    test('a selection standing before the grant has arrived is not "all" of nothing', () {
      // The stored selection is read back a request before the session payload lands, so this
      // is a real frame and not a hypothetical one.
      expect(companyScope(const [], const {4}).kind, CompanyScopeKind.one);
      expect(companyScope(const [], const {4, 5}).kind, CompanyScopeKind.several);
    });
  });

  // ── The chip on screen ─────────────────────────────────────────────────────────────────

  group('the chip', () {
    testWidgets('prints the company name', (tester) async {
      await _pump(
        tester,
        Scaffold(
          body: Center(child: CompanyChip(company: _two.first)),
        ),
      );

      expect(find.text(isolated('Cedarline')), findsOneWidget);
    });

    testWidgets('prints an Arabic name as its own run', (tester) async {
      await _pump(
        tester,
        Scaffold(
          body: Center(child: CompanyChip(company: _two.last)),
        ),
        locale: const Locale('en'),
      );

      // Isolated, so a name in the other script keeps its direction without dragging the line's
      // alignment with it — the same thing the filter sheet does with an account's name.
      expect(find.text(isolated('شركة النهضة')), findsOneWidget);
    });

    testWidgets('resolves a bare id against the grant', (tester) async {
      await _pump(
        tester,
        Scaffold(
          body: Center(child: CompanyChip(companyId: 2, companies: _two)),
        ),
      );

      expect(find.text(isolated('شركة النهضة')), findsOneWidget);
    });

    testWidgets('draws nothing for a company the grant cannot name', (tester) async {
      // A coloured chip with no name in it, or one reading "Company 9", asserts a fact the
      // client does not have.
      await _pump(
        tester,
        Scaffold(
          body: Center(child: CompanyChip(companyId: 9, companies: _two)),
        ),
      );

      expect(find.byType(Text), findsNothing);
    });

    testWidgets('paints its dot in the derived ink, not in the raw accent, and the name as text', (
      tester,
    ) async {
      // The one assertion that ties the widget to the arithmetic: a dark theme and an accent
      // that is unreadable on it. Drawn in the accent this would be the invisible chip.
      await _pump(
        tester,
        Scaffold(
          body: Center(
            child: CompanyChip(company: _company(1, 'Navy', color: '#1D4ED8')),
          ),
        ),
        dark: true,
      );

      final chip = find.byType(CompanyChip);
      final dot =
          tester
                  .widget<Container>(find.descendant(of: chip, matching: find.byType(Container)))
                  .decoration!
              as BoxDecoration;
      expect(dot.color, companyChipInk(const Color(0xFF1D4ED8), Brightness.dark));
      expect(dot.color, isNot(const Color(0xFF1D4ED8)));
      expect(
        tester.widget<Text>(find.text(isolated('Navy'))).style!.color,
        tester.element(chip).shades.text2,
      );
    });

    testWidgets('names itself to a screen reader, once', (tester) async {
      final handle = tester.ensureSemantics();
      await _pump(
        tester,
        Scaffold(
          body: Center(child: CompanyChip(company: _two.first)),
        ),
      );

      expect(find.bySemanticsLabel('Company: Cedarline'), findsOneWidget);

      await _pump(
        tester,
        Scaffold(
          body: Center(child: CompanyChip(company: _two.first, labelled: false)),
        ),
      );
      expect(find.bySemanticsLabel('Company: Cedarline'), findsNothing);
      handle.dispose();
    });
  });

  // ── The scope control ──────────────────────────────────────────────────────────────────

  group('the scope control', () {
    testWidgets('draws nothing for a reader with one company', (tester) async {
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted([_company(1, 'Only')])),
            ],
          ),
        ),
      );

      expect(find.byType(TextButton), findsNothing);
    });

    testWidgets('draws nothing on a screen that configures rather than reports', (tester) async {
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(actions: [ScopePill(filters: _granted(_two), configuration: true)]),
        ),
      );

      expect(find.byType(TextButton), findsNothing);
    });

    testWidgets('says "All companies" when every one is chosen', (tester) async {
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(_two, selected: {1, 2})),
            ],
          ),
        ),
      );

      expect(find.text('All companies'), findsOneWidget);
    });

    testWidgets('claims nothing about the scope until the session has said', (tester) async {
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(actions: [ScopePill(filters: _granted(_two))]),
        ),
      );

      expect(find.text('All companies'), findsNothing);
      expect(find.text('Companies'), findsOneWidget);
    });

    testWidgets('counts a selection of several', (tester) async {
      final three = [..._two, _company(3, 'Third')];
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(three, selected: {1, 3})),
            ],
          ),
        ),
      );

      expect(find.text('2 companies'), findsOneWidget);
    });

    testWidgets('carries the colour when the scope is one company', (tester) async {
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(_two, selected: {1})),
            ],
          ),
        ),
      );

      // The chip rather than the words, so the colour the owner chose is on the control that
      // names it as well as on the rows underneath.
      expect(find.byType(CompanyChip), findsOneWidget);
      expect(find.text(isolated('Cedarline')), findsOneWidget);
    });

    testWidgets('falls back to counting when the one company cannot be named', (tester) async {
      // The stored selection is read back before the grant arrives, so a selected id that the
      // grant does not hold is a real frame. The chip would draw nothing, which would leave an
      // icon with no words in it.
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(_two, selected: {99})),
            ],
          ),
        ),
      );

      // Taken from the dictionary rather than typed out: the claim under test is that it falls
      // back to COUNTING, not that the English wording of a count of one is any particular
      // phrase — the web client prints the same count in the same case.
      expect(
        find.text(const Strings(Locale('en')).plural('filters.nCompanies', 1)),
        findsOneWidget,
      );
      expect(find.byType(CompanyChip), findsNothing);
    });

    testWidgets('opens the filter sheet on the companies, not on the period', (tester) async {
      final filters = _granted(_two, selected: {1, 2});
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(actions: [ScopePill(filters: filters)]),
        ),
      );

      await tester.tap(find.text('All companies'));
      await tester.pumpAndSettle();

      // The sheet is open, and the companies heading is the part of it on screen. `hitTestable`
      // is the assertion that matters: the heading exists in the tree either way, and what the
      // reader is sent there for is for it to be in front of them.
      expect(find.text('Filters'), findsOneWidget);
      expect(find.text('Companies').hitTestable(), findsOneWidget);
    });

    testWidgets('still opens on the period when nothing asked for the companies', (tester) async {
      final filters = _granted(_two);
      await _pump(
        tester,
        Scaffold(
          body: Builder(
            builder: (context) => Center(
              child: ElevatedButton(
                onPressed: () => showFilterSheet(context, filters),
                child: const Text('open'),
              ),
            ),
          ),
        ),
      );

      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();

      // The days stand first, sorted by what they are, and the first of their headings is in front of the reader.
      expect(find.text('Until today').hitTestable(), findsOneWidget);
    });
  });

  // ── The compact form, for a toolbar that already carries the period ────────────────────

  group('the compact scope control', () {
    testWidgets('states the count rather than the words', (tester) async {
      final three = [..._two, _company(3, 'Third')];
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(three, selected: {1, 3}), compact: true),
            ],
          ),
        ),
      );

      expect(find.text('2'), findsOneWidget);
      expect(find.text('2 companies'), findsNothing);
    });

    testWidgets('counts every company when every one is chosen', (tester) async {
      final three = [..._two, _company(3, 'Third')];
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(three, selected: {1, 2, 3}), compact: true),
            ],
          ),
        ),
      );

      expect(find.text('3'), findsOneWidget);
    });

    testWidgets('still says it in full to a screen reader', (tester) async {
      // The count is what fits in the toolbar; it is not what the control *means*, and a reader
      // who cannot see it must still be told which companies the figures cover.
      final handle = tester.ensureSemantics();
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(
            actions: [
              ScopePill(filters: _granted(_two, selected: {1}), compact: true),
            ],
          ),
        ),
      );

      // `scope.companiesShown` is merged into `strings.dart` by the chair, so the prefix is the
      // key itself here; the company's name is the part this test is about.
      expect(find.bySemanticsLabel(RegExp('Cedarline')), findsOneWidget);
      handle.dispose();
    });

    testWidgets('opens the same sheet on the same section', (tester) async {
      final filters = _granted(_two, selected: {1, 2});
      await _pump(
        tester,
        Scaffold(
          appBar: AppBar(actions: [ScopePill(filters: filters, compact: true)]),
        ),
      );

      await tester.tap(find.text('2'));
      await tester.pumpAndSettle();

      expect(find.text('Companies').hitTestable(), findsOneWidget);
    });
  });

  // ── The app bar still fits a phone ─────────────────────────────────────────────────────

  group('the app bar with a scope control in it', () {
    // `handset_layout_test.dart` lays every screen out, but its filter controller holds no
    // companies — so the control is correctly invisible there and the multi-company case it
    // was built for goes unmeasured. This is that case: three companies, both languages, one
    // and a half times the text size, which is the configuration that cut "Dashboard" down to
    // "Dashbo…" the last time an app-bar action was added.
    for (final locale in const [Locale('ar'), Locale('en')]) {
      for (final scale in const [1.0, 1.5]) {
        testWidgets('fits at ${locale.languageCode} ${scale}x', (tester) async {
          tester.view.physicalSize = const Size(390, 844);
          tester.view.devicePixelRatio = 1.0;
          addTearDown(tester.view.reset);

          final three = [..._two, _company(3, 'Premier Logistics Holding')];

          await tester.pumpWidget(
            MaterialApp(
              locale: locale,
              supportedLocales: const [Locale('ar'), Locale('en')],
              localizationsDelegates: const [
                Strings.delegate,
                ...GlobalMaterialLocalizations.delegates,
                GlobalWidgetsLocalizations.delegate,
              ],
              theme: withTestFont(AppTheme.light()),
              home: MediaQuery(
                data: MediaQueryData(textScaler: TextScaler.linear(scale)),
                child: Builder(
                  builder: (context) => Scaffold(
                    appBar: AppBar(
                      title: const ScreenTitle('Dashboard'),
                      actions: [
                        IconButton(onPressed: () {}, icon: const Icon(Signs.search)),
                        FilterButton(filters: _granted(three, selected: {1, 3})),
                        IconButton(onPressed: () {}, icon: const Icon(Signs.sparkle)),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          );
          await tester.pumpAndSettle();

          // An overflow in a `Row` throws, so this catches the hard failure; `clippedIn`
          // catches the quiet one, where an ellipsis eats the end of a label and nothing is
          // thrown at all.
          expect(tester.takeException(), isNull);
          expect(clippedIn(tester, find.byType(AppBar)), isEmpty);
        });

        testWidgets('fits in full on a record list at ${locale.languageCode} ${scale}x', (
          tester,
        ) async {
          // The invoice and product lists carry the control in its full form, because they have
          // no period control to share the bar with. This is the shape of those two bars.
          tester.view.physicalSize = const Size(390, 844);
          tester.view.devicePixelRatio = 1.0;
          addTearDown(tester.view.reset);

          final three = [..._two, _company(3, 'Premier Logistics Holding')];

          await tester.pumpWidget(
            MaterialApp(
              locale: locale,
              supportedLocales: const [Locale('ar'), Locale('en')],
              localizationsDelegates: const [
                Strings.delegate,
                ...GlobalMaterialLocalizations.delegates,
                GlobalWidgetsLocalizations.delegate,
              ],
              theme: withTestFont(AppTheme.light()),
              home: MediaQuery(
                data: MediaQueryData(textScaler: TextScaler.linear(scale)),
                child: Scaffold(
                  appBar: AppBar(
                    title: const ScreenTitle('Invoices'),
                    actions: [
                      ScopePill(filters: _granted(three, selected: {1, 3})),
                      IconButton(onPressed: () {}, icon: const Icon(Signs.clock)),
                    ],
                  ),
                ),
              ),
            ),
          );
          await tester.pumpAndSettle();

          expect(tester.takeException(), isNull);
          expect(clippedIn(tester, find.byType(AppBar)), isEmpty);
        });
      }
    }
  });

  // ── The chip on a record row ───────────────────────────────────────────────────────────

  group('a record row', () {
    testWidgets('carries the chip, and gives it up when the scope narrows to one', (tester) async {
      // `companyRowChip` is what every list calls, so this is the gate itself rather than any
      // one list's copy of it.
      expect(companyRowChip(_granted(_two), 1), isNotEmpty);
      expect(companyRowChip(_granted(_two, selected: {1}), 1), isEmpty);
      expect(companyRowChip(_granted([_company(1, 'Only')]), 1), isEmpty);
    });

    testWidgets('lets a long counterparty name give way rather than the chip', (tester) async {
      // The shape every list row uses: the chip, then the name in an `Expanded`. The assertion
      // is that nothing throws and the chip keeps its width — a `Wrap` here hands its children
      // unbounded width, so the ellipsis never fires and the row overflows instead.
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);

      await _pump(
        tester,
        Scaffold(
          body: Row(
            children: [
              ...companyRowChip(_granted(_two), 1),
              const Expanded(
                child: Text(
                  'A counterparty with a very long legal trading name indeed',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
        ),
      );

      expect(tester.takeException(), isNull);
      expect(find.text(isolated('Cedarline')), findsOneWidget);
      expect(clippedIn(tester, find.byType(CompanyChip)), isEmpty);
    });
  });

  // ── The detail header ──────────────────────────────────────────────────────────────────

  group('a record detail header', () {
    const payload = {
      'source': {
        'companies': [
          {'id': 1, 'name': 'Cedarline', 'accent_color': '#1D4ED8'},
          {'id': 2, 'name': 'شركة النهضة', 'accent_color': '#B45309'},
        ],
      },
    };

    test('names every company on the record, from the source block', () {
      final companies = companiesFromSource(payload);

      expect(companies.map((c) => c.displayName), ['Cedarline', 'شركة النهضة']);
      expect(companies.first.color, '#1D4ED8');
    });

    test('survives a payload with no source, and one with a row missing its id', () {
      expect(companiesFromSource(const {}), isEmpty);
      expect(
        companiesFromSource(const {
          'source': {
            'companies': [
              {'name': 'Nameless'},
            ],
          },
        }),
        isEmpty,
      );
    });

    test('draws nothing where the rows would not be chipped either', () {
      expect(companyHeaderChips(_granted(_two), payload), hasLength(2));
      expect(companyHeaderChips(_granted(_two, selected: {1}), payload), isEmpty);
      expect(companyHeaderChips(null, payload), isEmpty);
    });
  });
}
