/// Photograph any page of the Legal & Compliance Center as a handset draws it, answered by a
/// running server instead of by recorded files. The handset's half of `tools/screens/live.mjs`.
///
/// Every row of `LegalModule` is offered by its name, so a page added there can be looked at the
/// same minute, with nothing to record and nothing to write here:
///
///   cd mobile && SHOT_TOKENS=/path/tokens.json SHOT_DIR=/path/pictures \
///     SHOT_SCREENS=thresholds,governance flutter test test/live_shots.dart
///
/// `SHOT_BASE`     the server, `http://127.0.0.1:8099` unless said otherwise
/// `SHOT_TOKENS`   the file `tools/screens/demo/legal.php` writes
/// `SHOT_AS`       whose token of that file, `owner` unless said otherwise
/// `SHOT_SCREENS`  names of `LegalModule`, comma separated; all of them unless said otherwise. One
///                 that starts with a slash is an address: `/legal/closing/3?view=tax`, or
///                 `/reports?report=balance_sheet&range=last_quarter&companies=all`, or `/exports`,
///                 or `/strategy/competitors/3?entity=1`, or an adviser's own: `/legal/portal/reviews?entity=1` with `SHOT_AS=adviser`
/// `SHOT_ENTITY`   a name under `entities` in the tokens file; the one the app chooses otherwise
/// `SHOT_CORNERS`  `ar-light,en-dark` and so on; all four unless said otherwise
/// `SHOT_SCALE`    the reader's text size, 1 unless said otherwise
/// `SHOT_HEIGHT`   of the picture in points; 844 is a phone, 2600 shows a whole page
/// `SHOT_TAP`      texts to tap once the page is up, separated by `|`, to photograph what opens
///
/// Not named `*_test.dart`, for the reason `screen_shots.dart` gives: it asserts nothing about how
/// a page looks. It does fail when the page threw, when the server refused a request, and when a
/// picture is wider than the phone.
library;

import 'dart:io';

import 'package:cupertino_ui/cupertino_ui.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/account_kinds_screen.dart';
import 'package:premier_dashboard/ui/screens/exports_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:premier_dashboard/ui/screens/legal/portal_screen.dart';
import 'package:premier_dashboard/ui/screens/reports_screen.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';
import 'live_app.dart';

final _env = Platform.environment;
final _directory = _env['SHOT_DIR'] ?? '${Directory.current.path}/test/shots';

/// The page an address names.
Widget? _pageAt(Uri address, AuthController auth, FiltersController filters) {
  final asked = address.queryParameters;
  if (asked['companies'] == 'all') {
    filters.setCompanies({for (final company in filters.available) company.id});
  }
  if (asked['range'] case final range?) filters.setPreset(range);
  // An adviser from outside works for one entity at a time, and says which.
  if (int.tryParse(asked['entity'] ?? '') case final entity?) workUnder(auth, filters, entity);

  return switch (address.path) {
    '/reports' => ReportsScreen(auth: auth, filters: filters, opening: asked['report']),
    '/exports' => ExportsScreen(auth: auth, filters: filters),
    '/finance/account-kinds' => AccountKindsScreen(auth: auth, filters: filters),
    final path when path.startsWith('/legal/portal') => PortalScreen.pageAt(
      path,
      auth: auth,
      filters: filters,
    ),
    final path when path.startsWith('/strategy') => _ofTheCenter(address, auth, filters),
    _ => legalRecord(address, auth, filters),
  };
}

/// A page of the strategic center, of the company its address names or the one the app chooses.
Widget? _ofTheCenter(Uri address, AuthController auth, FiltersController filters) {
  final found = strategyPageAt(address.path);
  if (found == null) return null;
  filters.strategy.readAddress(address);

  return found.module.opens(auth, filters, {...address.queryParameters, ...found.at});
}

void main() {
  setUpAll(loadTestFonts);

  final names =
      _env['SHOT_SCREENS']?.split(',') ?? [for (final row in LegalModule.values) row.name];
  final corners = (_env['SHOT_CORNERS'] ?? 'ar-light,ar-dark,en-light,en-dark').split(',');
  final scale = double.parse(_env['SHOT_SCALE'] ?? '1');
  final size = Size(390, double.parse(_env['SHOT_HEIGHT'] ?? '844'));

  for (final name in names) {
    for (final corner in corners) {
      testWidgets('$name ($corner)', (tester) async {
        final [locale, theme] = corner.split('-');
        final tokens = liveTokens();
        SharedPreferences.setMockInitialValues({
          'premier.server_base': 'https://fixtures.test/api/v1',
          'premier.locale': locale,
        });

        final client = LiveClient();
        final auth = AuthController(
          store: LiveStore('${tokens[_env['SHOT_AS'] ?? 'owner']}'),
          httpClient: client,
        );
        final filters = FiltersController();
        await auth.bootstrap(biometricRequired: false);
        auth.setApiLocale(locale);

        // As the shell does it: what this reader may read, and the company a silent request is
        // answered for.
        final user = auth.user!;
        filters.setAvailable(user.companies, landing: user.selectedCompanyIds);
        auth.companiesInScope = () => filters.companyIds;
        auth.companiesOnShow = () => filters.companiesOnShow;

        final entity = _env['SHOT_ENTITY'];
        if (entity != null) {
          // The entities offered are those of the companies looked at: with one company chosen,
          // another company's entity would be passed over and the first one photographed.
          filters.setCompanies({for (final company in user.companies) company.id});
          filters.legal.chooseEntity(((tokens['entities'] as Map)[entity] as num).toInt());
        }

        tester.view.physicalSize = size * 2;
        tester.view.devicePixelRatio = 2;
        addTearDown(tester.view.reset);

        await tester.pumpWidget(
          MaterialApp(
            debugShowCheckedModeBanner: false,
            theme: withTestFont(theme == 'dark' ? AppTheme.dark() : AppTheme.light()),
            locale: Locale(locale),
            supportedLocales: const [Locale('ar'), Locale('en')],
            localizationsDelegates: const [
              Strings.delegate,
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(scale)),
              child: child!,
            ),
            home: name.startsWith('/')
                ? _pageAt(Uri.parse(name), auth, filters)
                : LegalModule.values.byName(name).screen(auth, filters),
          ),
        );

        Future<void> settle() async {
          for (var i = 0; i < 14; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
        }

        await settle();
        for (final text in (_env['SHOT_TAP'] ?? '').split('|').where((text) => text.isNotEmpty)) {
          final said = find.textContaining(text);
          // A sheet in front may hold the words of the page behind it, which cannot be pressed there.
          final within = said.hitTestable();
          final one = within.evaluate().isEmpty ? said.first : within.first;
          await tester.ensureVisible(one);
          await tester.tap(one);
          await settle();
        }

        await expectLater(
          find.byType(MaterialApp),
          matchesGoldenFile(
            Uri.file('$_directory/m-${name.replaceAll(RegExp(r'\W+'), '-')}-$corner.png'),
          ),
        );

        expect(tester.takeException(), isNull);
        expect(client.refused, isEmpty);
        expect(client.wrote, isEmpty, reason: 'only reads are photographed');
      });
    }
  }
}
