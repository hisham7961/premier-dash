/// One incident from the first sign to its result: what was found, what is done about it, what moved with
/// it, the ways beside one another, and everything that happened.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/draw/bars.dart' show Bullet;
import '../../../kit/light.dart' show InHue;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/record.dart';
import '../parts/hangs.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../strategy_page.dart';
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

const _live = {'open', 'taken'};

class _Incident extends StatelessWidget {
  const _Incident(this.one, {required this.id, required this.desk});

  final Json one;
  final int id;
  final GuardDesk desk;

  @override
  Widget build(BuildContext context) {
    final chosen = [
      for (final way in rowsOf(one['remedies']))
        if (way['state'] != 'offered' && way['weight'] != 'nothing') way,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _facts(context),
        if (_parts case final parts when parts.isNotEmpty || _partsWithheld > 0)
          RowsCard(
            title: _t(context, 'parts'),
            note: _t(context, 'partsNote'),
            rows: [
              for (final part in parts)
                PartTile(part, onTap: desk.tap(context, '/strategy/guardians/${part['guardian']}')),
            ],
            foot: [
              if (_partsWithheld > 0)
                ProseText(
                  sayMany(context, 'incident.partsWithheld', _partsWithheld),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
            ],
          ),
        if (chosen.isNotEmpty) RemedyWork(chosen, desk: desk),
        // Asked apart: a figure that cannot be drawn takes nothing else with it.
        AsyncSection<Json?>(
          load: () => desk.repository.course(id),
          rows: 4,
          builder: (context, course) => _Course(course),
        ),
        _why(context),
        WaysCompared(one, desk: desk),
        HangsOnPlans(
          one['plans'],
          withheld: one['plans_withheld'],
          note: _t(context, 'plansNote'),
          tap: (link) => desk.tap(context, link),
        ),
        _findings(context),
        ..._history(context),
      ],
    );
  }

  /// What other guardians see of the same matter.
  List<Json> get _parts => rowsOf(one['also_seen_by']);
  num get _partsWithheld => shareOf(one['parts_withheld']) ?? 0;

  Widget _facts(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final again = shareOf(one['reopened_times']) ?? 0;
    final steps = ['detect', 'diagnose', 'approve', 'work', 'measure', 'learn'];
    final acts = _acts(context);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            header: true,
            child: ProseText(sentence(context, one['title']) ?? '', style: theme.headlineSmall),
          ),
          if (sentence(context, one['said']) case final said?) ProseText(said),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              StateChip(sentence(context, one['state_said']) ?? '', signalOfIncident(one['state'])),
              SeverityChip('${one['severity']}'),
            ],
          ),
          StageBar(
            steps: [for (final step in steps) _t(context, 'steps.$step')],
            at: steps.indexOf(stepOf(one)),
          ),
          FactRow(
            _t(context, 'urgency'),
            value: sentence(context, one['urgency_said']) ?? notKnown(context),
          ),
          ConfidenceNote(mapOf(one['confidence'])),
          FactRow(
            _t(context, 'holder'),
            value: switch (mapOrNull(one['holder'])) {
              final holder? => named(holder['name']),
              null => _t(context, 'nobody'),
            },
          ),
          if (one['escalated_at'] case final at?)
            SaidLines(
              _t(context, 'escalated', {'day': isolated(dayOf(context, at) ?? '')}),
              isQuiet: true,
            ),
          if (one['quiet_until'] != null && one['state'] == 'snoozed')
            ProseText(
              _t(context, 'quietUntil', {
                'day': isolated(dayOf(context, one['quiet_until']) ?? ''),
              }),
            ),
          FactRow(
            _t(context, 'seen'),
            value: sayMany(context, 'incident.seenTimes', one['seen_times'], {
              'last': isolated(dayOf(context, one['last_seen_at']) ?? notKnown(context)),
            }),
          ),
          if (again > 0) SaidLines(sayMany(context, 'incident.reopened', again), isQuiet: true),
          if (one['closes'] != null && !const {'settled', 'closed'}.contains(one['state']))
            FactRow(_t(context, 'closes'), value: sentence(context, one['closes'])),
          FactRow(
            _t(context, 'dataAsOf'),
            value: moment(context, one['data_as_of']) ?? notKnown(context),
          ),
          if (one['verdict'] case final verdict?)
            FactRow(_t(context, 'verdict'), value: say(context, 'verdicts.$verdict')),
          if (desk.tap(context, '/strategy/guardians/${one['guardian']}') case final open?)
            LinkLine(
              '${_t(context, 'guardian')}: ${sentence(context, one['guardian_name']) ?? ''}',
              open,
              below: SaidLines(one['objective'], isQuiet: true),
            )
          else
            FactRow(_t(context, 'guardian'), value: sentence(context, one['guardian_name'])),
          if (acts.isEmpty)
            ProseText(say(context, 'acts.none'), style: theme.bodySmall)
          else
            ActBar(first: acts.first, others: acts.sublist(1)),
        ],
      ),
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

  /// What moved in the same days. The sentence that together is not because stands with it always.
  Widget _why(BuildContext context) {
    final diagnosis = mapOf(one['diagnosis']);
    final clues = rowsOf(diagnosis['clues']);
    final withheld = shareOf(diagnosis['withheld']) ?? 0;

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

    return RowsCard(
      title: _t(context, 'why'),
      note: [?sentence(context, diagnosis['note']), ?usual].join(' '),
      empty: withheld > 0 ? null : _t(context, 'whyNone'),
      rows: [
        for (final clue in clues)
          RowTile(
            title: sentence(context, clue['name']) ?? '',
            chips: [
              StateChip(sentence(context, clue['role_said']) ?? '', signalOfClue(clue['role'])),
            ],
            lines: [sentence(context, clue['said']), if (days(clue) != usual) days(clue)],
            children: [
              // One that is no figure is a sentence, with nothing beside it.
              if (clue['is_sentence'] != true)
                ChangeRow(
                  _t(context, 'change'),
                  clue['change'],
                  inPoints: clue['in_points'] == true,
                  figures: [
                    (_t(context, 'now'), clue['now']),
                    (_t(context, 'before'), clue['before']),
                  ],
                  kind: clue['kind'],
                ),
            ],
          ),
      ],
      foot: [
        if (withheld > 0)
          ProseText(
            sayMany(context, 'incident.whyWithheld', withheld),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
  }

  Widget _findings(BuildContext context) => RowsCard(
    title: _t(context, 'findings'),
    note: _t(context, 'findingsNote'),
    most: 4,
    head: [
      if (rowsOf(one['missing']).isNotEmpty)
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
          child: SaidLines(one['missing'], title: _t(context, 'missingData')),
        ),
    ],
    rows: [
      for (final found in rowsOf(one['findings']))
        RowTile(
          title: isolated(sentence(context, found['title']) ?? ''),
          lines: [
            sentence(context, found['said']),
            sentence(context, found['question_name']),
            spanOf(context, found['days']),
            if (moment(context, found['data_as_of']) case final at?)
              '${_t(context, 'dataAsOf')} ${isolated(at)}',
            sentence(context, mapOf(found['look_at'])['said']),
          ],
          children: [
            if (desk.tap(context, _recordsOf(found)) case final open?)
              LinkLine(_t(context, 'look'), open),
            Folded(
              bare: true,
              title: _t(context, 'method'),
              children: [
                SaidLines(found['method']),
                const SizedBox(height: 8),
                SaidLines(found['limitations'], title: _t(context, 'limitations')),
              ],
            ),
          ],
        ),
    ],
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

  List<Widget> _history(BuildContext context) {
    final connected = rowsOf(one['connected']);

    return [
      if (connected.isNotEmpty)
        RowsCard(
          title: _t(context, 'connected'),
          rows: [
            for (final other in connected)
              RowTile(
                title: isolated(sentence(context, other['title']) ?? ''),
                chips: [SeverityChip('${other['severity']}')],
                lines: [_t(context, '${other['how']}')],
                onTap: desk.tap(context, '/strategy/incidents/${other['id']}'),
              ),
          ],
        ),
      RowsCard(
        title: _t(context, 'history'),
        empty: _t(context, 'historyNone'),
        most: 6,
        rows: [
          for (final step in rowsOf(one['history']))
            RowTile(
              title: isolated(sentence(context, step['said']) ?? ''),
              lines: [
                _t(context, step['by'] == null ? 'byCenter' : 'by', {
                  'name': named(step['by']),
                  'at': isolated(moment(context, step['at']) ?? notKnown(context)),
                }),
              ],
              children: [if (step['note'] case final String note) QuoteText(note)],
            ),
        ],
      ),
    ];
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

/// The figure behind an incident by month. One that is not known is a gap and never nought, and the last
/// month is drawn as a part where it is not over.
class _Course extends StatelessWidget {
  const _Course(this.course);

  final Json? course;

  @override
  Widget build(BuildContext context) {
    final course = this.course;
    if (course == null) {
      return SectionCard(title: _t(context, 'course'), child: ProseText(_t(context, 'courseNone')));
    }

    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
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
    final isPart = points.isNotEmpty && !points.last.isWhole;
    final currency = known.map((one) => one.metric.currency).nonNulls.firstOrNull;
    final kind = kindIn(course['kind'], known.firstOrNull?.metric ?? Metric.missing);
    final whole = known.where((one) => one.isWhole).toList();

    return SectionCard(
      title: _t(context, 'course'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Text(
            [
              figureName(context, course),
              if (currency != null) isolated(currency) else if (kind == MetricKind.percent) '(%)',
            ].join(' '),
            style: Theme.of(context).textTheme.titleSmall,
          ),
          // The last two months that are whole say in words where the line is going.
          for (final one in whole.length > 2 ? whole.sublist(whole.length - 2) : whole)
            FigureRow(
              start: Text(formats.bucket(one.from, 'month'), style: small),
              end: MetricText(one.metric, kind: kind),
            ),
          if (points.isNotEmpty)
            ProseText(
              _t(context, isPart ? 'coursePart' : 'courseSays', {
                'day': isolated(dayOf(context, points.last.until) ?? notKnown(context)),
              }),
              style: small,
            ),
          if (course['of_all'] == true) ProseText(_t(context, 'courseAll'), style: small),
          TrendChart(
            points: [
              for (final one in points)
                {'bucket': one.from, 'value': one.metric.isAvailable ? '${one.metric.raw}' : null},
            ],
            currency: currency,
            decimals:
                known.map((one) => one.metric.decimals).nonNulls.firstOrNull ??
                (kind == MetricKind.count ? 0 : 1),
            partialFrom: isPart ? points.length - 1 : null,
            grain: 'month',
          ),
          SaidLines([
            for (final note in notesOf(strings, [
              for (final one in points) (formats.bucket(one.from, 'month'), one.metric),
            ]))
              note,
          ], isQuiet: true),
        ],
      ),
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
