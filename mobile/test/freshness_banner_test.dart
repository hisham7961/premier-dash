/// The banner a handset owes a figure nobody has measured.
///
/// `never_synced` is matched by neither `isFailing` nor `isStale`, so the handset drew no
/// banner at all over a screen whose numbers had never been read from Odoo, while the web
/// client drew a danger banner over the very same response. The model knew; the widget never
/// asked. These tests ask the widget, in both directions: the banner appears when the server
/// says nothing was measured, and it does not appear when the server says the figures are
/// current.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/freshness.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';

void main() {
  Future<void> show(WidgetTester tester, Object? payload, {String locale = 'en'}) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: Scaffold(
          body: SingleChildScrollView(child: FreshnessBanners(Freshness.from(payload))),
        ),
      ),
    );
    await tester.pump();
  }

  const neverSyncedTitle = 'Not yet read from Odoo';
  const staleTitle = 'Data is older than expected';
  const failingTitle = 'Sync is failing';

  group('FreshnessBanners', () {
    testWidgets('a dataset that was never read gets a banner of its own', (tester) async {
      await show(tester, {
        'state': 'never_synced',
        'demo': false,
        'never_synced_models': ['ledger_lines', 'invoices'],
      });

      expect(find.text(neverSyncedTitle), findsOneWidget);
      expect(
        find.textContaining('2 data sets have never been synchronised'),
        findsOneWidget,
        reason: 'the named datasets were counted, not glossed',
      );

      // "Older than expected" is a statement about data that exists. There is none.
      expect(find.text(staleTitle), findsNothing);
      expect(find.text(failingTitle), findsNothing);
    });

    testWidgets('a current response draws neither banner', (tester) async {
      await show(tester, {'state': 'fresh', 'demo': false, 'never_synced_models': <String>[]});

      expect(find.text(neverSyncedTitle), findsNothing);
      expect(find.text(staleTitle), findsNothing);
      expect(find.byType(SizedBox), findsWidgets);
    });

    testWidgets('one unread dataset is one, not "1 data sets"', (tester) async {
      await show(tester, {
        'state': 'fresh',
        'never_synced_models': ['payments'],
      });

      expect(find.text(neverSyncedTitle), findsOneWidget);
      expect(find.textContaining('One data set has never been synchronised'), findsOneWidget);
    });

    testWidgets('an unnamed state says nothing was read, never "0 data sets"', (tester) async {
      await show(tester, {'state': 'never_synced'});

      expect(find.text(neverSyncedTitle), findsOneWidget);
      expect(find.textContaining('Nothing has been read from Odoo yet'), findsOneWidget);
      expect(find.textContaining('0 data sets'), findsNothing);
    });

    testWidgets('a measured zero that is merely late still reads as late', (tester) async {
      // The other direction of the same rule: gating the stale banner on never-synced must
      // not silence it over data that genuinely exists and is genuinely old.
      await show(tester, {
        'state': 'stale',
        'demo': false,
        'age_seconds': 7200,
        'stale_models': ['invoices'],
      });

      expect(find.text(staleTitle), findsOneWidget);
      expect(find.text(neverSyncedTitle), findsNothing);
    });

    /* The server answers more than one question at once. `state` carries only the most
       serious of its answers, so a response that has never read `lots` and last read
       `invoices` a month ago reports `never_synced` and names both — and gating the stale
       banner on the state alone threw the second dataset away. */
    testWidgets('never-read on one dataset and late on another says both', (tester) async {
      await show(tester, {
        'state': 'never_synced',
        'demo': false,
        'age_seconds': 2592000,
        'stale_models': ['invoices'],
        'never_synced_models': ['lots'],
      });

      expect(find.text(neverSyncedTitle), findsOneWidget);
      expect(find.text(staleTitle), findsOneWidget, reason: 'invoices exist and are a month old');
    });

    testWidgets('a failing dataset does not silence a different one that is merely late', (
      tester,
    ) async {
      await show(tester, {
        'state': 'failing',
        'age_seconds': 2592000,
        'failing_models': ['payments'],
        'stale_models': ['invoices'],
      });

      expect(find.text(failingTitle), findsOneWidget);
      expect(find.text(staleTitle), findsOneWidget);
      expect(find.text(neverSyncedTitle), findsNothing);
    });

    testWidgets('a state-only never-read response draws no stale banner', (tester) async {
      // Nothing named, so there is no second dataset to speak for and the banner above
      // already says more about the same silence.
      await show(tester, {'state': 'never_synced', 'age_seconds': 2592000});

      expect(find.text(neverSyncedTitle), findsOneWidget);
      expect(find.text(staleTitle), findsNothing);
    });

    /* Together two accounts are as old as the older one. Which of them that is has to be said, or
       the figures of the account that is current look late as well. */
    testWidgets('over two accounts the banner names the one that is late', (tester) async {
      const current = {'id': 1, 'name': 'First account', 'read': true, 'state': 'fresh'};
      const late = {
        'id': 2,
        'name': 'Second account',
        'read': true,
        'state': 'stale',
        'age_seconds': 1728000,
        'stale_models': ['invoices'],
      };

      await show(tester, {
        'state': 'stale',
        'age_seconds': 1728000,
        'accounts': [current, late],
      });
      expect(find.textContaining('$staleTitle: '), findsOneWidget);
      expect(find.textContaining('Second account'), findsOneWidget);
      expect(find.textContaining('First account'), findsNothing);

      // With one in view there is no other to take it for.
      await show(tester, {
        'state': 'stale',
        'age_seconds': 1728000,
        'accounts': [late],
      });
      expect(find.text(staleTitle), findsOneWidget);
      expect(find.textContaining('Second account'), findsNothing);
    });

    testWidgets('a failing sync and an unread dataset are both said in Arabic', (tester) async {
      await show(tester, {
        'state': 'never_synced',
        'failing_models': ['invoices'],
        'never_synced_models': ['ledger_lines'],
      }, locale: 'ar');

      expect(find.text('لم تُقرأ من أودو بعد'), findsOneWidget);
      expect(find.text('المزامنة متعثّرة'), findsOneWidget);
      expect(find.text(neverSyncedTitle), findsNothing);
    });
  });
}
