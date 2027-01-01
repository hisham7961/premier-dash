/// What was written about one process, beside the way it is meant to go: what it waits for, what is agreed besides its
/// steps, what a proposal would change, what the process should come to, and what could be behind it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../stretches.dart';
import 'process_acts.dart';

String dayTold(BuildContext context, Object? on) =>
    on == null ? '' : isolated(formatsOf(context).date('$on'));

String _who(Strings strings, Object? name) => isolated('${name ?? workSay(strings, 'somebody')}');

/// Who proposed a version and who approved it.
String signedAs(BuildContext context, Json one) {
  final strings = Strings.of(context);

  return one['approved_by'] == null
      ? workSay(strings, 'proposedBy', {
          'by': _who(strings, one['proposed_by']),
          'day': dayTold(context, one['proposed_at']),
        })
      : workSay(strings, 'byBoth', {
          'by': _who(strings, one['proposed_by']),
          'also': _who(strings, one['approved_by']),
          'day': dayTold(context, one['approved_at']),
        });
}

/// The days a target is asked for, or those of an exception of it.
String daysOf(BuildContext context, Json of) => of['until_day'] == null
    ? workSay(Strings.of(context), 'fromOn', {'from': dayTold(context, of['from_day'])})
    : workSay(Strings.of(context), 'fromTo', {
        'from': dayTold(context, of['from_day']),
        'to': dayTold(context, of['until_day']),
      });

/// What the measure of a target was before it was asked for.
String wasOf(BuildContext context, Json target) => target['was'] == null
    ? workSay(Strings.of(context), 'aim.wasUnknown')
    : workSay(Strings.of(context), 'aim.was', {
        'was': isolated('${target['was']}'),
        'from': dayTold(context, target['was_from']),
        'to': dayTold(context, target['was_to']),
      });

/// The lines of a version, by the name of each.
Map<String, List<String>> linesOf(Json? version) => {
  for (final part in rowsOf(version?['said']))
    '${part['label']}': [for (final line in part['lines'] as List<Object?>) '$line'],
};

String _lineNamed(Strings strings, String label) =>
    const {
      'steps',
      'begins_with',
      'ends_with',
      'may_be_left_out',
      'agreed_times',
      'waiting_or_work',
      'teams',
      'costs_a_month',
    }.contains(label)
    ? workSay(strings, 'lines.$label')
    : label;

/// A version in words. What the road over it draws is left out, unless [isWhole].
Widget versionInWords(BuildContext context, Json version, {bool isWhole = false}) => Pairs([
  for (final MapEntry(:key, :value) in linesOf(version).entries)
    if (isWhole || !const ['steps', 'agreed_times', 'waiting_or_work'].contains(key))
      (_lineNamed(Strings.of(context), key), value.map(isolated).join('\n')),
]);

/// What a process waits for: `version` and `target` the yes of a second person, `agree` that something is agreed at all,
/// `thought` that somebody tries it.
typedef Awaited = ({String kind, Json? one});

Awaited? awaitedBy(Json process, List<Json> targets, List<Json> thoughts) {
  final asked = targets.where((one) => one['state'] == 'proposed').firstOrNull;
  final open = thoughts.where((one) => one['state'] == 'open').firstOrNull;
  if (mapOrNull(process['waits']) case final waits?) return (kind: 'version', one: waits);
  if (process['stands'] == null) return (kind: 'agree', one: null);
  if (asked != null) return (kind: 'target', one: asked);

  return open == null ? null : (kind: 'thought', one: open);
}

class ProcessNext extends StatelessWidget {
  const ProcessNext(
    this.process,
    this.next, {
    super.key,
    required this.acts,
    required this.approvals,
    this.grip,
  });

  final Json process;
  final Awaited next;

  /// Null for who may only read.
  final ProcessActs? acts;

  /// The way to what waits for a yes, where the reader may go there.
  final VoidCallback? approvals;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final (:kind, :one) = next;
    final waits = kind == 'version' || kind == 'target';
    final isMine = waits ? approvals != null : acts != null;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          Widget says(String words) => ProseText(words, style: context.type.titleLarge);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: Headline(
                  t(switch (kind) {
                    'version' => 'proposed',
                    'target' => 'targetWaits',
                    'agree' => 'begins',
                    _ => 'untried',
                  }),
                ),
              ),
              if (kind == 'agree') ...[
                says(t('nothingAgreed')),
                ProseText(t(process['is_told'] == true ? 'toldSay' : 'recordsSay')),
                if (acts case final acts?)
                  ActBar(first: acts.agree(process))
                else
                  ProseText(t('whoWrites')),
              ] else if (kind == 'thought') ...[
                says(isolated('${one!['thought']}')),
                ThoughtTold(one),
                if (acts case final acts?)
                  ActBar(first: acts.tested(one), others: [acts.evidence(one), acts.drop(one)]),
              ] else ...[
                if (kind == 'target')
                  ProseText('${one!['says']}', style: FigureSize.head.words(context)),
                if (kind == 'target') ...[
                  ProseText(isolated('${one!['why']}')),
                  // A target asked for stands here alone, so its days, what it was before and who answers are said here.
                  Text(
                    [
                      daysOf(context, one),
                      wasOf(context, one),
                      if (one['owner'] != null)
                        t('aim.answers', {'name': isolated('${one['owner']}')}),
                    ].join('\n'),
                    style: context.type.bodySmall,
                  ),
                ] else
                  says(isolated('${one!['why']}')),
                if (kind == 'version') Text(signedAs(context, one), style: context.type.bodySmall),
                Text(t('waitsFor')),
                if (approvals != null)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Act(
                      strings('legal.shared.openApprovals'),
                      kind: ActKind.main,
                      onPressed: approvals,
                    ),
                  ),
              ],
            ],
          );
        },
      ),
    );
  }
}

/// What is agreed besides what the road draws, since when and why, and the versions before it.
class AgreedNow extends StatelessWidget {
  const AgreedNow(this.process, {super.key, required this.acts});

  final Json process;
  final ProcessActs? acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final stands = mapOrNull(process['stands']);
    final waits = mapOrNull(process['waits']);
    final before = rowsOf(process['before']);
    final its = stands ?? waits;

    return Tile(
      title: t(stands == null && waits != null ? 'proposed' : 'agreedOn'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (stands == null) ProseText(t('nothingAgreed')),
          if (its != null) ...[
            if (stands != null)
              ProseText(isolated('${stands['why']}'), style: context.type.titleMedium),
            versionInWords(context, its),
            if (stands != null) Text(signedAs(context, stands), style: context.type.bodySmall),
            Text(
              t(process['is_told'] == true ? 'toldSay' : 'recordsSay'),
              style: context.type.bodySmall,
            ),
          ],
          if (acts case final acts? when stands != null && waits == null)
            ActBar(firm: false, first: acts.agree(process), others: [acts.stop(process)]),
          if (before.isNotEmpty)
            FoldRow(
              name: strings.plural('enterprise.ops.before', before.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.five,
                children: [
                  for (final one in before)
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [
                        if (one['version'] != null)
                          Text(
                            strings('enterprise.ops.versionOf', {
                              'n': isolated('${one['version']}'),
                            }),
                            style: context.type.titleSmall,
                          ),
                        ProseText(isolated('${one['why']}')),
                        versionInWords(context, one, isWhole: true),
                        Text(signedAs(context, one), style: context.type.bodySmall),
                      ],
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// What a proposal says otherwise than what is in force, line by line: how it would be, and under it how it is now.
class WhatWouldChange extends StatelessWidget {
  const WhatWouldChange(this.process, {super.key});

  final Json process;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final now = linesOf(mapOrNull(process['stands']));
    final then = linesOf(mapOrNull(process['waits']));
    final changed = [
      for (final label in {...then.keys, ...now.keys})
        if ((then[label] ?? const []).join('\n') != (now[label] ?? const []).join('\n')) label,
    ];

    return RowPanel(
      title: t('changes'),
      foot: FoldRow(
        name: t('proposed'),
        within: (context) =>
            versionInWords(context, mapOrNull(process['waits']) ?? const {}, isWhole: true),
      ),
      children: [
        if (changed.isEmpty) EntryRow(name: t('changesNothing')),
        for (final label in changed)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(_lineNamed(strings, label), style: context.type.bodySmall),
                for (final line in then[label] ?? [t('notThen')])
                  ProseText(
                    isolated(line),
                    style: (now[label] ?? const []).contains(line)
                        ? context.type.bodyLarge
                        : context.type.titleMedium,
                  ),
                for (final line in now[label] ?? const <String>[])
                  if (!(then[label] ?? const []).contains(line))
                    ProseText(t('now', {'what': isolated(line)})),
                if (now[label] == null) Text(t('notNow')),
              ],
            ),
          ),
      ],
    );
  }
}

/// What the process should come to: a row for each measure, with what it came to before.
class ProcessTargets extends StatelessWidget {
  const ProcessTargets(
    this.targets, {
    super.key,
    required this.process,
    required this.measures,
    required this.acts,
    required this.onLead,
  });

  final List<Json> targets;
  final Json process;
  final List<Json> measures;
  final ProcessActs? acts;

  /// The one that waits stands on the signal over them and is not said again.
  final Object? onLead;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    bool isNow(Json one) => const ['approved', 'proposed'].contains(one['state']);
    final over = targets.where((one) => !isNow(one)).toList();

    return RowPanel(
      title: workSay(strings, 'targets'),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Text(workSay(strings, 'targetsSay'), style: context.type.bodySmall),
          if (acts != null) ActBar(firm: false, first: acts!.aim(process)),
        ],
      ),
      children: [
        for (final one in targets)
          if (isNow(one) && one['id'] != onLead) _row(context, one),
        if (over.isNotEmpty)
          FoldRow(
            name: strings.plural('enterprise.ops.aim.earlier', over.length),
            within: (context) => Column(children: [for (final one in over) _row(context, one)]),
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    String days(Json of) => daysOf(context, of);
    final excepted = [
      for (final its in rowsOf(one['exceptions']))
        if (its['is_over'] != true) its,
    ];
    final measure = measures.where((its) => its['key'] == one['measure']).firstOrNull;
    final state = '${one['state']}';

    return FoldRow(
      name: measure == null ? '${one['says']}' : saidIn(strings, measure['title']),
      figure: measure == null
          ? null
          : Text('${one['says']}', style: EntryRow.figureStyle(context), textAlign: TextAlign.end),
      about: wasOf(context, one),
      state: state == 'approved'
          ? null
          : NewsMark(
              t('states.$state'),
              news: switch (state) {
                'proposed' => News.watch,
                'refused' => News.critical,
                _ => News.calm,
              },
            ),
      beneath: state == 'approved' && (one['until_day'] != null || excepted.isNotEmpty)
          ? DaysAsked(one, excepted, says: days(one))
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          // Its two days stand under the line of them already.
          if (state != 'approved' || one['until_day'] == null) Text(days(one)),
          for (final its in excepted)
            ProseText(
              t('aim.excepted', {'days': amidLine(days(its)), 'why': isolated('${its['why']}')}),
            ),
          ProseText(isolated('${one['why']}')),
          if (one['owner'] != null)
            Text(
              t('aim.answers', {'name': isolated('${one['owner']}')}),
              style: context.type.bodySmall,
            ),
          if (state == 'proposed') Text(t('waitsFor')),
          if (acts case final acts? when state == 'approved')
            ActBar(
              firm: false,
              first: excepted.isEmpty ? acts.except(one) : acts.exceptNoMore(one, excepted.first),
              others: [acts.stopAim(one)],
            ),
        ],
      ),
    );
  }
}

/// The days on which a target is asked, from left to right in both languages: whole as far as they have come, hatched
/// ahead, and a gap where it is not asked. A line stands at today, and the first and the last day under their own end.
class DaysAsked extends StatelessWidget {
  const DaysAsked(this.target, this.excepted, {super.key, required this.says});

  final Json target;
  final List<Json> excepted;

  /// The same days in words, for whoever hears the page.
  final String says;

  @override
  Widget build(BuildContext context) {
    final today = DateTime.parse(Formats.apiDate(DateTime.now()));
    DateTime day(Object? told) => DateTime.parse('$told');
    final first = day(target['from_day']);
    final ends = [
      for (final its in excepted) day(its['until_day']),
      if (target['until_day'] == null) today else day(target['until_day']),
    ]..sort();
    final told = ends.last.difference(first).inDays + 1;
    // One without a last day goes on behind what is known of it.
    final wide = target['until_day'] == null ? told + math.max(7, told ~/ 6) : told;
    final quiet = context.type.bodySmall;
    if (wide < 2) return Text(says, style: quiet);
    double at(DateTime of, [int more = 0]) =>
        ((of.difference(first).inDays + more) / wide).clamp(0.0, 1.0);
    final now = at(today, 1);
    final apart = [
      for (final its in excepted) (at(day(its['from_day'])), at(day(its['until_day']), 1)),
    ]..sort((a, b) => a.$1.compareTo(b.$1));
    final asked = <(double, double)>[];
    var from = 0.0;
    for (final (out, back) in apart) {
      if (out > from) asked.add((from, out));
      if (back > from) from = back;
    }
    if (from < 1) asked.add((from, 1));
    HueStep hue(Spectrum hues) => hues.teal;

    final isUnderWay = now > 0 && now < 1;

    return Semantics(
      label: says,
      excludeSemantics: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Stretches(
            [
              for (final (a, b) in asked) ...[
                if (a < now) (from: a, to: b < now ? b : now, look: StretchLook.whole, hue: hue),
                if (b > now) (from: a > now ? a : now, to: b, look: StretchLook.hatched, hue: hue),
              ],
            ],
            high: isUnderWay ? 16 : 10,
            isTime: true,
            marks: [if (isUnderWay) now],
          ),
          Row(
            textDirection: TextDirection.ltr,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Flexible(child: Text(dayTold(context, target['from_day']), style: quiet)),
              if (target['until_day'] case final last?)
                Flexible(child: Text(dayTold(context, last), style: quiet)),
            ],
          ),
        ],
      ),
    );
  }
}

/// How a thought is tried, who said it, and what was seen that speaks for it and against it.
class ThoughtTold extends StatelessWidget {
  const ThoughtTold(this.one, {super.key, this.isTestSaid = false});

  final Json one;

  /// The row over it says already how it is tried.
  final bool isTestSaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final evidence = rowsOf(one['evidence']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (!isTestSaid) ProseText(t('think.triedBy', {'test': isolated('${one['test']}')})),
        if (evidence.isNotEmpty) ForAndAgainst(evidence),
        if (one['result'] != null)
          ProseText(
            t('tested.told', {
              'result': isolated('${one['result']}'),
              'name': _who(strings, one['decided_by']),
              'day': dayTold(context, one['tested_on']),
            }),
          ),
        Text(
          t('proposedBy', {
            'by': _who(strings, one['said_by']),
            'day': dayTold(context, one['said_at']),
          }),
          style: context.type.bodySmall,
        ),
      ],
    );
  }
}

/// What was seen on both sides of a line: a piece of one lane for each that speaks for it before the line, against it behind
/// it, and under them what they say.
class ForAndAgainst extends StatelessWidget {
  const ForAndAgainst(this.evidence, {super.key});

  final List<Json> evidence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    List<Json> of(String side) => [
      for (final one in evidence)
        if (one['side'] == side) one,
    ];
    final (fors, all) = (of('for').length, of('for').length + of('against').length);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (all > 0)
          Stretches(
            [
              for (var at = 0; at < all; at++)
                (
                  from: (at + 0.02) / all,
                  to: (at + 0.98) / all,
                  look: StretchLook.whole,
                  hue: (hues) => at < fors ? hues.teal : hues.coral,
                ),
            ],
            high: 22,
            marks: [fors / all],
          ),
        for (final side in const ['for', 'against'])
          if (of(side).isEmpty)
            Text(t('evidence.no.$side'), style: context.type.bodySmall)
          else
            for (final one in of(side))
              ProseText(
                t('evidence.told.$side', {
                  'said': isolated('${one['said']}'),
                  'name': _who(strings, one['by']),
                  'day': dayTold(context, one['at']),
                }),
              ),
      ],
    );
  }
}

/// The thoughts that nobody has settled yet, and under one line those that are.
class ProcessThoughts extends StatelessWidget {
  const ProcessThoughts(
    this.thoughts, {
    super.key,
    required this.process,
    required this.acts,
    required this.onLead,
  });

  final List<Json> thoughts;
  final Json process;
  final ProcessActs? acts;

  /// The one that stands on the signal is not said again.
  final Object? onLead;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final over = thoughts.where((one) => one['state'] != 'open').toList();

    return RowPanel(
      title: workSay(strings, 'thoughtsTitle'),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Text(workSay(strings, 'thoughtsSay'), style: context.type.bodySmall),
          if (acts != null) ActBar(firm: false, first: acts!.think(process)),
        ],
      ),
      children: [
        for (final one in thoughts)
          if (one['state'] == 'open' && one['id'] != onLead) _row(context, one),
        if (over.isNotEmpty)
          FoldRow(
            name: strings.plural('enterprise.ops.think.earlier', over.length),
            within: (context) => Column(children: [for (final one in over) _row(context, one)]),
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final state = '${one['state']}';

    return FoldRow(
      name: isolated('${one['thought']}'),
      about: workSay(strings, 'think.triedBy', {'test': isolated('${one['test']}')}),
      state: state == 'open'
          ? null
          : NewsMark(
              workSay(strings, 'thoughts.$state'),
              news: switch (state) {
                'held_up' => News.good,
                'refuted' => News.critical,
                _ => News.calm,
              },
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ThoughtTold(one, isTestSaid: true),
          if (acts case final acts? when state == 'open')
            ActBar(
              firm: false,
              first: acts.tested(one),
              others: [acts.evidence(one), acts.drop(one)],
            ),
        ],
      ),
    );
  }
}
