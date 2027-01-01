/// Goes through the app page by page over a running server and writes down what a machine can see of
/// each. It is the handset's half of the tour: `tools/screens/tour-phone.mjs` starts it, tells whose
/// words are whose and writes the report, and its README says what is looked for.
///
/// No page is named here. The tabs and the menu are pressed as they stand, an address is opened the way
/// a notice opens it, and on every page each thing that can be pressed is pressed once: what comes of
/// it, a page, a form or a choice, is looked at like the page itself. Of rows that are alike the first
/// is pressed, and more only for as long as they lead to pages nobody has seen; a row that is named by
/// the app itself is a door of its own. What stands on every page is pressed on one.
///
/// `TOUR_DIR`        where one file for each look is written, and `stops.json`, all there is to open
/// `TOUR_LANGUAGE`   `ar` or `en`
/// `TOUR_THEMES`     `light,dark`: a page is looked at in both, and what a press opens in the first
/// `TOUR_WIDTHS`     `phone`, and `large` for a reader who has their text at one and a half
/// `TOUR_ADDRESSES`  a file with the addresses to try, those that `tour/pages.mjs` finds
/// `TOUR_WORDS`      a file with the words of the app itself in this language
/// `TOUR_PART`       `0/3` for the first of three that share the work
/// `TOUR_FROM`       the number of the stop to begin at, where one before it ended the run
/// `TOUR_ONLY`       a pattern that the name or the address of a stop has to fit
/// `TOUR_STATES`     `loading,error,forbidden,offline`: each page once more with its answers held back
/// `TOUR_PRESS`      `0` to press nothing beyond the tabs and the menu
/// `TOUR_PICTURES`   a folder for a picture of every look, in each theme
/// `TOUR_LIST`       `1` to write `stops.json` and look at nothing
/// `TOUR_SAYS`       `1` to take down what every page says and does, and to judge nothing (`live_says.dart`)
/// `TOUR_WIDE`       how wide the window is, `390` unless said otherwise, and `TOUR_HIGH` how high
/// `TOUR_SCALE`      how large the reader has their text, with `TOUR_SAYS`
///
/// Not named `*_test.dart`: it asserts nothing, and what it finds is in its files.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:cupertino_ui/cupertino_ui.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/rendering.dart';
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
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart' show PagedListState;
import 'package:premier_dashboard/ui/screens/notice_pieces.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';
import 'live_app.dart';

part 'live_says.dart';

final _env = Platform.environment;
List<String> _listed(String name, String otherwise) =>
    (_env[name] ?? otherwise).split(',').where((one) => one.isNotEmpty).toList();

/// How wide a phone is, how much of a page it shows at once, and how much of one is looked at.
final _wide = double.parse(_env['TOUR_WIDE'] ?? '390');
final _high = double.parse(_env['TOUR_HIGH'] ?? '844');

/// The tallest a window is made. Every country of the world in rows of two lines goes into it.
const _longest = 32000.0;

/// What docs/DESIGN_SYSTEM.md asks for on a phone.
const _finger = 44.0;

/// Of one page no more than this is pressed.
const _mostPresses = 80;

/// How many of the choices of one menu are made.
const _mostChoices = 6;

/// How far what was pressed is followed: a row, what its page opens, and what that opens.
const _deepest = 4;

typedef Json = Map<String, Object?>;

void main() {
  setUpAll(() async {
    await loadTestFonts();
    await loadHandsetFont();
  });

  testWidgets('every page', (tester) async {
    final over = Completer<void>();
    final tour = _Tour(tester);

    // What a page breaks is taken down, and the next page is opened all the same.
    runZonedGuarded(() async {
      try {
        await tour.go();
      } finally {
        over.complete();
      }
    }, tour.broke);
    await over.future;
  }, timeout: Timeout.none);
}

/// One thing to open: what it is called, the address it has if it has one, and how it is opened.
/// Opening says false where the app has no such page, or not for this reader.
typedef _Stop = ({String name, String? address, Future<bool> Function() open});

/// Something on the page that can be pressed: the line of code that draws it, everything that led to
/// that line within its page, and what it says.
typedef _Place = ({String line, String way, String words, Offset at});

/// What is looked at: the stop it was reached from, and what was pressed on the way, with the line of
/// code the last press was at.
typedef _Called = ({String name, String? address, List<String> pressed, String? by});

/// Which pages, forms and menus lie over each other.
class _Layers extends NavigatorObserver {
  final open = <Route<dynamic>>[];

  @override
  void didPush(Route<dynamic> route, Route<dynamic>? previousRoute) => open.add(route);

  @override
  void didPop(Route<dynamic> route, Route<dynamic>? previousRoute) => open.remove(route);

  @override
  void didRemove(Route<dynamic> route, Route<dynamic>? previousRoute) => open.remove(route);

  @override
  void didReplace({Route<dynamic>? newRoute, Route<dynamic>? oldRoute}) {
    final at = open.indexWhere((one) => one == oldRoute);
    if (at >= 0) open.removeAt(at);
    if (newRoute != null) open.insert(at < 0 ? open.length : at, newRoute);
  }
}

class _Tour {
  _Tour(this.tester);

  final WidgetTester tester;
  final _client = LiveClient(remembers: _env['TOUR_SAYS'] == '1');
  final _layers = _Layers();
  final _language = _env['TOUR_LANGUAGE'] ?? 'ar';
  final _themes = _listed('TOUR_THEMES', 'light,dark');
  final _widths = _listed('TOUR_WIDTHS', 'phone,large');
  final _states = _listed('TOUR_STATES', '');
  final _directory = _env['TOUR_DIR'] ?? Directory.systemTemp.createTempSync('tour').path;
  final _reader = _env['SHOT_AS'] ?? 'owner';
  final _only = _env['TOUR_ONLY'] == null ? null : RegExp(_env['TOUR_ONLY']!);
  final _share = (_env['TOUR_PART'] ?? '0/1').split('/').map(int.parse).toList();

  late final AuthController _auth;
  late final FiltersController _filters;
  late final SettingsController _settings;

  /// Whoever was signed in when the walk began, and nobody for a guest.
  late final int? _who;

  /// How the app is shown where it is neither open nor waiting for somebody to sign in.
  final _shown = ValueNotifier<AuthStage?>(null);

  /// What the app itself says, by which a door is told from a record.
  late final Set<String> _ownWords = switch (_env['TOUR_WORDS']) {
    final file? => (jsonDecode(File(file).readAsStringSync()) as List).cast<String>().toSet(),
    _ => const {},
  };

  /// What went wrong since it was last read, by the framework's own account and by what nobody caught.
  final _wrong = <Json>[];

  /// What was pressed, how many choices were made of each menu, and the pages whose answers were held
  /// back.
  final _pressed = <String>{};
  final _choices = <String, int>{};
  final _held = <String>{};

  /// Where each part was made, once it was asked: every press asks it of everything on the page.
  final _madeAt = Expando<({({String file, String at})? line})>();
  final _clock = Stopwatch()..start();
  int _looks = 0;
  bool _isAnew = true;
  double _height = 0;
  double _scale = 0;
  late String _theme = _themes.first;

  /// How large whoever reads has their text, where that is said for the whole walk.
  final _reading = double.parse(_env['TOUR_SCALE'] ?? '1');

  NavigatorState get _navigator => _auth.navigatorKey.currentState!;

  /// What can be pressed at the foot of every page, or beside it in a window. It is found by its name,
  /// so that one tour goes through two releases of which only one has it.
  static const _tabNames = {'NavigationDestination', 'PlaceKey'};
  final _tabs = find.byWidgetPredicate((widget) => _tabNames.contains('${widget.runtimeType}'));
  late final _teller = _Teller(this);

  // ── The way through ───────────────────────────────────────────────────────────────────

  Future<void> go() async {
    final before = FlutterError.onError;
    FlutterError.onError = _frameworkSays;
    // What the app would hand to the phone itself is taken and not answered.
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (_) async => null,
    );
    final semantics = tester.ensureSemantics();
    tester.view.devicePixelRatio = 1;
    await _dress(height: _high, scale: _env['TOUR_SAYS'] == '1' ? _reading : 1);

    try {
      // What is told of a page is what stands on it once everything has come, and nothing is waited for on its way.
      if (_env['TOUR_SAYS'] == '1') {
        tester.platformDispatcher.accessibilityFeaturesTestValue = const FakeAccessibilityFeatures(
          disableAnimations: true,
        );
      }
      await _start();
      final stops = await _stops();
      File('$_directory/stops.json').writeAsStringSync(
        jsonEncode([
          for (final (at, stop) in stops.indexed)
            {'at': at, 'name': stop.name, 'address': stop.address},
        ]),
      );
      if (_env['TOUR_LIST'] == '1') return _say('done');
      final [part, parts] = _share;
      final from = int.parse(_env['TOUR_FROM'] ?? '0');
      final isTold = _env['TOUR_SAYS'] == '1';
      if (isTold) _teller.begin(stops);

      for (final (at, stop) in stops.indexed) {
        if (at < from || at % parts != part) continue;
        _say('at $at ${stop.address ?? stop.name}');
        try {
          await (isTold ? _teller.tell(stop) : _visit(stop));
        } catch (error, stack) {
          _wrong.clear();
          broke(error, stack);
          _write(
            (name: stop.name, address: stop.address, pressed: const <String>[], by: null),
            faults: [
              for (final fault in _wrong) {...fault, 'theme': null, 'width': null},
            ],
          );
        }
      }
      if (isTold) await _teller.tellTheRest(stops);
      _say('done');
    } finally {
      semantics.dispose();
      debugDisableShadows = true;
      FlutterError.onError = before;
      tester.platformDispatcher.clearAllTestValues();
      tester.view.reset();
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.pump(const Duration(minutes: 3));
    }
  }

  /// A line for whoever started this, who reads what is written as it comes.
  void _say(String words) =>
      File('$_directory/progress-${_share.first}')
          .writeAsStringSync('${_clock.elapsed.inSeconds} $words\n', mode: FileMode.append);

  Future<void> _start() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': _language,
    });
    _auth = AuthController(store: LiveStore(liveTokens()[_reader] as String?), httpClient: _client);
    _filters = FiltersController();
    _settings = SettingsController();
    DateFormat.useNativeDigitsByDefaultFor('ar', false);
    await _settings.load();
    await _auth.bootstrap(biometricRequired: false);
    _who = _auth.user?.id;
    _auth
      ..setApiLocale(_language)
      ..companiesInScope = (() => _filters.companyIds)
      ..companiesOnShow = (() => _filters.companiesOnShow);

    await tester.pumpWidget(
      ListenableBuilder(
        listenable: Listenable.merge([_auth, _shown]),
        builder: (context, _) => MaterialApp(
          debugShowCheckedModeBanner: false,
          navigatorKey: _auth.navigatorKey,
          scaffoldMessengerKey: _auth.messengerKey,
          navigatorObservers: [_layers],
          // The change of theme is not waited for, and no colour half way to it is judged.
          themeAnimationDuration: Duration.zero,
          theme: withTestFont(AppTheme.light(), font: handsetFont),
          darkTheme: withTestFont(AppTheme.dark(), font: handsetFont),
          locale: Locale(_language),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          home: homeFor(
            stage: _shown.value ?? _auth.stage,
            auth: _auth,
            filters: _filters,
            settings: _settings,
          ),
        ),
      ),
    );
    await _settle();
    // Who reads, whose companies they are and the like is asked once, and drawn on every page.
    File('$_directory/start-${_share.first}.json').writeAsStringSync(jsonEncode(_client.answers));
  }

  /// Every tab, every row of the menu, and every address that is known: the app says itself which
  /// of them it has a page for.
  Future<List<_Stop>> _stops() async {
    final tabs = _drawn(_tabs).map(_wordsIn).toList();
    final menu = tabs.isEmpty ? const <String>[] : await _menu(close: true);
    final addresses = {
      ...switch (_env['TOUR_ADDRESSES']) {
        final file? => (jsonDecode(File(file).readAsStringSync()) as List).cast<String>(),
        _ => const <String>[],
      },
      for (final module in LegalModule.values) module.address,
    };

    final stops = [
      if (tabs.isEmpty) ...[
        (name: 'the start', address: null, open: () async => true),
        for (final stage in AuthStage.values)
          if (!{AuthStage.starting, AuthStage.ready, _auth.stage}.contains(stage))
            (
              name: 'the start, ${stage.name}',
              address: null,
              open: () async {
                _shown.value = stage;
                await _settle();

                return true;
              },
            ),
      ] else ...[
        for (final (at, name) in tabs.take(tabs.length - 1).indexed)
          (name: name, address: null, open: () => _press(_tabs.at(at))),
        for (final (at, name) in menu.indexed)
          (
            name: name,
            address: null,
            open: () async {
              await _menu(close: false);
              // The tabs beneath the menu draw themselves for a taller window, and may ask again.
              _client.held.clear();
              final isThere = await _press(find.byType(ListTile).at(at));
              await _dress(height: _high);

              return isThere;
            },
          ),
      ],
      if (tabs.isNotEmpty || (_auth.user?.fromOutside ?? false))
        for (final address in addresses)
          (
            name: address,
            address: address,
            open: () async {
              final follow = followNotice(
                _navigator.context,
                {'deep_link': address},
                auth: _auth,
                filters: _filters,
              );
              if (follow == null) return false;
              unawaited(follow());
              await _settle();

              return _layers.open.length > 1;
            },
          ),
    ].where((stop) => _only == null || _only.hasMatch(stop.address ?? stop.name)).toList();

    // A page that has an address is told under it, whatever row of the menu leads there as well.
    return _env['TOUR_SAYS'] != '1'
        ? stops
        : [
            ...stops.where((stop) => stop.address != null),
            ...stops.where((stop) => stop.address == null),
          ];
  }

  /// Opens the menu, and says what is in it.
  Future<List<String>> _menu({required bool close}) async {
    await _dress(height: 5000);
    await _press(_tabs.last);
    final rows = _drawn(find.byType(ListTile)).map(_wordsIn).toList();
    if (close) await _back(1);

    return rows;
  }

  Future<bool> _press(Finder what) async {
    if (what.evaluate().isEmpty) return false;
    await tester.tap(what, warnIfMissed: false);
    await _settle();

    return true;
  }

  Future<void> _visit(_Stop stop) async {
    await _home();
    if (!await stop.open()) {
      if (stop.address case final address?) return _say('none $address');
      throw StateError('it stood in the menu at the start, and does not now');
    }

    final called = (name: stop.name, address: stop.address, pressed: const <String>[], by: null);
    final isTab = _layers.open.length == 1;
    final page = await _look(called);
    if (_env['TOUR_PRESS'] != '0') await _pressAll(stop, called, _layers.open.length, 0);

    // Once for a page, whatever led to it.
    if (_states.isEmpty || !_held.add(page)) return;
    for (final state in _states) {
      await _home();
      _client
        ..held.clear()
        ..hold = state;
      try {
        if (isTab) await _anew();
        if (await stop.open()) await _look(called, state: state);
      } finally {
        _client.hold = null;
      }
    }
    if (isTab) await _anew();
  }

  /// A tab keeps its last answer for as long as the app is open, so the app is begun anew.
  Future<void> _anew() async {
    _shown.value = AuthStage.starting;
    await _settle();
    _shown.value = null;
    await _settle();
  }

  /// Presses what has not been pressed yet on the page that is open, and looks at what comes of it.
  /// Hands back whether there was anything.
  Future<bool> _pressAll(_Stop stop, _Called called, int depth, int far) async {
    // A guest is at one of the pages before the app, and is there still after most presses.
    final stage = _auth.stage;
    var seen = const <String>{};
    final menus = <String>{};

    for (var count = 0; count < _mostPresses; count++) {
      // As tall as all that is on it, so that nothing to press lies outside the window.
      await _dress(theme: _themes.first);
      if (_height == _high) {
        await _stretch();
        seen = _words();
      }
      final place = _places().where(_isNew).firstOrNull;
      if (place == null && menus.isNotEmpty) {
        // What the last choice brought was pressed, and the next is made.
        menus
          ..forEach(_notYet)
          ..clear();
        continue;
      }
      if (place == null) {
        await _dress(height: _high);
        return count > 0;
      }
      _client.wrote.clear();
      final now = (
        name: called.name,
        address: called.address,
        pressed: [...called.pressed, place.words],
        by: place.line.startsWith('mobile/') ? place.line : called.by,
      );
      await tester.tapAt(place.at);
      await _settle();

      if (_layers.open.length > depth && _classes.isEmpty) {
        await _dress(height: _high);
        if (_isFirst('menu ${place.way}')) await _look(now);
        // It closes on the first choice, and is opened anew for the next.
        if (await _choose(stop, now, depth: depth, far: far, seen: seen)) {
          menus.addAll([place.way, '${place.line} ${place.words}']);
        }
      } else if (_layers.open.length > depth) {
        await _dress(height: _high);
        final page = await _look(now);
        if (page.isNotEmpty && _isFirst('page $page')) _notYet(place.way);
        if (far < _deepest && _layers.open.length > depth) {
          // The menu of the next row can hold what this one's did not.
          if (await _pressAll(stop, now, _layers.open.length, far + 1)) _notYet(place.way);
        }
      } else if (!setEquals(_words(), seen)) {
        await _look(now);
      }

      if (_auth.stage != stage || _layers.open.length < depth) {
        // It led out of the page, or out of the app.
        if (far > 0) {
          await _dress(height: _high);
          return true;
        }
        await _home();
        if (!await stop.open()) return true;
      }
      await _back(depth);
      _auth.setApiLocale(_language);
    }
    await _dress(height: _high);
    return true;
  }

  /// Makes the first choice of the menu that is open that nobody made yet, and looks at what comes
  /// of it. [depth] is how many layers lie beneath the menu, [seen] what could be read on the last of
  /// them. Hands back whether there was such a choice.
  Future<bool> _choose(
    _Stop stop,
    _Called called, {
    required int depth,
    required int far,
    required Set<String> seen,
  }) async {
    await _stretch();
    final choice = _places().where(_isChoice).firstOrNull;
    if (choice == null) return false;
    final now = (
      name: called.name,
      address: called.address,
      pressed: [...called.pressed, choice.words],
      by: choice.line.startsWith('mobile/') ? choice.line : called.by,
    );
    await tester.tapAt(choice.at);
    await _settle();
    await _dress(height: _high);
    if (_layers.open.length <= depth) {
      if (_layers.open.length == depth && !setEquals(_words(), seen)) await _look(now);
    } else {
      final page = await _look(now);
      if (page.isNotEmpty) _isFirst('page $page');
      if (page.isNotEmpty && far < _deepest) {
        await _pressAll(stop, now, _layers.open.length, far + 1);
      }
    }

    return true;
  }

  /// Whether nobody made this choice yet, of as many as a person would try in one menu.
  bool _isChoice(_Place place) {
    final made = _choices[place.way] ?? 0;
    if (made >= _mostChoices || !_isFirst('${place.way} ${place.words}')) return false;
    _choices[place.way] = made + 1;

    return true;
  }

  /// Whether this is neither a row like one that was pressed, nor something that stands on every page.
  bool _isNew(_Place place) =>
      !_pressed.contains(place.way) &&
      _isFirst('${place.line} ${place.words}') &&
      _isFirst(place.way);

  /// Whether nobody was here before, of all that share the work, or before a stop ended the run.
  bool _isFirst(String key) {
    if (!_pressed.add(key)) return false;
    try {
      _mark(key).createSync(recursive: true, exclusive: true);

      return true;
    } on FileSystemException {
      return false;
    }
  }

  /// One more row like this may lead to a page that nobody has seen either.
  void _notYet(String way) {
    _pressed.remove(way);
    if (_mark(way) case final mark when mark.existsSync()) mark.deleteSync();
  }

  File _mark(String key) => File('$_directory/pressed/${_inShort(key)}');

  /// A long name in sixteen signs, the same in every share of the walk.
  static String _inShort(String text) {
    var sum = 0xcbf29ce484222325;
    for (final unit in text.codeUnits) {
      sum = (sum ^ unit) * 0x100000001b3;
    }

    return sum.toUnsigned(64).toRadixString(16).padLeft(16, '0');
  }

  /// Closes whatever lies over the first [depth] layers.
  Future<void> _back(int depth) async {
    while (_layers.open.length > math.max(depth, 1)) {
      final top = _layers.open.last;
      _navigator.removeRoute(top);
      await tester.pump();
    }
    await _settle();
  }

  /// The start, as somebody finds it who has just opened the app.
  Future<void> _home() async {
    _shown.value = null;
    // Signing out is one of the things that can be pressed. Nobody else would find the pages after it.
    if (_auth.stage != AuthStage.ready || _auth.user?.id != _who) {
      await _auth.bootstrap(biometricRequired: false);
      if (_auth.user?.id != _who) throw StateError('whoever reads is no longer signed in');
    }
    await _back(1);
    await _dress(height: _high, scale: _env['TOUR_SAYS'] == '1' ? _reading : 1);
    _filters.reset();
    if (_auth.user case final user? when !user.fromOutside) {
      _filters
        ..setCanCombine(user.can('reports.view_combined'))
        ..setAvailable(user.companies, landing: user.selectedCompanyIds);
    }
    await _settle();
    _wrong.clear();
    _client
      ..answers.clear()
      ..refused.clear()
      ..wrote.clear();
    _isAnew = true;
  }

  Future<void> _settle() async {
    var still = 0;
    for (var i = 0; i < 40 && still < 2; i++) {
      await tester.pump(const Duration(milliseconds: 120));
      still = tester.binding.hasScheduledFrame ? 0 : still + 1;
    }
  }

  /// How tall the window is, which theme the phone is in and how large its reader has their text.
  Future<void> _dress({double? height, String? theme, double? scale}) async {
    final before = (_height, _theme, _scale);
    _height = height ?? _height;
    _theme = theme ?? _theme;
    _scale = scale ?? _scale;
    if (before == (_height, _theme, _scale)) return;
    tester.view.physicalSize = Size(_wide, _height);
    tester.platformDispatcher.platformBrightnessTestValue = _theme == 'dark'
        ? Brightness.dark
        : Brightness.light;
    tester.platformDispatcher.textScaleFactorTestValue = _scale;
    await _settle();
  }

  // ── What is on the page ───────────────────────────────────────────────────────────────

  /// The page, form or menu that lies over all others, and what is drawn of it.
  Iterable<Element> get _parts => collectAllElementsFrom(
    (_layers.open.last as ModalRoute<dynamic>).subtreeContext! as Element,
    skipOffstage: true,
  );

  /// The pages, forms and dialogs that what is open is made of. A menu is none of them.
  List<String> get _classes => _parts
      .where((one) => RegExp(r'(Screen|Sheet|Dialog)$').hasMatch('${one.widget.runtimeType}'))
      .map(_called)
      .toSet()
      .toList();

  /// Two files can have a class of one name: what each is called then (`TOUR_TWICE`).
  late final _twice = switch (_env['TOUR_TWICE']) {
    final file? => jsonDecode(File(file).readAsStringSync()) as Json,
    _ => const <String, dynamic>{},
  };

  /// The name of a part of the page. Which of two it is says the file that its own parts were made in.
  String _called(Element element) {
    final name = '${element.widget.runtimeType}'.split('<').first;
    final files = _twice[name] as Json?;
    if (files == null) return name;
    String? found;
    var met = 0;
    void look(Element one) {
      if (found != null || ++met > 60) return;
      found = files[_lineOf(one)?.file] as String?;
      if (found == null) one.visitChildElements(look);
    }

    element.visitChildElements(look);

    return found ?? name;
  }

  Iterable<Element> _drawn(Finder what) => what.evaluate();

  String _wordsIn(Element element) => [
    for (final part in collectAllElementsFrom(element, skipOffstage: true))
      if (part.widget is RichText && !_isIcon(part)) (part.widget as RichText).text.toPlainText(),
  ].join(' ').trim();

  /// A mark of any font: it is drawn with the signs that are nobody's letters.
  static bool _isIcon(Element element) {
    final text = (element.widget as RichText).text.toPlainText();

    return text.isNotEmpty &&
        text.runes.every((one) => (one >= 0xE000 && one <= 0xF8FF) || one >= 0xF0000);
  }

  /// Everything that can be read on the page, to tell whether a press changed it.
  Set<String> _words() => {
    for (final element in _parts)
      if (element.widget case final RichText text) text.text.toPlainText(),
  };

  /// Where a part of the page was written: the nearest line of the app's own code.
  ({String? file, String? at}) _written(Element element) {
    ({String? file, String? at})? found = _lineOf(element);
    if (found == null) element.visitAncestorElements((one) => (found = _lineOf(one)) == null);

    return found ?? (file: null, at: null);
  }

  static final _ownCode = '${Directory.current.path}/lib/';

  /// The line of the app's own code a part was made at. A part of the framework has none.
  ({String file, String at})? _lineOf(Element one) {
    final widget = one.widget;
    if (_madeAt[widget] case final known?) return known.line;
    final place =
        one.toDiagnosticsNode().toJsonMap(
              InspectorSerializationDelegate(
                service: WidgetInspectorService.instance,
                subtreeDepth: 0,
              ),
            )['creationLocation']
            as Map<String, Object?>?;
    final path = Uri.tryParse('${place?['file'] ?? ''}')?.path ?? '';
    final line = !path.startsWith(_ownCode)
        ? null
        : (
            file: 'mobile/lib/${path.substring(_ownCode.length)}',
            at: '${widget.runtimeType}:${place!['line']}:${place['column']}',
          );
    _madeAt[widget] = (line: line);

    return line;
  }

  /// Every line of the app's own code between something on a page and the page itself.
  String _wayTo(Element element) {
    final lines = <String>[];
    bool isWithin(Element one) {
      final name = one.widget.runtimeType.toString();
      final isPage = RegExp(r'(Screen|Sheet|Dialog)$').hasMatch(name);
      if (isPage) {
        lines.add(name);
      } else if (_lineOf(one) case (:final file, :final at)) {
        lines.add('$file:$at');
      }

      return !isPage;
    }

    if (isWithin(element)) element.visitAncestorElements(isWithin);

    return lines.join(' ');
  }

  /// Every part that a program which reads the page aloud can use, with the element it is of.
  Iterable<({SemanticsNode node, SemanticsData data, Element element, Rect box})> _used() {
    final elements = {
      for (final element in _parts)
        if (element is RenderObjectElement) ?element.renderObject.debugSemantics?.id: element,
    };
    final found = <({SemanticsNode node, SemanticsData data, Element element, Rect box})>[];

    void visit(SemanticsNode node, Matrix4 way) {
      final here = node.transform == null ? way : way.multiplied(node.transform!);
      final data = node.getSemanticsData();
      final element = elements[node.id];
      final hidden = node.isMergedIntoParent || node.isInvisible || data.flagsCollection.isHidden;
      if (element != null && !hidden) {
        found.add((
          node: node,
          data: data,
          element: element,
          box: MatrixUtils.transformRect(here, node.rect),
        ));
      }
      node.visitChildren((child) {
        visit(child, here);

        return true;
      });
    }

    for (final view in tester.binding.renderViews) {
      if (view.owner?.semanticsOwner?.rootSemanticsNode case final root?) {
        visit(root, Matrix4.identity());
      }
    }

    return found;
  }

  /// What can be pressed on the page, from the top down, without what leads back out of it.
  Iterable<_Place> _places() {
    final words = MaterialLocalizations.of(_navigator.context);
    final out = {
      words.backButtonTooltip,
      words.closeButtonTooltip,
      words.modalBarrierDismissLabel,
      words.closeButtonLabel,
      words.cancelButtonLabel,
    };
    final places = [
      for (final (node: _, :data, :element, :box) in _used())
        if (data.hasAction(SemanticsAction.tap) &&
            !data.flagsCollection.isTextField &&
            data.flagsCollection.isEnabled != ui.Tristate.isFalse &&
            !out.contains(data.tooltip) &&
            !out.contains(data.label) &&
            box.height > 1 &&
            (Offset.zero & Size(_wide, _height)).contains(box.center))
          (
            line: switch (_written(element)) {
              (:final file?, :final at?) => '$file:$at',
              _ => data.label,
            },
            way: [
              _wayTo(element),
              for (final line in data.label.split('\n').take(1))
                if (_ownWords.contains(line.trim())) line.trim(),
            ].join(' '),
            words: _short(
              [data.label, data.tooltip].firstWhere((one) => one.isNotEmpty, orElse: () => ''),
              60,
            ),
            at: box.center,
          ),
    ]..sort((a, b) => a.at.dy.compareTo(b.at.dy));

    return places;
  }

  static String _short(String text, int length) {
    final line = text.replaceAll(RegExp(r'\s+'), ' ').trim();

    return line.length > length ? '${line.substring(0, length)}…' : line;
  }

  // ── Looking ───────────────────────────────────────────────────────────────────────────

  /// Looks at what is open, as tall as it is, in each theme and at each size of text, and writes
  /// down what there is. Its words are judged by whoever reads the file. Says what is open.
  Future<String> _look(_Called called, {String state = 'ordinary'}) async {
    final faults = <Json>[];
    void take({String? theme, String? width}) {
      for (final fault in _wrong) {
        faults.add({...fault, 'theme': theme, 'width': width});
      }
      _wrong.clear();
    }

    take(width: 'phone');
    final classes = _classes;
    final tall = await _stretch();
    _wrong.clear(); // A window as tall as this one is nobody's.

    // The theme it was opened in comes first and the next page is opened in the last, so that a page
    // is not drawn once more only to be as it was. A form or a menu keeps some of the colours of the
    // moment it was opened in, and nobody changes the theme before one: it is judged in that alone.
    // So is the word at the foot of the page that something was done or was not.
    final texts = <Json>[];
    final isPage = _layers.open.last is PageRoute<dynamic>;
    final opened = _theme;
    for (final theme in [opened, if (isPage) ..._themes.where((one) => one != opened)]) {
      await _dress(theme: theme);
      final picture = await _picture();
      final isFirst = texts.isEmpty;
      for (final (:text, :element, :box, :ink, :size, :bold, :said) in _lines()) {
        if (isFirst) texts.add(said);
        // What the framework draws and does not say is what cannot be chosen, as a day out of reach.
        if (state != 'ordinary' ||
            _isOff(element) ||
            theme != opened && element.findAncestorWidgetOfExactType<SnackBar>() != null ||
            said['file'] == null && said['drawn'] == true) {
          continue;
        }
        final fault = _faint(text, picture, box, ink, size, bold);
        if (fault != null) {
          faults.add({'kind': 'contrast', 'what': fault, 'theme': theme, ..._place(element)});
        }
      }
      if (_env['TOUR_PICTURES'] case final folder?) await _keep(folder, called, theme, state);
      take(theme: theme);
    }

    if (state == 'ordinary') {
      faults
        ..addAll(_unnamed())
        ..addAll(_cutOff('phone'));
      if (_widths.contains('large')) {
        await _dress(scale: 1.5);
        take(width: 'large');
        faults.addAll(_cutOff('large'));
      }
    }

    _write(
      called,
      state: state,
      classes: classes,
      texts: texts,
      faults: faults,
      said: _saidOfItself(),
      waits: _parts.any(_isWaiting),
      tall: tall,
    );
    await _dress(height: _high, scale: 1);
    _wrong.clear();

    return classes.join(' ');
  }

  /// One look, for whoever reads the files.
  void _write(
    _Called called, {
    required List<Json> faults,
    String state = 'ordinary',
    List<String> classes = const [],
    List<Json> texts = const [],
    List<Json> said = const [],
    bool waits = false,
    double? tall,
  }) {
    File('$_directory/look-${_share.first}-${_looks++}.json').writeAsStringSync(
      jsonEncode({
        'name': called.name,
        'address': called.address,
        'pressed': called.pressed,
        'by': called.by,
        'page': classes.firstOrNull,
        'classes': classes,
        'reader': _reader,
        'language': _language,
        'state': state,
        'held': [..._client.held],
        'refused': _client.refused,
        'wrote': _client.wrote,
        'texts': texts,
        'faults': faults,
        'said': said,
        'waits': waits,
        'tall': tall?.round(),
        // Those that came since the look before, which begins anew where a page is opened.
        'answers': {..._client.answers},
        'anew': _isAnew,
      }),
    );
    _client
      ..refused.clear()
      ..answers.clear();
    _isAnew = false;
  }

  /// What scrolled away is kept as it was, is on no page now and cannot be measured.
  static bool _isLaidOut(RenderBox box) => box.attached && box.hasSize && !box.debugNeedsLayout;

  static bool _isWaiting(Element element) => switch (element.widget) {
    PanelSkeleton() || Skeleton() => true,
    // More of a long list is asked for as somebody scrolls, and nobody does here.
    ProgressIndicator(:final value) =>
      value == null && element.findAncestorStateOfType<PagedListState<dynamic>>() == null,
    _ => false,
  };

  Json _place(Element element) => switch (_written(element)) {
    (:final file, :final at) => {'file': file, 'at': at},
  };

  /// Makes the window as tall as what is in it, so that all of it is drawn. Hands back how tall
  /// that is, whatever the window came to.
  Future<double> _stretch() async {
    var tall = _height;
    for (var round = 0; round < 3; round++) {
      final more = _under();
      tall = _height + more;
      if (more < 1 || _height >= _longest) break;
      await _dress(height: math.min(_longest, tall + 24));
    }

    return tall;
  }

  /// How much of what is open lies under the edge of the window.
  double _under() {
    var more = 0.0;
    for (final element in _parts) {
      if (element is! StatefulElement || element.state is! ScrollableState) continue;
      final position = (element.state as ScrollableState).position;
      if (position.axis == Axis.vertical && position.hasContentDimensions) {
        more = math.max(more, position.maxScrollExtent);
      }
    }

    return more;
  }

  /// The page as it is painted, one pixel for each point.
  Future<({ByteData bytes, int width, int height})> _picture() async {
    final view = tester.binding.renderViews.first;
    final layer = view.debugLayer! as OffsetLayer;

    return (await tester.runAsync(() async {
      final image = await layer.toImage(view.paintBounds);
      final bytes = (await image.toByteData())!;
      final size = (bytes: bytes, width: image.width, height: image.height);
      image.dispose();

      return size;
    }))!;
  }

  Future<void> _keep(String folder, _Called called, String theme, String state) async {
    final view = tester.binding.renderViews.first;
    final way = called.pressed;
    // A name of a file has an end, and a way through the app has not: the last of it tells most.
    final name = [
      _reader,
      ...[
        called.address ?? called.name,
        if (way.length > 2) '$_looks',
        ...way.skip(math.max(0, way.length - 2)),
      ].map((one) => _short(one.replaceAll(RegExp(r'[^\p{L}\p{N}]+', unicode: true), '-'), 30)),
      _language,
      theme,
      if (state != 'ordinary') state,
    ].join('.');
    await tester.runAsync(() async {
      final image = await (view.debugLayer! as OffsetLayer).toImage(view.paintBounds);
      final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
      image.dispose();
      File('$folder/$name.png').writeAsBytesSync(bytes!.buffer.asUint8List());
    });
  }

  /// What a field is called, where its name stands in it or over it.
  static String? _nameOf(Element field) {
    if (field.findAncestorWidgetOfExactType<TextField>()?.decoration?.labelText case final name?) {
      return name;
    }

    return field.findAncestorWidgetOfExactType<Semantics>()?.properties.label;
  }

  /// Every text that is drawn, with the colour and the size it is written in. A text of several
  /// parts is as many lines here, and one for whoever judges its words.
  Iterable<({String text, Element element, Rect box, Color ink, double size, bool bold, Json said})>
  _lines() sync* {
    final window = Offset.zero & Size(_wide, _height);

    for (final element in _parts) {
      final render = element.renderObject;
      if (render is! RenderBox || !_isLaidOut(render)) continue;

      if (element.widget is RichText && render is RenderParagraph && !_isIcon(element)) {
        final whole = render.text.toPlainText(includePlaceholders: false);
        if (whole.trim().isEmpty) continue;
        final seen = _seen(render);
        if (seen == 0) continue;
        final said = {'text': whole, 'drawn': _isDrawnOnly(element), ..._place(element)};
        final way = render.getTransformTo(null);
        var at = 0;
        final parts = <(String, TextStyle, int)>[];
        void read(InlineSpan span, TextStyle around) {
          if (span is TextSpan) {
            final style = span.style == null ? around : around.merge(span.style);
            if (span.text case final text? when text.isNotEmpty) {
              parts.add((text, style, at));
              at += text.length;
            }
            for (final child in span.children ?? const <InlineSpan>[]) {
              read(child, style);
            }
          } else {
            at++; // What stands in a line without being text takes one place in it.
          }
        }

        read(render.text, const TextStyle(fontSize: 14));
        for (final (text, style, start) in parts) {
          final colour = style.foreground?.color ?? style.color;
          if (colour == null || !RegExp(r'[\p{L}\p{N}]', unicode: true).hasMatch(text)) continue;
          final box = render
              .getBoxesForSelection(
                TextSelection(baseOffset: start, extentOffset: start + text.length),
              )
              .firstOrNull
              ?.toRect();
          if (box == null || box.isEmpty) continue;
          final here = MatrixUtils.transformRect(way, box).intersect(window);
          if (here.width < 2 || here.height < 2) continue;
          yield (
            text: text,
            element: element,
            box: here,
            ink: colour.withValues(alpha: colour.a * seen),
            size: _drawnAt(render, render.textScaler.scale(style.fontSize ?? 14)),
            bold: (style.fontWeight ?? FontWeight.w400).value >= 700,
            said: said,
          );
        }
      } else if (element.widget case final EditableText field) {
        final text = field.controller.text;
        if (text.trim().isEmpty) continue;
        yield (
          text: text,
          element: element,
          box: MatrixUtils.transformRect(
            render.getTransformTo(null),
            Offset.zero & render.size,
          ).intersect(window),
          ink: field.style.color ?? const Color(0xFF000000),
          size: field.style.fontSize ?? 16,
          bold: (field.style.fontWeight ?? FontWeight.w400).value >= 700,
          said: {'text': text, 'drawn': false, 'of': _nameOf(element), ..._place(element)},
        );
      }
    }
  }

  /// The size a text comes out at: what stands in too little room can be drawn smaller than it is set.
  static double _drawnAt(RenderObject render, double size) =>
      size * render.getTransformTo(null).getMaxScaleOnAxis();

  /// How much of a part shines through what is laid over all of it: nothing where it is faded out.
  static double _seen(RenderObject render) {
    var part = 1.0;
    for (RenderObject? at = render; at != null; at = at.parent) {
      if (at is RenderOpacity) part *= at.opacity;
      if (at is RenderAnimatedOpacity) part *= at.opacity.value;
    }

    return part;
  }

  static bool _isDrawnOnly(Element element) {
    var isSo = false;
    element.visitAncestorElements((one) {
      if (one.widget case final ExcludeSemantics hidden when hidden.excluding) isSo = true;

      return !isSo && one.widget is! Scaffold;
    });

    return isSo;
  }

  /// Whether it belongs to something that is out of use now, of which no contrast is asked.
  static bool _isOff(Element element) {
    var off = false;
    element.visitAncestorElements((one) {
      final widget = one.widget;
      off = switch (widget) {
        final ButtonStyleButton button => !button.enabled,
        final IconButton button => button.onPressed == null,
        final ListTile tile => !tile.enabled,
        final TextField field => !(field.enabled ?? field.decoration?.enabled ?? true),
        final InputDecorator field => !field.decoration.enabled,
        final RawChip chip => !chip.isEnabled,
        final PopupMenuItem<dynamic> item => !item.enabled,
        final Semantics said => said.properties.enabled == false,
        _ => false,
      };

      return !off && widget is! Scaffold;
    });

    return off;
  }

  /// WCAG 2.1 AA, on the colour that most of the ground behind the words has.
  static String? _faint(
    String text,
    ({ByteData bytes, int width, int height}) picture,
    Rect box,
    Color ink,
    double size,
    bool bold,
  ) {
    final counts = <int, int>{};
    for (var y = box.top.floor(); y < math.min(box.bottom.ceil(), picture.height); y++) {
      for (var x = box.left.floor(); x < math.min(box.right.ceil(), picture.width); x++) {
        if (x < 0 || y < 0) continue;
        final pixel = picture.bytes.getUint32((y * picture.width + x) * 4) >> 8;
        counts[pixel] = (counts[pixel] ?? 0) + 1;
      }
    }
    if (counts.isEmpty || ink.a == 0) return null;

    final grounds = counts.entries.toList()..sort((a, b) => b.value.compareTo(a.value));
    Color colour(int pixel) => Color(0xFF000000 | pixel);
    final ground = colour(grounds.first.key);
    final seen = Color.alphaBlend(ink, ground);
    final large = size >= 24 || (size >= 18.66 && bold);
    final asked = large ? 3.0 : 4.5;
    final ratio = _ratio(seen, ground);
    if (ratio >= asked - 0.005) return null;

    // Letters so heavy that they cover more than the ground between them, or a ground of many colours.
    if (ratio < 1.3) {
      final apart = [
        for (final MapEntry(:key, :value) in grounds)
          if (_ratio(seen, colour(key)) >= asked) value,
      ].fold(0, (sum, one) => sum + one);
      if (apart * 5 > grounds.first.value) return null;
    }

    String written(Color one) =>
        '#${(one.toARGB32() & 0xFFFFFF).toRadixString(16).padLeft(6, '0')}';

    return '${(ratio * 100).floor() / 100} to 1 where ${asked == 3 ? '3' : '4.5'} is asked, '
        '${written(seen)} on ${written(ground)}: "${_short(text, 50)}"';
  }

  static double _ratio(Color one, Color two) {
    final (a, b) = (one.computeLuminance(), two.computeLuminance());

    return (math.max(a, b) + 0.05) / (math.min(a, b) + 0.05);
  }

  /// What has no name for whoever hears the page, and what is too small for a finger.
  Iterable<Json> _unnamed() sync* {
    final window = Offset.zero & Size(_wide, _height);
    final told = <String>{};

    for (final (node: _, :data, :element, :box) in _used()) {
      final flags = data.flagsCollection;
      final isPressed =
          data.hasAction(SemanticsAction.tap) || data.hasAction(SemanticsAction.longPress);
      if (!isPressed && !flags.isTextField && !flags.isSlider) continue;
      if (flags.isEnabled == ui.Tristate.isFalse) continue;
      final name = [
        data.label,
        data.tooltip,
        if (flags.isTextField) data.hint,
        // Words that can be marked and copied are read out as they stand. Nothing is asked for there.
        if (flags.isTextField && flags.isReadOnly) data.value,
      ].join().trim();
      final what = switch (flags) {
        _ when flags.isTextField => 'a field',
        _ when flags.isSlider => 'a slider',
        _ when flags.isChecked != ui.CheckedState.none => 'a box to tick',
        _ when flags.isToggled != ui.Tristate.none => 'a switch',
        _ => 'something to press',
      };
      if (name.isEmpty) yield {'kind': 'name', 'what': '$what without a name', ..._place(element)};

      final isWhole =
          box.left >= window.left &&
          box.right <= window.right &&
          box.top >= 0 &&
          box.bottom <= _height;
      if (!isPressed || flags.isLink || flags.isTextField || !isWhole || box.isEmpty) continue;
      if (element.renderObject case final RenderBox one
          when one.size.width > box.width + 1 || one.size.height > box.height + 1) {
        continue; // The rest of it is scrolled out of sight.
      }
      if (box.width < _finger - 0.5 || box.height < _finger - 0.5) {
        final place = _place(element);
        if (!told.add('${place['file']} ${place['at']}')) continue;
        yield {
          'kind': 'hand',
          'what':
              '${box.width.round()} by ${box.height.round()} points where ${_finger.round()} each way are asked: "${_short(name, 40)}"',
          ...place,
        };
      }
    }
  }

  /// What ends in three dots, or in the middle of a line, and is said nowhere in full.
  Iterable<Json> _cutOff(String width) sync* {
    for (final element in _parts) {
      final render = element.renderObject;
      if (element.widget is! RichText || _isIcon(element)) continue;
      if (render is! RenderParagraph || !_isLaidOut(render)) continue;
      final text = render.text.toPlainText(includePlaceholders: false).trim();
      final high = _drawnAt(render, render.textScaler.scale(render.text.style?.fontSize ?? 14));
      // No standard names a size. Under this one an Arabic letter loses its dots.
      if (high < 9 && RegExp(r'[\p{L}\p{N}]', unicode: true).hasMatch(text)) {
        yield {
          'kind': 'cut',
          'what':
              '${high.toStringAsFixed(1)} points high, too small to read: "${_short(text, 50)}"',
          'width': width,
          ..._place(element),
        };
      }
      if (!render.didExceedMaxLines) continue;
      var isSaid = text.isEmpty;
      element.visitAncestorElements((one) {
        final whole = switch (one.widget) {
          final Tooltip hint => hint.message ?? hint.richMessage?.toPlainText() ?? '',
          final Semantics said => said.properties.label ?? '',
          _ => '',
        };
        if (whole.contains(text)) isSaid = true;

        return !isSaid && one.widget is! Scaffold;
      });
      if (isSaid) continue;
      yield {
        'kind': 'cut',
        'what': 'cut off, and said nowhere in full: "${_short(text, 110)}"',
        'width': width,
        ..._place(element),
      };
    }
  }

  /// What the page says of its own state, and in which words.
  List<Json> _saidOfItself() => [
    for (final element in _parts)
      if (element.widget case StateBlock(:final state))
        {'state': state.name, 'words': _short(_wordsIn(element), 110), ..._place(element)}
      else if (element.widget case StaleNotice(:final state))
        {'state': state.name, 'words': _short(_wordsIn(element), 110), ..._place(element)},
  ];

  // ── What went wrong ───────────────────────────────────────────────────────────────────

  void _frameworkSays(FlutterErrorDetails details) {
    final told = details.toString();
    final line = details.exceptionAsString().split('\n').first.trim();
    final over = RegExp(r'overflowed by ([\d.]+|Infinity) pixels on the (\w+)').firstMatch(line);
    final place = RegExp(
      '(\\w+(?:<[^>]*>)?):?\\s*file://${RegExp.escape(_ownCode)}(\\S+?\\.dart):(\\d+):(\\d+)',
    ).firstMatch(told);
    _wrong.add({
      'kind': over == null
          ? 'broken'
          : const ['left', 'right'].contains(over[2])
          ? 'width'
          : 'cut',
      'what': over == null
          ? _short(line, 300)
          : 'runs ${over[1]} points out of its box, ${over[2] == 'bottom' ? 'below' : 'to the ${over[2]}'}',
      'file': place == null ? null : 'mobile/lib/${place[2]}',
      'at': place == null ? null : '${place[1]}:${place[3]}:${place[4]}',
    });
  }

  /// What nobody caught. The phone's own parts are not here to be asked, and that is no fault.
  void broke(Object error, StackTrace stack) {
    if (error is MissingPluginException || error is PlatformException) return;
    final own = RegExp(r'package:premier_dashboard/(\S+?\.dart):(\d+)').firstMatch('$stack');
    _wrong.add({
      'kind': 'broken',
      'what': _short('nobody caught ${error.runtimeType}: $error', 300),
      'file': own == null ? null : 'mobile/lib/${own[1]}',
      'at': own == null ? null : 'line ${own[2]}',
    });
  }
}
