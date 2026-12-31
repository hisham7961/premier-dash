/// How the quality of an office is written: the mark of each word the server says, and what a measure comes to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/moments.dart' show dayOf;
import '../parts/said_mark.dart';

String qualitySay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.quality.$key', args);

/// `{code, en, ar}` in the reader's language, or null.
String? saidIn(Strings strings, Object? word) =>
    word is Map ? inLanguage(strings, word['en'], word['ar']) : null;

const _pending = Signs.clock;
const _check = Signs.check;
const _close = Signs.close;
const _alert = Signs.alert;
const _again = Signs.sync;
const _note = Signs.book;
const _free = Signs.circle;
const _unknown = Signs.remove;

const _marks = <String, Map<String, (Signal, IconData)>>{
  'review': {
    'waiting': (Signal.warning, _pending),
    'given': (Signal.positive, _check),
    'withdrawn': (Signal.none, _close),
  },
  'verdict': {
    'accepted': (Signal.positive, _check),
    'returned': (Signal.warning, _again),
    'refused': (Signal.danger, _close),
    'cannot_say': (Signal.none, _unknown),
    'this_one_holds': (Signal.positive, _check),
    'the_other_holds': (Signal.danger, _close),
    'both_stand': (Signal.warning, _alert),
    'came_true': (Signal.positive, _check),
    'partly': (Signal.warning, _alert),
    'did_not': (Signal.danger, _close),
  },
  'check': {
    'passed': (Signal.positive, _check),
    'noted': (Signal.info, _note),
    'failed': (Signal.danger, _alert),
    'not_applicable': (Signal.none, _free),
  },
  'severity': {
    'note': (Signal.none, _note),
    'minor': (Signal.info, _note),
    'material': (Signal.warning, _alert),
    'critical': (Signal.danger, _alert),
  },
  'measure': {
    'verified': (Signal.positive, _check),
    'sampled': (Signal.info, Signs.checked),
    'self': (Signal.none, _free),
    'pending': (Signal.warning, _pending),
    'unavailable': (Signal.none, _unknown),
  },
  'fit': {
    'good_enough': (Signal.positive, _check),
    'not_good_enough': (Signal.danger, _close),
    'cannot_say': (Signal.none, _unknown),
  },
  'advice': {
    'train': (Signal.info, _note),
    'specialise': (Signal.info, Signs.tune),
    'join': (Signal.none, _again),
    'move_work': (Signal.warning, _again),
    'hold': (Signal.danger, Signs.pause),
    'retire': (Signal.none, Signs.power),
    'share': (Signal.none, _free),
  },
};

/// A word of the server with its mark: `SaidMark(word)` of a verdict, a check, a measure …
SaidMark saidMark(Strings strings, String of, Object? word) {
  final (signal, icon) = _marks[of]![mapOrNull(word)?['code']] ?? (Signal.none, _unknown);

  return SaidMark(saidIn(strings, word) ?? strings('strategy.parts.notKnown'), signal, icon);
}

/// The same word as a row of the kit takes it.
NewsMark markedIn(Strings strings, String of, Object? word) => NewsMark(
  saidIn(strings, word) ?? strings('strategy.parts.notKnown'),
  news: switch (_marks[of]![mapOrNull(word)?['code']]?.$1) {
    Signal.danger => News.critical,
    Signal.warning => News.watch,
    Signal.positive => News.good,
    _ => News.calm,
  },
);

/// Its sign alone, for a press that bears the word itself.
IconData signIn(String of, Object? word) =>
    (_marks[of]![mapOrNull(word)?['code']] ?? (Signal.none, _unknown)).$2;

/// The hue of what a verdict means for the result. None where nothing was decided.
HueStep Function(Spectrum hues)? hueOfVerdict(Object? verdict) =>
    switch (_marks['verdict']![mapOrNull(verdict)?['code']]?.$1) {
      Signal.positive => (hues) => hues.teal,
      Signal.warning => (hues) => hues.amber,
      Signal.danger => (hues) => hues.coral,
      _ => null,
    };

/// `90.0` as `90%`, and `92.5` as `92.5%`; null where there is none.
String? shareSaid(BuildContext context, Object? share) {
  final value = Decimal.tryParse(share);
  if (value == null) return null;
  final isWhole = (double.tryParse('$share') ?? 0) % 1 == 0;

  return isolated('${formatsOf(context).decimal(value, places: isWhole ? 0 : 1)}%');
}

/// `18 of 20`, or null where nothing was counted.
String? countsSaid(BuildContext context, Json measure) {
  final (of, all) = (measure['numerator'], measure['denominator']);

  return of == null || all is! num || all <= 0
      ? null
      : qualitySay(Strings.of(context), 'of', {
          'n': countOf(context, of),
          'all': countOf(context, all),
        });
}

/// What a measure comes to: its share, or its counts where too little was counted for one, or null where
/// nothing was.
String? measuredSaid(BuildContext context, Json measure) =>
    shareSaid(context, measure['share']) ?? countsSaid(context, measure);

/// The goal of a measure as a plain percent.
String goalSaid(BuildContext context, Object? target) => shareSaid(context, target) ?? '';

/// `{name, name_ar}` and `{how, how_ar}` of a check or a measure.
String namedIn(Strings strings, Json one) => inLanguage(strings, one['name'], one['name_ar']) ?? '';
String? howIn(Strings strings, Json one) => inLanguage(strings, one['how'], one['how_ar']);

/// `24 Sep – 22 Dec`: each day apart, so that the first is read first in both directions.
String daysSaid(BuildContext context, Object? from, Object? until) =>
    '${dayOf(context, from)} – ${dayOf(context, until)}';

/// Below how many results no share is given, where that is so for one of these measures. It is said once above
/// them all.
String fewerSaid(Strings strings, Iterable<Json> measures) {
  final few = measures
      .where((one) => one['share'] == null)
      .where(
        (one) => (one['denominator'] as num? ?? 0) > 0 && (one['least_sample'] as num? ?? 0) > 0,
      )
      .firstOrNull;

  return few == null
      ? ''
      : ' ${qualitySay(strings, 'performance.fewer', {'n': isolated('${few['least_sample']}')})}';
}

/// What its reader may not open is not counted for them, and that is said beside what is.
String leftOutSaid(Strings strings, Object? many, String words) =>
    many is int && many > 0 ? ' ${strings.plural('workforce.quality.$words', many)}' : '';
