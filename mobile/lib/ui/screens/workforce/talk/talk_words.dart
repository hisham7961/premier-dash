/// What the pages of messages and meetings make of the answers of the server: the record of a meeting in the order
/// it came, the records something points to, and what came out of work that was asked for.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' as kit show Choice;
import '../../../kit/kit.dart' show LookOf, Space;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart' show Choice, Finder;
import '../../legal/compliance_form.dart' show MomentField;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../work/work_words.dart' show Tap;

String talkSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.talk.$key', args);

/// What only this app says about it.
String talkPhone(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.phone.talk.$key', args);

/// What is heard of whoever speaks with an employee, and that the platform has no voice to answer with.
String heardHere(Strings strings, {bool hears = false, bool readsOut = false}) =>
    '${talkSay(strings, hears ? 'heard.dictated' : 'heard.typed')} '
    '${talkSay(strings, readsOut ? 'heard.readOut' : 'heard.silent')}';

/// The kinds a person writes, and those of an answer.
const messageKinds = [
  'note',
  'request',
  'evidence',
  'clarification',
  'review',
  'escalation',
  'handover',
];
const answerKinds = ['answer', 'clarification', 'evidence', 'note', 'request', 'escalation'];
const pointKinds = ['said', 'question', 'evidence', 'option', 'disagreement', 'decision', 'action'];

/// One press sent twice, or once more after the connection broke, is one of it.
String keyOfAPress() =>
    'phone-${DateTime.now().microsecondsSinceEpoch.toRadixString(36)}-${Random().nextInt(1 << 32).toRadixString(36)}';

bool isAnEmployee(Object? id) => '${id ?? ''}'.startsWith('d');

/// `u7` and `d12` as the numbers they stand for.
int numberOf(Object? id) => int.parse('$id'.substring(1));

/// The beginning of what somebody wrote, cut at a word.
String beginningOf(String words, [int most = 160]) {
  final line = words.trim().replaceAll(RegExp(r'\s+'), ' ');
  if (line.length <= most) return line;
  final cut = line.substring(0, most);
  final space = cut.lastIndexOf(' ');

  return '${cut.substring(0, space > 20 ? space : most).trim()}…';
}

// ─── What is asked for ───

/// A day and an hour by the clock of the office, kept as `2026-12-28T10:00`.
FormAsk momentAsk(String name, String label, {bool required = false, String? hint}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => MomentField(
    label: label,
    value: value as String?,
    onChanged: onChanged,
    required: required,
    hint: hint,
    error: error,
  ),
  required: required,
);

/// What something is, out of a few that all stand in sight: the questions beneath follow from it.
FormAsk kindAsk(String name, String label, List<(String, String)> kinds) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => Builder(
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(label, style: context.type.labelLarge?.copyWith(color: context.shades.text2)),
        Wrap(
          spacing: Space.two,
          runSpacing: Space.one,
          children: [
            for (final (key, words) in kinds)
              Semantics(
                inMutuallyExclusiveGroup: true,
                child: kit.Choice(words, isOn: key == value, onChange: (_) => onChanged(key)),
              ),
          ],
        ),
      ],
    ),
  ),
  required: true,
);

/// What [momentAsk] keeps, as the instant it is, and back.
String? instantOf(PlaceClock clock, Object? moment) =>
    moment is String && moment.isNotEmpty ? clock.instantOf(moment).toIso8601String() : null;
String? momentHeld(PlaceClock clock, Object? instant) =>
    switch (DateTime.tryParse('${instant ?? ''}')) {
      null => null,
      final at => clock.there(at).toIso8601String().substring(0, 16),
    };

/// Finds what can be pointed to, each named by its kind.
Finder recordsBy(Strings strings, TalkRepository talk, {bool results = true}) =>
    (words) async => [
      for (final (kind, id, title) in await talk.records(words, results: results))
        ('$kind:$id', '${talkSay(strings, 'refs.$kind')}: ${isolated(title)}', null),
    ];

/// `result:9` as `{kind, id}`.
Json? pointed(Object? value) {
  final named = switch (value) {
    final Choice chosen => chosen.$1,
    _ => '${value ?? ''}',
  }.split(':');

  return named.length == 2 && int.tryParse(named[1]) != null
      ? {'kind': named[0], 'id': int.parse(named[1])}
      : null;
}

List<Json> pointedAt(Object? chosen) => [
  for (final one in chosen as List<Choice>? ?? const []) ?pointed(one),
];

// ─── The minutes ───

const _parts = [
  'said',
  'evidence',
  'questions',
  'options',
  'disagreements',
  'decisions',
  'actions',
];

/// Somebody laid it before the meeting. A record that lay there when it was called has nobody who said it.
bool _isAPoint(Json one) => one['id'] != null && one.containsKey('by');

Iterable<Json> _everyPoint(Json minutes) => [
  for (final part in _parts) ...rowsOf(minutes[part]).where(_isAPoint),
];

Set<Object?> _there(Json minutes) => {for (final one in _everyPoint(minutes)) one['id']};

/// What was said in answer to one point, in the order it came.
List<Json> answersTo(Json minutes, Object? id) => id == null
    ? const []
    : ([
        for (final one in _everyPoint(minutes))
          if (one['answers'] == id) one,
      ]..sort((one, other) => (one['id'] as int).compareTo(other['id'] as int)));

/// What was said and what the AI employees found, in the order it came: an employee's part stands at the hour of its
/// result, and what answers another point stands beneath that one.
List<({String kind, String at, Json one})> recordOf(Json minutes) {
  final there = _there(minutes);
  final all = [
    for (final kind in const ['said', 'evidence'])
      for (final one in rowsOf(minutes[kind]))
        if (_isAPoint(one) && !there.contains(one['answers']))
          (kind: kind, at: '${one['at']}', one: one),
    for (final one in rowsOf(minutes['employees']))
      if (mapOrNull(one['gave']) case final gave?)
        (kind: 'found', at: '${gave['as_of']}', one: one),
  ];
  final inOrder = all.indexed.toList()
    ..sort((one, other) {
      final byHour = one.$2.at.compareTo(other.$2.at);

      return byHour == 0 ? one.$1.compareTo(other.$1) : byHour;
    });

  return [for (final (_, one) in inOrder) one];
}

/// One list of the minutes without what stands beneath another point already.
List<Json> onTheirOwn(Json minutes, String name) {
  final there = _there(minutes);

  return [
    for (final one in rowsOf(minutes[name]))
      if (one['answers'] == null || !there.contains(one['answers'])) one,
  ];
}

/// What was laid before it when it was called: records, and nobody's words.
List<Json> papersOf(Json minutes) => [
  for (final one in rowsOf(minutes['evidence']))
    if (!one.containsKey('by')) one,
];

// ─── How it looks ───

/// The records something points to, each by its name for whoever may open it, and how many are withheld.
class RefLines extends StatelessWidget {
  const RefLines(this.refs, {super.key, required this.tap});

  final Object? refs;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = rowsOf(refs);
    final named = [
      for (final one in all)
        if (one['kind'] != 'withheld') one,
    ];
    if (all.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in named)
          LinkText(
            '${talkSay(strings, 'refs.${one['kind']}')}: ${isolated('${one['title'] ?? talkSay(strings, 'refs.numbered', {'n': one['id']})}')}',
            onTap: tap(one['to'] as String?),
          ),
        if (all.length > named.length)
          QuietLine(strings.plural('workforce.talk.refs.withheld', all.length - named.length)),
      ],
    );
  }
}

/// What came out of work that was asked for: the lines of its result, what they rest on and what stayed not known.
/// Without a result it says how the work stands, and never that there is one.
class CameOut extends StatelessWidget {
  const CameOut(this.came, {super.key, this.order, required this.tap, this.isOfSeveral = false});

  /// `came_out` or `gave`, or null while nothing counts yet.
  final Json? came;

  /// The work it belongs to: `{stage, to, why}`.
  final Json? order;
  final Tap tap;

  /// Where the results of several works stand under one another, each says its first line and folds the rest.
  final bool isOfSeveral;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => talkSay(strings, 'came.$key');
    final came = this.came;
    if (came == null) {
      final open = tap(order?['to'] as String?);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (order != null)
            StateMark(StateOf.order, order!['stage'], why: sentence(order!['why'])),
          if (open != null) LinkLine(t('openWork'), open),
        ],
      );
    }
    if (came['withheld'] == true) return QuietLine(t('withheld'));
    final (sources, unknown) = (_many(came['sources']), _many(came['unknown']));
    // Two figures that say the same say it once.
    final lines = {for (final one in rowsOf(came['lines'])) ?saidOf(strings, one)};
    final open = tap(came['to'] as String?);

    return FirstFew(
      count: lines.length,
      most: isOfSeveral ? 1 : 4,
      builder: (context, shown, more) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          for (final (at, line) in lines.take(shown).indexed)
            ProseText(
              line,
              style: context.type.bodyMedium?.copyWith(
                color: at == 0 ? context.shades.text : context.shades.text2,
              ),
            ),
          ...more,
          for (final line in [
            [
              sources > 0 ? strings.plural('workforce.talk.came.sources', sources) : t('noSources'),
              if (came['as_of'] != null)
                amidLine(
                  strings('workforce.parts.when.asOf', {'when': momentOf(context, came['as_of'])}),
                ),
            ].join(strings.isArabic ? '، ' : ', '),
            if (unknown > 0) strings.plural('workforce.talk.came.unknown', unknown),
          ])
            QuietLine(line),
          if (open != null) LinkLine(t('open'), open),
        ],
      ),
    );
  }

  static int _many(Object? count) => (count as num? ?? 0).toInt();
}

/// A sentence of these answers, `{en, ar}`, as the states of the center read one.
Json? sentence(Object? said) => switch (mapOrNull(said)) {
  null => null,
  final words => {'text': words['en'] ?? words['text'], 'text_ar': words['ar'] ?? words['text_ar']},
};

/// The hour of something on a day that is named beside it.
String hourOf(BuildContext context, Object? at) => isolated(formatsOf(context).time(at as String?));
