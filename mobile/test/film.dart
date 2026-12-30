/// Film the whole app over a running server, frame by frame: the clock of the app goes on by one picture at a time, so a motion
/// is as even in the film as on a good telephone, however slow the machine is that draws it.
///
///   cd mobile && SHOT_BASE=http://127.0.0.1:8296 SHOT_TOKENS=/path/tokens.json \
///     FILM_WAY=../tools/screens/looks/app.json FILM_OUT=/path/after.mp4 flutter test test/film.dart
///
/// `FILM_WAY`     a list of scenes, each as long as it says: `{"say": "…", "go": "tab:0", "last": 4, "do": [["rest", 1.2], ["scroll", 500, 1]]}`.
///                `go` is a place of the bar (`tab:0`), a row of the menu (`menu:nav.invoices`) or an address of a notice (`/legal/closing/2`);
///                `do` is `rest` for some seconds, `scroll` by so many points in some seconds, `press` words, a key of the dictionaries or
///                `key:…`, and `back`
/// `FILM_CORNER`  language, theme and width, `ar-dark-390` unless said otherwise
/// `FILM_SCALE`   how many points of the film one of the page is, 2 unless said otherwise; `FILM_RATE` how many pictures a second, 30
/// `FILM_ARABIC`  files with Arabic letters, separated by commas, for a release without letters of its own: it is drawn with those an
///                Android telephone has, Roboto and these
///
/// What was filmed stands beside the film for `film.mjs --beside`, which lays two of them next to each other. It asks nothing of a widget
/// by its class, so the release before is filmed by the same file. `ffmpeg` is to be on the path.
/// Not named `*_test.dart`: it asserts nothing.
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
import 'package:premier_dashboard/ui/screens/notice_pieces.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';
import 'live_app.dart';

final _env = Platform.environment;

/// The places of the bar at the foot, now and in the release before.
final _places = find.byWidgetPredicate(
  (one) => const {'PlaceKey', 'NavigationDestination'}.contains('${one.runtimeType}'),
);

final _arabic = _env['FILM_ARABIC']?.split(',');

Future<void> _letters() async {
  await loadTestFonts();
  if (_arabic case final files?) {
    await loadHandsetFont();
    final letters = FontLoader(_telephone);
    for (final file in files) {
      letters.addFont(File(file).readAsBytes().then((bytes) => ByteData.sublistView(bytes)));
    }
    await letters.load();
  }
}

const _telephone = 'the Arabic of a telephone';

ThemeData _written(ThemeData theme) {
  if (_arabic == null) return theme;
  final named = withTestFont(theme, font: handsetFont);
  TextStyle? with_(TextStyle? style) => style?.copyWith(fontFamilyFallback: const [_telephone]);

  return named.copyWith(
    textTheme: named.textTheme.apply(fontFamilyFallback: const [_telephone]),
    primaryTextTheme: named.primaryTextTheme.apply(fontFamilyFallback: const [_telephone]),
    appBarTheme: named.appBarTheme.copyWith(
      titleTextStyle: with_(named.appBarTheme.titleTextStyle),
    ),
    navigationBarTheme: named.navigationBarTheme.copyWith(
      labelTextStyle: WidgetStatePropertyAll(
        with_(named.navigationBarTheme.labelTextStyle?.resolve({})),
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: named.filledButtonTheme.style?.copyWith(
        textStyle: WidgetStatePropertyAll(
          with_(named.filledButtonTheme.style?.textStyle?.resolve({})),
        ),
      ),
    ),
  );
}

void main() {
  setUpAll(_letters);

  testWidgets('one way through the app, filmed', (tester) async {
    final scenes = (jsonDecode(File(_env['FILM_WAY']!).readAsStringSync()) as List)
        .cast<Map<String, dynamic>>();
    final [locale, theme, wide, ...] = (_env['FILM_CORNER'] ?? 'ar-dark-390').split('-');
    final (scale, rate) = (
      double.parse(_env['FILM_SCALE'] ?? '2'),
      int.parse(_env['FILM_RATE'] ?? '30'),
    );
    const height = 844.0;
    final size = Size(double.parse(wide), height);
    debugDisableShadows = false;
    addTearDown(() => debugDisableShadows = true);
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (_) async => null,
    );
    DateFormat.useNativeDigitsByDefaultFor('ar', false);
    tester.view
      ..physicalSize = size * 2
      ..devicePixelRatio = 2
      ..padding = const FakeViewPadding(top: 47 * 2, bottom: 26 * 2)
      ..viewPadding = const FakeViewPadding(top: 47 * 2, bottom: 26 * 2);
    addTearDown(tester.view.reset);

    final [across, down] = [size.width * scale ~/ 2 * 2, size.height * scale ~/ 2 * 2];
    final film = (await tester.runAsync(
      () => Process.start('ffmpeg', [
        '-y',
        '-loglevel',
        'error',
        '-f',
        'rawvideo',
        '-pix_fmt',
        'rgba',
        '-s',
        '${across}x$down',
        '-r',
        '$rate',
        '-i',
        '-',
        '-c:v',
        'libx264',
        '-crf',
        '19',
        '-preset',
        'medium',
        '-pix_fmt',
        'yuv420p',
        '-movflags',
        '+faststart',
        _env['FILM_OUT']!,
      ]),
    ))!;
    final said = film.stderr.transform(utf8.decoder).join();
    var taken = 0;

    Future<void> frames(double seconds, [Future<void> Function(double part)? each]) async {
      final many = (seconds * rate).round();
      for (var at = 1; at <= many; at++) {
        if (each != null) await each(at / many);
        await tester.pump(Duration(microseconds: 1000000 ~/ rate));
        await tester.runAsync(() async {
          final layer = tester.binding.renderViews.first.debugLayer! as OffsetLayer;
          final image = await layer.toImage(
            tester.binding.renderViews.first.paintBounds,
            pixelRatio: scale / tester.view.devicePixelRatio,
          );
          final bytes = (await image.toByteData())!;
          if (image.width != across || image.height != down) {
            throw StateError(
              'a picture of ${image.width} by ${image.height}, not $across by $down',
            );
          }
          image.dispose();
          film.stdin.add(bytes.buffer.asUint8List());
          await film.stdin.flush();
        });
        taken++;
      }
    }

    String say(String words) =>
        RegExp(r'^[a-zA-Z]+\.[\w.]+$').hasMatch(words) ? Strings(Locale(locale))(words) : words;
    Finder of(String words) => words.startsWith('key:')
        ? find.byKey(Key(words.substring(4)))
        : find.textContaining(say(words));

    /// What can be gone down on the page that lies on top, the longest first.
    List<ScrollPosition> lists() => [
      for (final one in find.byType(Scrollable).hitTestable().evaluate())
        if (one is StatefulElement && one.state is ScrollableState)
          if ((one.state as ScrollableState).position case final at
              when at.axis == Axis.vertical && at.hasContentDimensions)
            at,
    ]..sort((a, b) => b.maxScrollExtent.compareTo(a.maxScrollExtent));

    Future<void> press(Finder what) async {
      if (what.evaluate().isEmpty) fail('nothing to press: $what');
      final here = what.hitTestable();
      await tester.tap(here.evaluate().isEmpty ? what.last : here.first, warnIfMissed: false);
    }

    /// Goes down a list that is only made as far as it is looked at, until the row stands well inside it.
    Future<void> until(Finder row) async {
      for (var i = 0; i < 40; i++) {
        final there = row.hitTestable();
        if (there.evaluate().isNotEmpty && tester.getCenter(there.first).dy < height - 150) return;
        final at = lists().first;
        if (at.pixels >= at.maxScrollExtent) return;
        await frames(0.1, (part) async => at.jumpTo((at.pixels + 40).clamp(0, at.maxScrollExtent)));
      }
    }

    for (final scene in scenes) {
      // Each scene is an app that has just been opened, so none stands on what the one before left behind.
      await tester.pumpWidget(const SizedBox());
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': locale,
        'premier.theme': theme,
      });
      final auth = AuthController(
        store: LiveStore(liveTokens()['owner'] as String?),
        httpClient: LiveClient(remembers: true),
      );
      final (filters, settings) = (FiltersController(), SettingsController());
      await settings.load();
      await auth.bootstrap(biometricRequired: false);
      auth
        ..setApiLocale(locale)
        ..companiesInScope = (() => filters.companyIds)
        ..companiesOnShow = (() => filters.companiesOnShow);
      await tester.pumpWidget(
        MaterialApp(
          key: UniqueKey(),
          debugShowCheckedModeBanner: false,
          navigatorKey: auth.navigatorKey,
          scaffoldMessengerKey: auth.messengerKey,
          theme: _written(AppTheme.light()),
          darkTheme: _written(AppTheme.dark()),
          themeMode: settings.themeMode,
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          home: homeFor(stage: auth.stage, auth: auth, filters: filters, settings: settings),
        ),
      );
      final end = taken + ((scene['last'] as num) * rate).round();
      final go = scene['go'] as String;
      if (go != 'tab:0') {
        // The front page is under way already; it is left before anything of it is filmed.
        for (var i = 0; i < 12; i++) {
          await tester.pump(const Duration(milliseconds: 120));
        }
        if (go.startsWith('tab:')) {
          await press(_places.at(int.parse(go.substring(4))));
        } else if (go.startsWith('menu:')) {
          await press(_places.last);
          await frames(0.8);
          await until(of(go.substring(5)));
          await press(of(go.substring(5)));
        } else {
          final follow = followNotice(
            auth.navigatorKey.currentContext!,
            {'deep_link': go},
            auth: auth,
            filters: filters,
          );
          if (follow == null) fail('the app has no page at $go');
          unawaited(follow());
        }
      }
      for (final [String what, ...rest] in (scene['do'] as List).cast<List>()) {
        switch (what) {
          case 'rest':
            await frames((rest.first as num).toDouble());
          case 'scroll':
            // As a thumb does it: quicker at first, and out at rest.
            final (by, last) = ((rest[0] as num).toDouble(), (rest[1] as num).toDouble());
            final places = lists();
            if (places.isEmpty) {
              await frames(last);
              break;
            }
            final at = places.first;
            final (from, to) = (at.pixels, (at.pixels + by).clamp(0.0, at.maxScrollExtent));
            await frames(
              last,
              (part) async => at.jumpTo(from + (to - from) * Curves.easeInOutCubic.transform(part)),
            );
          case 'press':
            await press(of(rest.first as String));
            await frames(rest.length > 1 ? (rest[1] as num).toDouble() : 1);
          case 'back':
            unawaited(auth.navigatorKey.currentState!.maybePop());
            await frames(0.8);
        }
      }
      if (taken > end) {
        // ignore: avoid_print
        print('"${scene['say']}" takes ${(taken - end) / rate} seconds longer than it says');
      }
      await frames((end - taken) / rate);
    }
    await tester.pumpWidget(const SizedBox());
    await tester.runAsync(() async {
      await film.stdin.close();
      final ended = await film.exitCode;
      if (ended != 0) throw StateError('ffmpeg ended with $ended: ${await said}');
    });
    File('${_env['FILM_OUT']}.json').writeAsStringSync(
      jsonEncode({
        'scenes': [
          for (final scene in scenes)
            {'say': scene['say'], 'go': scene['go'], 'last': scene['last']},
        ],
        'width': across,
        'height': down,
        'rate': rate,
      }),
    );
    // ignore: avoid_print
    print('$taken pictures, ${taken / rate} seconds: ${_env['FILM_OUT']}');
  }, timeout: const Timeout(Duration(minutes: 40)));
}
