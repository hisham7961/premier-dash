/// The parts of one procedure: what a version says, what held when, what a version that does not hold yet would change,
/// and how often the one in force is followed.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show DayField, formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import 'keep_parts.dart';
import 'road_of_steps.dart';
import 'step_changes.dart';

final _numbered = RegExp(r'^\s*(?:[\d٠-٩]+\s*[.):-]|[-*•])\s*');

List<String> _linesOf(Object? text) => [
  for (final line in '${text ?? ''}'.split(RegExp(r'\r?\n')))
    if (line.trim().isNotEmpty) line.trim(),
];

/// What a version says that its steps do not say already: many a text is its steps once more with a number before each,
/// and its short form the first of them.
({String? summary, String? text}) besideItsSteps(Json version) {
  final steps = [for (final step in rowsOf(version['steps'])) '${step['text'] ?? ''}'.trim()];
  final lines = _linesOf(version['text']);
  final bare = [for (final line in lines) line.replaceFirst(_numbered, '').trim()];
  final isTheSteps =
      steps.isNotEmpty &&
      bare.length == steps.length &&
      bare.indexed.every((its) => its.$2 == steps[its.$1]);
  final summary = '${version['summary'] ?? ''}'.trim();

  return (
    summary: summary.isEmpty || {...steps, ...lines, ...bare}.contains(summary) ? null : summary,
    text: lines.isEmpty || isTheSteps ? null : '${version['text']}',
  );
}

/// What one version says: in short, then its steps as a road, then its words or the paper that says it.
class WhatItSays extends StatelessWidget {
  const WhatItSays(
    this.version, {
    super.key,
    this.followed = const {},
    this.holds = false,
    this.isSmall = false,
    this.open,
  });

  final Json version;
  final Json followed;
  final bool holds;
  final bool isSmall;

  /// The way to its paper, where this reader has one.
  final VoidCallback? Function(String? link)? open;

  /// A rule is often one sentence, and that one is read before anything else.
  static const _short = 280;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final said = besideItsSteps(version);
    final steps = rowsOf(version['steps']);
    final paper = mapOrNull(version['paper']);
    final isSentence = steps.isEmpty && said.summary == null && (said.text?.length ?? 0) <= _short;
    final large = isSmall ? context.type.titleSmall : FigureSize.head.words(context);
    final way = open?.call(paper?['link'] as String?);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: isSmall ? Space.three : Space.four,
      children: [
        if (version['forgotten_on'] != null)
          ProseText(t('forgotten', {'day': dayIn(strings, version['forgotten_on'])})),
        if (said.summary case final summary?) ProseText(summary, style: large),
        if (steps.isNotEmpty)
          RoadOfSteps(steps, followed: followed, holds: holds, isSmall: isSmall),
        if (said.text case final text?)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              // Each line keeps the direction of its own words.
              for (final line in _linesOf(text))
                ProseText(line, style: isSentence ? large : context.type.bodyLarge),
            ],
          ),
        if (paper != null) ...[
          EntryRow(
            name: paperNamed(strings, paper),
            about: t('paper'),
            goesOn: way != null,
            onTap: way,
          ),
          if (version['paper_has_words'] == false) ProseText(t('paperUnread')),
          if (version['paper_says_otherwise'] == true) ProseText(t('paperReadAnew')),
        ],
      ],
    );
  }
}

/// What held when: each version that was agreed on one line of time, full until today and hatched after it, with who wrote
/// it and why under its row. The others stand with them, without a line. Another day is asked for at the foot.
class WhenItHeld extends StatelessWidget {
  const WhenItHeld(
    this.versions, {
    super.key,
    required this.today,
    required this.on,
    required this.holds,
    required this.shown,
    required this.see,
    required this.open,
  });

  final List<Json> versions;
  final String today;

  /// The day that is shown, and the version that held on it.
  final String on;
  final Object? holds;

  /// The version whose words lead the page: they are not read here again.
  final Object? shown;
  final ValueChanged<String?> see;
  final VoidCallback? Function(String? link) open;

  static const _agreed = {'in_force', 'to_come', 'replaced'};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    double at(Object? day) => DateTime.parse('${day}T00:00:00Z').millisecondsSinceEpoch.toDouble();
    bool isAgreed(Json its) => its['from'] != null && _agreed.contains(its['standing']);
    double endOf(Json its) =>
        its['to'] != null ? at(its['to']) : math.max(at(its['review_on'] ?? today), at(today));
    final agreed = versions.where(isAgreed);
    final now = at(today);
    final first = agreed.map((its) => at(its['from'])).fold(now, math.min);
    final long = math.max(1, agreed.map(endOf).fold(now, math.max) - first);
    double far(double when) => ((when - first) / long).clamp(0, 1);

    return RowPanel(
      title: t('whenHeld'),
      foot: DayField(label: t('onDay'), value: on, onChanged: see),
      children: [
        for (final its in versions)
          FoldRow(
            name: t('version', {'n': '${its['version']}'}),
            about: its['from'] == null
                ? null
                : t('span', {
                    'from': dayIn(strings, its['from']),
                    'to': its['to'] == null ? t('openEnd') : dayIn(strings, its['to']),
                  }),
            state: its['standing'] == 'in_force'
                ? null
                : NewsMark(
                    saidBy(strings, its['standing_title']) ?? '',
                    news: switch (its['standing']) {
                      'refused' => News.critical,
                      'waiting' => News.watch,
                      _ => News.calm,
                    },
                  ),
            beneath: !isAgreed(its)
                ? null
                : Stretches(
                    [
                      if (far(at(its['from'])) < far(math.min(now, endOf(its))))
                        (
                          from: far(at(its['from'])),
                          to: far(math.min(now, endOf(its))),
                          look: StretchLook.whole,
                          hue: (hues) => its['id'] == holds ? hues.teal : hues.mute,
                        ),
                      if (endOf(its) > now)
                        (
                          from: far(math.max(now, at(its['from']))),
                          to: far(endOf(its)),
                          look: StretchLook.hatched,
                          hue: (hues) => hues.teal,
                        ),
                    ],
                    isTime: true,
                    high: on != today && its['id'] == holds ? 20 : 14,
                    marks: [if (on != today && its['id'] == holds) far(at(on))],
                  ),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (its['title'] != null && its['id'] != shown)
                  Text(isolated('${its['title']}'), style: context.type.titleSmall),
                if (its['standing'] == 'in_force' && its['review_on'] != null)
                  Text(t('reviewLine', {'day': dayIn(strings, its['review_on'])})),
                if (its['because'] != null)
                  ProseText(t('becauseLine', {'text': isolated('${its['because']}')})),
                if (its['written_by'] != null)
                  Text(t('writtenBy', {'name': isolated('${its['written_by']}')})),
                if (its['decided_by'] != null)
                  Text(t('decidedBy', {'name': isolated('${its['decided_by']}')})),
                if (its['id'] != shown) WhatItSays(its, isSmall: true, open: open),
              ],
            ),
          ),
      ],
    );
  }
}

/// A version that does not hold yet, held against the one that does: only what would be another.
class ProcedureChanges extends StatelessWidget {
  const ProcedureChanges(
    this.coming,
    this.now, {
    super.key,
    required this.open,
    this.says = const [],
    this.acts = const [],
  });

  final Json coming;
  final Json now;
  final VoidCallback? Function(String? link) open;

  /// Why it is written and with whose help, where no other piece says so.
  final List<String> says;
  final List<PageAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    String of(Json its, String key) => '${its[key] ?? ''}'.trim();
    final (saysNow, saysThen) = (besideItsSteps(now), besideItsSteps(coming));
    final (was, will) = (_linesOf(saysNow.text), _linesOf(saysThen.text));
    final steps = StepChanges(rowsOf(coming['steps']), rowsOf(now['steps']), const [
      'activity',
      'is_must',
    ]);
    final paper = mapOrNull(coming['paper']);
    String about(Json step) => listed(strings, [
      if (step['activity'] != null) isolated('${step['activity']}'),
      if (step['is_must'] == false) amidLine(t('maySkip')),
    ]);
    final rows = [
      for (final key in ['title', 'summary'])
        if (of(coming, key) != of(now, key))
          EntryRow(
            name: of(coming, key).isEmpty ? t('leftEmpty') : isolated(of(coming, key)),
            about: t(key),
          ),
      if ('${paper?['id']}' != '${mapOrNull(now['paper'])?['id']}')
        EntryRow(
          name: paper == null ? t('leftEmpty') : paperNamed(strings, paper),
          about: t('paper'),
        ),
      ...steps.changed(context, about),
      for (final line in will)
        if (!was.contains(line)) EntryRow(name: isolated(line), state: NewsMark(t('lineNew'))),
      for (final line in was)
        if (!will.contains(line)) EntryRow(name: isolated(line), state: NewsMark(t('lineGone'))),
    ];

    return RowPanel(
      title: t('whatChanges'),
      about: coming['standing'] == 'to_come'
          ? t('comesOn', {'n': '${coming['version']}', 'day': dayIn(strings, coming['from'])})
          : t('version', {'n': '${coming['version']}'}),
      foot: acts.isEmpty ? null : ActBar(others: acts),
      children: [
        for (final line in says)
          Padding(
            padding: const EdgeInsetsDirectional.only(top: Space.three),
            child: ProseText(line),
          ),
        ...rows.isEmpty ? [EntryRow(name: t('allAsBefore'))] : rows,
        FoldRow(
          name: t('readIt'),
          within: (context) => WhatItSays(coming, isSmall: true, open: open),
        ),
      ],
    );
  }
}

/// How the cases of the version in force went, as the parts of all of them, and those that went otherwise by name.
class HowFollowed extends StatelessWidget {
  const HowFollowed(this.told, this.steps, {super.key});

  final Json told;
  final List<Json> steps;

  static HueStep Function(Spectrum hues) _hueOf(Object? how) =>
      (hues) => switch (how) {
        'as_written' => hues.teal,
        'skipped' => hues.coral,
        'other_order' => hues.amber,
        _ => hues.mute,
      };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final count = formatsOf(context).count;
    final counts = rowsOf(told['counts']);
    final all = counts.fold<int>(0, (sum, one) => sum + idOf(one['count']));
    final otherwise = rowsOf(told['otherwise']);
    final elsewhere = [
      for (final one in rowsOf(told['steps']))
        if (!steps.any((step) => step['activity'] == one['activity'])) one,
    ];
    final silent = [
      for (final step in told['not_measured'] as List? ?? const [])
        if (!steps.any((one) => '${one['text']}' == '$step')) isolated('$step'),
    ];
    var from = 0.0;

    return RowPanel(
      title: t('followedTitle'),
      about: t('casesOf', {
        'n': count(idOf(told['cases'])),
        'from': dayIn(strings, told['from']),
        'to': dayIn(strings, told['to']),
      }),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          for (final line in [
            t('followedSays'),
            if (told['is_all'] != true) t('notAllCases'),
            if (idOf(told['before'] ?? 0) case final before when before > 0)
              t('beforeAny', {'n': count(before)}),
            if (silent.isNotEmpty) t('notMeasured', {'steps': listed(strings, silent)}),
          ])
            Text(line, style: context.type.bodySmall),
        ],
      ),
      children: [
        if (all > 0)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Stretches([
              for (final one in counts)
                if (idOf(one['count']) > 0)
                  (
                    from: from,
                    to: from += idOf(one['count']) / all,
                    look: one['key'] == 'still_open' ? StretchLook.hatched : StretchLook.whole,
                    hue: _hueOf(one['key']),
                  ),
            ], high: 28),
          ),
        for (final one in counts)
          EntryRow(
            lead: HueMark(_hueOf(one['key'])),
            name: saidBy(strings, one['title']) ?? '',
            figureText: count(idOf(one['count'])),
          ),
        for (final one in elsewhere)
          EntryRow(
            name: isolated('${one['activity']}'),
            about: saidBy(strings, one['title']),
            figureText: count(idOf(one['count'])),
          ),
        if (otherwise.isNotEmpty)
          FoldRow(
            name: t('theCases'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in otherwise)
                  EntryRow(
                    lead: HueMark(_hueOf(one['how'])),
                    name: isolated('${one['key']}'),
                    about: listed(strings, [
                      saidBy(strings, one['title']) ?? '',
                      for (final step in one['steps'] as List? ?? const []) isolated('$step'),
                    ]),
                    beneath: Text(
                      t('caseLine', {
                        'day': dayIn(strings, one['began']),
                        'n': '${one['version']}',
                      }),
                      style: context.type.bodySmall,
                    ),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
