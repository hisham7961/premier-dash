/// What the pages of connected systems share: their words, how their states look, and the forms of a right.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../hub/hub_parts.dart' show codeOf, told;

export '../hub/hub_parts.dart' show codeOf, told;
export 'seen_page.dart';
export 'what_it_asks.dart';

String centerSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.center.$key', args);

/// The name of a provider, a kind of data, a right: `name` and `name_ar`.
String namedOf(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['name'], mapOf(one)['name_ar']) ?? '';

/// An address or a right as a system writes it, alone or within a sentence. In large letters it may break after a point
/// or a low line, and so never in the middle of a word; what it breaks after stays with the letters before it in Arabic.
String inParts(BuildContext context, String code) => MediaQuery.textScalerOf(context).scale(1) > 1.2
    ? code.replaceAllMapped(
        RegExp(r'(?<=[A-Za-z0-9])[._](?=[A-Za-z])'),
        (hit) => '${hit[0]}\u200E\u200B',
      )
    : code;

/// An account that is on its way: described, and not yet switched on.
bool isBegun(Json account) =>
    const {'draft', 'validated', 'authorised', 'tested'}.contains(account['state']);

/// `<key>` and `<key>_ar` of one record.
String? wordOf(Strings strings, Object? one, String key) =>
    inLanguage(strings, mapOf(one)[key], mapOf(one)['${key}_ar']);

const _account = {
  'validated': Signal.info,
  'authorised': Signal.info,
  'tested': Signal.info,
  'needs_authority': Signal.danger,
  'paused': Signal.warning,
};
const _health = {
  'healthy': Signal.positive,
  'degraded': Signal.warning,
  'failing': Signal.danger,
  'halted': Signal.warning,
};
const _coverage = {
  'whole': Signal.positive,
  'holes': Signal.warning,
  'late': Signal.warning,
  'partial': Signal.danger,
};
const _run = {
  'running': Signal.info,
  'whole': Signal.positive,
  'partial': Signal.warning,
  'stopped': Signal.warning,
  'failed': Signal.danger,
};
const _connector = {
  'live_verified': Signal.positive,
  'sandbox_verified': Signal.positive,
  'fixture_tested': Signal.info,
  'degraded': Signal.warning,
};

/// A state in its word, and in its colour where it is not the usual one.
NewsMark stateMark(Strings strings, Object? word, Map<String, Signal> looks) => NewsMark(
  told(strings, word),
  news: switch (looks[codeOf(word)]) {
    Signal.positive => News.good,
    Signal.warning => News.watch,
    Signal.danger => News.critical,
    _ => News.calm,
  },
);

NewsMark coverageMark(Strings strings, Object? word) => stateMark(strings, word, _coverage);

NewsMark runMark(Strings strings, Object? word) => stateMark(strings, word, _run);

Widget healthChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _health[codeOf(word)] ?? Signal.none);

Widget coverageChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _coverage[codeOf(word)] ?? Signal.none);

Widget runChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _run[codeOf(word)] ?? Signal.none);

Widget connectorChip(Strings strings, Json one) => StateChip(
  wordOf(strings, one, 'state_label') ?? '',
  _connector['${one['state']}'] ?? Signal.none,
);

/// Being on is not doing well: only one that is on is judged by its readings, and of every other its state says more.
Widget accountChip(Strings strings, Json one) => one['state'] == 'active' && one['stands'] != null
    ? healthChip(strings, one['stands'])
    : StateChip(
        wordOf(strings, one, 'state_label') ?? '',
        _account['${one['state']}'] ?? Signal.none,
      );

const _sizes = [(1440, 'everyDays'), (60, 'everyHours'), (1, 'everyMinutes')];

/// A rhythm in the largest unit that holds it whole.
String rhythmOf(Strings strings, int minutes) {
  final (size, key) = _sizes.firstWhere((one) => minutes % one.$1 == 0);

  return strings.plural('enterprise.center.reading.$key', minutes ~/ size);
}

/// What can be chosen: those a provider allows, with the usual one and the one it has now among them.
List<int> rhythmsOf(Json offers, int? now) {
  final (least, most) = (idOf(offers['least_minutes']), idOf(offers['most_minutes']));

  return {
    ...const [10, 15, 30, 60, 180, 360, 720, 1440, 10080, 43200],
    least,
    idOf(offers['usual_minutes']),
    ?now,
  }.where((one) => one >= least && one <= most).toList()..sort();
}

FormAsk whyAsk(Strings strings) => FormAsk.words(
  'why',
  centerSay(strings, 'whyLabel'),
  hint: centerSay(strings, 'whyHint'),
  required: true,
  lines: 3,
);

/// What a provider needs beside a name, such as the name of a shop.
List<FormAsk> settingAsks(Strings strings, Json connector) => [
  for (final one in rowsOf(mapOf(connector['connect'])['settings']))
    if (listOf(one['one_of']) case final words when words.isNotEmpty)
      FormAsk.choice(
        '${one['key']}',
        namedOf(strings, one),
        [for (final word in words) ('$word', '$word', null)],
        hint: wordOf(strings, one, 'says'),
        required: one['is_optional'] != true,
      )
    else
      FormAsk.words(
        '${one['key']}',
        namedOf(strings, one),
        hint:
            wordOf(strings, one, 'says') ??
            (one['example'] == null ? null : isolated('${one['example']}')),
        required: one['is_optional'] != true,
      ),
];

Json settingsIn(Json connector, Json answers) => {
  for (final one in rowsOf(mapOf(connector['connect'])['settings']))
    '${one['key']}': '${answers['${one['key']}'] ?? ''}'.trim(),
};

/// What a right consists of. It is typed into a covered box, sent once and never shown again.
List<FormAsk> rightAsks(Strings strings, Json connector) => [
  for (final one in rowsOf(mapOf(connector['connect'])['secrets']))
    FormAsk.own(
      '${one['key']}',
      namedOf(strings, one),
      (value, onChanged, error) => SecretField(
        label: namedOf(strings, one),
        hint: wordOf(strings, one, 'says'),
        error: error,
        onChanged: onChanged,
        hasLines: RegExp('private_key|certificate').hasMatch('${one['key']}'),
      ),
      required: one['is_optional'] != true,
    ),
  FormAsk.day(
    'ends_at',
    centerSay(strings, 'steps.ends'),
    hint: centerSay(strings, 'steps.endsHint'),
  ),
];

Json secretsIn(Json answers) => {
  for (final MapEntry(:key, :value) in answers.entries)
    if (key != 'ends_at' && '${value ?? ''}'.isNotEmpty) key: value,
};

String? endIn(Json answers) =>
    '${answers['ends_at'] ?? ''}'.isEmpty ? null : '${answers['ends_at']}';

/// A key to be typed in, in the clothes of the other fields of its form: its name is never cut.
class SecretField extends StatelessWidget {
  const SecretField({
    super.key,
    required this.label,
    required this.onChanged,
    this.hint,
    this.error,
    this.hasLines = false,
  });

  final String label;
  final String? hint;
  final String? error;
  final ValueChanged<String> onChanged;

  /// A key of several lines cannot stand in a covered box, which has one.
  final bool hasLines;

  @override
  Widget build(BuildContext context) => WordsField(
    label: label,
    onChanged: onChanged,
    hint: hint,
    error: error,
    lines: hasLines ? 5 : 1,
    isSecret: true,
  );
}

/// An act that asks nothing but whether it is meant.
PageAct sureAct(
  String label, {
  String? title,
  String? record,
  String? body,
  bool danger = false,
  Object? about,
  required Future<void> Function() send,
  required String done,
}) => askAct(
  label,
  title: title ?? label,
  record: record,
  body: body,
  danger: danger,
  about: about,
  asks: () async =>
      (_) => const <FormAsk>[],
  send: (_) => send(),
  done: done,
);

/// The days between the first and the last that were read, with those that are missing left open in it. Time runs from left
/// to right in both languages.
class DaysLine extends StatelessWidget {
  const DaysLine(this.coverage, {super.key, this.over});

  final Json coverage;

  /// The span of all the lines it stands among, so that one that begins later or is behind is seen beside them.
  final (int, int)? over;

  static int _at(Object? moment) => DateTime.parse('$moment').millisecondsSinceEpoch;

  /// From the first day of all of them until the answer was given, by how far each says it is behind.
  static (int, int)? spanOf(Iterable<Json> coverages) {
    final lines = [
      for (final one in coverages)
        if (one['from'] != null && one['to'] != null) one,
    ];
    if (lines.isEmpty) return null;

    return (
      lines.map((one) => _at(one['from'])).reduce(math.min),
      lines
          .map(
            (one) =>
                _at(one['to']) + (one['lag_seconds'] == null ? 0 : idOf(one['lag_seconds'])) * 1000,
          )
          .reduce(math.max),
    );
  }

  @override
  Widget build(BuildContext context) {
    if (coverage['from'] == null || coverage['to'] == null) return const SizedBox.shrink();
    final hues = context.hues;
    final holes = [
      for (final hole in rowsOf(coverage['holes'])) (_at(hole['from']), _at(hole['to'])),
    ]..sort((one, other) => one.$1.compareTo(other.$1));
    final (begin, end) = (_at(coverage['from']), _at(coverage['to']));
    final (first, last) = over ?? (begin, end);
    final whole = math.max(1, math.max(last, end) - math.min(first, begin));
    final parts = <(int, _Days)>[];
    // Less than a hundredth is nothing anybody could see.
    if ((begin - first) * 100 > whole) parts.add((begin - first, _Days.before));
    var reached = begin;
    for (final (from, to) in holes) {
      if (from > reached) parts.add((from - reached, _Days.read));
      parts.add((to - from, _Days.missing));
      if (to > reached) reached = to;
    }
    if (reached < end || !parts.any((one) => one.$2 != _Days.before)) {
      parts.add((math.max(1, end - reached), _Days.read));
    }
    if ((last - end) * 100 > whole) parts.add((last - end, _Days.behind));

    // What it shows stands beneath it in words.
    return ExcludeSemantics(
      child: SizedBox(
        height: 10,
        child: Row(
          textDirection: TextDirection.ltr,
          spacing: 2,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (size, days) in parts)
              Expanded(
                // A gap of an hour in two years is still seen.
                flex: (size * 1000 ~/ whole).clamp(days == _Days.missing ? 14 : 1, 1000),
                child: switch (days) {
                  _Days.before => const SizedBox.shrink(),
                  _Days.read => DecoratedBox(decoration: bead(context, hues.teal.hue, corner: 3)),
                  _Days.missing => DecoratedBox(
                    decoration: bead(context, null, corner: 3, edge: hues.amber.hue, width: 1.5),
                  ),
                  _Days.behind => DecoratedBox(decoration: bead(context, null, corner: 3)),
                },
              ),
          ],
        ),
      ),
    );
  }
}

enum _Days { before, read, missing, behind }

/// The days of a gap: one of a day says that day once.
String gapOf(Strings strings, Formats formats, Json hole) {
  final (from, to) = (
    formats.date('${hole['first_day'] ?? hole['from']}'),
    formats.date('${hole['last_day'] ?? hole['to']}'),
  );

  return from == to
      ? centerSay(strings, 'reading.missingDay', {'from': isolated(from)})
      : centerSay(strings, 'reading.missingDays', {'from': isolated(from), 'to': isolated(to)});
}

/// What can be done, each by its word. What the server refused stands under them.
class Ways extends StatefulWidget {
  const Ways(this.acts, {super.key, this.asRows = false});

  final List<PageAct> acts;

  /// Each on a line of its own, where they are the choices of a piece and not beside something else.
  final bool asRows;

  @override
  State<Ways> createState() => _WaysState();
}

class _WaysState extends State<Ways> with Acts {
  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (widget.asRows)
        for (final (nth, one) in widget.acts.indexed)
          EntryRow(
            key: ValueKey('way.$nth'),
            name: one.label,
            goesOn: true,
            onTap: busy ? null : () => _ask(one),
          )
      else
        Wrap(
          spacing: Space.four,
          children: [
            for (final one in widget.acts)
              WordLink(one.label, onPressed: busy ? null : () => _ask(one)),
          ],
        ),
      if (refusals.isNotEmpty) RefusalNote(refusals),
    ],
  );

  Future<void> _ask(PageAct one) => act(() async => one.form!(context));
}
