/// How the board, its questions and the requests for a yes are said and coloured, and the small parts their
/// pages share. The rules are the web's (`resources/js/lib/strategy/board.js`).
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal, MoneyFormat;
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/duties.dart' as duties;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/project.dart' show amountSaid;
import '../parts/said.dart';

const mayPrepare = 'strategy.prepare';
const severities = ['critical', 'high', 'medium', 'low'];
const decisionStates = [
  'open',
  'draft',
  'under_review',
  'awaiting_approval',
  'approved',
  'rejected',
  'deferred',
  'in_progress',
  'closed',
  'reopened',
  'outcome_measured',
];

/// The steps of a question on its way. One that is open, put off or opened again stands at none of them.
const life = [
  'draft',
  'under_review',
  'awaiting_approval',
  'approved',
  'in_progress',
  'closed',
  'outcome_measured',
];

const _signals = <String, Map<String, Signal>>{
  'decision': {
    'open': Signal.warning,
    'under_review': Signal.info,
    'awaiting_approval': Signal.info,
    'approved': Signal.positive,
    'rejected': Signal.warning,
    'in_progress': Signal.info,
    'reopened': Signal.warning,
  },
  'session': {'asked': Signal.info, 'sitting': Signal.info, 'failed': Signal.danger},
  'request': {'pending': Signal.info, 'approved': Signal.positive, 'rejected': Signal.warning},
  'version': {
    'waiting': Signal.info,
    'approved': Signal.positive,
    'refused': Signal.warning,
    'void': Signal.warning,
  },
  'outcome': {'as_expected': Signal.positive, 'better': Signal.positive, 'worse': Signal.warning},
  'lesson': {'proposed': Signal.info, 'approved': Signal.positive},
  'calibration': {'suggested': Signal.info, 'in_force': Signal.warning},
  'mark': {'useful': Signal.positive, 'wrong': Signal.warning},
};

/// A state as a chip, said by the server ([words]) or by its code. [of] is what it is a state of.
Widget stateChip(String of, Object? state, String words) =>
    StateChip(words, _signals[of]![state] ?? Signal.none);

/// Where a meeting can stand, in the order it goes through them.
const sessionStates = ['asked', 'sitting', 'heard', 'failed'];

bool isUnderWay(Json session) => const {'asked', 'sitting'}.contains(session['state']);

/// While the board sits or somebody is asked, nothing is written on it.
bool mayBeWritten(Json decision) =>
    const {'open', 'draft', 'under_review', 'reopened'}.contains(decision['state']) &&
    !rowsOf(decision['sessions']).any(isUnderWay);

/// Where a question stands on its way, or null where it is on none of the steps.
({int at, bool isStopped})? placeInLife(Json decision) => switch (decision['state']) {
  'rejected' => (at: life.indexOf('awaiting_approval'), isStopped: true),
  'closed' when decision['began_on'] == null => null,
  final Object? state when life.contains(state) => (at: life.indexOf('$state'), isStopped: false),
  _ => null,
};

/// The options of a version that somebody wrote. Leaving things as they are is always there besides.
List<Json> writtenOptions(Json version) => [
  for (final one in rowsOf(version['options']))
    if (one['is_nothing'] != true) one,
];

/// What the server calls the option nobody writes, in either language it writes a question in.
const _leftAsTheyAre = {'Leave things as they are', 'إبقاء الأمور كما هي'};

/// An answer of the board in which that option has its name in the words of the reader, unless somebody
/// gave it another.
Json saidToTheReader(Json answer, String name) {
  Object? of(Object? value) => switch (value) {
    List<Object?>() => [for (final one in value) of(one)],
    Map<String, dynamic>() => {
      for (final MapEntry(:key, value: held) in value.entries) key: of(held),
      if (value['key'] == 'nothing' && _leftAsTheyAre.contains(value['name'])) 'name': name,
    },
    _ => value,
  };

  return of(answer)! as Json;
}

String? optionName(Json version, Object? key) =>
    rowsOf(version['options']).where((one) => one['key'] == key).firstOrNull?['name'] as String?;

/// Weights as shares of a hundred, in the order they came.
Map<String, num?> sharesOf(Object? weights) {
  final all = {
    for (final MapEntry(:key, :value) in mapOf(weights).entries) key: shareOf(value) ?? 0,
  };
  final sum = all.values.fold<num>(0, (sum, one) => sum + one);

  return {
    for (final MapEntry(:key, :value) in all.entries) key: sum == 0 ? null : value / sum * 100,
  };
}

/// The words of these pages, with the days, names and figures in them written for their reader.
class BoardWords {
  BoardWords(BuildContext context) : strings = Strings.of(context);

  final Strings strings;

  late final Formats formats = Formats(strings.locale.languageCode);

  String call(String key, [Json? args]) => strings('strategy.board.$key', args);

  String counted(String key, Object? count, [Json? args]) =>
      strings.plural('strategy.board.$key', shareOf(count)?.toInt() ?? 0, args);

  String get notKnown => strings('strategy.parts.notKnown');

  /// A sentence of the server, `{text, text_ar}`.
  String? said(Object? words) => sentenceOf(strings, words);

  /// A name the server sends as a sentence or as `{en, ar}`.
  String named(Object? words) => said(words) ?? duties.saidOf(strings, words) ?? '';

  /// What somebody wrote as the name of a question.
  String title(Object? decision) => named(mapOf(decision)['title']);

  /// What stands in both languages, in the reader's. Null where it is in neither.
  String? either(Object? english, Object? arabic) => inLanguage(strings, english, arabic);

  /// The name of a person, held together in a sentence, or null where there is none.
  String? person(Object? who) => switch (mapOrNull(who)?['name']) {
    final String name when name.isNotEmpty => isolated(name),
    _ => null,
  };

  String count(Object? number) => switch (shareOf(number)) {
    final value? => isolated(formats.count(value)),
    null => notKnown,
  };

  String? day(Object? at) => at is String ? formats.date(at) : null;

  String? moment(Object? at) => at is String ? formats.dateTime(at) : null;

  /// From one day to another as a name, for a sentence that brings its own preposition.
  String? days(Object? from, Object? to) => from == null && to == null
      ? null
      : daysNamed(strings, {'start': from ?? to, 'end': to ?? from});

  /// Short facts of one kind side by side, as sentences.
  String line(Iterable<String?> all) => [
    for (final one in all)
      if (one != null && one.isNotEmpty) one,
  ].join('. ').replaceAll('.. ', '. ');

  String list(Iterable<String?> all) => formats.list([...all.nonNulls]);

  static int _places(Object? value) =>
      placesOf('$value'.contains('.') ? '$value'.replaceFirst(RegExp(r'0+$'), '') : value);

  /// A share as it was sent, without places it does not have: `5%`, `−12%` where it is [signed].
  String? percent(Object? value, {bool signed = false, int most = 2}) => switch (Decimal.tryParse(
    value,
  )) {
    final number? => isolated(
      '${const MoneyFormat().format(number, decimals: math.min(_places(value), most), signed: signed)}%',
    ),
    null => null,
  };

  /// A figure somebody is judged by: money with its currency, else a number with its unit. Null where
  /// there is none.
  String? amount(Object? value, Json measure) {
    if (measure['currency'] case final String currency) return amountSaid(strings, value, currency);
    final number = Decimal.tryParse(value);

    return number == null
        ? null
        : isolated(
            [
              const MoneyFormat().format(number, decimals: _places(value)),
              if (measure['unit'] case final String unit when unit.isNotEmpty) unit,
            ].join(' '),
          );
  }

  /// What something is judged by, in one sentence.
  String judged(Json measure) =>
      this(measure['higher_is_better'] == false ? 'version.atMost' : 'version.atLeast', {
        'what': isolated(named(measure['name'])),
        'amount': amount(measure['expected'], measure) ?? notKnown,
        'days': days(measure['from'], measure['to']) ?? '',
      });

  /// What was read of a figure: its amount, or why there is none.
  String read(Json reading, Json measure) =>
      amount(reading['value'], measure) ?? said(reading['why_none']) ?? notKnown;

  /// How sure somebody is of what was written.
  String basis(Object? code) => strings('strategy.parts.project.bases.$code');
}

/// Labels with what they say. One that says nothing is left out, a [note] stands under what it is about.
class BoardFacts extends StatelessWidget {
  const BoardFacts(this.facts, {super.key});

  final List<({String label, String? value, String? note})> facts;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final fact in facts)
        if (fact.value case final value? when value.isNotEmpty) ...[
          FactRow(fact.label, value: value),
          if (fact.note case final words? when words.isNotEmpty)
            ProseText(words, style: Theme.of(context).textTheme.bodySmall),
        ],
    ],
  );
}

({String label, String? value, String? note}) fact(String label, String? value, [String? note]) =>
    (label: label, value: value, note: note);

/// Parts of a page under one another, as far apart as the parts of the frame.
class BoardParts extends StatelessWidget {
  const BoardParts(this.parts, {super.key, this.spacing = 14});

  final List<Widget> parts;
  final double spacing;

  @override
  Widget build(BuildContext context) =>
      Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: spacing, children: parts);
}

/// One region of a record under its name.
class BoardCard extends StatelessWidget {
  const BoardCard({super.key, required this.title, this.note, required this.children});

  final String title;
  final String? note;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) =>
      SectionCard(title: title, subtitle: note, child: BoardParts(children, spacing: 10));
}

/// Quiet words about what stands above them.
class BoardNote extends StatelessWidget {
  const BoardNote(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}
