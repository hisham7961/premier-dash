/// Photograph the whole app, frame and all, on a phone or a tablet of any width, answered by a running
/// server. `live_shots.dart` draws one page alone; this one starts the app, goes where it is told the way
/// a person or a notice would, and takes the picture with true shadows and the app's own letters.
///
///   cd mobile && SHOT_BASE=http://127.0.0.1:8296 SHOT_TOKENS=/path/tokens.json SHOT_DIR=/path/pictures \
///     SHOT_PAGES='tab:0,tab:2,/legal/closing/2' SHOT_CORNERS=ar-dark-390,en-light-1024 \
///     flutter test --update-goldens test/live_pages.dart
///
/// `SHOT_PAGES`    `tab:0` is a place of the bar, `menu:words` a row of the menu by its words or their key, `start:signedOut` a stage of
///                 the way in, anything that starts with a slash an address
/// `SHOT_CORNERS`  language, theme and width, and a text size where it is not 1: `ar-dark-390-1.5`
/// `SHOT_AS`       whose token, `owner` unless said otherwise
/// `SHOT_HEIGHT`   844 unless said otherwise; a taller one shows more of the page
/// `SHOT_TAP`      texts to press once the page is up, separated by `|`; one that starts with `key:` is a key, `back:` closes what lies on top, and
///                 one like `nav.finance` is what the dictionaries say under it; `wait:8` waits for what is read and drawn beside the page
///                 (a face, a plan, a building) before the next is pressed
/// `SHOT_TYPE`     what to write into the first field, after the presses
/// `SHOT_DRAG`     how far to scroll once the page is up
/// `SHOT_RANGE`    the days the figures are of, `last_30_days` unless said otherwise
/// `SHOT_NAME`     put before the name of every picture
/// `SHOT_HOLD`     `offline`, `loading`, `error` or `forbidden`: what comes back in place of the answers, of all of them or, behind an `@`, of the
///                 addresses that match: `error@/legal/entities$`
/// `SHOT_ASK`      a file that says all of these, `{"SHOT_PAGES": "tab:0"}`, read again at every start. It is for an app that stays
///                 up and is started anew with what was changed since (`docs/design/handoff/set/phone.sh`): two or three
///                 seconds a picture where a run of the tests takes a minute. What was drawn and what broke comes into `SHOT_ASK.done`
/// `SHOT_SCALE`    how many points of the picture one of the page is, with `SHOT_ASK`: 1.5 unless said otherwise
///
/// Not named `*_test.dart`: it asserts nothing about how a page looks.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter/rendering.dart' show OffsetLayer;
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/intl.dart' show DateFormat;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/app.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/bar.dart' show PlaceKey;
import 'package:premier_dashboard/ui/screens/notice_pieces.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';
import 'live_app.dart';

final _ask = Platform.environment['SHOT_ASK'];
final _env = {
  ...Platform.environment,
  if (_ask case final file?)
    ...(jsonDecode(File(file).readAsStringSync()) as Map).cast<String, String>(),
};
final _directory = _env['SHOT_DIR'] ?? '${Directory.current.path}/test/shots';

/// What is said of a page: printed, and kept for whoever asked by a file.
final _said = <String>[];
void _say(String words) {
  _said.add(words);
  // ignore: avoid_print
  print(words);
}

/// The picture of the whole app as it stands, written by this program itself.
Future<void> _keep(WidgetTester tester, String path) => tester.runAsync(() async {
  final layer = tester.binding.renderViews.first.debugLayer! as OffsetLayer;
  final image = await layer.toImage(
    tester.binding.renderViews.first.paintBounds,
    pixelRatio: double.parse(_env['SHOT_SCALE'] ?? '1.5') / tester.view.devicePixelRatio,
  );
  final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
  File(path)
    ..parent.createSync(recursive: true)
    ..writeAsBytesSync(bytes!.buffer.asUint8List());
  image.dispose();
});

void main() {
  setUpAll(loadTestFonts);
  if (_ask != null) {
    tearDown(() => _said.isEmpty ? null : File('$_ask.said').writeAsStringSync(_said.join('\n')));
    tearDownAll(() => File('$_ask.done').writeAsStringSync(_said.join('\n')));
  }

  final corners = (_env['SHOT_CORNERS'] ?? 'ar-dark-390').split(',');
  final height = double.parse(_env['SHOT_HEIGHT'] ?? '844');

  for (final name in (_env['SHOT_PAGES'] ?? 'tab:0').split(',')) {
    for (final corner in corners) {
      testWidgets('$name ($corner)', (tester) async {
        final [locale, theme, wide, ...scale] = corner.split('-');
        debugDisableShadows = false;
        SharedPreferences.setMockInitialValues({
          'premier.server_base': 'https://fixtures.test/api/v1',
          'premier.locale': locale,
          'premier.theme': theme,
        });
        tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
          SystemChannels.platform,
          (_) async => null,
        );
        DateFormat.useNativeDigitsByDefaultFor('ar', false);
        tester.view
          ..physicalSize = Size(double.parse(wide), height) * 2
          ..devicePixelRatio = 2
          // A telephone has a clock above the page and a line to swipe beneath it.
          ..padding = const FakeViewPadding(top: 47 * 2, bottom: 26 * 2)
          ..viewPadding = const FakeViewPadding(top: 47 * 2, bottom: 26 * 2);
        addTearDown(tester.view.reset);

        final client = LiveClient();
        if ((_env['SHOT_HOLD'] ?? '').split('@') case [final state, ...final only]
            when state.isNotEmpty) {
          client
            ..hold = state
            ..holdOnly = only.isEmpty ? null : RegExp(only.join('@'));
        }
        final auth = AuthController(
          store: LiveStore(liveTokens()[_env['SHOT_AS'] ?? 'owner'] as String?),
          httpClient: client,
        );
        final (filters, settings) = (FiltersController(), SettingsController());
        await settings.load();
        filters.preset = _env['SHOT_RANGE'] ?? filters.preset;
        await auth.bootstrap(biometricRequired: false);
        auth
          ..setApiLocale(locale)
          ..companiesInScope = (() => filters.companyIds)
          ..companiesOnShow = (() => filters.companiesOnShow);
        final stage = name.startsWith('start:')
            ? AuthStage.values.byName(name.substring(6))
            : auth.stage;

        await tester.pumpWidget(
          MaterialApp(
            debugShowCheckedModeBanner: false,
            navigatorKey: auth.navigatorKey,
            scaffoldMessengerKey: auth.messengerKey,
            theme: AppTheme.light(),
            darkTheme: AppTheme.dark(),
            themeMode: settings.themeMode,
            locale: Locale(locale),
            supportedLocales: const [Locale('ar'), Locale('en')],
            localizationsDelegates: const [
              Strings.delegate,
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context)
                  .copyWith(textScaler: TextScaler.linear(double.parse(scale.firstOrNull ?? '1'))),
              child: child!,
            ),
            home: homeFor(stage: stage, auth: auth, filters: filters, settings: settings),
          ),
        );

        Future<void> settle() async {
          for (var i = 0; i < 14; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
        }

        /// Faces and plans are read and drawn outside the clock of a test.
        Future<void> drawn(int times) async {
          for (var i = 0; i < times; i++) {
            await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 80)));
            await tester.pump(const Duration(milliseconds: 60));
          }
        }

        /// Words as they are, or those of a key of the dictionaries, so that one list of pages serves both languages.
        String say(String words) =>
            RegExp(r'^[a-zA-Z]+\.[\w.]+$').hasMatch(words) ? Strings(Locale(locale))(words) : words;

        Future<void> press(Finder what) async {
          if (what.evaluate().isEmpty) fail('nothing to press: $what');
          final here = what.hitTestable();
          final one = here.evaluate().isEmpty ? what.last : here.first;
          await tester.ensureVisible(one);
          await tester.pump(const Duration(milliseconds: 60));
          await tester.tap(one, warnIfMissed: false);
          await settle();
        }

        await settle();
        if (name.startsWith('tab:')) {
          final at = int.parse(name.substring(4));
          if (at > 0) await press(find.byType(PlaceKey).at(at));
        } else if (name.startsWith('menu:')) {
          await press(find.byType(PlaceKey).last);
          await press(find.text(say(name.substring(5))));
        } else if (name.startsWith('/')) {
          final follow = followNotice(
            auth.navigatorKey.currentContext!,
            {'deep_link': name},
            auth: auth,
            filters: filters,
          );
          if (follow == null) fail('the app has no page at $name');
          unawaited(follow());
          await settle();
        }
        for (final words in (_env['SHOT_TAP'] ?? '').split('|').where((one) => one.isNotEmpty)) {
          if (words == 'back:') {
            unawaited(auth.navigatorKey.currentState!.maybePop());
            await settle();
            continue;
          }
          if (words.startsWith('wait:')) {
            await drawn(int.tryParse(words.substring(5)) ?? 8);
            continue;
          }
          await press(
            words.startsWith('key:')
                ? find.byKey(Key(words.substring(4)))
                : words.startsWith('tip:')
                ? find.byWidgetPredicate(
                    (one) => one is Tooltip && one.message == say(words.substring(4)),
                  )
                : find.textContaining(say(words)),
          );
        }
        if (_env['SHOT_TYPE'] case final words? when words.isNotEmpty) {
          await tester.enterText(find.byType(TextField).first, words);
          await settle();
        }
        if (double.tryParse(_env['SHOT_DRAG'] ?? '') case final far?) {
          await tester.dragFrom(Offset(double.parse(wide) / 2, height * 0.7), Offset(0, -far));
          await settle();
        }

        await drawn(8);

        final picture =
            '$_directory/${_env['SHOT_NAME'] ?? ''}${name.replaceAll(RegExp(r'[\s/:]+'), '-')}-$corner.png';
        if (_ask != null) {
          await _keep(tester, picture);
          _say('DREW $picture');
        } else {
          await expectLater(find.byType(MaterialApp), matchesGoldenFile(Uri.file(picture)));
        }
        // What a page broke is said, and the picture is there all the same.
        for (Object? wrong; (wrong = tester.takeException()) != null;) {
          _say('BROKE $name ($corner): ${'$wrong'.split('\n').take(6).join(' / ')}');
        }
        for (final one in client.refused) {
          _say('REFUSED $name ($corner): $one');
        }
        await tester.pumpWidget(const SizedBox.shrink());
        await tester.pump(const Duration(minutes: 3));
        debugDisableShadows = true;
      });
    }
  }
}
