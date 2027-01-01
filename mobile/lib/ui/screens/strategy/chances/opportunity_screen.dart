/// One opportunity: what it is and why it is ours, where it stands and what the next step asks, what it rests
/// on, the papers on it, and what came of it. What nobody knows says so where it would stand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/strategy/chances_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show Choice, severalAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/figures.dart' show daysNamed;
import '../parts/project.dart' show changeText, placesOfCurrency;
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart' show LawCard, hueOfLaw;
import '../parts/statement.dart' show EvidenceList, evidenceChoice;
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'chance_desk.dart';
import 'chance_lead.dart';
import 'paper_lead.dart' show inOneLine, lightsOf, quietly;
import 'papers_lead.dart' show PaperRow;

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
  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.opportunity',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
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

            return _Chance(desk, one, tab: widget.tab);
          },
        ),
      ];
    },
  );
}

class _Chance extends StatelessWidget {
  const _Chance(this.desk, this.one, {this.tab});

  final ChanceDesk desk;
  final Json one;

  /// The part a link asks for: it stands open, directly under what leads.
  final String? tab;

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
    final asked = mapOrNull(one['waits_for']);
    final twins = rowsOf(one['twins']);
    Widget lead(Cuts? grip) => ChanceHead(
      one,
      desk: desk,
      join: _mayWrite && twins.isNotEmpty ? _join(twins) : null,
      grip: grip,
    );
    Widget now(Cuts? grip) => asked == null ? _next(context, grip) : _waits(context, asked, grip);
    final parts = <String, List<Widget>>{
      'picture': [
        ChancePriority(one, desk: desk),
        ChanceSides(
          one,
          desk: desk,
          isOpen: tab == 'picture',
          note: _mayWrite ? desk.t('phone.judgingOnTheWeb') : null,
        ),
      ],
      'basis': [_basis(context)],
      if (_seesMoney) 'money': [_papers()],
      'work': [_work(context)],
      'history': [_history(context)],
    };

    return Sides([
      BehindIt.of(
        'opportunity',
        idOf(one['id']),
        auth: desk.auth,
        filters: desk.filters,
        child: Gripping.isFor(context)
            ? Gripping(above: lead, below: now, share: 0.57)
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [lead(null), now(null)],
              ),
      ),
      if (one['withheld'] == true) const RegionNotes(isWithheld: true),
      for (final part in {if (parts.containsKey(tab)) tab!, ...parts.keys})
        for (final piece in parts[part]!) part == 'picture' || part == tab ? piece : Aside(piece),
    ]);
  }

  // ─── What comes next ───

  /// The next step with its day and who sees to it, what the stage ahead wants to have, and the act that leads there. On
  /// lime for whoever may take it.
  Widget _next(BuildContext context, Cuts? grip) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('standing.$key', args);
    final isStopped = ended.contains(_stage);
    final (owner, step, first) = (
      mapOrNull(one['owner']),
      one['next_step'],
      sentenceOf(desk.strings, one['first_step']),
    );
    final next = rowsOf(one['next']);
    // Only of the nearest one: what those behind it ask is said when it is their turn.
    final nearest = isStopped ? null : next.where(_isOnward).firstOrNull;
    final conditions = rowsOf(nearest?['conditions']);
    final day = one['next_step_on'];

    return Tile(
      rank: _mayWrite && !_isSettled ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                // How it ended is read above it. Only where nothing is written down to do is it the name of this too.
                isStopped && step == null
                    ? desk.label(one['stage']) ?? desk.notKnown
                    : t('nextStep'),
                style: context.type.titleMedium,
              ),
            ),
            if (step != null || !isStopped)
              LargeSentence(
                step != null ? isolated('$step') : first ?? t('noStep'),
                style: context.type.headlineSmall,
              ),
            if (step == null && first != null && !isStopped)
              ProseText(t('suggested'), style: context.type.bodySmall),
            Pairs([
              if (step != null && day != null) (desk.t('form.nextStepOn'), desk.day(day)),
              (t('owner'), owner == null ? t('nobody') : isolated('${owner['name']}')),
              if (one['next_review_on'] case final day?) (t('review'), desk.day(day)),
              if (one['deferred_until'] case final day?) (t('deferred'), desk.day(day)),
              (t('found'), t('foundBy.${one['found_by']}', {'day': desk.day(one['found_on'])})),
            ]),
            if (conditions.isNotEmpty) ...[
              Text(
                t('asks', {'stage': desk.label(nearest?['to'])}),
                style: context.type.titleSmall,
              ),
              for (final its in conditions) _condition(context, its),
            ],
            if (_mayWrite) _steps(next),
          ],
        ),
      ),
    );
  }

  /// One thing the stage ahead wants: with a check where it is there, an open ring where it is not.
  Widget _condition(BuildContext context, Json its) {
    final isWithheld = its['withheld'] == true;
    final isMet = its['is_met'] == true;

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        Icon(
          isWithheld
              ? Signs.help
              : isMet
              ? Signs.checkCircle
              : Signs.circle,
          size: 20,
          color: context.shades.text,
          semanticLabel: isWithheld ? null : desk.t(isMet ? 'paper.isMet' : 'paper.isNotMet'),
        ),
        Expanded(
          child: ProseText(
            [
              sentenceOf(desk.strings, its['said']) ?? '',
              if (isWithheld) desk.t('standing.notShown'),
            ].join(' '),
            style: isMet ? null : context.type.titleSmall,
          ),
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
    final lacking = rowsOf(next.where(_isOnward).firstOrNull?['conditions'])
        .where((its) => its['is_met'] == false && its['withheld'] != true)
        .firstOrNull;
    // Where something is missing before the next stage, what settles it is the act: a sign of it, else who and when.
    final needsEvidence = onward == null && lacking?['key'] == 'evidence';

    return ActBar(
      first: onward != null
          ? _step(onward)
          : needsEvidence
          ? _addEvidence()
          : _plan(),
      others: [
        for (final step in open)
          if (step != onward) _step(step),
        if (onward != null || needsEvidence) _plan(),
        if (back.isNotEmpty) _goBack(back),
        if (_seesMoney && !_isSettled && _stage != 'outcome_review') _mandate(),
      ],
    );
  }

  /// A window lies over the page: it names what it is about, and then what will happen.
  String _about([String? note]) => [isolated(desk.title(one)), ?note].join('\n');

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
      body: _about(
        asksForAYes
            ? t('yesNote')
            : takesEvidence
            ? t('doneNote')
            : null,
      ),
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
    body: _about(desk.t('standing.backNote')),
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
      body: _about(t('joinNote')),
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
      body: _about(t('mandateNote')),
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
      body: _about(),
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
  Widget _waits(BuildContext context, Json asked, Cuts? grip) {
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
            : byItsNumber(
                t('paperOf', {'name': named(asked['title']), 'n': desk.count(paper['version'])}),
              ),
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

    return Tile(
      rank: mayAnswer ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Text(t('title'), style: context.type.titleMedium)),
            ProseText(t(mayAnswer ? 'yours' : 'others'), style: context.type.bodySmall),
            if (its != null) ...[
              // Before the outcome: of a paper from before, that one is not of today either.
              if (sentenceOf(desk.strings, its['out_of_date']) case final said?)
                NewsMark(said, news: News.watch),
              if (sentencesOf(desk.strings, mapOf(its['gaps'])['rows']) case final lacks
                  when lacks.isNotEmpty) ...[
                Text(desk.t('paper.lacks'), style: context.type.titleSmall),
                for (final line in lacks) ProseText(line),
              ],
              if (desk.label(its['verdict']) case final said?)
                LargeSentence(said, style: context.type.headlineSmall),
              for (final line in sentencesOf(desk.strings, mapOf(its['verdict'])['because']))
                ProseText(line, style: context.type.bodySmall),
            ],
            Pairs([
              for (final (label, value) in facts)
                if (value != null) (t(label), value),
            ]),
            if (paper != null)
              if (desk.tap(context, '/strategy/papers/${paper['id']}?version=${paper['version']}')
                  case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(desk.t('phone.openPaper'), onPressed: open),
                ),
            if (mayAnswer)
              ActBar(
                isEven: true,
                first: askingAct(
                  t('approve'),
                  body: _about(t('approveNote')),
                  said: t('approved'),
                  asks: (_) => [FormAsk.words('note', desk.t('form.note'), lines: 2)],
                  send: (answers) => answer('approve', answers),
                ),
                others: [
                  askingAct(
                    t('refuse'),
                    body: _about(t('refuseNote')),
                    said: t('refused'),
                    danger: true,
                    reason: true,
                    send: (answers) => answer('refuse', answers),
                  ),
                ],
              ),
            if (asked['may_take_back'] == true)
              ActBar(
                firm: false,
                first: askingAct(
                  t('withdraw'),
                  body: _about(t('withdrawNote')),
                  said: t('withdrawn'),
                  send: (_) async {
                    await desk.repository.withdraw(_id, move);

                    return null;
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }

  // ─── What it rests on ───

  HueStep? _hueOfSign(Json sign, Spectrum hues) => switch (wordOf(sign['strength'])) {
    'strong' => hues.teal,
    'fair' => hues.sky,
    _ => null,
  };

  Widget _basis(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('basis.$key', args);
    String? say(Json sign, String key) => inLanguage(desk.strings, sign[key], sign['${key}_ar']);
    final law = mapOf(one['law']);
    final signs = rowsOf(one['signs']);
    final evidence = mapOrNull(one['evidence']);
    final count = rowsOf(evidence?['rows']).length;
    final isOpen = tab == 'basis';

    return RowPanel(
      title: desk.t('one.tabs.basis'),
      foot: _mayWrite ? ActBar(firm: false, first: _addEvidence()) : null,
      children: [
        if (signs.isEmpty)
          EntryRow(name: t('signs'), about: t('noSigns'))
        else
          FoldRow(
            name: t('signs'),
            figureText: isolated(desk.count(signs.length)),
            beneath: lightsOf([for (final sign in signs) _hueOfSign(sign, context.hues)]),
            isOpen: isOpen,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                quietly(context, [t('signsNote')]),
                for (final sign in signs)
                  EntryRow(
                    name: say(sign, 'title') ?? '',
                    lead: PointLight(_hueOfSign(sign, context.hues)),
                    about: desk.label(sign['strength']),
                    beneath: quietly(context, {
                      // What only says its name again is left out.
                      if (say(sign, 'body') != say(sign, 'title')) say(sign, 'body'),
                      say(sign, 'method'),
                      if (listOf(sign['days']) case [final start, final end])
                        t('days', {
                          'days': daysNamed(desk.strings, {'start': start, 'end': end}),
                        }),
                      sign['data_as_of'] != null
                          ? t('asOf', {'when': desk.time(sign['data_as_of'])})
                          : t('seen', {'day': desk.day(sign['seen_on'])}),
                      ...sentencesOf(desk.strings, sign['limitations']),
                    }),
                    goesOn: sign['link'] != null,
                    onTap: sign['link'] == null ? null : desk.tap(context, '${sign['link']}'),
                  ),
              ],
            ),
          ),
        if (count == 0 && evidence?['withheld'] != true)
          EntryRow(
            name: desk.t('phone.one.evidence'),
            about: desk.strings('strategy.parts.evidence.none'),
          )
        else
          FoldRow(
            name: desk.t('phone.one.evidence'),
            figureText: count == 0 ? null : isolated(desk.count(count)),
            isOpen: isOpen,
            within: (_) => EvidenceList(evidence),
          ),
        FoldRow(
          name: law['country'] == null
              ? t('law')
              : t('lawOf', {'country': desk.country(law['country'])}),
          lead: PointLight(hueOfLaw(law['state'], context.hues)),
          about: desk.strings('strategy.parts.law.states.${law['state'] ?? 'not_researched'}'),
          isOpen: isOpen,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              quietly(context, [t('lawNote')]),
              LawCard(
                law,
                isInItsRow: true,
                opens: (link) => link == null ? null : desk.tap(context, link),
              ),
            ],
          ),
        ),
      ],
    );
  }

  PageAct _addEvidence() => askingAct(
    desk.t('form.evidence'),
    body: _about(desk.t('form.evidenceNote')),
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

  Widget _papers() {
    final papers = rowsOf(one['papers']);

    return RowPanel(
      title: desk.t('papers.ofThis'),
      about: [
        if (papers.isEmpty) desk.t('papers.noneOfThis'),
        desk.t('papers.ofThisNote'),
      ].join(' '),
      foot: _mayWrite && !_isSettled
          ? Builder(builder: (context) => quietly(context, [desk.t('phone.papersOnTheWeb')]))
          : null,
      children: [for (final paper in papers) PaperRow(desk, paper, ofOne: true)],
    );
  }

  // ─── Work and outcome ───

  Widget _work(BuildContext context) {
    final tasks = rowsOf(one['tasks']);
    bool isDone(Json task) => task['state'] == 'done';

    return RowPanel(
      title: desk.t('one.tabs.work'),
      foot: _mayWrite && !_isSettled ? ActBar(firm: false, first: _giveTask()) : null,
      children: [
        if (tasks.isEmpty)
          EntryRow(
            name: desk.t('work.tasks'),
            about: '${desk.t('work.noTasks')} ${desk.t('work.tasksNote')}',
          )
        else
          FoldRow(
            name: desk.t('work.tasks'),
            figureText: isolated(desk.count(tasks.length)),
            beneath: lightsOf([for (final task in tasks) isDone(task) ? context.hues.teal : null]),
            isOpen: tab == 'work',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                quietly(context, [desk.t('work.tasksNote')]),
                for (final task in tasks)
                  EntryRow(
                    name: isolated('${task['title']}'),
                    lead: PointLight(isDone(task) ? context.hues.teal : null),
                    about: inOneLine(desk, [
                      if (isDone(task)) desk.t('phone.taskDone'),
                      task['assigned_to'] == null
                          ? desk.t('work.forNobody')
                          : desk.t('work.forWhom', {'name': named(task['assigned_to'])}),
                      if (task['target_on'] != null)
                        desk.t('work.due', {'day': desk.day(task['target_on'])}),
                    ]),
                    goesOn: task['is_mine'] == true,
                    onTap: task['is_mine'] == true
                        ? desk.tap(context, '/legal/inbox?task=${task['id']}')
                        : null,
                  ),
              ],
            ),
          ),
        FoldRow(
          name: desk.t('phone.one.follow'),
          isOpen: tab == 'work',
          within: (_) => AsyncSection<Json>(
            key: ValueKey(_revision),
            rows: 4,
            load: () => desk.repository.followUp(_id),
            builder: (context, follow) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [..._measures(context, follow), _reviews(context, follow)],
            ),
          ),
        ),
      ],
    );
  }

  PageAct _giveTask() => askingAct(
    desk.t('form.task'),
    body: _about(desk.t('form.taskNote')),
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
      Text(t('measures'), style: context.type.titleSmall),
      quietly(context, [
        t('measuresNote'),
        if (follow['withheld'] == true)
          desk.strings('strategy.parts.region.withheld')
        else if (measures.isEmpty)
          t('noMeasures'),
      ]),
      for (final measure in measures)
        _measure(context, measure, isFollowed: follow['is_followed'] == true),
      if (paper != null)
        if (desk.tap(context, '/strategy/papers/${paper['paper_id']}?version=${paper['version']}')
            case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(t('toPaper'), onPressed: open),
          ),
    ];
  }

  Widget _measure(BuildContext context, Json measure, {required bool isFollowed}) {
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: isolated('${measure['name']}'),
          beneath: quietly(context, [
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
          ]),
        ),
        for (final point in checkpoints) _point(context, point, currency),
        if (isByHand && _mayPrepare && _seesMoney && isFollowed && open.isNotEmpty)
          ActBar(firm: false, first: _count(measure, open)),
      ],
    );
  }

  /// A day that was agreed: what was measured at its end, and under it where that lies in what was expected. A figure
  /// that was not read yet is not known, and no nought.
  Widget _point(BuildContext context, Json point, Object? currency) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('work.$key', args);
    final reading = mapOrNull(point['reading']);
    final variance = mapOrNull(reading?['variance']);
    Decimal? of(Object? value) => value == null ? null : Decimal.tryParse('$value');
    final (low, high, came) = (of(point['low']), of(point['high']), of(reading?['value']));
    final hue = switch (wordOf(reading?['state'])) {
      'within' || 'better' => context.hues.teal,
      'worse' => context.hues.coral,
      _ => null,
    };

    return EntryRow(
      name: desk.day(point['on']),
      lead: PointLight(hue),
      about: reading == null ? null : desk.label(reading['state']),
      figureText: reading == null
          ? t('notYet')
          : desk.measured(reading['value'], currency) ?? desk.notKnown,
      under: reading == null ? null : t('columns.measured'),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (low != null && high != null && low != high)
            Reach(
              low: low,
              high: high,
              likely: of(point['expected']),
              now: came == null ? null : (t('columns.measured'), came),
              measure: Measure(
                currency: currency == null ? null : '$currency',
                decimals: currency == null ? null : placesOfCurrency(currency),
              ),
              says: t('columns.expected'),
            ),
          quietly(context, [
            desk.says(
              t('columns.expected'),
              desk.formats.facts([
                desk.measured(point['expected'], currency),
                t('range', {
                  'low': desk.measured(point['low'], currency),
                  'high': desk.measured(point['high'], currency),
                }),
              ]),
            ),
            if (variance != null)
              variance['percent'] == null
                  ? desk.t('phone.apart', {'amount': desk.measured(variance['value'], currency)})
                  : t('apart', {
                      'amount': desk.measured(variance['value'], currency),
                      'percent': changeText(variance['percent']),
                    }),
            sentenceOf(desk.strings, reading?['why_none']),
          ]),
          if (reading?['note'] case final String note) QuoteText(note),
        ],
      ),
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

  Widget _reviews(BuildContext context, Json follow) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('work.$key', args);
    final isTheEnd = const ['abandoned', 'outcome_review'].contains(_stage);
    final mayReview =
        _mayPrepare &&
        const ['in_progress', 'completed', 'abandoned', 'outcome_review'].contains(_stage);
    final reviews = rowsOf(follow['reviews']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(t('reviews'), style: context.type.titleSmall),
        quietly(context, [t(reviews.isEmpty ? 'noReviews' : 'reviewsNote')]),
        for (final review in reviews)
          EntryRow(
            name: t('reviewOf', {
              'kind': desk.label(review['kind']),
              'day': desk.day(review['on']),
            }),
            lead: PointLight(switch (wordOf(review['outcome'])) {
              'reached' => context.hues.teal,
              'partly' => context.hues.amber,
              'missed' => context.hues.coral,
              _ => null,
            }),
            about: desk.label(review['outcome']),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (review['lesson'] case final String lesson) QuoteText(lesson),
                quietly(context, [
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
                ]),
              ],
            ),
          ),
        if (mayReview)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: ActBar(firm: false, first: _review(isTheEnd: isTheEnd)),
          ),
      ],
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

  Widget _history(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('history.$key', args);
    final moves = rowsOf(one['moves']);

    return RowPanel(
      children: [
        if (moves.isEmpty)
          EntryRow(name: t('title'), about: t('none'))
        else
          FoldRow(
            name: t('title'),
            about: inOneLine(desk, [_nameOf(moves.first), desk.time(moves.first['at'])]),
            figureText: isolated(desk.count(moves.length)),
            isOpen: tab == 'history',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                quietly(context, [t('note')]),
                FirstFew(
                  count: moves.length,
                  most: 12,
                  builder: (context, shown, more) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final move in moves.take(shown)) _moved(context, move),
                      ...more,
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }

  String _nameOf(Json move) =>
      wordOf(move['kind']) == 'mandate' ||
          move['from'] == null ||
          wordOf(move['from']) == wordOf(move['to'])
      ? desk.label(move[wordOf(move['kind']) == 'step' ? 'to' : 'kind']) ?? ''
      : desk.t('history.fromTo', {'from': desk.label(move['from']), 'to': desk.label(move['to'])});

  Widget _moved(BuildContext context, Json move) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('history.$key', args);
    final state = wordOf(move['state']);

    return EntryRow(
      name: _nameOf(move),
      lead: PointLight(switch (state) {
        'made' || 'approved' => context.hues.teal,
        'waiting' => context.hues.amber,
        'refused' => context.hues.coral,
        _ => null,
      }),
      about: state == 'made' ? null : desk.label(move['state']),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          quietly(context, [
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
          ]),
          if (move['because'] case final String why) QuoteText(why),
        ],
      ),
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
