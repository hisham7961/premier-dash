/// Research outside: what to look for and in which words, what came of it, and every word that ever left.
/// Nothing leaves before its words were shown.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/look_repository.dart';
import '../../../../data/strategy/strategy_desk.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show bringIntoView;
import '../know/brands_drawn.dart' show leading;
import '../know/know_parts.dart' show FactsCard;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/ways.dart';
import '../parts/words.dart' show PartsBelow;
import '../board/report_act.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'look_words.dart';
import 'research_drawn.dart';

const _underWay = {'waiting', 'running'};

class ResearchScreen extends StatefulWidget {
  const ResearchScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<ResearchScreen> createState() => _ResearchScreenState();
}

class _ResearchScreenState extends State<ResearchScreen> with NamedByItsList {
  /// The last searches of whoever is in view, whatever the list under them is narrowed to: what the lead draws. Null where they
  /// could not be read.
  final _lately = <String, List<Json>?>{};

  void _keep(StrategyDesk desk, List<Json>? runs) {
    if (mounted) setState(() => _lately['$desk'] = runs);
  }

  Future<Json> _ask(StrategyDesk desk, Map<String, String> filters, int page) async {
    final repository = LookRepository(desk);
    final isAll = page == 1 && filters.isEmpty;
    if (!isAll && !_lately.containsKey('$desk')) {
      repository
          .runs(const {}, 1)
          .then((all) => _keep(desk, rowsOf(all['data'])), onError: (_) => _keep(desk, null));
    }
    try {
      final answer = await naming(desk, repository.runs(filters, page));
      if (isAll) _keep(desk, rowsOf(answer['data']));

      return answer;
    } catch (_) {
      if (isAll && !_lately.containsKey('$desk')) _keep(desk, null);
      rethrow;
    }
  }

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.research',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = LookWords(context);
      final repository = LookRepository(subject.desk);
      final named = namesOf(subject.desk);
      final mayAsk = widget.auth.user?.can(mayWatch) ?? false;
      VoidCallback? to(String address) =>
          centerTap(context, address, auth: widget.auth, filters: widget.filters);
      VoidCallback? toRun(Json run) => to('/strategy/research/runs/${run['id']}');
      final whose = '${subject.desk}';
      final lately = _lately[whose];
      final Widget Function(Cuts? grip)? lead = !_lately.containsKey(whose)
          ? (_) => const LeadShape()
          : lately == null
          ? null
          : (grip) => LatelyFound(lately, to: toRun, grip: grip);
      final report = researchReport(
        context,
        auth: widget.auth,
        filters: widget.filters,
        subject: subject,
      );

      return [
        AsyncSection<Json>(
          load: repository.research,
          rows: 5,
          panel: true,
          builder: (context, known) => PartsBelow(spacing: Space.two, [
            if (mayAsk)
              _Asking(
                known,
                lead: lead,
                repository: repository,
                auth: widget.auth,
                filters: widget.filters,
              )
            else
              ?lead?.call(null),
            RowPanel(
              title: words('research.ready'),
              about: words('research.readySubtitle'),
              children: [
                if (known['is_exploratory'] == true) ProseText(words('exploratory')),
                if (!mayAsk) ProseText(words('research.mayNotAsk')),
                WaysOut(rowsOf(known['ways']), auth: widget.auth, filters: widget.filters),
                if (rowsOf(known['public_words']) case final all when all.isNotEmpty)
                  WordsItMayUse(all),
              ],
            ),
            GapsNote(mapOf(known['readiness'])['gaps']),
          ]),
        ),
        CenterList(
          title: words('research.runs'),
          ask: (filters, page) => _ask(subject.desk, filters, page),
          start: widget.at,
          filters: [
            for (final (name, label, all) in [
              ('kind', words('kind'), 'kinds'),
              ('state', words('state'), 'states'),
            ])
              FormAsk.choice(
                name,
                label,
                choicesOrHeld(words.strings, named[all], widget.at[name]),
              ),
          ],
          head: (rows, _) =>
              WhileUnderWay(isOn: rows.any((run) => _underWay.contains(codeOf(run['state'])))),
          row: (run) => RunRows([run], to: toRun),
          together: (rows, _) => RunRows(rows, to: toRun),
          none: (_, {required isNarrowed}) => nothingHere(
            words.strings,
            isNarrowed: isNarrowed,
            otherwise: words('research.noRuns'),
          ),
          notes: (_) => [words('research.runsSubtitle')],
        ),
        RowPanel(
          children: [
            FoldRow(
              name: words('searches.title'),
              about: words('searches.subtitle'),
              within: (_) => CenterList(
                title: '',
                ask: (_, page) => repository.searches(page),
                row: (search) => SentWords([search]),
                together: (rows, _) => SentWords(rows),
                none: (_, {required isNarrowed}) => words('searches.none'),
              ),
            ),
            for (final (address, name) in const [
              ('/strategy/finds', 'finds'),
              ('/strategy/exclusions', 'exclusions'),
            ])
              if (to(address) case final open?)
                EntryRow(name: words('pages.$name'), goesOn: true, onTap: open),
            if (report != null) ActBar(firm: false, first: report),
          ],
        ),
      ];
    },
  );
}

/// What to look for, and the plan that came back for it. The two are begun together: what was read is what
/// is sent.
class _Asking extends StatefulWidget {
  const _Asking(
    this.known, {
    required this.lead,
    required this.repository,
    required this.auth,
    required this.filters,
  });

  /// What stands over it: what the last searches found. Null where that could not be read.
  final Widget Function(Cuts? grip)? lead;

  /// The answer of `research`: kinds, public words, limits.
  final Json known;
  final LookRepository repository;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Asking> createState() => _AskingState();
}

class _AskingState extends State<_Asking> {
  final _planned = GlobalKey();
  ({Json asked, Json plan})? _plan;

  static const _units = ['searches', 'pages', 'sites', 'renders'];

  List<FormAsk> _asks(LookWords words, Json answers) {
    final strings = words.strings;
    final limits = mapOf(widget.known['limits']);
    final (usual, most) = (mapOf(limits['usual']), mapOf(limits['most']));
    final public = [
      for (final one in rowsOf(widget.known['public_words']))
        ('${one['key']}', words.said(one) ?? '', words('sections.${one['section']}')),
    ];

    return [
      FormAsk.choice(
        'kind',
        words('ask.kind'),
        choicesOf(strings, widget.known['kinds']),
        required: true,
      ),
      if (public.isNotEmpty)
        severalAsk('about', words('ask.about'), public, hint: words('ask.aboutHint')),
      wordsAsk('words', words('ask.words'), hint: words('ask.wordsHint')),
      severalAsk('languages', words('ask.languages'), [
        for (final code in const ['ar', 'en']) (code, words('languages.$code'), null),
      ], hint: words('ask.languagesHint')),
      severalAsk(
        'countries',
        words('ask.countries'),
        countryChoices(strings),
        hint: words('ask.countriesHint'),
      ),
      wordsAsk('addresses', words('ask.addresses'), hint: words('ask.addressesHint')),
      FormAsk.yes(
        'own_limits',
        words('ask.ownLimits'),
        hint: words('ask.ownLimitsHint', {
          'searches': words.count(usual['searches']),
          'pages': words.count(usual['pages']),
        }),
      ),
      if (answers['own_limits'] == true)
        for (final unit in _units)
          FormAsk.words(
            unit,
            words('units.$unit'),
            hint: words('ask.atMost', {'most': words.count(most[unit])}),
            number: true,
          ),
    ];
  }

  Future<void> _ask() async {
    final words = LookWords(context);
    final usual = mapOf(mapOf(widget.known['limits'])['usual']);
    final planned = await showSheet<({Json asked, Json plan})>(
      context,
      AskSheet(
        title: words('ask.title'),
        body: words('ask.subtitle'),
        action: words('ask.plan'),
        held: {for (final unit in _units) unit: '${usual[unit] ?? ''}'},
        mayWait: const {'languages', 'countries', 'addresses', 'own_limits'},
        usual: {..._units},
        asks: (answers) => _asks(words, answers),
        send: (sent) async {
          final limits = {
            if (sent['own_limits'] == true)
              for (final unit in _units) unit: ?sent[unit],
          };
          final asked = {
            for (final MapEntry(key: name, :value) in sent.entries)
              if (name != 'own_limits' && !_units.contains(name)) name: value,
            if (limits.isNotEmpty) 'limits': limits,
          };

          return (asked: asked, plan: await widget.repository.plan(asked));
        },
      ),
    );
    if (planned == null || !mounted) return;
    setState(() => _plan = planned);
    bringIntoView(_planned);
  }

  /// Sends the words that stand there and no others, and opens what has begun with them.
  Future<Object?> _begin(BuildContext context) async {
    final words = LookWords(context);
    final answer = await widget.repository.begin(_plan!.asked);
    if (!mounted || !context.mounted) return null;
    sayDone(
      context,
      words(mapOf(answer['meta'])['is_new'] == true ? 'plan.begun' : 'plan.askedToday'),
    );
    final open = centerTap(
      context,
      '/strategy/research/runs/${mapOf(answer['data'])['id']}',
      auth: widget.auth,
      filters: widget.filters,
    );
    setState(() => _plan = null);
    open?.call();

    return null;
  }

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    if (_plan case final planned?) {
      return PlannedWords(
        planned.plan,
        key: _planned,
        begin: PageAct.taking(words('plan.begin'), _begin),
        again: PageAct.asking(words('ask.title'), (_) => _ask()),
      );
    }
    final usual = mapOf(mapOf(widget.known['limits'])['usual']);
    Widget asks(Cuts? grip) => Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(words('research.newOne'), style: context.type.titleSmall)),
          Text(words('ask.subtitle')),
          Text(
            words('research.usually', {
              'searches': words.count(usual['searches']),
              'pages': words.count(usual['pages']),
            }),
            style: context.type.bodySmall,
          ),
          ActBar(first: PageAct.asking(words('ask.title'), (_) => _ask())),
        ]),
      ),
    );

    return widget.lead == null ? asks(null) : leading(context, widget.lead!, asks);
  }
}

/// One research: how far it is, what it took of what it was given, what it found, and each step with its
/// words.
class ResearchRunScreen extends StatelessWidget {
  const ResearchRunScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.run',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = LookRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.run(id),
          builder: (context, one) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: _record(context, repository, one),
          ),
        ),
      ];
    },
  );

  Widget _acts(LookWords words, LookRepository repository, Object? state) {
    final may = auth.user?.can(mayWatch) ?? false;
    final goesOn = const {'paused', 'failed', 'stopped'}.contains(state);
    final stops = const {'waiting', 'running', 'paused'}.contains(state);

    return ActBar(
      first: may && goesOn
          ? doesAtOnce(
              words('run.again'),
              words('run.goesOn'),
              () => repository.turnRun(id, 'again'),
            )
          : null,
      others: [
        if (may && stops)
          asksFirst(
            words('run.stop'),
            title: words('run.stop'),
            body: words('run.stopNote'),
            done: words('run.stopped'),
            danger: true,
            send: (_) => repository.turnRun(id, 'stop'),
          ),
      ],
    );
  }

  List<Widget> _record(BuildContext context, LookRepository repository, Json one) {
    final words = LookWords(context);
    final state = codeOf(one['state']);
    final reason = words.said(one['reason']);
    final found = [
      for (final each in rowsOf(one['found']))
        if ((shareOf(each['count']) ?? 0) > 0)
          words('run.each', {
            'what': words.said(each['strength']) ?? '',
            'n': words.count(each['count']),
          }),
    ];
    final toFinds = centerTap(context, '/strategy/finds?run_id=$id', auth: auth, filters: filters);

    return [
      BehindIt.of(
        'study',
        id,
        auth: auth,
        filters: filters,
        child: SectionCard(
          title: words('research.one', {
            'kind': words.said(one['kind']) ?? '',
            'day': words.day(one['asked_on']),
          }),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Wrap(children: stateChips(context, 'run', one['state'])),
              for (final line in [
                words('run.steps', {
                  'over': words.count(one['steps_over']),
                  'all': words.count(one['steps']),
                }),
                reason,
                if (words.moment(one['again_at']) case final moment?)
                  words('run.againAt', {'when': moment}),
                if (one['is_exploratory'] == true) words('exploratory'),
              ])
                if (line != null) ProseText(line),
              _acts(words, repository, state),
              WhileUnderWay(isOn: _underWay.contains(state)),
            ],
          ),
        ),
      ),
      if (one['is_exploratory'] == true) GapsNote(one['gaps']),
      SectionCard(
        title: words('run.found'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ProseText(
              found.isNotEmpty
                  ? words.formats.list(found)
                  : words(
                      const {'waiting', 'running', 'paused'}.contains(state)
                          ? 'run.nothingYet'
                          : 'run.nothingFound',
                    ),
            ),
            if (found.isNotEmpty && toFinds != null) LinkLine(words('run.toFinds'), toFinds),
          ],
        ),
      ),
      _about(words, one),
      RowsCard(
        title: words('run.stepsTitle'),
        note: words('run.stepsSubtitle'),
        empty: nothingHere(words.strings, isNarrowed: false),
        most: 10,
        rows: [for (final step in rowsOf(one['steps_in_order'])) _step(context, words, step)],
      ),
    ];
  }

  Widget _about(LookWords words, Json one) {
    final (aim, limits, taken) = (mapOf(one['aim']), mapOf(one['limits']), mapOf(one['taken']));
    String unit(String unit) => taken[unit] == null && unit == 'sites'
        ? words('run.upTo', {'most': words.count(limits[unit])})
        : words('run.of', {'n': words.count(taken[unit] ?? 0), 'most': words.count(limits[unit])});
    final facts = <(String, String?)>[
      (
        words('run.by'),
        mapOrNull(one['asked_by']) == null
            ? words('research.askedByItself')
            : words.name(one['asked_by']),
      ),
      (words('run.started'), words.moment(one['started_at'])),
      (words('run.ended'), words.moment(one['ended_at'])),
      (
        words('run.stoppedBy'),
        mapOrNull(one['stopped_by']) == null ? null : words.name(one['stopped_by']),
      ),
      (words('run.words'), words.names(listOf(aim['words']))),
      (words('run.countries'), words.countries(listOf(aim['countries']))),
      for (final each in const ['searches', 'pages', 'sites', 'renders'])
        if (limits[each] != null) (words('units.$each'), unit(each)),
      (words('run.cost'), words.paid(one['cost']) ?? words('run.nothing')),
      (
        words('run.profile'),
        one['profile_version'] == null
            ? null
            : words('run.version', {'n': words.count(one['profile_version'])}),
      ),
    ];

    return FactsCard(title: words('run.about'), facts: facts);
  }

  RowTile _step(BuildContext context, LookWords words, Json step) {
    final search = mapOrNull(step['search']);
    final kind = words.said(step['kind']) ?? '';

    return RowTile(
      title: switch (search?['words'] ?? step['address']) {
        final Object name => isolated('$name'),
        null => kind,
      },
      chips: stateChips(context, 'step', step['state']),
      lines: [
        words.line([
          kind,
          if (search != null) words.where(search),
          words.said(step['came_to']),
          if (search != null && codeOf(search['state']) == 'answered')
            words.counted('run.hits', listOf(search['hits']).length),
        ]),
        if (search != null) words.origin(search['origin']),
        words.said(step['reason']),
        if (search != null) costOf(words, search),
      ],
    );
  }
}
