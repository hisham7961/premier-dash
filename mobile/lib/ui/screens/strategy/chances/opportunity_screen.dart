/// One opportunity: what it is and why it is ours, where it stands and what the next step asks, what it rests
/// on, the papers on it, and what came of it. What nobody knows says so where it would stand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/chances_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show Choice, severalAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/listing.dart';
import '../parts/project.dart' show changeText;
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/standing_of.dart';
import '../parts/statement.dart' show EvidenceList, evidenceChoice;
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'chance_desk.dart';

class OpportunityScreen extends StatefulWidget {
  const OpportunityScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.tab,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;
  final String? tab;

  @override
  State<OpportunityScreen> createState() => _OpportunityScreenState();
}

class _OpportunityScreenState extends State<OpportunityScreen> {
  static const _tabs = ['picture', 'basis', 'money', 'work', 'history'];

  late String _tab = _tabs.contains(widget.tab) ? widget.tab! : 'picture';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.opportunity',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final repository = ChancesRepository(subject.desk);

      return [
        RecordSection(
          load: () async {
            final one = await repository.chance(widget.id);

            return {
              'one': one,
              if (mapOf(one['may'])['prepare'] == true) 'choices': await repository.choices(),
            };
          },
          builder: (context, both) {
            final one = mapOf(both['one']);
            final desk = ChanceDesk(
              strings: Strings.of(context),
              auth: widget.auth,
              filters: widget.filters,
              repository: repository,
              choices: mapOf(both['choices']),
            );

            return _Chance(desk, one, tab: _tab, onTab: (tab) => setState(() => _tab = tab));
          },
        ),
      ];
    },
  );
}

class _Chance extends StatelessWidget {
  const _Chance(this.desk, this.one, {required this.tab, required this.onTab});

  final ChanceDesk desk;
  final Json one;
  final String tab;
  final ValueChanged<String> onTab;

  int get _id => idOf(one['id']);
  int get _revision => idOf(one['revision']);
  Json get _may => mapOf(one['may']);
  String get _stage => wordOf(one['stage']);
  bool get _seesMoney => _may['see_money'] == true;
  bool get _isSettled => one['is_settled'] == true;

  /// While it waits for an answer, or is one with another, the server takes no word on it.
  bool get _mayWrite =>
      _may['prepare'] == true && one['waits_for'] == null && one['joined_to'] == null;

  /// What happens around it goes on while it waits.
  bool get _mayPrepare => _may['prepare'] == true;

  @override
  Widget build(BuildContext context) {
    final tabs = [
      for (final tab in _OpportunityScreenState._tabs)
        if (tab != 'money' || _seesMoney) tab,
    ];
    final shown = tabs.contains(tab) ? tab : 'picture';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        BehindIt.of(
          'opportunity',
          idOf(one['id']),
          auth: desk.auth,
          filters: desk.filters,
          child: _standing(context),
        ),
        if (mapOrNull(one['waits_for']) case final asked?) _waits(context, asked),
        if (one['withheld'] == true) const RegionNotes(isWithheld: true),
        CenterTabs(
          tabs: [for (final tab in tabs) (tab, desk.t('one.tabs.$tab'))],
          value: shown,
          onChanged: onTab,
        ),
        ...switch (shown) {
          'basis' => _basis(context),
          'money' => _papers(context),
          'work' => _work(context),
          'history' => [_history()],
          _ => _picture(context),
        },
      ],
    );
  }

  // ─── Where it stands ───

  Widget _standing(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('standing.$key', args);
    final stages = {
      for (final stage in rowsOf(one['stages'])) '${stage['value']}': desk.label(stage),
    };
    final isStopped = ended.contains(_stage);
    // One that ended stands where it was left.
    final at = isStopped
        ? rowsOf(one['moves'])
                  .where(
                    (move) =>
                        wordOf(move['to']) == _stage &&
                        const ['made', 'refused'].contains(wordOf(move['state'])),
                  )
                  .map((move) => wordOf(move['from']))
                  .firstOrNull ??
              journey.first
        : _stage;
    final (owner, step, first) = (
      mapOrNull(one['owner']),
      one['next_step'],
      sentenceOf(desk.strings, one['first_step']),
    );
    final about = {
      ?desk.label(one['type']),
      ?desk.label(one['scope']),
      ?desk.country(one['country']),
    };
    final next = rowsOf(one['next']);
    final twins = rowsOf(one['twins']);
    // Only of the nearest one: what those behind it ask is said when it is their turn.
    final nearest = one['waits_for'] != null ? null : next.where(_isOnward).firstOrNull;
    final conditions = rowsOf(nearest?['conditions']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          title: isolated(desk.title(one)),
          subtitle: desk.formats.facts([...about]),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              StageBar(
                steps: [for (final stage in journey) stages[stage] ?? stage],
                at: journey.indexOf(at),
                isStopped: isStopped,
              ),
              if (isStopped)
                Align(alignment: AlignmentDirectional.centerStart, child: desk.chip(one['stage'])),
              if (one['reopened'] == true) ProseText(t('reopened')),
              if (one['joined_to'] case final other?) ...[
                ProseText(t('joinedTo')),
                if (desk.tap(context, '/strategy/pipeline/$other') case final open?)
                  LinkLine(t('toTheOther'), open),
              ],
              for (final twin in twins) ...[
                NoteBox(
                  tone: Urgency.warning,
                  title: isolated(desk.title(twin)),
                  lines: [
                    desk.t('standing.twin', {'stage': desk.label(twin['stage']) ?? ''}),
                  ],
                ),
                if (desk.tap(context, '${twin['link']}') case final open?)
                  LinkLine(t('toTheOther'), open),
              ],
              SaidLines(
                one['blockers'],
                title: desk.strings('strategy.parts.score.blockers'),
                isInTheWay: true,
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  FactRow(
                    t('owner'),
                    value: owner == null ? t('nobody') : named(owner['name']),
                    quiet: owner == null,
                  ),
                  FactRow(
                    t('nextStep'),
                    value: step != null
                        ? desk.formats.facts([
                            named(step),
                            if (one['next_step_on'] != null) desk.day(one['next_step_on']),
                          ])
                        : first != null
                        ? '$first ${t('suggested')}'
                        : t('noStep'),
                    quiet: step == null,
                  ),
                  if (one['next_review_on'] case final day?)
                    FactRow(t('review'), value: desk.day(day)),
                  if (one['deferred_until'] case final day?)
                    FactRow(t('deferred'), value: desk.day(day)),
                  FactRow(
                    t('found'),
                    value: t('foundBy.${one['found_by']}', {'day': desk.day(one['found_on'])}),
                  ),
                ],
              ),
              if (_mayWrite) _steps(next),
              if (_mayWrite && twins.isNotEmpty) ActBar(firm: false, first: _join(twins)),
            ],
          ),
        ),
        if (conditions.isNotEmpty)
          RowsCard(
            title: t('asks', {'stage': desk.label(nearest?['to'])}),
            rows: [
              for (final its in conditions)
                RowTile(
                  title: sentenceOf(desk.strings, its['said']) ?? '',
                  chips: [
                    if (its['withheld'] != true)
                      its['is_met'] == true
                          ? StateChip(desk.t('paper.isMet'), Signal.positive)
                          : StateChip(desk.t('paper.isNotMet'), Signal.warning),
                  ],
                  lines: [if (its['withheld'] == true) t('notShown')],
                ),
            ],
          ),
      ],
    );
  }

  static bool _isOnward(Json step) => step['takes_a_reason'] != true && step['takes_a_day'] != true;

  bool _isBack(Json step) {
    final to = journey.indexOf(wordOf(step['to']));

    return to >= 0 && to < journey.indexOf(_stage);
  }

  /// A step is offered once everything it asks is there. What is not shown to this reader does not take it
  /// away: the server says then that something is lacking.
  Widget _steps(List<Json> next) {
    bool isReady(Json step) => rowsOf(step['conditions']).every((its) => its['is_met'] != false);
    final open = [
      for (final step in next)
        if (!_isBack(step) && isReady(step)) step,
    ];
    final back = next.where(_isBack).toList();
    final onward = open.isNotEmpty && _isOnward(open.first) ? open.first : null;

    return ActBar(
      first: onward == null ? null : _step(onward),
      others: [
        for (final step in open)
          if (step != onward) _step(step),
        _plan(),
        if (back.isNotEmpty) _goBack(back),
        if (_seesMoney && !_isSettled && _stage != 'outcome_review') _mandate(),
      ],
    );
  }

  /// What it takes, sent for the stage it was read at.
  Future<Object?> _move(String to, [Json more = const {}]) async {
    await desk.repository.move(_id, _revision, {...more, 'to': to});

    return null;
  }

  PageAct _step(Json step) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('standing.$key', args);
    final to = wordOf(step['to']);
    final (asksForAYes, takesEvidence, takesAReason) = (
      step['takes_a_yes'] == true,
      step['takes_evidence'] == true,
      step['takes_a_reason'] == true,
    );

    return askingAct(
      asksForAYes
          ? t('askForAYes')
          : ended.contains(to)
          ? t('end.$to')
          : ended.contains(_stage) && to == 'qualify'
          ? t('again')
          : t('to', {'stage': desk.label(step['to'])}),
      body: asksForAYes
          ? t('yesNote')
          : takesEvidence
          ? t('doneNote')
          : null,
      said: asksForAYes ? t('isAsked') : null,
      danger: to == 'rejected' || to == 'abandoned',
      reason: takesAReason,
      asks: (_) => [
        if (step['takes_a_day'] == true) FormAsk.day('deferred_until', t('until'), required: true),
        if (takesEvidence)
          FormAsk.words(
            'evidence',
            t('evidence'),
            hint: t('evidenceHint'),
            lines: 3,
            required: true,
          ),
        if (to == 'in_progress') ...[
          FormAsk.choice('person_id', desk.t('form.person'), desk.people(), required: true),
          FormAsk.day('due_on', t('due')),
        ],
        if (!takesAReason) FormAsk.words('note', desk.t('form.note'), lines: 2),
      ],
      send: (answers) => _move(to, {
        'because': ?_typed(answers['reason'] ?? answers['note']),
        'evidence': ?_typed(answers['evidence']),
        'deferred_until': ?answers['deferred_until'],
        'due_on': ?answers['due_on'],
        'person_id': ?int.tryParse('${answers['person_id']}'),
      }),
    );
  }

  /// Every earlier stage is one act with a choice, and not a button each.
  PageAct _goBack(List<Json> back) => askingAct(
    desk.t('standing.back'),
    body: desk.t('standing.backNote'),
    reason: true,
    asks: (_) => [
      FormAsk.choice('to', desk.t('standing.backTo'), [
        for (final step in back) (wordOf(step['to']), desk.label(step['to']) ?? '', null),
      ], required: true),
    ],
    send: (answers) => _move('${answers['to']}', {'because': answers['reason']}),
  );

  /// Says which of two that are the same goes on: the other one does, and this one points to it.
  PageAct _join(List<Json> twins) {
    String t(String key) => desk.t('form.$key');

    return askingAct(
      t('join'),
      body: t('joinNote'),
      action: t('joinDo'),
      said: t('joined'),
      reason: true,
      held: {if (twins.length == 1) 'into': '${twins.single['id']}'},
      asks: (_) => [
        FormAsk.choice('into', t('into'), [
          for (final twin in twins)
            ('${twin['id']}', isolated(desk.title(twin)), desk.label(twin['stage'])),
        ], required: true),
      ],
      send: (answers) async {
        await desk.repository.join(
          _id,
          _revision,
          into: int.parse('${answers['into']}'),
          because: '${answers['reason']}',
        );

        return null;
      },
    );
  }

  /// Money or a step outside, without going on to another stage.
  PageAct _mandate() {
    String t(String key) => desk.t('standing.$key');

    return askingAct(
      t('mandate'),
      body: t('mandateNote'),
      said: t('isAsked'),
      reason: true,
      asks: (answers) => [
        FormAsk.words('budget', t('budget'), number: true),
        if (_figure(answers['budget']) != null)
          FormAsk.words(
            'currency',
            desk.t('write.currency'),
            hint: desk.t('write.currencyHint'),
            required: true,
          ),
        FormAsk.yes('is_outside', t('outside'), hint: t('outsideHint')),
        FormAsk.choice('person_id', desk.t('form.person'), desk.people(), required: true),
      ],
      // Without money and with nothing outside there is nothing to ask for.
      wrong: (name, answers) =>
          name == 'budget' && _figure(answers['budget']) == null && answers['is_outside'] != true
          ? desk.t('phone.budgetOrOutside')
          : null,
      send: (answers) => _move(_stage, {
        if (_figure(answers['budget']) case final amount?)
          'budget': {'amount': amount, 'currency': '${answers['currency']}'.trim().toUpperCase()},
        'is_outside': answers['is_outside'] == true,
        'person_id': int.tryParse('${answers['person_id']}'),
        'because': answers['reason'],
      }),
    );
  }

  /// Who sees to it, what comes next, and when somebody looks again.
  PageAct _plan() {
    String t(String key) => desk.t('form.$key');
    final owner = mapOrNull(one['owner']);

    return askingAct(
      t('plan'),
      action: desk.strings('app.save'),
      held: {
        'owner_id': owner == null ? null : '${owner['id']}',
        for (final name in const ['next_step', 'next_step_on', 'next_review_on']) name: one[name],
      },
      asks: (_) => [
        FormAsk.choice('owner_id', t('owner'), desk.people(owner)),
        FormAsk.words('next_step', t('nextStep'), lines: 2),
        FormAsk.day('next_step_on', t('nextStepOn')),
        FormAsk.day('next_review_on', t('nextReviewOn')),
      ],
      send: (answers) async {
        // What was emptied is emptied there as well.
        await desk.repository.plan(_id, _revision, {
          'owner_id': int.tryParse('${answers['owner_id']}'),
          'next_step': _typed(answers['next_step']),
          'next_step_on': answers['next_step_on'],
          'next_review_on': answers['next_review_on'],
        });

        return null;
      },
    );
  }

  // ─── What waits for a yes ───

  /// A yes is bound to what stands here. What changed since is not said yes to: the digest is the one that
  /// came with it.
  Widget _waits(BuildContext context, Json asked) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('waits.$key', args);
    final paper = mapOrNull(asked['paper']);
    final assumptions = listOf(asked['assumptions']);
    final (person, mayAnswer) = (mapOrNull(asked['person']), asked['may_answer'] == true);
    // What the paper lacks is known from its row, where that is the version that is asked about.
    final its = rowsOf(one['papers'])
        .where((row) => row['id'] == paper?['id'] && row['version'] == paper?['version'])
        .firstOrNull;
    final move = idOf(asked['id']);
    final facts = <(String, String?)>[
      ('what', desk.label(asked[wordOf(asked['kind']) == 'mandate' ? 'kind' : 'to'])),
      ('budget', desk.sum(asked['budget']) ?? t('noBudget')),
      ('outside', asked['is_outside'] == true ? t('isOutside') : null),
      (
        'paper',
        paper == null
            ? null
            : t('paperOf', {'name': named(asked['title']), 'n': desk.count(paper['version'])}),
      ),
      ('person', person == null ? null : named(person['name'])),
      ('until', asked['due_on'] == null ? null : desk.day(asked['due_on'])),
      ('because', asked['because'] == null ? null : named(asked['because'])),
      (
        'by',
        asked['by'] == null
            ? desk.day(asked['at'])
            : t('byOn', {'name': named(asked['by']), 'day': desk.day(asked['at'])}),
      ),
      (
        'assumptions',
        assumptions.isEmpty
            ? null
            : desk.many('waits.assumed', assumptions.length, {'of': desk.names(assumptions)}),
      ),
    ];
    Future<Object?> answer(String what, Json answers) async {
      await desk.repository.answer(
        _id,
        move,
        what,
        digest: asked['digest'],
        note: _typed(answers['reason'] ?? answers['note']),
      );

      return null;
    }

    return SectionCard(
      title: t('title'),
      subtitle: t(mayAnswer ? 'yours' : 'others'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (its != null) ...[
            // Before the outcome: of a paper from before, that one is not of today either.
            if (sentenceOf(desk.strings, its['out_of_date']) case final said?)
              NoteBox(tone: Urgency.warning, lines: [said]),
            SaidLines(mapOf(its['gaps'])['rows'], title: desk.t('paper.lacks'), isInTheWay: true),
            if (its['verdict'] != null)
              Align(alignment: AlignmentDirectional.centerStart, child: desk.chip(its['verdict'])),
            SaidLines(mapOf(its['verdict'])['because']),
          ],
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (label, value) in facts)
                if (value != null) FactRow(t(label), value: value),
            ],
          ),
          if (paper != null)
            if (desk.tap(context, '/strategy/papers/${paper['id']}?version=${paper['version']}')
                case final open?)
              LinkLine(desk.t('phone.openPaper'), open),
          ActBar(
            first: mayAnswer
                ? askingAct(
                    t('approve'),
                    body: t('approveNote'),
                    said: t('approved'),
                    asks: (_) => [FormAsk.words('note', desk.t('form.note'), lines: 2)],
                    send: (answers) => answer('approve', answers),
                  )
                : null,
            others: [
              if (mayAnswer)
                askingAct(
                  t('refuse'),
                  body: t('refuseNote'),
                  said: t('refused'),
                  danger: true,
                  reason: true,
                  send: (answers) => answer('refuse', answers),
                ),
              if (asked['may_take_back'] == true)
                askingAct(
                  t('withdraw'),
                  body: t('withdrawNote'),
                  said: t('withdrawn'),
                  send: (_) async {
                    await desk.repository.withdraw(_id, move);

                    return null;
                  },
                ),
            ],
          ),
        ],
      ),
    );
  }

  // ─── The picture ───

  List<Widget> _picture(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('says.$key', args);
    final parts = mapOf(one['score_parts']);
    final trend = mapOf(one['trend']);
    final points = rowsOf(trend['points']);
    final last = points.length < 2 ? null : points[points.length - 2];
    final whyNot = sentenceOf(desk.strings, trend['why_not_compared']);
    final before = last == null
        ? null
        : whyNot == null && last['value'] != null
        ? t('before', {
            'value': named(pointsText(desk.strings, last['value'])),
            'day': desk.day(last['on']),
          })
        : whyNot;

    return [
      SectionCard(
        title: t('why'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            if (listOf(one['why_us']).isEmpty) ProseText(t('noWhy')) else SaidLines(one['why_us']),
            if (desk.names(rowsOf(one['offers'])) case final offers?)
              ProseText(t('offers', {'names': offers})),
          ],
        ),
      ),
      ScoreCard(
        title: desk.t('priority.now'),
        score: mapOf(one['score']),
        partName: (key) => sentenceOf(desk.strings, parts[key]) ?? key,
        confidence: mapOrNull(one['confidence']),
      ),
      if (before != null) ProseText(before, style: Theme.of(context).textTheme.bodySmall),
      if (sentenceOf(desk.strings, one['score_about']) case final about?)
        ProseText(about, style: Theme.of(context).textTheme.bodySmall),
      RowsCard(
        title: t('title'),
        note: t('note'),
        rows: [for (final its in rowsOf(one['says'])) _side(context, its)],
        foot: [
          if (_mayWrite)
            ProseText(
              desk.t('phone.judgingOnTheWeb'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        ],
      ),
    ];
  }

  /// One side as somebody judged it. A side nobody spoke of is no nought.
  Widget _side(BuildContext context, Json its) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('says.$key', args);
    final state = '${its['state']}';
    final isAnswered = state == 'known' || state == 'unknown';

    return RowTile(
      title: sentenceOf(desk.strings, its['label']) ?? '',
      chips: [
        if (state == 'known' && its['basis'] != null)
          // What is only supposed is never drawn like what is known.
          desk.chip(its['basis'])
        else
          StateChip(t('states.$state'), switch (state) {
            'known' => Signal.positive,
            'unknown' => Signal.warning,
            _ => Signal.none,
          }),
      ],
      lines: [
        _judged(its),
        // That nobody said anything yet is on its mark already.
        if (!isAnswered && state != 'nobody_said') sentenceOf(desk.strings, its['why']),
        if (listOf(its['evidence_ids']).isNotEmpty) t('rests'),
        if (isAnswered && its['on'] != null)
          its['by'] == null
              ? desk.day(its['on'])
              : t('by', {'name': named(its['by']), 'day': desk.day(its['on'])}),
      ],
      children: [
        if (its['text'] case final String text) QuoteText(text),
        for (final item in rowsOf(its['items']))
          ProseText(
            desk.formats.facts([
              [
                named(item['what']),
                if (item['level'] != null) '(${t('risk.${item['level']}')})',
              ].join(' '),
              if ((item['answer'] ?? item['because']) case final more?) named(more),
            ]),
          ),
      ],
    );
  }

  /// What somebody judged, in one line, or null where it is told in words or in a list.
  String? _judged(Json its) {
    String t(String key, Map<String, Object?> args) => desk.t('says.$key', args);
    if (its['level'] != null) return desk.label(its['level']);
    if (its['low'] != null) {
      final (low, high) = (
        desk.amount(its['low'], its['currency']),
        desk.amount(its['high'], its['currency']),
      );
      final sum = high != null && high != low
          ? t('between', {'low': low, 'high': high})
          : t('about', {'low': low});

      return its['over_months'] == null
          ? sum
          : t('over', {'sum': sum, 'n': desk.count(its['over_months'])});
    }
    final (from, until) = (its['from'], its['until']);
    if (from == null && until == null) return null;

    return from != null && until != null
        ? daysNamed(desk.strings, {'start': from, 'end': until})
        : t(from != null ? 'from' : 'until', {'day': desk.day(from ?? until)});
  }

  // ─── What it rests on ───

  List<Widget> _basis(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('basis.$key', args);
    String? say(Json sign, String key) => inLanguage(desk.strings, sign[key], sign['${key}_ar']);
    final law = mapOf(one['law']);

    return [
      RowsCard(
        title: t('signs'),
        note: t('signsNote'),
        empty: t('noSigns'),
        rows: [
          for (final sign in rowsOf(one['signs']))
            RowTile(
              title: say(sign, 'title') ?? '',
              chips: [desk.chip(sign['strength'])],
              lines: [
                say(sign, 'body'),
                say(sign, 'method'),
                if (listOf(sign['days']) case [final start, final end])
                  t('days', {
                    'days': daysNamed(desk.strings, {'start': start, 'end': end}),
                  }),
                sign['data_as_of'] != null
                    ? t('asOf', {'when': desk.time(sign['data_as_of'])})
                    : t('seen', {'day': desk.day(sign['seen_on'])}),
                ...sentencesOf(desk.strings, sign['limitations']),
              ],
              onTap: sign['link'] == null ? null : desk.tap(context, '${sign['link']}'),
            ),
        ],
      ),
      EvidenceList(mapOrNull(one['evidence'])),
      if (_mayWrite) ActBar(firm: false, first: _addEvidence()),
      LawCard(
        law,
        title: law['country'] == null
            ? t('law')
            : t('lawOf', {'country': desk.country(law['country'])}),
        opens: (link) => link == null ? null : desk.tap(context, link),
      ),
      ProseText(t('lawNote'), style: Theme.of(context).textTheme.bodySmall),
    ];
  }

  PageAct _addEvidence() => askingAct(
    desk.t('form.evidence'),
    body: desk.t('form.evidenceNote'),
    held: const {'role': 'supports'},
    asks: (_) => [
      FormAsk.words('text', desk.t('form.evidenceText'), lines: 3, required: true),
      FormAsk.choice('role', desk.t('form.role'), [
        for (final role in const ['supports', 'contradicts', 'context'])
          (role, desk.strings('strategy.parts.evidence.roles.$role'), null),
      ], required: true),
    ],
    send: (answers) async {
      await desk.repository.addEvidence(_id, {
        'text': _typed(answers['text']),
        'role': answers['role'],
      });

      return null;
    },
  );

  // ─── Papers ───

  List<Widget> _papers(BuildContext context) => [
    RowsCard(
      title: desk.t('papers.ofThis'),
      note: desk.t('papers.ofThisNote'),
      empty: desk.t('papers.noneOfThis'),
      rows: [for (final paper in rowsOf(one['papers'])) PaperRow(desk, paper, ofOne: true)],
      foot: [
        if (_mayWrite && !_isSettled)
          ProseText(desk.t('phone.papersOnTheWeb'), style: Theme.of(context).textTheme.bodySmall),
      ],
    ),
  ];

  // ─── Work and outcome ───

  List<Widget> _work(BuildContext context) => [
    RowsCard(
      title: desk.t('work.tasks'),
      note: desk.t('work.tasksNote'),
      empty: desk.t('work.noTasks'),
      rows: [
        for (final task in rowsOf(one['tasks']))
          RowTile(
            title: isolated('${task['title']}'),
            quiet: task['state'] == 'done',
            chips: [
              if (task['state'] == 'done') StateChip(desk.t('phone.taskDone'), Signal.positive),
            ],
            lines: [
              desk.formats.facts([
                task['assigned_to'] == null
                    ? desk.t('work.forNobody')
                    : desk.t('work.forWhom', {'name': named(task['assigned_to'])}),
                if (task['target_on'] != null)
                  desk.t('work.due', {'day': desk.day(task['target_on'])}),
              ]),
            ],
            onTap: task['is_mine'] == true
                ? desk.tap(context, '/legal/inbox?task=${task['id']}')
                : null,
          ),
      ],
    ),
    if (_mayWrite && !_isSettled) ActBar(firm: false, first: _giveTask()),
    AsyncSection<Json>(
      key: ValueKey(_revision),
      rows: 4,
      load: () => desk.repository.followUp(_id),
      builder: (context, follow) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [..._measures(context, follow), _reviews(follow)],
      ),
    ),
  ];

  PageAct _giveTask() => askingAct(
    desk.t('form.task'),
    body: desk.t('form.taskNote'),
    said: desk.t('form.taskGiven'),
    asks: (_) => [
      FormAsk.words('title', desk.t('form.taskTitle'), required: true),
      FormAsk.words('detail', desk.t('form.taskDetail'), lines: 3),
      FormAsk.choice('for', desk.t('form.person'), desk.people()),
      FormAsk.day('on', desk.t('form.taskOn')),
    ],
    send: (answers) async {
      await desk.repository.giveTask(_id, {
        'title': _typed(answers['title']),
        'detail': ?_typed(answers['detail']),
        'for': ?int.tryParse('${answers['for']}'),
        'on': ?answers['on'],
      });

      return null;
    },
  );

  /// What was agreed against what was measured. A figure that was not read yet is not known, and no nought.
  List<Widget> _measures(BuildContext context, Json follow) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('work.$key', args);
    final measures = rowsOf(follow['measures']);
    final paper = mapOrNull(follow['paper_version']);

    return [
      SectionCard(
        title: t('measures'),
        subtitle: t('measuresNote'),
        child: measures.isEmpty
            ? ProseText(
                follow['withheld'] == true
                    ? desk.strings('strategy.parts.region.withheld')
                    : t('noMeasures'),
              )
            : RegionNotes(isWithheld: follow['withheld'] == true),
      ),
      for (final measure in measures) _measure(measure, isFollowed: follow['is_followed'] == true),
      if (paper != null)
        if (desk.tap(context, '/strategy/papers/${paper['paper_id']}?version=${paper['version']}')
            case final open?)
          LinkLine(t('toPaper'), open),
    ];
  }

  Widget _measure(Json measure, {required bool isFollowed}) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('work.$key', args);
    final currency = measure['currency'];
    final baseline = mapOf(measure['baseline']);
    final checkpoints = rowsOf(measure['checkpoints']);
    final isByHand = measure['is_counted_by_hand'] == true;
    final days = listOf(baseline['days']);
    // A day that was read already is not written over.
    final open = [
      for (final point in checkpoints)
        if (mapOrNull(point['reading'])?['value'] == null) point,
    ];

    return RowsCard(
      title: isolated('${measure['name']}'),
      note: [
        if (baseline['value'] != null && days.length == 2)
          t('before', {
            'value': desk.measured(baseline['value'], currency),
            'days': daysNamed(desk.strings, {'start': days.first, 'end': days.last}),
          })
        else
          sentenceOf(desk.strings, baseline['why_none']) ?? t('noBefore'),
        desk.many(
          'work.${isByHand ? 'byHand' : 'byItself'}',
          (measure['over_days'] as num?)?.toInt() ?? 0,
        ),
      ].join(' '),
      rows: [for (final point in checkpoints) _point(point, currency)],
      foot: [
        if (isByHand && _mayPrepare && _seesMoney && isFollowed && open.isNotEmpty)
          ActBar(firm: false, first: _count(measure, open)),
      ],
    );
  }

  Widget _point(Json point, Object? currency) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('work.$key', args);
    final reading = mapOrNull(point['reading']);
    final variance = mapOrNull(reading?['variance']);

    return RowTile(
      title: desk.day(point['on']),
      chips: [if (reading != null) desk.chip(reading['state'])],
      lines: [
        sentenceOf(desk.strings, reading?['why_none']),
        if (variance != null)
          variance['percent'] == null
              ? desk.t('phone.apart', {'amount': desk.measured(variance['value'], currency)})
              : t('apart', {
                  'amount': desk.measured(variance['value'], currency),
                  'percent': changeText(variance['percent']),
                }),
      ],
      children: [
        FactRow(
          t('columns.expected'),
          value: desk.formats.facts([
            desk.measured(point['expected'], currency),
            t('range', {
              'low': desk.measured(point['low'], currency),
              'high': desk.measured(point['high'], currency),
            }),
          ]),
        ),
        FactRow(
          t('columns.measured'),
          value: reading == null
              ? t('notYet')
              : desk.measured(reading['value'], currency) ?? desk.notKnown,
          quiet: reading?['value'] == null,
        ),
        if (reading?['note'] case final String note) QuoteText(note),
      ],
    );
  }

  /// A figure no book holds, counted by a person for a day that was agreed.
  PageAct _count(Json measure, List<Json> open) => askingAct(
    desk.t('work.count'),
    title: isolated('${measure['name']}'),
    body: desk.t('form.countedNote'),
    action: desk.strings('app.save'),
    asks: (_) => [
      FormAsk.choice('on', desk.t('form.countedOn'), [
        for (final point in open) ('${point['on']}', desk.day(point['on']), null),
      ], required: true),
      FormAsk.words('value', desk.t('form.countedValue'), number: true, required: true),
      FormAsk.words('how', desk.t('form.countedHow'), lines: 2, required: true),
    ],
    send: (answers) async {
      await desk.repository.counted(_id, {
        'measure': measure['key'],
        'on': answers['on'],
        'value': _figure(answers['value']),
        'how': _typed(answers['how']),
      });

      return null;
    },
  );

  Widget _reviews(Json follow) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('work.$key', args);
    final isTheEnd = const ['abandoned', 'outcome_review'].contains(_stage);
    final mayReview =
        _mayPrepare &&
        const ['in_progress', 'completed', 'abandoned', 'outcome_review'].contains(_stage);

    return RowsCard(
      title: t('reviews'),
      note: t('reviewsNote'),
      empty: t('noReviews'),
      rows: [
        for (final review in rowsOf(follow['reviews']))
          RowTile(
            title: t('reviewOf', {
              'kind': desk.label(review['kind']),
              'day': desk.day(review['on']),
            }),
            chips: [if (review['outcome'] != null) desk.chip(review['outcome'])],
            lines: [
              if (listOf(review['reasons']).isNotEmpty)
                t('reasons', {'of': desk.names(listOf(review['reasons']))}),
              if (desk.label(review['chosen']) case final what?) t('chosen', {'what': what}),
              if (rowsOf(review['stood']) case final stood when stood.isNotEmpty)
                desk.many('work.stood', stood.length, {
                  'of': desk.formats.list([
                    for (final one in stood)
                      t('stoodOne', {
                        'state': desk.label(one['state']),
                        'day': desk.day(one['on']),
                      }),
                  ]),
                }),
              if (review['next_review_on'] != null)
                t('nextReview', {'day': desk.day(review['next_review_on'])}),
              if (review['by'] != null) t('by', {'name': named(review['by'])}),
            ],
            children: [if (review['lesson'] case final String lesson) QuoteText(lesson)],
          ),
      ],
      foot: [if (mayReview) ActBar(firm: false, first: _review(isTheEnd: isTheEnd))],
    );
  }

  PageAct _review({required bool isTheEnd}) {
    String t(String key) => desk.t('form.$key');
    List<Choice> offered(Object? rows) => [
      for (final row in rowsOf(rows)) evidenceChoice(desk.strings, row),
    ];
    // Its own evidence is offered first, and whatever else the company keeps is found by its words.
    final own = offered(mapOf(one['evidence'])['rows']);

    return askingAct(
      t(isTheEnd ? 'outcome' : 'progress'),
      body: t(isTheEnd ? 'outcomeNote' : 'progressNote'),
      action: desk.strings('app.save'),
      asks: (_) => [
        FormAsk.words(
          'reasons',
          t('reasons'),
          hint: desk.t('phone.oneInALine'),
          lines: 4,
          required: true,
        ),
        FormAsk.choice('chosen', t('chosen'), desk.options('ways'), required: true),
        if (isTheEnd) ...[
          FormAsk.choice('outcome', t('cameOut'), desk.options('outcomes'), required: true),
          FormAsk.words('lesson', t('lesson'), hint: t('lessonHint'), lines: 3, required: true),
        ] else
          FormAsk.day('next_review_on', t('nextReviewOn'), required: true),
        severalAsk(
          'evidence_ids',
          desk.strings('strategy.parts.evidence.choose.label'),
          own,
          hint: t('reviewEvidence'),
          search: (words) async =>
              words.trim().isEmpty ? own : offered(await desk.repository.evidence(words.trim())),
        ),
      ],
      send: (answers) async {
        final evidence = answers['evidence_ids'] as List<Choice>?;
        await desk.repository.review(_id, _revision, {
          'kind': isTheEnd ? 'outcome' : 'progress',
          'reasons': [for (final line in '${answers['reasons']}'.split('\n')) ?_typed(line)],
          'chosen': answers['chosen'],
          if (isTheEnd) 'outcome': answers['outcome'],
          if (isTheEnd) 'lesson': _typed(answers['lesson']),
          if (!isTheEnd) 'next_review_on': answers['next_review_on'],
          if (evidence != null) 'evidence_ids': [for (final (id, _, _) in evidence) int.parse(id)],
        });

        return null;
      },
    );
  }

  // ─── History ───

  Widget _history() {
    String t(String key, [Map<String, Object?>? args]) => desk.t('history.$key', args);

    return RowsCard(
      title: t('title'),
      note: t('note'),
      empty: t('none'),
      most: 12,
      rows: [
        for (final move in rowsOf(one['moves']))
          RowTile(
            title:
                wordOf(move['kind']) == 'mandate' ||
                    move['from'] == null ||
                    wordOf(move['from']) == wordOf(move['to'])
                ? desk.label(move[wordOf(move['kind']) == 'step' ? 'to' : 'kind']) ?? ''
                : t('fromTo', {'from': desk.label(move['from']), 'to': desk.label(move['to'])}),
            chips: [if (wordOf(move['state']) != 'made') desk.chip(move['state'])],
            lines: [
              move['by'] == null
                  ? t('byCenter', {'when': desk.time(move['at'])})
                  : t('by', {'name': named(move['by']), 'when': desk.time(move['at'])}),
              sentenceOf(desk.strings, move['said']),
              if (desk.sum(move['budget']) case final sum?) t('budget', {'sum': sum}),
              if (move['is_outside'] == true) t('outside'),
              if (mapOrNull(move['person']) case final person?)
                t('person', {'name': named(person['name'])}),
              if (move['due_on'] != null) t('due', {'day': desk.day(move['due_on'])}),
              if (move['evidence_id'] != null) t('withEvidence'),
              if (move['answered_by'] != null)
                t('answered', {
                  'name': named(move['answered_by']),
                  'when': desk.time(move['answered_at']),
                }),
              if (((move['round'] as num?) ?? 1) > 1) t('round', {'n': desk.count(move['round'])}),
            ],
            children: [if (move['because'] case final String why) QuoteText(why)],
          ),
      ],
    );
  }
}

/// A figure in the digits the server reads, whichever digits it was typed in, or null where there is none.
String? _figure(Object? answer) => _typed(figureTyped(answer));

/// What somebody typed, or null where they left it empty.
String? _typed(Object? answer) => switch ('${answer ?? ''}'.trim()) {
  '' => null,
  final words => words,
};
