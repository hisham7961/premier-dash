/// One improvement from what was seen to what was learned: what it is worth over every word said of it, the step it
/// waits for gripping in, how far it came, and under that what it rests on and what it shares.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show listed;
import '../links/match_parts.dart' show saidBy;
import 'assure_parts.dart';
import 'improvement_acts.dart';
import 'worth_said.dart';

class ImprovementScreen extends StatelessWidget {
  const ImprovementScreen(this.improvement, {super.key, required this.auth, required this.filters});

  final int improvement;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.improvement',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final repository = ImprovementsRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$improvement'),
          rows: 8,
          panel: true,
          load: () => repository.one(improvement),
          builder: (context, told) => _Improvement(
            told,
            acts: ImprovementActs(Strings.of(context), repository, told),
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
            pageOf: (id) => '/enterprise/excellence/improvements/$id?entity=$entity',
          ),
        ),
      ];
    },
  );
}

class _Improvement extends StatelessWidget {
  const _Improvement(this.one, {required this.acts, required this.opens, required this.pageOf});

  final Json one;
  final ImprovementActs acts;
  final VoidCallback? Function(String? link) opens;
  final String Function(Object? id) pageOf;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final said = saidOf(one['values']);
    final worthActs = acts.rest(const ['recommend', 'judge_by', 'measure', 'verify']);
    final lesson = mapOrNull(one['lesson']);
    final options = rowsOf(one['options']);
    final before = rowsOf(one['before']);
    final overlaps = rowsOf(one['overlaps']);
    final links = rowsOf(one['links']);

    Widget lead(Cuts? grip) => Tile(
      title: isolated(saidBy(strings, one['title']) ?? ''),
      about: listed(strings, [t('kinds.${one['kind']}'), amidLine(t('causes.${one['cause']}'))]),
      rank: Rank.lead,
      grip: grip,
      child: WorthSaid(one['values'], grip: grip),
    );

    return Sides.led([
      Gripping.isFor(context)
          ? Gripping(above: lead, below: (grip) => _next(context, grip))
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [lead(null), _next(context, null)],
            ),
      _road(context),
      _hands(context),
      if (lesson != null)
        Tile(
          title: t('lesson'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(isolated('${lesson['text']}'), style: context.type.bodyLarge),
              ProseText(
                [
                  t('lessonStates.${lesson['state']}'),
                  if (lesson['by'] != null) t('lessonBy', {'name': isolated('${lesson['by']}')}),
                  if (lesson['read_by'] != null)
                    t('lessonRead', {'name': isolated('${lesson['read_by']}')}),
                ].join(' '),
                style: context.type.bodySmall,
              ),
              ActBar(others: acts.some(const ['write_lesson', 'read_lesson'])),
            ],
          ),
        ),
      if (one['found'] != null || one['done_note'] != null || options.isNotEmpty)
        RowPanel(
          title: t('found'),
          foot: _barOf(acts.rest(const ['find', 'look_into'])),
          children: [
            for (final text in [one['found'], one['done_note']])
              if (text != null) ProseText(isolated('$text')),
            for (final (at, option) in options.indexed)
              EntryRow(
                name: isolated('${option['name']}'),
                about: isolated('${option['says']}'),
                state: at == one['recommended']
                    ? NewsMark(t('recommended'), news: News.good)
                    : null,
              ),
          ],
        ),
      if (before.isNotEmpty)
        RowPanel(
          title: t('before'),
          about: t('beforeSays'),
          children: [
            for (final its in before)
              EntryRow(
                name: saidBy(strings, its['title']) ?? '',
                about: '${isolated('${its['lesson']}')}\n${dayIn(strings, its['ended_on']) ?? ''}',
                state: its['outcome'] == null
                    ? null
                    : NewsMark(t('outcomes.${its['outcome']}'), news: _newsOf(its['outcome'])),
                goesOn: true,
                onTap: opens(pageOf(its['id'])),
              ),
          ],
        ),
      // Before a word was said of its worth nothing rests on anything.
      if (said.isNotEmpty || worthActs.isNotEmpty)
        RowPanel(
          title: t('evidence'),
          about: [
            t('worthSays'),
            if (mapOrNull(one['measure']) case final measure?)
              t('judgedLine', {'figure': saidBy(strings, measure['name']) ?? ''}),
          ].join(' '),
          foot: _barOf(worthActs),
          children: [
            ...groundsOf(context, one['values']),
            if (saidOf(one['earlier']) case final earlier when earlier.isNotEmpty)
              FoldRow(
                name: t('earlier'),
                figureText: '${earlier.length}',
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: groundsOf(context, earlier, isEarlier: true),
                ),
              ),
          ],
        ),
      // What it shares its money with and what it hangs on are both ways to other records.
      if (overlaps.isNotEmpty)
        RowPanel(
          title: t('overlaps'),
          about: t('overlapsSay'),
          foot: _barOf(acts.some(const ['say_overlap'])),
          children: [for (final its in overlaps) _overlap(strings, its)],
        ),
      RowPanel(
        title: t('hangsOn'),
        foot: _barOf(acts.some(['link', if (overlaps.isEmpty) 'say_overlap'])),
        children: [
          if (links.isEmpty) Blank(title: t('hangsNothing'), room: Room.row),
          for (final its in links)
            EntryRow(
              name: saidBy(strings, its['name']) ?? t('hidden'),
              about: t('links.${its['kind']}'),
              goesOn: opens(its['link'] as String?) != null,
              onTap: opens(its['link'] as String?),
            ),
        ],
      ),
    ]);
  }

  static Widget? _barOf(List<PageAct> acts) => acts.isEmpty ? null : ActBar(others: acts);

  static News _newsOf(Object? outcome) => switch (outcome) {
    'won' => News.good,
    'lost' => News.critical,
    _ => News.calm,
  };

  /// The one step it waits for, on the lime where this reader can take it. Once it is over, how it ended.
  Widget _next(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final joined = mapOrNull(one['joined_to']);
    final asked = mapOrNull(one['asked']);
    final outcome = one['outcome'];
    final isDropped = joined != null || one['stage'] == 'dropped';
    final isOver =
        isDropped ||
        one['ended_at'] != null ||
        (outcome != null && acts.next == null && asked == null);
    final isOurs = !isOver && (acts.next != null || acts.beside.isNotEmpty);
    final way = opens('${asked?['link']}');
    final says = switch (isOver) {
      _ when joined != null => t('joinedTo'),
      _ when isDropped => [
        if (one['ended_why'] != null) t('droppedWhy', {'text': isolated('${one['ended_why']}')}),
        t('droppedPlain'),
      ].join(' '),
      true => t('outcomes.$outcome'),
      _ when asked != null => t(asked['where'] == 'board' ? 'waitsBoard' : 'waitsApproval'),
      _ => t('needs.${acts.next ?? acts.awaits}'),
    };
    final isBlock = isOver && !isDropped && (outcome == 'won' || outcome == 'lost');

    return Tile(
      rank: isOurs ? Rank.signal : Rank.usual,
      block: isBlock ? (hues) => outcome == 'won' ? hues.violet : hues.coral : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                joined != null
                    ? t('stages.dropped')
                    : isOver
                    ? t('outcome')
                    : t('now'),
              ),
            ),
            ProseText(says, style: FigureSize.head.words(context)),
            if (joined != null)
              WordLink.on(
                saidBy(strings, joined['title']) ?? '',
                onPressed: opens(pageOf(joined['id'])),
              ),
            if (way != null) WordLink.on(t('openRequest'), onPressed: way),
            if (acts.first != null || acts.beside.isNotEmpty || acts.some(_letGo).isNotEmpty)
              ActBar(first: acts.first, others: [...acts.beside, ...acts.some(_letGo)]),
          ],
        ),
      ),
    );
  }

  static const _letGo = ['ask_no_more'];

  /// The stages it passed, each with its day and its hand, and the ones ahead. What else happened lies under them.
  Widget _road(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final steps = rowsOf(one['steps']);
    final road = roadOf(one);

    return Tile(
      title: t('road'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          TimeLine([
            for (final its in road.where((its) => !its.isAhead))
              Happening(
                dayIn(strings, its.day) ?? '',
                t('stages.${its.stage}'),
                about: its.by == null ? null : isolated('${its.by}'),
                saysSo: true,
              ),
            // Those ahead have no day and nobody yet: one line for all of them.
            if ([
                  for (final its in road)
                    if (its.isAhead) t('stages.${its.stage}'),
                ]
                case final ahead when ahead.isNotEmpty)
              Happening(
                strings('kit.notYet'),
                listed(strings, ahead),
                isNotYet: true,
                saysSo: true,
              ),
          ]),
          if (steps.isNotEmpty)
            FoldRow(
              name: t('history'),
              about: strings.plural('enterprise.assure.stepsOf', steps.length, {
                'day': dayIn(strings, steps.last['at']) ?? '',
              }),
              within: (context) => TimeLine([
                for (final step in steps)
                  Happening(
                    formatsOf(context).dateTime('${step['at']}'),
                    t('steps.${step['what']}'),
                    about: [
                      if (step['by'] != null) isolated('${step['by']}'),
                      if (step['why'] != null) isolated('${step['why']}'),
                    ].join('\n'),
                  ),
              ]),
            ),
        ],
      ),
    );
  }

  Widget _hands(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    String day(Object? on) => dayIn(strings, on) ?? '';

    return Tile(
      title: t('hands'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (t('leads'), '${mapOf(one['owner'])['name'] ?? t('nobody')}'),
            if (one['assignee'] != null) (t('does'), '${mapOf(one['assignee'])['name']}'),
            (t('about'), '${one['about']}'),
            (
              t('seenIn'),
              listed(strings, [for (final area in listOf(one['areas'])) t('areas.$area')]),
            ),
            (t('days'), t('span', {'from': day(one['from_day']), 'to': day(one['until_day'])})),
            if (one['approved_by'] != null) (t('approvedBy'), '${one['approved_by']}'),
            if (one['done_on'] != null) (t('doneOn'), day(one['done_on'])),
            if (one['look_on'] != null) (t('lookOn'), day(one['look_on'])),
          ]),
          if (acts.rest(const ['hand', 'assign', 'to_board', 'join', 'drop']) case final rest
              when rest.isNotEmpty)
            ActBar(others: rest),
        ],
      ),
    );
  }

  Widget _overlap(Strings strings, Json its) {
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final other = mapOf(its['with']);

    return EntryRow(
      name: saidBy(strings, other['title']) ?? '',
      state: NewsMark(
        t('overlapStates.${its['state']}'),
        news: its['state'] == 'asked' ? News.watch : News.calm,
      ),
      about: [
        if (its['share'] != null)
          t(its['is_later'] == true ? 'shareLater' : 'shareEarlier', {'share': '${its['share']}'}),
        its['why'] == null
            ? t('seenBy.${its['seen_by']}')
            : t('whyLine', {
                'text': isolated('${its['why']}'),
                'name': isolated('${its['by'] ?? t('somebody')}'),
              }),
      ].join('\n'),
      goesOn: true,
      onTap: opens(pageOf(other['id'])),
    );
  }
}

/// One stage of the road: the day it was last reached, by whom, and whether it is still ahead.
typedef Stage = ({String stage, bool isAhead, Object? day, Object? by});

const _stages = [
  'discovered',
  'investigated',
  'measured',
  'simulated',
  'recommended',
  'approved',
  'assigned',
  'carried_out',
  'verified',
  'learned',
];

/// Every stage it has to pass, and those it may pass by only where it stands or stood in one.
List<Stage> roadOf(Json one) {
  final told = <String, Json>{};
  for (final step in rowsOf(one['steps']).reversed) {
    final stage = step['what'] == 'opened' ? 'discovered' : '${step['what']}';
    if (_stages.contains(stage) || stage == 'dropped') told[stage] = step;
  }
  final isDropped = one['stage'] == 'dropped';
  final at = _stages.indexOf('${one['stage']}');
  bool stands(int n, String stage) => isDropped
      ? told.containsKey(stage)
      : !const ['measured', 'simulated', 'assigned'].contains(stage) ||
            told.containsKey(stage) ||
            n == at;

  return [
    for (final (n, stage) in _stages.indexed)
      if (stands(n, stage))
        (
          stage: stage,
          isAhead: !isDropped && n > at,
          day: isDropped || n <= at
              ? (stage == 'carried_out' ? one['done_on'] : null) ?? mapOf(told[stage])['at']
              : null,
          by: isDropped || n <= at ? mapOf(told[stage])['by'] : null,
        ),
    if (isDropped)
      (
        stage: 'dropped',
        isAhead: false,
        day: mapOf(told['dropped'])['at'] ?? one['ended_at'],
        by: mapOf(told['dropped'])['by'],
      ),
  ];
}
