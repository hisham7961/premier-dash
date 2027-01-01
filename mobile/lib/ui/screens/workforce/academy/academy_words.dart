/// What the pages of the academy have in common. Every state comes from the server with its word; what is added
/// here is a shape. Who passed, what counts of it and what may be done are never worked out on the phone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Caution, Choice;
import '../../../widgets/primitives.dart';
import '../../legal/form_asks.dart' show Choice;
import '../../legal/law_pieces.dart' show IfAny;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/moments.dart' show dayOf;
import '../parts/said_mark.dart' show SaidMark;
import '../studio/step_asks.dart' show ownWords;
import 'academy_drawings.dart' show NamesHeld;

export '../memory/memory_words.dart' show WarnLine, anywhere;
export '../studio/step_asks.dart' show ownWords;

/// Follows an address to its page, or null where the reader has none there.
typedef Tap = VoidCallback? Function(String? link);

/// A sentence of `workforce.academy`.
String academySay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.academy.$key', args);

String academyMany(Strings strings, String key, num count) =>
    strings.plural('workforce.academy.$key', count.toInt());

/// `{en, ar}` in the language of the reader.
String? wordOf(Strings strings, Object? said) =>
    inLanguage(strings, mapOf(said)['en'], mapOf(said)['ar']);

/// `{key, name: {en, ar}}`, as a skill, a role and a right are named.
String namedWord(Strings strings, Object? one) => wordOf(strings, mapOf(one)['name']) ?? '';

int countIn(Object? raw) => raw is num ? raw.toInt() : 0;

const _check = Signs.check;
const _close = Signs.close;
const _alert = Signs.alert;
const _pending = Signs.clock;
const _free = Signs.circle;
const _read = Signs.checked;
const _unknown = Signs.help;

const _marks = <String, Map<String, (Signal, IconData)>>{
  'verdict': {
    'passed': (Signal.positive, _check),
    'passed_in_part': (Signal.warning, Signs.tune),
    'not_passed': (Signal.danger, _close),
    'asked': (Signal.none, _pending),
    'running': (Signal.info, Signs.sync),
    // What was not run did neither pass nor fail.
    'not_run': (Signal.none, _unknown),
    'some_were_right': (Signal.positive, _check),
    'some_were_not_right': (Signal.warning, _alert),
  },
  'answer': {
    'right': (Signal.positive, _check),
    'wrong': (Signal.danger, _close),
    'not_run': (Signal.none, _unknown),
  },
  'state': {
    'draft': (Signal.none, _free),
    'read': (Signal.info, _read),
    'approved': (Signal.positive, _check),
    'coming': (Signal.none, _pending),
    'ran_out': (Signal.warning, _alert),
    'ended': (Signal.none, _close),
  },
  'feedback': {
    'open': (Signal.warning, _pending),
    'accepted': (Signal.positive, _check),
    'rejected': (Signal.none, _close),
  },
  'said': {
    'useful': (Signal.positive, _check),
    'not_useful': (Signal.warning, _free),
    'wrong': (Signal.danger, _close),
    'incomplete': (Signal.warning, _alert),
  },
  'lesson': {
    'draft': (Signal.none, _free),
    'reviewed': (Signal.info, _read),
    'proposed': (Signal.warning, _pending),
    'adopted': (Signal.positive, _check),
    'refused': (Signal.danger, _close),
    'ended': (Signal.none, _close),
  },
};

/// A state `{key, en, ar}` of the server, by its word and a shape.
SaidMark markFor(Strings strings, String of, Object? said) {
  final (signal, icon) = _marks[of]![mapOf(said)['key']] ?? (Signal.none, _unknown);

  return SaidMark(wordOf(strings, said) ?? '', signal, icon);
}

IconData signOfVerdict(String verdict) => _marks['said']![verdict]!.$2;

/// The same on the kit: the word, and a shape and a hue only where it is news.
NewsMark newsMark(Strings strings, String of, Object? said) {
  final signal = _marks[of]![mapOf(said)['key']]?.$1;

  return NewsMark(
    wordOf(strings, said) ?? '',
    news: switch (signal) {
      Signal.danger => News.critical,
      Signal.warning => News.watch,
      Signal.positive => News.good,
      _ => News.calm,
    },
  );
}

/// A sentence beside what leads: quiet, and with its figures in their own direction.
class Quiet extends StatelessWidget {
  const Quiet(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: context.type.bodyMedium?.copyWith(color: context.shades.text2));
}

/// What is wrong with an answer, under the question it is about.
class Refused extends StatelessWidget {
  const Refused(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => Text(
    words,
    style: context.type.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error),
  );
}

/// A way on under words: its first letter stands where theirs does, and the hand has the whole of its room.
class WayOn extends StatelessWidget {
  const WayOn(this.words, this.open, {super.key});

  final String words;
  final VoidCallback open;

  @override
  Widget build(BuildContext context) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: WordLink.on(words, onPressed: open),
  );
}

bool isUnderWay(Object? trial) =>
    const {'asked', 'running'}.contains(mapOf(mapOf(trial)['state'])['key']);

/// For whom a paper, an exercise or a curriculum is, in words.
String forWhom(Strings strings, Json one) {
  final its = mapOf(one['for']);

  return switch (its) {
    {'department': final Map<dynamic, dynamic> department} => isolated(
      ownWords(strings, department) ?? '',
    ),
    {'role': final Map<dynamic, dynamic> role} => namedWord(strings, role),
    {'employee': final Map<dynamic, dynamic> employee} => isolated(
      ownWords(strings, employee) ?? '',
    ),
    _ => academySay(strings, 'everybody'),
  };
}

/// For whom something is, its version, and what is to be known about its approval: the lines under its name.
List<String> aboutOwn(Strings strings, Json one, [List<String?> says = const []]) => [
  together(strings, [
    ...says,
    forWhom(strings, one),
    academySay(strings, 'version', {'n': one['version']}),
  ]),
  if (one['by_one_person'] == true) academySay(strings, 'onePerson'),
  if (one['waits_for_another'] == true) academySay(strings, 'anotherApproves'),
  if (one['ended_why'] case final String why)
    why == 'replaced' ? academySay(strings, 'replaced') : isolated(why),
];

/// An amount of a lesson without the noughts nobody wrote: `950.500000` in KWD is `950.500 KWD`. The figure keeps
/// its direction, whichever way its unit is read.
String? amountTold(Object? raw, {bool isDifference = false}) {
  final one = mapOrNull(raw);
  if (one == null) return null;
  final unit = '${one['unit'] ?? ''}';
  final [whole, ...rest] = '${one['value']}'.split('.');
  final least = const {'KWD', 'BHD', 'OMR'}.contains(unit)
      ? 3
      : RegExp(r'^[A-Z]{3}$').hasMatch(unit)
      ? 2
      : 0;
  final digits = (rest.firstOrNull ?? '').replaceFirst(RegExp(r'0+$'), '').padRight(least, '0');
  final plain = whole.replaceFirst('-', '');
  final isNought = !'$plain$digits'.contains(RegExp('[1-9]'));
  final sign = whole.startsWith('-') && !isNought
      ? '−'
      : isDifference && !isNought
      ? '+'
      : '';
  final grouped = plain.replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (_) => ',');
  final figure = '$sign$grouped${digits.isEmpty ? '' : '.$digits'}';

  return unit.isEmpty
      ? '$_leftToRight$figure${Formats.popDirectionalIsolate}'
      : '$_leftToRight$figure ${isolated(unit)}${Formats.popDirectionalIsolate}';
}

const _leftToRight = '\u2066';

/// What stands in one place of an answer: in words where the server has them, as it was written otherwise.
String? standsThere(Strings strings, Object? stands, Object? said) =>
    wordOf(strings, said) ?? (stands == null || '$stands'.isEmpty ? null : written('$stands'));

/// Words of the server to choose from.
List<Choice> choicesOf(Strings strings, Object? rows) => [
  for (final one in rowsOf(rows)) ('${one['key']}', wordOf(strings, one) ?? '', null),
];

/// The two languages something of the academy is written in.
List<Choice> languages(Strings strings) => [
  for (final one in const ['ar', 'en']) (one, academySay(strings, 'papers.languages.$one'), null),
];

/// What somebody may do because they passed, and what is missing: the one thing whoever opens the academy asks.
class HoldsNow extends StatelessWidget {
  const HoldsNow({
    super.key,
    required this.may,
    required this.not,
    this.verdict,
    this.says = const [],
  });

  /// Skills `{key, name}` that passed, and those that did not.
  final List<Json> may;
  final List<Json> not;

  /// The verdict of the test this comes from, or null.
  final Object? verdict;

  /// Sentences about it, each on a line of its own.
  final List<String> says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'employee.$key');

    return InHue(
      (hues) => hues.teal,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (verdict != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: newsMark(strings, 'verdict', verdict),
            ),
          for (final (key, skills) in [('may', may), ('not', not)])
            if (key == 'may' || skills.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Quiet(word(key)),
                  if (skills.isEmpty)
                    ProseText(word('nothingYet'), style: context.type.bodyLarge)
                  else
                    NamesHeld([
                      for (final one in skills) namedWord(strings, one),
                    ], isHeld: key == 'may'),
                ],
              ),
          for (final line in says) Quiet(line),
        ],
      ),
    );
  }
}

/// What holds of an employee, as the answer about it says: `GET academy/employees/{id}`.
class HoldsOf extends StatelessWidget {
  const HoldsOf(this.one, {super.key, this.says = const []});

  final Json one;
  final List<String> says;

  @override
  Widget build(BuildContext context) {
    final covers = rowsOf(mapOf(one['holds'])['covers']);
    final passed = {for (final skill in covers) skill['key']};

    return HoldsNow(
      may: covers,
      not: [
        for (final part in rowsOf(one['skills']))
          if (!passed.contains(mapOf(part['skill'])['key'])) mapOf(part['skill']),
      ],
      verdict: mapOf(one['trial'])['verdict'],
      says: says,
    );
  }
}

/// What the office wants an employee to know besides what its role brings: the points, the papers, what comes
/// first, and how far it is with its exercises.
class AddedByOffice extends StatelessWidget {
  const AddedByOffice(this.added, {super.key, required this.tap});

  final List<Json> added;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'employee.$key', args);
    String called(Json one) => isolated(wordOf(strings, one['title']) ?? '');
    final names = {for (final one in added) one['id']: called(one)};

    return RowPanel(
      title: word('added'),
      children: [
        for (final one in added)
          FoldRow(
            name: called(one),
            about: [
              if (one['is_through'] == null) word('noExercises'),
              if ([for (final id in listOf(one['waits_for'])) ?names[id]] case final first
                  when first.isNotEmpty)
                word('first', {'names': together(strings, first)}),
            ].join(' ').ifAny,
            figureText: one['is_through'] == null ? null : '${one['right']} / ${one['of']}',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                if (one['is_through'] != null)
                  Quiet(word('progress', {'right': one['right'], 'of': one['of']})),
                if (rowsOf(one['knows']) case final points when points.isNotEmpty) ...[
                  Quiet(word('knows')),
                  for (final point in points) Point(isolated(wordOf(strings, point) ?? '')),
                ],
                for (final paper in rowsOf(one['papers']))
                  if (tap('/workforce/academy/materials/${paper['id']}') case final open?)
                    WordLink.on(isolated('${paper['title']}'), onPressed: open)
                  else
                    Quiet(isolated('${paper['title']}')),
              ],
            ),
          ),
      ],
    );
  }
}

/// One of several things to be known, behind a mark of its own.
class Point extends StatelessWidget {
  const Point(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.three,
    children: [
      Padding(
        padding: const EdgeInsets.only(top: 9),
        child: Container(
          width: 6,
          height: 6,
          decoration: BoxDecoration(color: InHue.of(context).hue, shape: BoxShape.circle),
        ),
      ),
      Flexible(child: ProseText(words, style: context.type.bodyLarge)),
    ],
  );
}

/// What has to come of an exercise, as the figure it is, and under it how that was worked out: in the order somebody
/// holds it against the books.
class RightAnswer extends StatelessWidget {
  const RightAnswer({
    super.key,
    required this.points,
    required this.reckoning,
    this.asked = const [],
    this.size = FigureSize.head,
  });

  /// `[{what, is, said}]`
  final List<Json> points;

  /// What the skill is asked with: `[{name, is, said}]`.
  final List<Json> asked;
  final String reckoning;
  final FigureSize size;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? there(Json one) => standsThere(strings, one['is'], one['said']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (asked.isNotEmpty)
          Quiet(
            '${academySay(strings, 'exercises.asked')}: ${together(strings, [for (final one in asked) '${wordOf(strings, one['name']) ?? ''} (${there(one) ?? ''})'])}',
          ),
        for (final one in points)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Quiet(wordOf(strings, one['what']) ?? ''),
              if (there(one) case final stands?)
                Text(
                  stands,
                  // A figure is as large as the answer; words are read and not looked at.
                  style: stands.contains(RegExp(r'\d')) && stands.length < 16
                      ? size.style(context)
                      : context.type.titleMedium,
                ),
            ],
          ),
        if (reckoning.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Quiet(academySay(strings, 'employee.reckoning')),
              ProseText(written(reckoning), style: context.type.bodyMedium),
            ],
          ),
      ],
    );
  }
}

/// `In use from 1 December 2026`, for a line of a list.
String? dayLine(BuildContext context, String key, Object? on) =>
    on == null ? null : '${academySay(Strings.of(context), 'papers.$key')} ${dayOf(context, on)}';

/// How many of its sentences read like orders to an AI. They are told to nobody.
Widget? ordersLine(Strings strings, Object? count) =>
    countIn(count) == 0 ? null : WarnLine(academyMany(strings, 'papers.orders', countIn(count)));
