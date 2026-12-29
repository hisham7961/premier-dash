/// The app itself on a telephone, with a hand in it. `tools/screens/device/walk.mjs` stands outside, says what
/// to do next and looks at the screen; this does it and says what came of it. Nothing of the app is replaced:
/// it has its own start, its own store for what is secret and its own way to the server, and the keyboard, the
/// letters and the drawing of the telephone.
///
///   cd mobile && flutter build apk --profile -t test/device.dart \
///     --dart-define=PREMIER_API_BASE=http://10.0.2.2:8400 --dart-define=HAND=http://10.0.2.2:8401
///
/// Not named `*_test.dart`: it runs on a telephone and nowhere else.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:ui' as ui;

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/main.dart' as premier;
import 'package:premier_dashboard/ui/kit/bar.dart' show PlaceKey;
import 'package:premier_dashboard/ui/widgets/reading.dart' show ReadingScope;
import 'package:premier_dashboard/ui/screens/notice_pieces.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';

const _outside = String.fromEnvironment('HAND', defaultValue: 'http://10.0.2.2:8401');

/// The app's own way to the server, which knows how many answers are still under way and which were refused.
class _Way extends http.BaseClient {
  final _own = IOClient();
  static int under = 0;
  static final refused = <String>[];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    under++;
    try {
      final answer = await _own.send(request);
      if (answer.statusCode >= 400) {
        refused.add('${answer.statusCode} ${request.method} ${request.url.path}');
      }

      return answer;
    } catch (cause) {
      refused.add('${cause.runtimeType} ${request.method} ${request.url.path}');
      rethrow;
    } finally {
      under--;
    }
  }
}

final _broke = <String>[];
final _frames = <ui.FrameTiming>[];
final _hand = LiveWidgetController(WidgetsBinding.instance);

void main() => http.runWithClient(() {
  premier.main();
  final (own, last) = (FlutterError.onError, ui.PlatformDispatcher.instance.onError);
  FlutterError.onError = (details) {
    _broke.add(details.exceptionAsString().split('\n').take(4).join(' / '));
    own?.call(details);
  };
  ui.PlatformDispatcher.instance.onError = (cause, trace) {
    _broke.add('$cause'.split('\n').first);

    return last?.call(cause, trace) ?? true;
  };
  WidgetsBinding.instance.addTimingsCallback(_frames.addAll);
  unawaited(_follow());
}, _Way.new);

/// Does what is said, one thing after another, until nothing more is.
Future<void> _follow() async {
  final outside = IOClient();
  var came = <String, Object?>{'did': 'start'};
  await _settle();
  while (true) {
    final http.Response said;
    try {
      said = await outside.post(Uri.parse(_outside), body: jsonEncode({...came, ..._standing()}));
    } on Exception {
      await Future<void>.delayed(const Duration(seconds: 1));
      continue;
    }
    final next = jsonDecode(said.body) as Map<String, dynamic>;
    if (next['do'] == 'end') return;
    _broke.clear();
    _frames.clear();
    _Way.refused.clear();
    try {
      came = {'did': next['do'], ...await _do(next)};
    } on Object catch (cause) {
      came = {'did': next['do'], 'cannot': '$cause'.split('\n').first};
    }
  }
}

Future<Map<String, Object?>> _do(Map<String, dynamic> next) async {
  switch (next['do']) {
    case 'go':
      final scope = _hand.widget<ReadingScope>(find.byType(ReadingScope));
      final way = followNotice(
        scope.auth.navigatorKey.currentContext!,
        {'deep_link': next['to']},
        auth: scope.auth,
        filters: scope.filters,
      );
      if (way == null) return {'cannot': 'the app has no page there'};
      unawaited(way());
    case 'place':
      await _press(find.byType(PlaceKey).at(next['at'] as int));
    case 'press':
      await _press(_named(next));
    case 'write':
      final field = find.byType(EditableText).at(next['at'] as int);
      await _press(field);
      // As the keyboard of the telephone hands it over.
      _hand
          .state<EditableTextState>(field)
          .updateEditingValue(
            TextEditingValue(
              text: '${next['words']}',
              selection: TextSelection.collapsed(offset: '${next['words']}'.length),
            ),
          );
    case 'drag':
      final whole = _hand.getSize(find.byType(MaterialApp));
      await _hand.timedDragFrom(
        Offset(whole.width * ((next['from'] as num?) ?? 0.5), whole.height * 0.7),
        Offset((next['across'] as num?)?.toDouble() ?? 0, -((next['by'] as num?)?.toDouble() ?? 0)),
        const Duration(milliseconds: 420),
      );
    case 'back':
      await _navigator.maybePop();
    case 'home':
      _navigator.popUntil((page) => page.isFirst);
    case 'dress':
      final settings = _hand.widget<ShellScreen>(find.byType(ShellScreen)).settings;
      if (next['language'] case final String language) await settings.setLocale(Locale(language));
      if (next['theme'] case final String theme) {
        await settings.setThemeMode(ThemeMode.values.byName(theme));
      }
    case 'wait':
      await Future<void>.delayed(Duration(milliseconds: next['for'] as int));
  }
  await _settle();

  return {
    if (_broke.isNotEmpty) 'broke': _broke.toSet().toList(),
    if (_Way.refused.isNotEmpty) 'refused': _Way.refused.toSet().toList(),
    'frames': _frames.length,
    'built': _of([for (final one in _frames) one.buildDuration]),
    'drawn': _of([for (final one in _frames) one.rasterDuration]),
  };
}

NavigatorState get _navigator =>
    _hand.widget<ReadingScope>(find.byType(ReadingScope)).auth.navigatorKey.currentState!;

/// The middle one and the longest, in thousandths of a second.
List<int> _of(List<Duration> all) {
  if (all.isEmpty) return const [];
  all.sort();

  return [all[all.length ~/ 2].inMilliseconds, all.last.inMilliseconds];
}

/// What is pressed: by the words on it, or those of a key of the dictionaries, by its key, its hint or its kind.
Finder _named(Map<String, dynamic> next) {
  final strings = Strings(Localizations.localeOf(_navigator.context));
  String say(String words) =>
      RegExp(r'^[a-zA-Z]+\.[\w.]+$').hasMatch(words) ? strings(words) : words;

  final all = switch (next) {
    {'words': final String words} => find.textContaining(say(words)),
    {'key': final String key} => find.byKey(Key(key)),
    {'tip': final String tip} => find.byWidgetPredicate(
      (one) => one is Tooltip && one.message == say(tip),
    ),
    {'kind': final String kind} => find.byWidgetPredicate((one) => '${one.runtimeType}' == kind),
    _ => throw ArgumentError('$next'),
  };

  return next['at'] is int ? all.at(next['at'] as int) : all;
}

Future<void> _press(Finder what) async {
  if (what.evaluate().isEmpty) throw StateError('nothing to press: $what');
  final here = what.hitTestable();
  final one = here.evaluate().isEmpty ? what.last : here.first;
  await _hand.ensureVisible(one);
  await _hand.pump(const Duration(milliseconds: 80));
  await _hand.tap(one, warnIfMissed: false);
}

/// Until every answer has come and nothing has moved for a while. Water that runs for ever is waited for a little.
Future<void> _settle() async {
  final began = DateTime.now();
  for (var still = 0; still < 4;) {
    await Future<void>.delayed(const Duration(milliseconds: 100));
    final since = DateTime.now().difference(began);
    if (since > const Duration(seconds: 15)) return;
    final moves = WidgetsBinding.instance.hasScheduledFrame && since < const Duration(seconds: 6);
    still = _Way.under > 0 || moves ? 0 : still + 1;
  }
}

/// How the app stands on this telephone.
Map<String, Object?> _standing() {
  final view = ui.PlatformDispatcher.instance.views.first;
  final ratio = view.devicePixelRatio;
  final top = find.byType(Navigator).evaluate().firstOrNull;

  return {
    'size':
        '${(view.physicalSize.width / ratio).round()}×${(view.physicalSize.height / ratio).round()}',
    'ratio': ratio,
    'above': (view.viewPadding.top / ratio).round(),
    'below': (view.viewPadding.bottom / ratio).round(),
    'keyboard': (view.viewInsets.bottom / ratio).round(),
    'letters': ui.PlatformDispatcher.instance.textScaleFactor,
    if (top != null) 'dark': Theme.of(top).brightness == Brightness.dark,
    'words': find.byType(Text).hitTestable().evaluate().length,
  };
}
