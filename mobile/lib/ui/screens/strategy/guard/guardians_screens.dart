/// The guardians of a company, and one of them: when it looked and looks again, what it asks, how it
/// watches and what it learned.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asked_acts.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'guard_words.dart';
import 'watching_form.dart';

class GuardiansScreen extends StatelessWidget {
  const GuardiansScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.guard',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);

      return [
        ProseText(say(context, 'guardians.subtitle'), style: Theme.of(context).textTheme.bodySmall),
        AsyncSection<Json>(
          load: desk.repository.standing,
          rows: 8,
          panel: true,
          builder: (context, now) => _Standing(now, desk: desk),
        ),
      ];
    },
  );
}

class _Standing extends StatelessWidget {
  const _Standing(this.now, {required this.desk});

  final Json now;
  final GuardDesk desk;

  bool get _isWithheld => (shareOf(now['withheld']) ?? 0) > 0;

  @override
  Widget build(BuildContext context) {
    final late = [
      for (final one in rowsOf(now['guardians']))
        if (one['is_late'] == true) one,
    ].length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (now['is_working'] != true)
          NoteBox(tone: Urgency.warning, lines: [say(context, 'guardians.paused')]),
        if (late > 0)
          NoteBox(
            tone: Urgency.warning,
            title: sayMany(context, 'guardians.late', late),
            lines: [say(context, 'guardians.lateBody')],
          ),
        _now(context),
        if (_begins) _beginWith(context),
        if (rowsOf(now['in_part']) case final seen when seen.isNotEmpty)
          RowsCard(
            title: say(context, 'guardians.inPart'),
            note: say(context, 'guardians.inPartNote'),
            rows: [for (final one in seen) PartTile(one)],
          ),
        RowsCard(
          title: say(context, 'guardians.list'),
          rows: [
            for (final one in _gravestFirst(now['guardians']))
              if (one['is_connected'] != true) _guardian(context, one),
          ],
        ),
        if (rowsOf(now['guardians']).any((one) => one['is_connected'] == true))
          RowsCard(
            title: say(context, 'guardians.connected'),
            note: say(context, 'guardians.connectedNote'),
            rows: [
              for (final one in _gravestFirst(now['guardians']))
                if (one['is_connected'] == true) _guardian(context, one),
            ],
          ),
        SourcesCard(
          rowsOf(now['sources']),
          title: say(context, 'guardians.sources'),
          note: say(context, 'guardians.sourcesNote'),
        ),
      ],
    );
  }

  bool get _begins {
    final all = rowsOf(now['begin_with']);

    return all.length > 1 || all.any((one) => rowsOf(one['with']).isNotEmpty);
  }

  /// What to begin with, and what may belong to it.
  Widget _beginWith(BuildContext context) => RowsCard(
    title: say(context, 'guardians.begin'),
    note: say(context, 'guardians.beginNote'),
    rows: [
      for (final one in rowsOf(now['begin_with']))
        RowTile(
          title: isolated(sentence(context, one['title']) ?? ''),
          chips: [SeverityChip('${one['severity']}')],
          lines: [
            sentence(context, one['because_said']),
            if (rowsOf(one['with']) case final others when others.isNotEmpty)
              '${say(context, 'guardians.with')}: ${together(Strings.of(context), [for (final other in others) isolated(sentence(context, other['title']) ?? '')])}',
          ],
          onTap: desk.tap(context, '/strategy/incidents/${one['id']}'),
        ),
    ],
  );

  Widget _now(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final open = totalOf(now['open']);

    return SectionCard(
      title: say(context, 'guardians.open'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          if (open > 0) ...[
            Text(countOf(context, open), style: theme.headlineMedium),
            OpenCounts(now['open'], desk: desk),
          ] else if (now['last_look_at'] == null)
            ProseText(say(context, 'guardians.neverLooked'), style: theme.titleMedium)
          // What is withheld is open as well: nothing is not said beside it.
          else if (!_isWithheld)
            ProseText(say(context, 'guardians.nothingOpen'), style: theme.titleMedium),
          if (putOffOf(context, now['put_off']) case final words?)
            ProseText(words, style: theme.bodySmall),
          if (_isWithheld)
            ProseText(
              sayMany(context, 'guardians.withheld', now['withheld']),
              style: theme.bodySmall,
            ),
          if (desk.tap(context, '/strategy/incidents') case final open?)
            LinkLine(say(context, 'pages.incidents'), open),
          FactRow(
            say(context, 'guardians.lastLook'),
            value: moment(context, now['last_look_at']) ?? say(context, 'guardians.never'),
          ),
          FactRow(
            say(context, 'guardians.dataAsOf'),
            value: moment(context, now['data_as_of']) ?? notKnown(context),
          ),
          FactRow(
            say(context, 'guardians.remedies'),
            value: countOf(context, now['remedies_going']),
          ),
          if (desk.tap(context, '/strategy/remediation') case final open?)
            LinkLine(say(context, 'pages.remediation'), open),
        ],
      ),
    );
  }

  /// Whose finds are the gravest comes first, and among equals the order of the server stays.
  List<Json> _gravestFirst(Object? guardians) {
    int place(Json one) => one['is_on'] == false || openOf(one['open']).isEmpty
        ? severities.length
        : severities.indexOf(openOf(one['open']).first.$1);

    return [
      for (var at = 0; at <= severities.length; at++)
        for (final one in rowsOf(guardians))
          if (place(one) == at) one,
    ];
  }

  Widget _guardian(BuildContext context, Json one) {
    final ran = mapOrNull(one['last_run']);
    final isOn = one['is_on'] == true;
    final looked = moment(context, one['looked_at']);

    return RowTile(
      title: sentence(context, one['name']) ?? '',
      chips: [
        if (!isOn) StateChip(say(context, 'guardians.off'), Signal.none),
        if (isOn && one['is_late'] == true)
          StateChip(say(context, 'guardians.lateOne'), Signal.warning),
        for (final (severity, count) in openOf(one['open'])) SeverityCount(severity, count),
      ],
      lines: [
        sentence(context, one['objective']),
        if (totalOf(one['open']) == 0)
          say(
            context,
            looked == null
                ? 'guardians.notKnown'
                : _isWithheld
                ? 'guardians.nothingYouSee'
                : 'guardians.nothing',
          ),
        putOffOf(context, one['put_off']),
        '${say(context, 'guardians.last')}: ${together(Strings.of(context), [isolated(looked ?? say(context, 'guardians.never')), if (ran != null && ran['state'] != 'done') sentence(context, ran['state_said'])])}',
        if (nextLook(context, one) case final next?) '${say(context, 'guardians.next')}: $next',
      ],
      onTap: desk.tap(context, '/strategy/guardians/${one['key']}'),
    );
  }
}

/// A matter as one guardian sees it, in its own words.
class PartTile extends StatelessWidget {
  const PartTile(this.part, {super.key, this.onTap});

  final Json part;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => RowTile(
    title: isolated(sentence(context, part['title']) ?? ''),
    chips: [SeverityChip('${part['severity']}')],
    lines: [sentence(context, part['said']), sentence(context, part['guardian_name'])],
    onTap: onTap,
  );
}

/// When it looks again. Nothing for one that is off.
String? nextLook(BuildContext context, Json one) => one['is_on'] != true
    ? null
    : one['is_waiting_to_look'] == true
    ? say(context, 'guardians.waiting')
    : one['heard_since'] != null
    ? say(context, 'guardians.heard')
    : isolated(moment(context, one['next_look_at']) ?? notKnown(context));

class SeverityCount extends StatelessWidget {
  const SeverityCount(this.severity, this.count, {super.key});

  final String severity;
  final int count;

  @override
  Widget build(BuildContext context) => StateChip(
    '${gravity(context, severity)} ${isolated(countOf(context, count))}',
    switch (severity) {
      // The colours of the mark on a row.
      'critical' => Signal.danger,
      'high' => Signal.warning,
      'medium' => Signal.info,
      _ => Signal.none,
    },
  );
}

/// How many are open, by how grave they are, each the way to those.
class OpenCounts extends StatelessWidget {
  const OpenCounts(this.open, {super.key, required this.desk});

  final Object? open;
  final GuardDesk desk;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 12,
    children: [
      for (final (severity, count) in openOf(open))
        Semantics(
          button: true,
          child: InkWell(
            onTap: desk.tap(context, '/strategy/incidents?severity=$severity'),
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 44, minWidth: 44),
              child: Align(widthFactor: 1, heightFactor: 1, child: SeverityCount(severity, count)),
            ),
          ),
        ),
    ],
  );
}

class GuardianScreen extends StatelessWidget {
  const GuardianScreen({super.key, required this.auth, required this.filters, required this.of});

  final AuthController auth;
  final FiltersController filters;

  /// Its key: `revenue`.
  final String of;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.guardian',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);

      return [
        RecordSection(
          load: () => desk.repository.guardian(of),
          builder: (context, one) => _Guardian(one, desk: desk),
        ),
      ];
    },
  );
}

class _Guardian extends StatelessWidget {
  const _Guardian(this.one, {required this.desk});

  final Json one;
  final GuardDesk desk;

  String get _key => '${one['key']}';
  Json get _settings => mapOf(one['settings']);
  Json? get _latest => mapOrNull(one['latest']);
  bool get _isOn => one['is_on'] == true;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'guardian.$key', args);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      PageHead(
        title: sentence(context, one['name']) ?? '',
        lines: [sentence(context, one['objective'])],
      ),
      if (!_isOn)
        NoteBox(
          tone: Urgency.warning,
          lines: [_t(context, 'offBody'), ?costOfADay(context, one['costs'])],
        )
      else if (one['is_late'] == true)
        NoteBox(
          tone: Urgency.warning,
          title: say(context, 'guardians.lateOne'),
          lines: [say(context, 'guardians.lateBody')],
        ),
      _standing(context),
      _questions(context),
      _learned(context),
      _watches(context),
      if (_latest case final look?)
        SourcesCard(rowsOf(look['sources']), title: _t(context, 'sources')),
      ..._history(context),
    ],
  );

  Widget _standing(BuildContext context) {
    final look = _latest;
    final mayLook = desk.mayPrepare && _isOn && one['is_waiting_to_look'] != true;

    return SectionCard(
      title: _t(context, 'standing'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FactRow(_t(context, 'state'), value: _t(context, _isOn ? 'on' : 'off')),
          FactRow(
            _t(context, 'last'),
            value: look == null
                ? say(context, 'guardians.never')
                : _t(context, 'lastBy', {
                    'day': isolated(moment(context, look['started_at']) ?? ''),
                    'why': sentence(context, look['because_said']) ?? '',
                  }),
          ),
          if (look != null && look['state'] != 'done') SaidLines(look['state_said'], isQuiet: true),
          if (nextLook(context, one) case final next?) FactRow(_t(context, 'next'), value: next),
          FactRow(
            _t(context, 'looked'),
            value: spanOf(context, look?['days']) ?? notKnown(context),
          ),
          FactRow(
            _t(context, 'dataAsOf'),
            value: moment(context, look?['data_as_of']) ?? notKnown(context),
          ),
          if (desk.tap(context, '/strategy/incidents?guardian=$_key') case final open?)
            LinkLine(_t(context, 'incidents'), open),
          if (mayLook)
            ActBar(
              firm: false,
              first: pressAct(
                _t(context, 'look'),
                send: () => desk.repository.look(_key),
                done: _t(context, 'looks'),
              ),
            ),
        ],
      ),
    );
  }

  /// What the last look came to for each question and why, and from which point on something is told.
  Widget _questions(BuildContext context) {
    final checks = rowsOf(_latest?['checks']);

    (String, Signal, String?) resultOf(Json question) {
      if (question['is_asked'] != true) return (_t(context, 'leftOut'), Signal.none, null);
      if (question['set_aside'] == true) return (_t(context, 'setAside'), Signal.warning, null);

      return switch (checks.where((one) => one['question'] == question['key']).firstOrNull) {
        final check? => (
          sentence(context, check['state_said']) ?? '',
          signalOfCheck(check['state']),
          sentence(context, check['why']),
        ),
        null => (_t(context, 'notLooked'), Signal.none, null),
      };
    }

    String limit(Json one) {
      final name = sentence(context, one['name']) ?? '';
      final said = '$name: ${valueText(Strings.of(context), one['value']) ?? notKnown(context)}';
      final usual = valueText(Strings.of(context), one['usual']);

      return '${one['value']}' == '${one['usual']}' || usual == null
          ? said
          : '$said (${_t(context, 'usual', {'value': usual})})';
    }

    return RowsCard(
      title: _t(context, 'questions'),
      note: _t(context, 'questionsNote'),
      head: [
        // What held the whole look back stands above the questions, which were then not asked.
        for (final held in checks)
          if (held['question'] == null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 4,
                children: [
                  StateChip(
                    sentence(context, held['state_said']) ?? '',
                    signalOfCheck(held['state']),
                  ),
                  SaidLines(held['why']),
                ],
              ),
            ),
      ],
      rows: [
        for (final question in rowsOf(_settings['questions']))
          if (resultOf(question) case (final words, final signal, final why))
            RowTile(
              title: sentence(context, question['name']) ?? '',
              chips: [StateChip(words, signal)],
              lines: [
                why,
                rowsOf(question['limits']).isEmpty
                    ? '${_t(context, 'limitsOf')}: ${_t(context, 'noLimits')}'
                    : '${_t(context, 'limitsOf')}: '
                          '${together(Strings.of(context), [for (final one in rowsOf(question['limits'])) limit(one)])}',
              ],
            ),
      ],
    );
  }

  Widget _learned(BuildContext context) {
    final learned = mapOf(one['learned']);
    final remedies = mapOf(learned['remedies']);
    final judged = shareOf(learned['judged']) ?? 0;
    final suggestion = rowsOf(one['proposals'])
        .where((one) => one['state'] == 'suggested')
        .firstOrNull;
    final told = mapOrNull(one['forecasts']);

    return SectionCard(
      title: _t(context, 'learned'),
      subtitle: _t(context, 'learnedNote'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (suggestion != null) ...[_suggestion(context, suggestion), const SizedBox(height: 8)],
          FactRow(
            _t(context, 'judged'),
            value: judged > 0 ? countOf(context, judged) : _t(context, 'judgedNone'),
          ),
          if (judged > 0) ...[
            FactRow(_t(context, 'rightShare'), value: shareIn(context, learned['right_percent'])),
            FactRow(_t(context, 'falseAlarms'), value: countOf(context, learned['false_alarms'])),
            FactRow(_t(context, 'known'), value: countOf(context, learned['known'])),
            FactRow(
              _t(context, 'notWorthIt'),
              value: countOf(context, learned['not_worth_it'] ?? 0),
            ),
          ],
          FactRow(
            _t(context, 'came'),
            value: remedies.values.any((count) => (shareOf(count) ?? 0) > 0)
                ? _t(context, 'cameOf', {
                    for (final how in const ['reached', 'partly', 'missed', 'worse', 'unknown'])
                      how: countOf(context, remedies[how] ?? 0),
                  })
                : _t(context, 'cameNone'),
          ),
          if (told != null) ...[
            FactRow(
              _t(context, 'forecasts'),
              value: told['off_on_average'] == null
                  ? sayMany(context, 'guardian.forecastsFew', told['checked'])
                  : _t(context, 'forecastsSaid', {
                      'percent': shareIn(context, told['off_on_average']),
                      'checked': countOf(context, told['checked']),
                      'within': countOf(context, told['within']),
                    }),
            ),
            if (desk.tap(context, '/strategy/forecasts') case final open?)
              LinkLine(_t(context, 'forecastsTo'), open),
          ],
        ],
      ),
    );
  }

  /// The change the center draws from what people judged. It holds once it was asked for and approved.
  Widget _suggestion(BuildContext context, Json suggestion) {
    final learned = mapOrNull(suggestion['learned']);

    return NoteBox(
      tone: Urgency.info,
      title: _t(context, 'suggestion'),
      lines: [
        learned == null
            ? _t(context, 'suggestionWithheld')
            : _t(context, 'suggestionBody', {
                'judged': countOf(context, learned['judged']),
                'falseAlarms': countOf(context, learned['false_alarms']),
              }),
        ...sentencesOf(Strings.of(context), suggestion['changes']),
      ],
      action: !desk.mayAdminister
          ? null
          : ActBar(
              firm: false,
              first: askAct(
                _t(context, 'adopt'),
                body: _t(context, 'approvalBody'),
                head: [SaidLines(suggestion['changes'])],
                asks: () async =>
                    (_) => [
                      noteAsk('because', _t(context, 'because'), hint: _t(context, 'becauseHint')),
                    ],
                send: (answers) =>
                    desk.repository.adopt(_key, suggestion['id'], '${answers['because']}'.trim()),
                done: _t(context, 'requested'),
              ),
              others: [
                pressAct(
                  _t(context, 'dismiss'),
                  send: () => desk.repository.dismiss(suggestion['id']),
                  done: _t(context, 'dismissed'),
                ),
              ],
            ),
    );
  }

  String _budget(BuildContext context, Json set) {
    final said = [
      if (set['minutes_a_day'] case final minutes?)
        sayMany(context, 'guardian.minutesADay', minutes),
      if (set['opens_tasks'] == true)
        if (set['tasks_a_day'] case final tasks?) sayMany(context, 'guardian.tasksAtMost', tasks),
    ];

    return said.isEmpty ? _t(context, 'noBudget') : said.join(' ');
  }

  Widget _watches(BuildContext context) {
    final set = _settings;
    final told = [for (final person in rowsOf(one['told_to'])) named(person['name'])];

    return SectionCard(
      title: _t(context, 'watches'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (label, value) in [
            ('often', oftenOf(context, set)),
            (
              'hears',
              set['hears_changes'] == true
                  ? _t(context, 'hearsYes', {'hours': countOf(context, set['rest_hours'])})
                  : _t(context, 'hearsNo'),
            ),
            ('tells', gravity(context, '${set['tells_from']}')),
            ('told', told.isEmpty ? _t(context, 'toldAll') : together(Strings.of(context), told)),
            ('tasks', _t(context, set['opens_tasks'] == true ? 'tasksYes' : 'tasksNo')),
            ('aDay', _budget(context, set)),
            ('quiet', sayMany(context, 'guardian.quietDays', set['quiet_days'])),
            ('sensitivity', say(context, 'sensitivities.${set['sensitivity']}')),
            ('back', countOf(context, set['look_back_days'])),
            ('ahead', countOf(context, set['horizon_days'])),
            ('priority', say(context, 'priorities.${set['priority']}')),
          ])
            FactRow(_t(context, label), value: value),
          if (costOfADay(context, one['costs']) case final cost?)
            ProseText(cost, style: Theme.of(context).textTheme.bodySmall),
          if (desk.mayAdminister) ...[
            const SizedBox(height: 6),
            ActBar(firm: false, first: watchingAct(context, one, desk: desk)),
            const SizedBox(height: 6),
            ProseText(_t(context, 'limitsOnTheWeb'), style: Theme.of(context).textTheme.bodySmall),
          ],
        ],
      ),
    );
  }

  String _who(BuildContext context, Json change) =>
      say(context, change['by'] == null ? 'incident.byCenter' : 'incident.by', {
        'name': named(change['by']),
        'at': isolated(moment(context, change['at']) ?? notKnown(context)),
      });

  List<Widget> _history(BuildContext context) {
    final asked = [
      for (final change in rowsOf(one['proposals']))
        if (change['state'] != 'suggested') change,
    ];
    final versions = rowsOf(one['versions']);
    String changes(Json one) => sentencesOf(Strings.of(context), one['changes']).join('\n');

    return [
      if (asked.isNotEmpty)
        RowsCard(
          title: _t(context, 'asked'),
          rows: [
            for (final change in asked)
              RowTile(
                title: changes(change),
                chips: [
                  StateChip(
                    sentence(context, change['state_said']) ?? '',
                    signalOfProposal(change['state']),
                  ),
                ],
                lines: [_who(context, change)],
                children: [
                  if (change['because'] case final String because) QuoteText(because),
                  if (change['state'] == 'proposed')
                    if (desk.toDecisions(context) case final open?)
                      LinkLine(say(context, 'work.toDecisions'), open),
                ],
              ),
          ],
        ),
      RowsCard(
        title: _t(context, 'runs'),
        empty: _t(context, 'noRuns'),
        most: 5,
        rows: [for (final run in rowsOf(one['runs'])) _run(context, run)],
      ),
      if (versions.isNotEmpty)
        RowsCard(
          title: _t(context, 'versions'),
          rows: [
            for (final version in versions)
              RowTile(
                title: changes(version),
                lines: [_who(context, version)],
                children: [if (version['because'] case final String because) QuoteText(because)],
              ),
          ],
        ),
    ];
  }

  Widget _run(BuildContext context, Json run) {
    final counts = mapOf(run['counts']);

    return RowTile(
      title: isolated(moment(context, run['started_at']) ?? notKnown(context)),
      chips: [
        StateChip(sentence(context, run['state_said']) ?? '', switch (run['state']) {
          'held' => Signal.warning,
          'partly' || 'running' => Signal.info,
          _ => Signal.none,
        }),
      ],
      lines: [
        sentence(context, run['because_said']),
        spanOf(context, run['days']),
        // A look that was held back asked nothing, and none found is not said of it.
        if ((shareOf(counts['withheld']) ?? 0) > 0)
          _t(context, 'countedWithheld')
        else if (const {'done', 'partly'}.contains(run['state']))
          sayMany(context, 'guardian.countedOf', counts['found'] ?? 0),
      ],
    );
  }
}
