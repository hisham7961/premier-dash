/// The parts of one plan: what is done and how soon work goes on, what a version that does not hold yet would change, how
/// trying it went, and what was before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import 'first_hours.dart';
import 'keep_parts.dart';

int? minutesOf(Object? told) => told == null ? null : idOf(told);

/// Read in a fright: how soon work goes on, the time until then with the steps on it, and the first three of them large.
class WhatIsDone extends StatefulWidget {
  const WhatIsDone(
    this.version, {
    super.key,
    required this.name,
    required this.standing,
    required this.isTried,
    this.state,
    this.grip,
  });

  final Json version;
  final String name;

  /// Which version it is and whether it holds.
  final String standing;
  final bool isTried;
  final NewsMark? state;
  final Cuts? grip;

  @override
  State<WhatIsDone> createState() => _WhatIsDoneState();
}

class _WhatIsDoneState extends State<WhatIsDone> {
  static const _first = 3;
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => keepSay(strings, key);
    final version = widget.version;
    final steps = rowsOf(version['steps']);
    final back = minutesOf(version['back_within_minutes']);
    final shown = _isWhole ? steps : [...steps.take(_first)];

    return Tile(
      title: isolated(widget.name),
      rank: Rank.lead,
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(t('backWithinIs'), style: context.type.bodySmall),
                Text(
                  span(strings, back),
                  style: back == null
                      ? FigureSize.head.words(context)
                      : FigureSize.lead.words(context),
                ),
                Text(
                  '${t('losesIs')}: ${isolated(span(strings, version['loses_at_most_minutes']))}',
                  style: context.type.bodyMedium,
                ),
              ],
            ),
            if (FirstHours.isFor(steps, back))
              FirstHours(steps, back: back, isTried: widget.isTried),
            for (final (at, step) in shown.indexed) _step(context, at, step, back),
            AboveGrip(
              widget.grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  if (steps.length > _first)
                    WordLink.folds(
                      strings('legal.inbox.showAll'),
                      isOpen: _isWhole,
                      onPressed: () => setState(() => _isWhole = !_isWhole),
                    ),
                  Text(widget.standing, style: context.type.labelLarge),
                  ?widget.state,
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _step(BuildContext context, int at, Json step, int? back) {
    final strings = Strings.of(context);
    final within = minutesOf(step['within_minutes']);
    final hue = back != null && within != null && within > back
        ? context.hues.coral
        : context.hues.teal;
    final who = whoAndWhen(strings, step);

    return MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          Container(
            width: MediaQuery.textScalerOf(context).scale(32),
            height: MediaQuery.textScalerOf(context).scale(32),
            alignment: Alignment.center,
            decoration: BoxDecoration(color: hue.hue, shape: BoxShape.circle),
            child: Text('${at + 1}', style: context.type.titleSmall!.copyWith(color: hue.on)),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                ProseText('${step['text']}', style: context.type.titleMedium),
                if (who.isNotEmpty) Text(who, style: context.type.bodyMedium),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Who does a step, and by when it is done.
String whoAndWhen(Strings strings, Json step) => listed(strings, [
  if (step['who'] != null) isolated('${step['who']}'),
  if (step['within_minutes'] != null)
    keepSay(strings, 'within', {'span': span(strings, step['within_minutes'])}),
  if (step['is_must'] == false) amidLine(keepSay(strings, 'maySkip')),
]);

/// Whoever has something to do, with the steps that are theirs.
class WhoIsCalled extends StatelessWidget {
  const WhoIsCalled(this.steps, {super.key});

  final List<Json> steps;

  static bool isFor(List<Json> steps) => steps.any((one) => one['who'] != null);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = <String, List<String>>{};
    for (final (at, step) in steps.indexed) {
      if (step['who'] case final who?) (all['$who'] ??= []).add('${at + 1}');
    }

    return RowPanel(
      title: keepSay(strings, 'whoIsCalled'),
      children: [
        for (final MapEntry(key: who, value: theirs) in all.entries)
          EntryRow(
            lead: Initial(who, hue: (hues) => hues.orchid),
            name: isolated(who),
            about: keepSay(strings, theirs.length == 1 ? 'theStep' : 'theSteps', {
              'n': listed(strings, theirs.map(isolated)),
            }),
          ),
      ],
    );
  }
}

/// A version that does not hold yet, held against the one that does: the times and the steps that are new or other, what it
/// leaves out, and folded what stays as it is.
class WhatItChanges extends StatelessWidget {
  const WhatItChanges(this.coming, this.now, {super.key, required this.acts, required this.papers});

  final Json coming;
  final Json now;
  final List<PageAct> acts;
  final List<Widget> papers;

  static String _textOf(Json step) => '${step['text'] ?? ''}'.trim();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final (steps, held) = (rowsOf(coming['steps']), rowsOf(now['steps']));

    String? changed(Json step) {
      final before = held.where((one) => _textOf(one) == _textOf(step)).firstOrNull;
      if (before == null) return t('stepNew');

      return ['who', 'within_minutes'].any((key) => '${before[key]}' != '${step[key]}')
          ? t('stepOther')
          : null;
    }

    final gone = [
      for (final one in held)
        if (!steps.any((step) => _textOf(step) == _textOf(one))) one,
    ];

    const aims = [('back_within_minutes', 'backWithinIs'), ('loses_at_most_minutes', 'losesIs')];
    bool isSame(String key) => '${coming[key]}' == '${now[key]}';
    Widget aim((String, String) its) => EntryRow(
      name: t(its.$2),
      figureText: isolated(span(strings, coming[its.$1])),
      under: isSame(its.$1)
          ? null
          : t('heldBefore', {'span': isolated(span(strings, now[its.$1]))}),
    );
    Widget stepOf(int at, Json step, String? word) => EntryRow(
      name: '${at + 1}. ${isolated(_textOf(step))}',
      about: whoAndWhen(strings, step),
      state: word == null ? null : NewsMark(word),
    );

    return RowPanel(
      title: t('whatChanges'),
      about: t('version', {'n': '${coming['version']}'}),
      foot: acts.isEmpty ? null : ActBar(others: acts),
      children: [
        EntryRow(
          name: t('becauseLine', {'text': isolated('${coming['because']}')}),
          about: coming['says'] == null ? null : isolated('${coming['says']}'),
        ),
        for (final its in aims)
          if (!isSame(its.$1)) aim(its),
        for (final (at, step) in steps.indexed)
          if (changed(step) case final word?) stepOf(at, step, word),
        for (final step in gone)
          EntryRow(
            name: isolated(_textOf(step)),
            about: whoAndWhen(strings, step),
            state: NewsMark(t('stepGone')),
          ),
        ...papers,
        if (aims.any((its) => isSame(its.$1)) || steps.any((step) => changed(step) == null))
          FoldRow(
            name: t('asBefore'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final its in aims)
                  if (isSame(its.$1)) aim(its),
                for (final (at, step) in steps.indexed)
                  if (changed(step) == null) stepOf(at, step, null),
              ],
            ),
          ),
      ],
    );
  }
}

const outcomeNews = {'held': News.good, 'partly': News.watch, 'not_held': News.critical};

HueStep Function(Spectrum hues) hueOfOutcome(Object? outcome) =>
    (hues) => switch (outcome) {
      'held' => hues.teal,
      'partly' => hues.amber,
      'not_held' => hues.coral,
      _ => hues.sky,
    };

/// How trying the plan went, the newest first and open: how long work took to go on against what the version said that was
/// tried, what was found, and what follows from it.
class Trials extends StatelessWidget {
  const Trials(
    this.trials, {
    super.key,
    required this.versions,
    required this.papersOf,
    this.isFirstOpen = true,
    this.decide,
    this.write,
  });

  final List<Json> trials;
  final List<Json> versions;
  final List<Widget> Function(Json trial) papersOf;
  final bool isFirstOpen;
  final PageAct? Function(Json trial)? decide;
  final PageAct? write;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final write = this.write;

    return RowPanel(
      title: keepSay(strings, 'trials'),
      foot: write == null ? null : ActBar(others: [write]),
      children: [
        for (final (at, one) in trials.indexed)
          _trial(strings, one, isOpen: at == 0 && isFirstOpen),
      ],
    );
  }

  Widget _trial(Strings strings, Json its, {required bool isOpen}) {
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    String by(Object? name) => isolated('${name ?? t('somebody')}');
    final took = minutesOf(its['took_minutes']);
    final aim = minutesOf(
      versions.where((one) => one['version'] == its['version']).firstOrNull?['back_within_minutes'],
    );
    final most = [took ?? 0, aim ?? 0].reduce((a, b) => a > b ? a : b);
    final decide = this.decide?.call(its);

    return FoldRow(
      name: saidBy(strings, its['kind_title']) ?? '',
      about: dayIn(strings, its['on_day']),
      isOpen: isOpen,
      state: NewsMark(
        saidBy(strings, its['outcome_title']) ?? '',
        news: outcomeNews[its['outcome']] ?? News.calm,
      ),
      figureText: took == null ? null : isolated(span(strings, took)),
      under: took == null || aim == null
          ? null
          : t('againstAim', {'span': isolated(span(strings, aim))}),
      beneath: took == null || most == 0
          ? null
          : Stretches(
              [
                (
                  from: 0,
                  to: (aim == null || took < aim ? took : aim) / most,
                  look: StretchLook.whole,
                  hue: (hues) => hues.teal,
                ),
                if (aim != null && took > aim)
                  (from: aim / most, to: 1, look: StretchLook.whole, hue: (hues) => hues.coral),
              ],
              isTime: true,
              marks: [if (aim != null) aim / most],
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(t('playedLine', {'text': isolated('${its['played']}')})),
          ProseText(t('foundLine', {'text': isolated('${its['found']}')})),
          if (its['follows'] != null)
            ProseText(t('followsLine', {'text': isolated('${its['follows']}')})),
          if (its['decision'] != null)
            ProseText(
              t('decisionLine', {
                'name': by(its['decided_by']),
                'text': isolated('${its['decision']}'),
              }),
            ),
          ...papersOf(its),
          Text(
            t('byOfVersion', {'name': by(its['recorded_by']), 'n': '${its['version']}'}),
            style: context.type.bodySmall,
          ),
          if (decide != null) ActBar(firm: false, first: decide),
        ],
      ),
    );
  }
}

/// The versions beside those that stand on the page already, each with who wrote it and why under its row.
class VersionsBefore extends StatelessWidget {
  const VersionsBefore(this.versions, {super.key});

  final List<Json> versions;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);

    return RowPanel(
      title: t('otherVersions'),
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
            state: NewsMark(
              saidBy(strings, its['standing_title']) ?? '',
              news: its['standing'] == 'refused' ? News.critical : News.calm,
            ),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (its['because'] != null)
                  ProseText(t('becauseLine', {'text': isolated('${its['because']}')})),
                if (its['written_by'] != null)
                  Text(t('writtenBy', {'name': isolated('${its['written_by']}')})),
                if (its['decided_by'] != null)
                  Text(t('decidedBy', {'name': isolated('${its['decided_by']}')})),
              ],
            ),
          ),
      ],
    );
  }
}
