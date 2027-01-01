/// How a reader gets from one part of the product to another on a handset.
///
/// §42 asks for the navigation to be restructured and §43 for the assistant to have a
/// persistent entry point. Both are claims about what a reader can reach from where they
/// already are, so both are tested that way rather than by reading the widget tree.
///
///  - **The four tabs are four.** A bottom bar with six destinations is a bar nobody can
///    hit, so everything else lives behind More — grouped the way the web groups it, under
///    the same four headings in the same order, so learning one client teaches the other.
///  - **A destination the role cannot open is absent, not refused.** And a group left with
///    nothing in it takes its heading away with it, rather than standing as an empty label.
///  - **The assistant follows the reader.** It is in the app bar of every main tab, and it
///    is absent — not disabled — for a reader without `ai.use`.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/bar.dart';
import 'package:premier_dashboard/ui/kit/rows.dart' show EntryRow;
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/files_set_aside_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_settings_screen.dart';
import 'package:premier_dashboard/ui/screens/recoveries_screen.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/screens/users_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';
import 'layout_fit.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// Answers from the recorded fixtures, with the reader's permissions under this test's
/// control: the whole point of several of these is what a narrower role is shown.
class _NavClient extends http.BaseClient {
  _NavClient({this.without = const [], this.also = const []});

  /// Permissions to take away from the recorded owner before answering `/auth/me`.
  final List<String> without;

  /// Permissions to give them besides the recorded ones.
  final List<String> also;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    Map<String, dynamic> body;
    if (path == '/auth/me') {
      body = _fixture('me');
      final user = (body['user'] as Map).cast<String, dynamic>();
      user['permissions'] = [
        for (final permission in (user['permissions'] as List).cast<String>())
          if (!without.contains(permission)) permission,
        ...also,
      ];
      body = {...body, 'user': user};
    } else if (path == '/companies') {
      body = _fixture('companies');
    } else if (path == '/dashboard') {
      body = _fixture('dashboard');
    } else {
      body = {'data': <dynamic>[], 'meta': <String, dynamic>{}};
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

/// The sheet's own list. There are two scrollables on screen once More is open — the tab
/// behind it is still there — so the one being scrolled has to be named.
Finder get sheetList => find
    .descendant(of: find.byType(DraggableScrollableSheet), matching: find.byType(Scrollable))
    .first;

/// A row of the More sheet, and only the sheet.
///
/// The tab the reader came from is still mounted behind it, and the dashboard carries tiles
/// with the same words on them — Orders, Customers — so an unscoped `find.text` reads the
/// screen underneath and reports a destination that is not there.
Finder inSheet(String text) =>
    find.descendant(of: find.byType(DraggableScrollableSheet), matching: find.text(text));

void main() {
  // Real fonts, because this file makes claims about layout: the runner's own glyphs are
  // fixed-width boxes and report overflows a reader would never see.
  setUpAll(loadTestFonts);

  late AuthController auth;
  late FiltersController filters;
  late SettingsController settings;

  Future<void> open(
    WidgetTester tester, {
    List<String> without = const [],
    List<String> also = const [],
    String locale = 'en',
    double textScale = 1,
    Size size = const Size(390, 1200),
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    auth = AuthController(
      store: _FakeStore(),
      httpClient: _NavClient(without: without, also: also),
    );
    filters = FiltersController();
    settings = SettingsController();
    await auth.bootstrap(biometricRequired: false);

    await tester.pumpWidget(
      MaterialApp(
        theme: withTestFont(AppTheme.light()),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
          child: child!,
        ),
        home: ShellScreen(auth: auth, filters: filters, settings: settings),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
  }

  Future<void> openMore(WidgetTester tester) async {
    await tester.tap(find.byIcon(Signs.more));
    for (var i = 0; i < 10; i++) {
      await tester.pump(const Duration(milliseconds: 80));
    }
  }

  group('The bottom bar', () {
    testWidgets('offers four places and a way to everything else', (tester) async {
      await open(tester);

      expect(find.byType(PlaceKey), findsNWidgets(5));
      // The one that is open is written; the others are signs that say their names and show them to a finger held on them.
      expect(
        find.descendant(of: find.byType(PlaceBar), matching: find.text('Home')),
        findsOneWidget,
      );
      for (final label in ['Home', 'Sales', 'Finance', 'Inventory', 'More']) {
        expect(
          find.bySemanticsLabel(RegExp('^$label\n')),
          findsOneWidget,
          reason: '$label is not on the bar',
        );
        expect(
          find.byWidgetPredicate((one) => one is Tooltip && one.message == label),
          findsWidgets,
          reason: '$label is not shown',
        );
      }
    });

    testWidgets('names every destination in Arabic when the reader reads Arabic', (tester) async {
      await open(tester, locale: 'ar');

      expect(
        find.descendant(of: find.byType(PlaceBar), matching: find.text('الرئيسية')),
        findsOneWidget,
      );
      for (final label in ['الرئيسية', 'المبيعات', 'المالية', 'المخزون', 'المزيد']) {
        expect(
          find.bySemanticsLabel(RegExp('^$label\n')),
          findsOneWidget,
          reason: '$label is not on the bar',
        );
        expect(
          find.byWidgetPredicate((one) => one is Tooltip && one.message == label),
          findsWidgets,
          reason: '$label is not shown',
        );
      }
    });

    for (final locale in ['en', 'ar']) {
      testWidgets('cuts no label at one and a half times the text size ($locale)', (tester) async {
        // A finance app is read by people who have turned the text up, and a label that runs out of
        // the bar throws nothing: whether it fits is a question to the paragraph it was laid out
        // into. Where all five do not fit, the chosen place shows its own and every place still
        // says its name.
        await open(tester, locale: locale, textScale: 1.5);

        expect(find.byType(PlaceKey), findsNWidgets(5));
        final clipped = clippedIn(tester, find.byType(PlaceBar));
        expect(
          clipped,
          isEmpty,
          reason: 'these labels do not fit in the bar at 1.5×: ${clipped.join(', ')}',
        );
        final strings = Strings(Locale(locale));
        for (final name in ['home', 'sales', 'finance', 'inventory', 'more']) {
          expect(find.bySemanticsLabel(RegExp('^${strings('nav.$name')}\n')), findsOneWidget);
        }
        expect(
          find.descendant(of: find.byType(PlaceBar), matching: find.text(strings('nav.home'))),
          findsOneWidget,
        );
      });
    }

    testWidgets('and the app bar title is not cut off by the filter button at 1.5×', (
      tester,
    ) async {
      await open(tester, textScale: 1.5);

      final clipped = clippedIn(tester, find.byType(AppBar));
      expect(clipped, isEmpty, reason: 'cut off in the app bar at 1.5×: ${clipped.join(', ')}');
    });
  });

  group('More', () {
    testWidgets('offers rows a finger can hit', (tester) async {
      // The only route to most of this app's destinations, with no separator between the
      // rows: a mistap lands on the neighbouring destination. `dense: true` gives 48 and
      // `visualDensity: compact` took 8 off it, so every row measured 40.0 — tile and
      // InkWell alike — against the 44x44 docs/DESIGN_SYSTEM.md §8 requires on mobile. The
      // comment two lines above the pair said "Still a 48-point tap", and nothing in the
      // suite was looking.
      await open(tester);
      await openMore(tester);

      // The sheet's own subtree: the app bar behind it has its own controls, which this
      // test is not about.
      final sheet = find.byType(DraggableScrollableSheet);
      expect(sheet, findsOneWidget);

      final rows = find.descendant(of: sheet, matching: find.byType(ListTile));
      expect(rows, findsWidgets, reason: 'the sheet lays out no rows to measure');

      final short = <String>[];
      for (final (name, kind) in [
        ('ListTile', find.byType(ListTile)),
        ('InkWell', find.byType(InkWell)),
      ]) {
        final finder = find.descendant(of: sheet, matching: kind);
        for (var i = 0; i < finder.evaluate().length; i++) {
          final size = tester.getSize(finder.at(i));
          if (size.height > 0 && size.height < 44) {
            short.add('$name #$i at ${size.height}');
          }
        }
      }

      expect(short, isEmpty, reason: 'rows a finger cannot hit: ${short.join(', ')}');
    });

    testWidgets('does not offer an administration page the section gate refuses', (tester) async {
      // The server gates every /admin route twice: `admin.view` to reach the section, then
      // the page's own key. The handset stated only the second, so a reader holding
      // `admin.view_sync_health` without `admin.view` — a Manager, per the role catalogue —
      // was offered Data Quality and met a bare 403 on opening it. A destination the role
      // cannot open is absent, not present and refused.
      await open(tester, without: ['admin.view']);
      await openMore(tester);

      expect(await _scrolledTo(tester, 'Data quality'), isFalse);
    });

    testWidgets('and does offer it to a reader who holds both keys', (tester) async {
      await open(tester);
      await openMore(tester);

      expect(await _scrolledTo(tester, 'Data quality'), isTrue);
    });

    testWidgets('is grouped under the same four headings the web uses, in order', (tester) async {
      await open(tester);
      await openMore(tester);

      // The sheet is taller than the phone and two headings are rarely on screen together,
      // so the order is read off the order they first come into view as it is scrolled from
      // the top — which is the order a reader meets them in.
      const headings = ['Overview', 'Planning', 'Records', 'Tools'];
      final seen = <String>[];

      for (var step = 0; step < 60 && seen.length < headings.length; step++) {
        for (final heading in headings) {
          if (!seen.contains(heading) && inSheet(heading).evaluate().isNotEmpty) {
            seen.add(heading);
          }
        }
        await tester.drag(sheetList, const Offset(0, -160));
        await tester.pump(const Duration(milliseconds: 60));
      }

      expect(seen, headings);
    });

    testWidgets('holds every destination that is not a tab', (tester) async {
      await open(tester);
      await openMore(tester);

      // Scrolled through rather than asserted on one screenful: the sheet is taller than the
      // phone, and a destination below the fold is still a destination. In the order they stand in,
      // because it is only ever scrolled down.
      for (final label in [
        'Statistics Centre',
        'Data Explorer',
        'Outlook',
        'What needs you',
        'Targets',
        // §3's single entry for the Legal & Compliance Center. One, not several: the centre is
        // the one place an owner goes to find out what the business owes, and the specification
        // forbids the same subject being reachable from two menu items.
        'Legal & Compliance Center',
        'Orders',
        'Customers',
        'Purchases',
        'Suppliers',
        'Invoices',
        'Payments',
        'Products',
        'Stock',
        'Deliveries',
        'Assistant',
        'Search',
        'Reports Centre',
        'Exported files',
        'Alerts',
        'How figures work',
        'Settings',
      ]) {
        await tester.scrollUntilVisible(inSheet(label), 120, scrollable: sheetList, maxScrolls: 40);
        // Drawn again where it was scrolled to, or the next one is looked for among the rows of before.
        await tester.pump();
        expect(inSheet(label), findsOneWidget, reason: '$label is not reachable from More');
      }
    });

    /// The centre is gated on `legal.view`, but for its tax settings, and the gate is the whole of
    /// what makes one entry safe: a menu item a reader cannot open teaches them the product is
    /// broken, and one they can open without the permission is a hole. Probed by granting it back —
    /// the entry then appears, which is what makes this assertion mean something.
    testWidgets('the compliance centre is absent without the permission that opens it', (
      tester,
    ) async {
      await open(tester, without: ['legal.view']);
      await openMore(tester);

      expect(inSheet('Legal & Compliance Center'), findsNothing);
    });

    testWidgets('whoever may read the tax settings alone is led to them by the same entry', (
      tester,
    ) async {
      await open(
        tester,
        without: ['legal.view'],
        also: ['finance.view_tax', 'tax.view_registrations'],
      );
      await openMore(tester);
      await tester.tap(inSheet('Legal & Compliance Center'));
      await tester.pumpAndSettle(const Duration(milliseconds: 80));

      expect(find.byType(TaxSettingsScreen), findsOneWidget);
    });

    testWidgets('a destination the role cannot open is absent rather than refused', (tester) async {
      await open(tester, without: ['sales.view', 'purchases.view', 'ai.use']);
      await openMore(tester);

      // These three sit in the first group, which the sheet builds without being scrolled, so
      // their absence is measured against a place that is in the tree. Probed by granting each
      // permission back: all three then fail.
      expect(inSheet('Orders'), findsNothing);
      expect(inSheet('Purchases'), findsNothing);
      expect(inSheet('Suppliers'), findsNothing);

      // And what the role may still open is untouched.
      await tester.scrollUntilVisible(
        inSheet('Customers'),
        120,
        scrollable: sheetList,
        maxScrolls: 40,
      );
      expect(inSheet('Customers'), findsOneWidget);

      /*
       * Assistant is asserted last, and only after the group it belongs to is on screen.
       *
       * It is the first row of the Tools group, which is below the fold: asserted where the
       * three above are, `findsNothing` passes whatever the gate says, because nothing in that
       * group has been built yet. Measured — replacing the Assistant destination's permission
       * with `null` left the assertion green there. Scrolling to `Settings`, the last row of the
       * same group, forces every row between into the tree, so the place Assistant would occupy
       * exists and its absence is a decision rather than a lazy list.
       */
      await tester.scrollUntilVisible(
        inSheet('Settings'),
        120,
        scrollable: sheetList,
        maxScrolls: 40,
      );
      expect(inSheet('How figures work'), findsOneWidget, reason: 'the Tools group was not built');
      expect(inSheet('Assistant'), findsNothing);
    });

    testWidgets('a group with nothing left in it takes its heading away', (tester) async {
      // Everything under Overview at once. An empty "Overview" standing over nothing reads
      // as a section that failed to load rather than as one this reader has no business in.
      // `sales.view` is in the list because Subscriptions sits under Overview too.
      await open(tester, without: ['dashboard.view', 'targets.view', 'sales.view']);
      await openMore(tester);

      expect(inSheet('Overview'), findsNothing);
      expect(inSheet('Records'), findsOneWidget);
      expect(inSheet('Tools'), findsOneWidget);
    });
  });

  group('The rail of a wider window', () {
    testWidgets('is heard whole beside its page: every place and whose figures are read', (
      tester,
    ) async {
      final heard = tester.ensureSemantics();
      await open(tester, size: const Size(1024, 1200));

      expect(find.byType(Dock), findsOneWidget);
      for (final label in ['Home', 'Sales', 'Finance', 'Inventory', 'More']) {
        expect(
          find.semantics.byLabel(RegExp('^$label\n')),
          findsOne,
          reason: '$label is drawn on the rail and not heard',
        );
      }
      expect(find.semantics.byLabel(RegExp('^Companies shown')), findsWidgets);
      heard.dispose();
    });
  });

  group('The map', () {
    testWidgets('is pressed on the bar for what waits, and says how many', (tester) async {
      await open(tester);
      expect(find.bySemanticsLabel(RegExp('wait for you')), findsNothing);
      auth.legalWaiting.value = 7;
      await tester.pump();
      expect(find.bySemanticsLabel(RegExp('^More\n(.*\n)?7 wait for you')), findsOneWidget);
    });

    testWidgets('tells nobody of what waits where they may not go', (tester) async {
      await open(tester, without: ['legal.view']);
      auth.legalWaiting.value = 7;
      await tester.pump();
      expect(find.bySemanticsLabel(RegExp('wait for you')), findsNothing);
    });

    testWidgets('finds a page inside a center by its name and says where it stands', (
      tester,
    ) async {
      await open(tester, also: ['finance.view_tax', 'tax.view_registrations']);
      await openMore(tester);
      await tester.enterText(
        find.descendant(
          of: find.byType(DraggableScrollableSheet),
          matching: find.byType(EditableText),
        ),
        'tax settings',
      );
      await tester.pump();

      expect(inSheet('Overview'), findsNothing);
      expect(inSheet('Legal & Compliance Center'), findsOneWidget);
      await tester.tap(inSheet('Tax settings'));
      await tester.pumpAndSettle(const Duration(milliseconds: 80));
      expect(find.byType(TaxSettingsScreen), findsOneWidget);
    });

    testWidgets('carries the words that were typed on into the records', (tester) async {
      await open(tester);
      await openMore(tester);
      await tester.enterText(
        find.descendant(
          of: find.byType(DraggableScrollableSheet),
          matching: find.byType(EditableText),
        ),
        'Cedar',
      );
      await tester.pump();
      await tester.tap(inSheet('Look for “Cedar” in the records'));
      await tester.pumpAndSettle(const Duration(milliseconds: 80));

      expect(find.byType(SearchScreen), findsOneWidget);
      final field = find.descendant(
        of: find.byType(SearchScreen),
        matching: find.byType(EditableText),
      );
      expect(tester.widget<EditableText>(field).controller.text, 'Cedar');
    });
  });

  group('The search', () {
    Future<void> lookFor(WidgetTester tester, String words) async {
      await tester.tap(find.widgetWithIcon(IconButton, Signs.search));
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 80));
      }
      await tester.enterText(find.byType(TextField), words);
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 80));
      }
    }

    // The menu has no row for these three. What people know of them is their name.
    for (final (key, name, arabic, page) in const [
      ('admin.manage_users', 'People', 'الأشخاص', UsersScreen),
      ('admin.recover_accounts', 'Account recovery', 'استعادة الحسابات', RecoveriesScreen),
      ('admin.decide_files', 'Files set aside', 'الملفات المعزولة', FilesSetAsideScreen),
    ]) {
      for (final (locale, called) in [('en', name), ('ar', arabic)]) {
        testWidgets('finds "$name", which only Settings leads to, by its name ($locale)', (
          tester,
        ) async {
          await open(tester, also: [key], locale: locale);
          await lookFor(tester, called);

          expect(find.widgetWithText(EntryRow, called), findsOneWidget);
          await tester.tap(find.widgetWithText(EntryRow, called));
          for (var i = 0; i < 10; i++) {
            await tester.pump(const Duration(milliseconds: 80));
          }
          expect(find.byType(page), findsOneWidget);
        });
      }

      testWidgets('says nothing of "$name" to a reader it would refuse', (tester) async {
        await open(tester, without: ['admin.view'], also: [key]);
        await lookFor(tester, name);

        expect(find.widgetWithText(EntryRow, name), findsNothing);
      });
    }

    testWidgets('finds once what both the menu and Settings lead to', (tester) async {
      await open(tester, also: ['admin.view_errors']);

      for (final name in ['Odoo accounts', 'Errors']) {
        await lookFor(tester, name);
        expect(find.widgetWithText(EntryRow, name), findsOneWidget, reason: name);
        await tester.tap(find.byType(BackButton));
        for (var i = 0; i < 10; i++) {
          await tester.pump(const Duration(milliseconds: 80));
        }
      }
    });
  });

  group('The assistant follows the reader', () {
    testWidgets('is in the app bar of the tab they are on', (tester) async {
      await open(tester);

      expect(find.widgetWithIcon(IconButton, Signs.sparkle), findsOneWidget);
    });

    testWidgets('opens the assistant from there', (tester) async {
      await open(tester);

      await tester.tap(find.widgetWithIcon(IconButton, Signs.sparkle));
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 80));
      }

      expect(find.byType(AssistantScreen), findsOneWidget);
    });

    testWidgets('is absent, not disabled, for a reader without ai.use', (tester) async {
      // A control that is always there and always refuses teaches the reader that the
      // product is broken rather than that this part of it is not theirs.
      await open(tester, without: ['ai.use']);

      expect(find.widgetWithIcon(IconButton, Signs.sparkle), findsNothing);
      // The rest of the app bar is untouched.
      expect(find.widgetWithIcon(IconButton, Signs.search), findsOneWidget);
    });
  });
}

/// Scrolls the More sheet from the top and says whether [label] ever comes into view.
///
/// The sheet is taller than the phone, so "absent" and "below the fold" look the same at the
/// top of it. This separates them.
Future<bool> _scrolledTo(WidgetTester tester, String label) async {
  for (var step = 0; step < 60; step++) {
    if (inSheet(label).evaluate().isNotEmpty) return true;
    await tester.drag(sheetList, const Offset(0, -160));
    await tester.pump(const Duration(milliseconds: 60));
  }

  return inSheet(label).evaluate().isNotEmpty;
}
