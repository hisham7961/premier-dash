/// One incident from the first sign to its result: what was found, what is done about it, what moved with
/// it, the ways beside one another, and everything that happened.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/record.dart';
import '../parts/hangs.dart';
import '../parts/lights.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../strategy_page.dart';
import '../../legal/law_pieces.dart' show IfAny;
import 'guard_words.dart';
import 'guardians_screens.dart' show PartTile;
import 'remedies_part.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'incident.$key', args);

class IncidentScreen extends StatelessWidget {
  const IncidentScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.incident',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);

      return [
        RecordSection(
          load: () => desk.repository.incident(id),
          builder: (context, one) => _Incident(one, id: id, desk: desk),
        ),
      ];
    },
  );
}

/// A sentence that names a row. It is read in the direction of the page, also where a name in the other script opens it.
String _named(BuildContext context, Object? title) =>
    '${Directionality.of(context) == TextDirection.rtl ? '\u200F' : '\u200E'}${sentence(context, title) ?? ''}';

const _live = {'open', 'taken'};
const _wayOn = ['approved', 'underway', 'waiting', 'done'];

class _Incident extends StatelessWidget {
  const _Incident(this.one, {required this.id, required this.desk});

  final Json one;
  final int id;
  final GuardDesk desk;

  bool get _isLive => _live.contains(one['state']);

  List<Json> get _chosen => [
    for (final way in rowsOf(one['remedies']))
      if (way['state'] != 'offered' && way['weight'] != 'nothing') way,
  ];

  /// The chosen way that wants the next step: one to begin or to end before one that waits for a yes, then one whose
  /// result is awaited.
  Json? get _way =>
      ([
            for (final way in _chosen)
              if (_wayOn.contains(way['state'])) way,
          ]..sort(
            (a, b) => _wayOn.indexOf('${a['state']}').compareTo(_wayOn.indexOf('${b['state']}')),
          ))
          .firstOrNull;

  /// One that was turned down or dropped leaves the choice open again.
  List<Json> get _offered =>
      _chosen.any((way) => !const {'dropped', 'refused'}.contains(way['state']))
      ? const []
      : [
          for (final way in rowsOf(one['remedies']))
            if (way['state'] == 'offered') way,
        ];

  /// What it waits for: that somebody takes it, that a way is chosen, the next step of the way, or nothing by hand.
  String get _waits => !_isLive
      ? 'rest'
      : one['state'] == 'open'
      ? 'take'
      : _way != null
      ? 'way'
      : _offered.isNotEmpty
      ? 'choose'
      : 'rest';

  /// The way whose result is known, where nothing else waits: what came of it is then what there is to say.
  Json? get _came => !_isLive || _waits != 'rest'
      ? null
      : ([
          for (final way in _chosen)
            if (way['state'] == 'measured' && way['result'] is Map) way,
        ]..sort((a, b) => '${a['measure_on']}'.compareTo('${b['measure_on']}'))).lastOrNull;

  @override
  Widget build(BuildContext context) {
    final onWay = _isLive ? mapOf(_way)['id'] : null;

    return Sides([
      if (Gripping.isFor(context))
        Gripping(above: (grip) => _found(context, grip), below: (grip) => _next(context, grip))
      else ...[
        _found(context, null),
        _next(context, null),
      ],
      if (_chosen.isNotEmpty)
        Aside(RemedyWork(_chosen, desk: desk, told: onWay, isActedAbove: _waits == 'way')),
      Aside(WaysCompared(one, desk: desk)),
      _why(context),
      if (rowsOf(one['plans']).isNotEmpty || (shareOf(one['plans_withheld']) ?? 0) > 0)
        Aside(_plans(context)),
      Aside(_rest(context)),
    ]);
  }

  Widget _plans(BuildContext context) => HangsOnPlans(
    one['plans'],
    withheld: one['plans_withheld'],
    note: _t(context, 'plansNote'),
    tap: (link) => desk.tap(context, link),
  );

  /// What was found and how grave it is, over the figure behind it, or over its own days where none is followed.
  Widget _found(BuildContext context, Cuts? grip) {
    final title = sentence(context, one['title']) ?? '';

    return Tile(
      title: _t(context, 'foundTitle'),
      beside: SeverityChip('${one['severity']}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(
              header: true,
              child: LargeSentence(
                title,
                style: (title.length < 26 ? FigureSize.high : FigureSize.head).words(context),
              ),
            ),
            if (sentence(context, one['said']) case final said?) ProseText(said),
            // Asked apart: a figure that cannot be drawn takes nothing else with it.
            AsyncSection<Json?>(
              load: () => desk.repository.course(id),
              called: _t(context, 'course'),
              shape: const SizedBox(height: 190),
              builder: (context, course) => course == null
                  ? _Days(one, isLive: _isLive)
                  : _Course(course, high: grip == null ? 148 : 104),
            ),
            AboveGrip(
              grip,
              child: ProseText(
                [
                  '${_t(context, 'seen')}: ${sayMany(context, 'incident.seenTimes', one['seen_times'], {'last': isolated(dayOf(context, one['last_seen_at']) ?? notKnown(context))})}',
                  if ((shareOf(one['reopened_times']) ?? 0) case final again when again > 0)
                    sayMany(context, 'incident.reopened', again),
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// What it waits for and the one act that moves it on; what else can be done with it is behind one word.
  Widget _next(BuildContext context, Cuts? grip) {
    final waits = _waits;
    final way = _way;
    final came = _came;
    final acts = _acts(context);
    final onWay = way == null || !_isLive ? const <PageAct>[] : workActs(context, desk, way);
    final isStep = waits == 'way' && const {'approved', 'underway'}.contains(way?['state']);
    final isMine = desk.mayPrepare && (waits == 'take' || waits == 'choose' || isStep);
    final steps = ['detect', 'diagnose', 'approve', 'work', 'measure', 'learn'];
    final last = rowsOf(one['history']).firstOrNull;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: switch (mapOf(came?['result'])['outcome'] ?? one['state']) {
        'settled' || 'reached' => (hues) => hues.teal,
        'missed' => (hues) => hues.amber,
        'worse' => (hues) => hues.coral,
        _ => null,
      },
      grip: grip,
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall;
          Widget large(String? words) =>
              LargeSentence(words ?? notKnown(context), style: context.type.headlineSmall);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: Semantics(
                  header: true,
                  child: Headline(switch (waits) {
                    'take' => _t(context, 'urgency'),
                    'choose' => _t(context, 'chooseNow'),
                    'way' => sentence(context, way!['state_said']) ?? '',
                    _ =>
                      came != null
                          ? say(context, 'work.result')
                          : _isLive
                          ? _t(context, 'nothingNow')
                          : sentence(context, one['state_said']) ?? '',
                  }),
                ),
              ),
              if (waits == 'take') ...[
                large(sentence(context, one['urgency_said'])),
                ProseText('${_t(context, 'holder')}: ${_t(context, 'nobody')}${_raised(context)}'),
              ] else if (waits == 'choose') ...[
                for (final offered in _offered) _choice(context, offered),
              ] else if (waits == 'rest') ...[
                if (one['quiet_until'] != null && one['state'] == 'snoozed')
                  large(
                    _t(context, 'quietUntil', {
                      'day': isolated(dayOf(context, one['quiet_until']) ?? ''),
                    }),
                  ),
                if (came != null)
                  _whatCame(context, came)
                else if (one['verdict'] case final verdict?) ...[
                  large(say(context, 'verdicts.$verdict')),
                  Text(_t(context, 'verdict'), style: small),
                ] else if (_isLive)
                  large(sentence(context, one['closes']))
                else if (one['state'] != 'snoozed' && last != null) ...[
                  large(sentence(context, last['said'])),
                  Text(moment(context, last['at']) ?? notKnown(context), style: small),
                ],
              ],
              if (waits == 'way') _onWay(context, way!, isLeading: true),
              StageBar(
                steps: [for (final step in steps) _t(context, 'steps.$step')],
                at: steps.indexOf(stepOf(one)),
              ),
              if (waits != 'take' && _isLive)
                ProseText(
                  '${_t(context, 'holder')}: ${switch (mapOrNull(one['holder'])) {
                    final holder? => named(holder['name']),
                    null => _t(context, 'nobody'),
                  }}. ${_t(context, 'urgency')}: ${sentence(context, one['urgency_said']) ?? notKnown(context)}${_raised(context)}',
                  style: small,
                ),
              if (way != null && _isLive && waits != 'way') _onWay(context, way, isLeading: false),
              if (acts.isEmpty)
                ProseText(say(context, 'acts.none'), style: small)
              else if (isStep)
                ActBar(first: onWay.first, others: [...onWay.skip(1), ...acts])
              else
                ActBar(
                  firm: waits == 'take',
                  first: acts.first,
                  others: [...acts.skip(1), if (waits == 'way') ...onWay],
                ),
            ],
          );
        },
      ),
    );
  }

  /// That it was raised because nobody took it, where it was: said after who has it now.
  String _raised(BuildContext context) => switch (dayOf(context, one['escalated_at'])) {
    final day? => '. ${_t(context, 'escalated', {'day': isolated(day)})}',
    null => '',
  };

  /// A way with what it asks for, chosen where it is named. All that is known of it stands with the others below.
  Widget _choice(BuildContext context, Json way) {
    final about = [
      if (way['weight'] != 'nothing') say(context, 'ways.riskIs.${way['risk'] ?? 'low'}'),
      if (way['weight'] != 'nothing')
        say(context, way['needs_approval'] == true ? 'ways.asksApproval' : 'ways.asksNobody'),
    ];

    return EntryRow(
      name: sentence(context, way['name']) ?? '',
      about: about.isEmpty ? null : _capital(together(Strings.of(context), about)),
      goesOn: desk.mayPrepare,
      onTap: desk.mayPrepare ? () => chooseAct(context, desk, id, way).form!(context) : null,
    );
  }

  /// The way that is being gone: who does it, by when, and whose yes it waits for.
  Widget _onWay(BuildContext context, Json way, {required bool isLeading}) {
    final due = dayOf(context, way['due_on']);
    final hasGone =
        const {'waiting', 'approved'}.contains(way['state']) &&
        way['due_on'] != null &&
        '${way['due_on']}'.compareTo(isoDay(Formats.toBusiness(DateTime.now()))) < 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        LargeSentence(
          sentence(context, way['name']) ?? '',
          style: isLeading ? context.type.headlineSmall : context.type.titleMedium,
        ),
        ProseText(
          together(Strings.of(context), [
            if (!isLeading) ?sentence(context, way['state_said']),
            '${say(context, 'work.holder')}: ${switch (mapOrNull(way['holder'])) {
              final holder? => named(holder['name']),
              null => _t(context, 'nobody'),
            }}',
            if (due != null && way['done_on'] == null && way['is_late'] != true)
              say(context, hasGone ? 'remedies.dayGone' : 'remedies.due', {'day': isolated(due)}),
            if (way['done_on'] != null && way['measure_on'] != null)
              _t(context, 'measuredOn', {'day': isolated(dayOf(context, way['measure_on']) ?? '')}),
          ]),
        ),
        if (way['is_late'] == true)
          StateLine([
            Caution(title: say(context, 'remedies.lateSince', {'day': isolated(due ?? '')})),
          ]),
        if (way['state'] == 'waiting')
          if (desk.toDecisions(context) case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(say(context, 'work.toDecisions'), onPressed: open),
            )
          else
            ProseText(say(context, 'work.decidedElsewhere'), style: context.type.bodySmall),
      ],
    );
  }

  /// Whether it worked and by how much, then of which way and which figure that is said. The figures before and after
  /// stand with the work.
  Widget _whatCame(BuildContext context, Json way) {
    final result = mapOf(way['result']);
    final measure = mapOrNull(way['measure']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        LargeSentence(
          sentence(context, result['outcome_said']) ?? notKnown(context),
          style: context.type.headlineMedium,
        ),
        if (measure != null && result['change'] != null)
          ProseText(
            '${figureName(context, measure)} '
            '${isolated(changeText(context, result['change'], inPoints: result['in_points'] == true))}',
            style: context.type.titleMedium,
          ),
        ProseText(sentence(context, way['name']) ?? ''),
        if (sentence(context, one['closes']) case final closes?)
          ProseText(closes, style: context.type.bodySmall),
      ],
    );
  }

  /// What can be done with it as it stands, the likeliest first.
  List<PageAct> _acts(BuildContext context) {
    if (!desk.mayPrepare) return const [];
    final state = one['state'];
    final isLive = _live.contains(state);
    final repository = desk.repository;
    final today = Formats.toBusiness(DateTime.now());
    final record = sentence(context, one['title']);

    PageAct press(String how, String done) => pressAct(
      _t(context, how),
      send: () => repository.onIncident(id, how),
      done: _t(context, done),
    );

    PageAct ask(
      String how,
      String done,
      List<FormAsk> asks, {
      String? body,
      Json Function(Json answers)? sent,
    }) => askAct(
      _t(context, how),
      record: record,
      body: body,
      asks: () async =>
          (_) => asks,
      send: (answers) => repository.onIncident(
        id,
        how,
        sent?.call(answers) ?? {'note': ?typedIn(answers['note'])},
      ),
      done: _t(context, done),
    );

    final note = _t(context, 'note');
    final verdict = FormAsk.choice(
      'verdict',
      _t(context, 'verdictField'),
      [for (final one in verdicts) (one, say(context, 'verdicts.$one'), null)],
      hint: _t(context, 'verdictHint'),
      required: true,
    );
    Json judged(Json answers) => {'verdict': answers['verdict'], 'note': ?typedIn(answers['note'])};

    return [
      if (state == 'open') press('take', 'taken'),
      if (!isLive) press('wake', 'woken'),
      if (isLive) ...[
        askAct(
          _t(context, 'give'),
          record: record,
          asks: () async {
            final people = await repository.peopleFor(id);

            return (_) => [
              _whom(people, _t(context, 'giveField'), _t(context, 'giveHint'), required: true),
            ];
          },
          send: (answers) => repository.onIncident(id, 'take', {
            'holder_id': int.parse('${answers['holder_id']}'),
          }),
          done: _t(context, 'given'),
        ),
        ask('snooze', 'snoozed', [
          FormAsk.day(
            'until',
            _t(context, 'until'),
            hint: _t(context, 'untilHint'),
            required: true,
            from: today.add(const Duration(days: 1)),
            to: today.add(const Duration(days: 90)),
          ),
          noteAsk('note', note, required: false),
        ], sent: (answers) => {'until': answers['until'], 'note': ?typedIn(answers['note'])}),
        ask('mute', 'muted', [noteAsk('note', note)], body: _t(context, 'muteBody')),
      ],
      // One that is not found any more is over already, and the server closes it no further.
      if (!const {'settled', 'closed'}.contains(state))
        ask('close', 'closed', [verdict, noteAsk('note', note)], sent: judged),
      if (!isLive && one['verdict'] == null)
        ask('judge', 'judged', [verdict, noteAsk('note', note, required: false)], sent: judged),
    ];
  }

  /// What moved in the same days, on two sides: what speaks for the finding, and what speaks against it or would explain it
  /// otherwise. Each is led by how far it moved. What stood still or is not known is named after both, and that together is
  /// not because stands with it always.
  Widget _why(BuildContext context) {
    final diagnosis = mapOf(one['diagnosis']);
    final clues = rowsOf(diagnosis['clues']);
    final withheld = shareOf(diagnosis['withheld']) ?? 0;
    final strings = Strings.of(context);

    String? days(Json clue) =>
        switch ((spanOf(context, clue['days']), spanOf(context, clue['days_before']))) {
          _ when clue['is_sentence'] == true => null,
          (final now?, final before?) => _t(context, 'cluesDays', {
            'now': isolated(now),
            'before': isolated(before),
          }),
          _ => null,
        };
    // The days nearly all of them are of are said once over them, and another span with the one it is of.
    final spans = [for (final clue in clues) ?days(clue)];
    int times(String span) => spans.where((one) => one == span).length;
    final usual = spans.isEmpty
        ? null
        : spans.reduce((most, one) => times(one) > times(most) ? one : most);

    Widget clueRow(Json clue, {required bool isFor}) {
      final isFigure = clue['is_sentence'] != true;
      final (before, now) = (Metric.from(clue['before']), Metric.from(clue['now']));

      return EntryRow(
        name: sentence(context, clue['name']) ?? '',
        about: [
          // On the side of what speaks for it all say so; on the other there are two kinds, and more.
          if (!isFor && (!isFigure || clue['change'] != null))
            ?sentence(context, clue['role_said']),
          ?sentence(context, clue['said']),
          if (days(clue) case final span? when span != usual) span,
        ].join('\n').ifAny,
        figureText: isFigure
            ? changeText(context, clue['change'], inPoints: clue['in_points'] == true)
            : null,
        beneath: isFigure
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Wrap(
                    spacing: Space.two,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      MetricText(before, kind: kindIn(clue['kind'], before)),
                      Text(_t(context, 'became'), style: context.type.bodySmall),
                      MetricText(now, kind: kindIn(clue['kind'], now)),
                    ],
                  ),
                  SaidLines(
                    notesOf(strings, [(_t(context, 'now'), now), (_t(context, 'before'), before)]),
                    isQuiet: true,
                  ),
                ],
              )
            : null,
      );
    }

    const against = {'contradicts', 'alternative'};
    final sides = [
      (
        _t(context, 'sides.for'),
        [
          for (final clue in clues)
            if (clue['role'] == 'supports') clue,
        ],
      ),
      (
        _t(context, 'sides.against'),
        [
          for (final clue in clues)
            if (against.contains(clue['role'])) clue,
        ],
      ),
      (
        null,
        [
          for (final clue in clues)
            if (clue['role'] != 'supports' && !against.contains(clue['role'])) clue,
        ],
      ),
    ];

    return RowPanel(
      title: _t(context, 'why'),
      about: clues.isEmpty && withheld == 0
          ? _t(context, 'whyNone')
          : [?sentence(context, diagnosis['note']), ?usual].join(' '),
      foot: withheld > 0
          ? ProseText(
              sayMany(context, 'incident.whyWithheld', withheld),
              style: context.type.bodySmall,
            )
          : null,
      children: [
        for (final (index, (name, rows)) in sides.indexed)
          if (rows.isNotEmpty) ...[
            if (name != null)
              Padding(
                padding: const EdgeInsets.only(top: Space.four, bottom: Space.one),
                child: Row(
                  spacing: Space.two,
                  children: [
                    PointLight(
                      index == 0 ? context.hues.teal : context.hues.amber,
                      size: Space.two,
                    ),
                    Flexible(
                      child: Semantics(
                        header: true,
                        child: Text(name, style: context.type.labelLarge),
                      ),
                    ),
                  ],
                ),
              ),
            for (final clue in rows) clueRow(clue, isFor: index == 0),
          ],
      ],
    );
  }

  /// What is looked up now and then, each line with how much of it there is: how it is watched, what was found each time,
  /// what lies beside it, who sees it as well, and all that happened.
  Widget _rest(BuildContext context) {
    final strings = Strings.of(context);
    final (findings, history) = (rowsOf(one['findings']), rowsOf(one['history']));
    final connected = rowsOf(one['connected']);
    final parts = rowsOf(one['also_seen_by']);
    final partsWithheld = shareOf(one['parts_withheld']) ?? 0;

    return RowPanel(
      children: [
        FoldRow(name: _t(context, 'told'), about: _t(context, 'toldSays'), within: _told),
        FoldRow(
          name: _t(context, 'findings'),
          about: sayMany(context, 'incident.findingsKept', findings.length),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(_t(context, 'findingsNote'), style: context.type.bodySmall),
              for (final found in findings) _finding(context, found),
            ],
          ),
        ),
        if (parts.isNotEmpty || partsWithheld > 0)
          FoldRow(
            name: _t(context, 'parts'),
            about: parts.isEmpty
                ? sayMany(context, 'incident.partsWithheld', partsWithheld)
                : together(strings, [
                    for (final part in parts) ?sentence(context, part['guardian_name']),
                  ]),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(_t(context, 'partsNote'), style: context.type.bodySmall),
                for (final part in parts)
                  PartTile(
                    part,
                    onTap: desk.tap(context, '/strategy/guardians/${part['guardian']}'),
                  ),
                if (partsWithheld > 0 && parts.isNotEmpty)
                  ProseText(
                    sayMany(context, 'incident.partsWithheld', partsWithheld),
                    style: context.type.bodySmall,
                  ),
              ],
            ),
          ),
        if (connected.isNotEmpty)
          FoldRow(
            name: _t(context, 'connected'),
            figureText: countOf(context, connected.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // What leads here before what follows from it, each said once over its own.
                for (final how in {for (final other in connected) '${other['how']}'}) ...[
                  Text(_t(context, how), style: context.type.labelLarge),
                  for (final other in connected)
                    if ('${other['how']}' == how)
                      EntryRow(
                        name: _named(context, other['title']),
                        about: strings('strategy.parts.severity.${other['severity']}'),
                        lead: PointLight(
                          hueOfGravity('${other['severity']}', context.hues),
                          size: Space.two,
                        ),
                        goesOn: true,
                        onTap: desk.tap(context, '/strategy/incidents/${other['id']}'),
                      ),
                ],
              ],
            ),
          ),
        FoldRow(
          name: _t(context, 'history'),
          about: history.isEmpty
              ? _t(context, 'historyNone')
              : sayMany(context, 'incident.stepsKept', history.length),
          within: (context) => TimeLine([
            for (final step in history)
              Happening(
                _t(context, step['by'] == null ? 'byCenter' : 'by', {
                  'name': named(step['by']),
                  'at': isolated(moment(context, step['at']) ?? notKnown(context)),
                }),
                isolated(sentence(context, step['said']) ?? ''),
                about: step['note'] as String?,
              ),
          ]),
        ),
        if (rowsOf(one['plans']).isEmpty && (shareOf(one['plans_withheld']) ?? 0) == 0)
          EntryRow(
            name: strings('strategy.plans.hangs.title'),
            about: strings('strategy.plans.hangs.none'),
          ),
      ],
    );
  }

  /// The guardian it comes from, how sure it is, how often it was found, and what ends it.
  Widget _told(BuildContext context) {
    final again = shareOf(one['reopened_times']) ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        EntryRow(
          name: sentence(context, one['guardian_name']) ?? '',
          about: sentence(context, one['objective']),
          goesOn: desk.tap(context, '/strategy/guardians/${one['guardian']}') != null,
          onTap: desk.tap(context, '/strategy/guardians/${one['guardian']}'),
        ),
        ConfidenceNote(mapOf(one['confidence'])),
        Pairs([
          (
            _t(context, 'seen'),
            [
              sayMany(context, 'incident.seenTimes', one['seen_times'], {
                'last': isolated(dayOf(context, one['last_seen_at']) ?? notKnown(context)),
              }),
              if (again > 0) sayMany(context, 'incident.reopened', again),
            ].join('\n'),
          ),
          (_t(context, 'dataAsOf'), moment(context, one['data_as_of']) ?? notKnown(context)),
          if (one['closes'] != null && !const {'settled', 'closed'}.contains(one['state']))
            (_t(context, 'closes'), sentence(context, one['closes']) ?? ''),
        ]),
        if (rowsOf(one['missing']).isNotEmpty)
          SaidLines(one['missing'], title: _t(context, 'missingData')),
      ],
    );
  }

  /// One time it was found: what was seen, over which days, how it was worked out and where it is read.
  Widget _finding(BuildContext context, Json found) => FoldRow(
    name: _named(context, found['title']),
    about: [?spanOf(context, found['days']), ?sentence(context, found['said'])].join('\n'),
    within: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(
          [
            ?sentence(context, found['question_name']),
            if (moment(context, found['data_as_of']) case final at?)
              '${_t(context, 'dataAsOf')} ${isolated(at)}',
            ?sentence(context, mapOf(found['look_at'])['said']),
          ].join('\n'),
        ),
        SaidLines(found['method'], title: _t(context, 'method')),
        SaidLines(found['limitations'], title: _t(context, 'limitations')),
        if (desk.tap(context, _recordsOf(found)) case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(_t(context, 'look'), onPressed: open),
          ),
      ],
    ),
  );

  /// The address of the page a finding is read on.
  static String? _recordsOf(Json found) {
    final where = mapOf(mapOf(found['look_at'])['where']);
    final query = {
      for (final MapEntry(:key, :value) in mapOf(where['query']).entries)
        if (value != null) key: '$value',
    };

    return switch (where['route']) {
      final String route => Uri(
        path: route,
        queryParameters: query.isEmpty ? null : query,
      ).toString(),
      _ => null,
    };
  }
}

/// Somebody to give it to.
FormAsk _whom(List<Json> people, String label, String hint, {bool required = false}) =>
    FormAsk.choice('holder_id', label, peopleChoices(people), hint: hint, required: required);

const _work = ['waiting', 'approved', 'underway', 'done', 'measured'];

/// How far an incident came: by the work that goes on and came furthest, or by its result once none does.
String stepOf(Json incident) {
  final states = {for (final way in rowsOf(incident['remedies'])) way['state']};
  final came =
      _work.take(4).where(states.contains).lastOrNull ??
      (states.contains('measured') ? 'measured' : null);

  return switch (came) {
    'waiting' || 'approved' => 'approve',
    'underway' => 'work',
    'done' => 'measure',
    'measured' => 'learn',
    _ => 'diagnose',
  };
}

/// A line of its own begins with a capital, whatever its first word is written like elsewhere.
String _capital(String said) =>
    said.isEmpty ? said : '${said.characters.first.toUpperCase()}${said.characters.skip(1)}';

/// The figure behind an incident by month. One that is not known is a gap and never nought, and the last month is drawn as a
/// part where it is not over.
class _Course extends StatelessWidget {
  const _Course(this.course, {required this.high});

  final Json course;
  final double high;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final points = [
      for (final point in rowsOf(course['points']))
        (
          from: '${listOf(point['days']).firstOrNull}',
          until: listOf(point['days']).lastOrNull,
          metric: Metric.from(point['metric']),
          isWhole: point['is_whole'] != false,
        ),
    ];
    final known = points.where((one) => one.metric.isAvailable).toList();
    // A month that has brought nothing yet is no column, so none is said to be drawn dashed.
    final isPart =
        points.isNotEmpty &&
        !points.last.isWhole &&
        points.last.metric.isAvailable &&
        !(Decimal.tryParse('${points.last.metric.raw}') ?? Decimal.zero).isZero;
    final currency = known.map((one) => one.metric.currency).nonNulls.firstOrNull;
    final kind = kindIn(course['kind'], known.firstOrNull?.metric ?? Metric.missing);
    final name = figureName(context, course);
    final small = context.type.bodySmall;
    final notes = notesOf(strings, [
      for (final one in points) (formats.bucket(one.from, 'month'), one.metric),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        InHue(
          hueOfLine('${course['metric']}') ?? (hues) => hues.violet,
          child: Columns(
            [
              for (final one in points)
                Plot(
                  formats.bucket(one.from, 'month'),
                  one.metric.isAvailable ? Decimal.tryParse('${one.metric.raw}') : null,
                  isPartial: !one.isWhole,
                ),
            ],
            says: '${_t(context, 'course')}: $name',
            measure: Measure(
              currency: currency,
              decimals:
                  known.map((one) => one.metric.decimals).nonNulls.firstOrNull ??
                  (kind == MetricKind.count ? 0 : 1),
              unit: kind == MetricKind.percent ? '%' : '',
            ),
            high: high,
            waitsForFinger: true,
            atRest: Text(
              [
                name,
                if (currency != null) isolated(currency) else if (kind == MetricKind.percent) '(%)',
              ].join(' '),
              style: context.type.titleSmall,
            ),
          ),
        ),
        ProseText(
          [
            if (points.isNotEmpty)
              _t(context, isPart ? 'coursePart' : 'courseSays', {
                'day': isolated(dayOf(context, points.last.until) ?? notKnown(context)),
              }),
            if (course['of_all'] == true) _t(context, 'courseAll'),
          ].join(' '),
          style: small,
        ),
        // Each month may rest on another part of the lines: many such sentences are one line that opens.
        if (notes.length > 2)
          FoldRow(
            name: strings('strategy.phone.study.how'),
            about: [
              for (final (state, word) in const [
                (MetricState.partial, 'metric.partial'),
                (MetricState.estimated, 'metric.estimate'),
              ])
                if (known.any((one) => one.metric.state == state)) strings(word),
            ].join(strings.isArabic ? '، ' : ', ').ifAny,
            within: (context) => SaidLines(notes, isQuiet: true),
          )
        else
          SaidLines(notes, isQuiet: true),
      ],
    );
  }
}

/// The days of an incident itself, where no figure is followed: from the first sign to the last, a bead on each day
/// something was done about it.
class _Days extends StatelessWidget {
  const _Days(this.one, {required this.isLive});

  final Json one;
  final bool isLive;

  @override
  Widget build(BuildContext context) {
    final days = [
      for (final at in [
        one['opened_at'],
        for (final step in rowsOf(one['history'])) step['at'],
        one['last_seen_at'],
      ])
        if (at case final String at) ?DateTime.tryParse(at),
    ]..sort();
    final none = ProseText(_t(context, 'courseNone'), style: context.type.bodySmall);
    if (days.isEmpty) return none;
    final to = isLive ? DateTime.now() : days.last;
    if (to.difference(days.first).inDays < 1) return none;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        InHue(
          (hues) => hueOfGravity('${one['severity']}', hues) ?? hues.teal,
          child: LifeLine(
            from: days.first,
            to: to,
            starts: dayOf(context, days.first.toIso8601String()) ?? '',
            ends: isLive
                ? Strings.of(context)('legal.when.today')
                : dayOf(context, days.last.toIso8601String()) ?? '',
            happened: days,
          ),
        ),
        none,
      ],
    );
  }
}

/// How far a figure moved, and the two it moved between: each over a bar, on one scale, the present one in the colour of
/// the page and the other in the measure's grey. One that is not known has its reason and no bar.
class ChangeRow extends StatelessWidget {
  const ChangeRow(
    this.label,
    this.change, {
    super.key,
    required this.inPoints,
    required this.figures,
    required this.kind,
    this.current = 0,
  });

  final String label;
  final Object? change;
  final bool inPoints;

  /// What each is called and the figure as the server sent it, in the order they are told.
  final List<(String, Object?)> figures;
  final Object? kind;

  /// Which of them is the later one.
  final int current;

  static double? _length(Metric metric) =>
      metric.isAvailable ? double.tryParse('${metric.decimal}') : null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = [for (final (name, figure) in figures) (name, Metric.from(figure))];
    final lengths = [for (final (_, metric) in read) _length(metric)];
    final most = lengths.nonNulls.fold(0.0, math.max);
    // What lies below nought has no length beside what lies above it.
    final isDrawn = most > 0 && lengths.nonNulls.every((one) => one >= 0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        MergeSemantics(
          child: Wrap(
            spacing: Space.two,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(changeText(context, change, inPoints: inPoints), style: context.type.titleLarge),
              Text(label, style: context.type.bodySmall),
            ],
          ),
        ),
        for (final (index, (name, metric)) in read.indexed)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              FigureRow(
                start: Text(name, style: context.type.bodySmall),
                end: MetricText(metric, kind: kindIn(kind, metric)),
              ),
              if (isDrawn && lengths[index] != null)
                InHue(
                  (hues) => index == current ? hues.violet : hues.mute,
                  child: Bullet(value: lengths[index], of: most, high: 8),
                ),
            ],
          ),
        SaidLines(notesOf(strings, read), isQuiet: true),
      ],
    );
  }
}
