/// What this platform holds back, for one legal entity.
///
/// It opens on what waits for a person, because that is somebody else's work standing still. Below
/// it, what would happen to each operation if it were tried now and which policy says so; then the
/// policies, and what was decided before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'guardrail_decision_screen.dart';
import 'guardrail_gate.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_form.dart';
import 'guardrail_policy_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart' show ActRow, RecordAct;
import 'searched_list.dart';

class GuardrailsScreen extends StatelessWidget {
  const GuardrailsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.guardrails,
    title: Strings.of(context)('legal.guardrail.title'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) {
      final desk = GuardrailDesk(auth: auth, filters: filters);
      final asks = desk.guardrails;

      return [
        AsyncSection<(GuardrailWords, (Json, Json))>(
          load: () => bothOf(asks.words(), bothOf(asks.standing(subject.entityId), asks.holds())),
          panel: true,
          rows: 4,
          builder: (context, read) => _Now(desk, read.$1, standing: read.$2.$1, holds: read.$2.$2),
        ),
        AsyncSection<(GuardrailWords, Json)>(
          load: () => bothOf(asks.words(), asks.policies()),
          rows: 4,
          builder: (context, read) => _Policies(desk, read.$1, read.$2, subject.entityId),
        ),
        AsyncSection<(GuardrailWords, Json)>(
          load: () => bothOf(asks.words(), asks.decisions(subject.entityId)),
          rows: 4,
          builder: (context, read) => _History(desk, read.$1, read.$2, subject.entityId),
        ),
      ];
    },
  );
}

/// What waits, and what each operation would meet: one gate, and gripping into it the matter somebody answers next.
class _Now extends StatelessWidget {
  const _Now(this.desk, this.words, {required this.standing, required this.holds});

  final GuardrailDesk desk;
  final GuardrailWords words;
  final Json standing;
  final Json holds;

  Json get facts => mapOf(standing['data']);
  Json get entity => mapOf(facts['entity']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);

    final waiting = rowsOf(holds['data']);
    final here = [
      for (final hold in waiting)
        if (mapOf(hold['entity'])['id'] == entity['id']) hold,
    ];
    final elsewhere = [
      for (final hold in waiting)
        if (mapOf(hold['entity'])['id'] != entity['id']) hold,
    ];
    // The oldest this reader can answer; where there is none, the oldest there is.
    final next =
        [...here, ...elsewhere].where((one) => answersTo(one).isNotEmpty).firstOrNull ??
        here.firstOrNull;
    // Where two columns stand and more waits in this company, the matter to answer stands over what waits with it, beside the gate.
    final isOverTheRest =
        here.any((one) => one != next) && MediaQuery.sizeOf(context).width >= Sides.window;
    final grips = next != null && !isOverTheRest && Gripping.isFor(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final left in rowsOf(facts['policies_not_applied']))
          NoteBox(
            tone: Urgency.warning,
            title: t('notApplied', {'policy': named(policyTitle(strings, left))}),
            lines: [labelOf(strings, left['reason'], '')],
          ),
        Sides([
          if (grips)
            Gripping(
              above: (grip) => _lead(context, strings, here, grip),
              below: (grip) => _first(context, strings, next, grip),
            )
          else ...[
            _lead(context, strings, here, null),
            if (next != null)
              isOverTheRest
                  ? Aside(_first(context, strings, next, null))
                  : _first(context, strings, next, null),
          ],
          for (final (title, rows) in [
            (t('waitingHere'), here),
            (t('waitingElsewhere'), elsewhere),
          ])
            if ([
                  for (final hold in rows)
                    if (hold != next) hold,
                ]
                case final rest when rest.isNotEmpty)
              Aside(
                _Waiting(desk, words, title: title, holds: rest, isElsewhere: rows == elsewhere),
              ),
        ]),
      ],
    );
  }

  Widget _lead(BuildContext context, Strings strings, List<Json> here, Cuts? grip) {
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);

    final operations = rowsOf(facts['operations']);
    final speaks = operations.expand((one) => rowsOf(one['answers'])).any(AllAtTheGate.speaks);
    final nobodys = rowsOf(mapOf(holds['meta'])['companies_without_an_entity']);
    final isClear = facts['waiting'] == 0;

    return Tile(
      title: t(isClear ? 'ifTried' : 'waiting'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (!isClear) ...[
              Figure(counted(facts['waiting']), kind: MetricKind.count, size: FigureSize.lead),
              if (here.firstOrNull case final oldest?)
                ProseText(
                  t('oldest', {
                    'at': isolated(formatsOf(context).dateTime('${oldest['decided_at']}')),
                  }),
                  style: context.type.bodySmall,
                ),
            ],
            AllAtTheGate(desk, words, operations, entity: entity, waiting: here),
            if (isClear) ProseText(t('nobodyWaits'), style: context.type.bodySmall),
            if (!speaks)
              ProseText(words.sentence(strings, 'without_a_policy'), style: context.type.bodySmall),
            if (nobodys.isNotEmpty)
              ProseText(
                '${words.sentence(strings, 'company_without_a_person')} '
                '${namesOf(context, nobodys)}',
                style: context.type.bodySmall,
              ),
            if (grip != null) const SizedBox(height: Space.six),
          ],
        ),
      ),
    );
  }

  /// The one that has waited longest, answered where it stands. On the signal where this reader can answer it.
  Widget _first(BuildContext context, Strings strings, Json hold, Cuts? grip) {
    final isMine = answersTo(hold).isNotEmpty;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isMine ? null : (hues) => hues.orchid,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                words.subject(strings, hold),
                about: hold['what'] == null ? null : words.operation(strings, hold['operation']),
              ),
            ),
            ProseText(
              [
                ...whoAndSince(context, words, hold),
                if (mapOf(hold['entity'])['id'] != entity['id'])
                  ?switch (nameOf(strings, hold['entity'])) {
                    final name? => named(name),
                    null => null,
                  },
              ].join('\n'),
              style: context.type.bodyMedium,
            ),
            ActRow([
              if (isMine)
                RecordAct.asking(
                  strings('legal.guardrail.answer'),
                  () => AnswerSheet(desk, words, hold),
                  primary: true,
                ),
              RecordAct(strings('legal.guardrail.whyHeld'), () async {
                await desk.open(context, GuardrailDecisionScreen(desk: desk, id: idOf(hold['id'])));

                return null;
              }, quiet: isMine),
            ], done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );
  }
}

/// The others that wait, oldest first. One opens on its own page, where it is answered; why each group of them waits
/// stands there.
class _Waiting extends StatelessWidget {
  const _Waiting(
    this.desk,
    this.words, {
    required this.title,
    required this.holds,
    this.isElsewhere = false,
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final String title;
  final List<Json> holds;

  /// Name the legal entity in each row: these are not all about the one the page is on.
  final bool isElsewhere;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final groups = byReason(holds);

    return RowPanel(
      title: title,
      about: groups.length == 1 ? _why(strings, groups.single) : null,
      children: [
        for (final group in groups) ...[
          if (groups.length > 1)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: ProseText(_why(strings, group), style: context.type.bodySmall),
            ),
          for (final hold in group.holds)
            EntryRow(
              name: words.subject(strings, hold),
              about: [
                if (isElsewhere)
                  if (nameOf(strings, hold['entity']) case final name?) named(name),
                ...whoAndSince(context, words, hold),
              ].join('\n'),
              goesOn: true,
              onTap: () =>
                  desk.open(context, GuardrailDecisionScreen(desk: desk, id: idOf(hold['id']))),
            ),
        ],
      ],
    );
  }

  /// What they tried, and why it waits.
  String _why(Strings strings, HoldGroup group) =>
      '${words.operation(strings, group.operation)}\n${labelOf(strings, group.reason, '')}';
}

/// The policies there are: the ones about this entity first, then the others, and last the ones
/// that are over.
class _Policies extends StatelessWidget {
  const _Policies(this.desk, this.words, this.answer, this.entityId);

  final GuardrailDesk desk;
  final GuardrailWords words;
  final Json answer;
  final int entityId;

  static int _rank(Json policy, int entityId) {
    final entity = mapOf(mapOf(policy['about'])['entity']);

    return (policy['state'] == 'ended' ? 2 : 0) +
        (entity.isEmpty || entity['id'] == entityId ? 0 : 1);
  }

  /// A new one, and then its page: it waits for somebody to agree to it.
  Future<void> _write(BuildContext context) async {
    final id = await openPage<int>(context, GuardrailPolicyForm(desk: desk));
    if (id == null || !context.mounted) return;

    await desk.open(context, GuardrailPolicyScreen(desk: desk, id: id));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);

    final policies = rowsOf(answer['data']);
    final ranked = [
      for (var rank = 0; rank < 4; rank++)
        for (final policy in policies)
          if (_rank(policy, entityId) == rank) policy,
    ];

    final standing = [
      for (final policy in ranked)
        if (policy['state'] != 'ended') policy,
    ];
    final ended = ranked.skip(standing.length).toList();
    final write = mapOf(answer['meta'])['may_write'] == true
        ? Act(t('write'), onPressed: () => _write(context))
        : null;

    return RowPanel(
      title: t('policies'),
      foot: write == null ? null : Align(alignment: AlignmentDirectional.centerStart, child: write),
      children: [
        if (ranked.isEmpty) ProseText(t('noPolicies'), style: context.type.bodyMedium),
        for (final policy in standing) _row(context, strings, policy),
        if (ended.isNotEmpty)
          FoldRow(
            name: words.word(strings, 'policy_state', 'ended'),
            figureText: formatsOf(context).count(ended.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final policy in ended) _row(context, strings, policy)],
            ),
          ),
      ],
    );
  }

  /// A policy by what it does at the gate: whole where it holds today, hatched where it does not.
  Widget _row(BuildContext context, Strings strings, Json policy) {
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);
    final says = mapOrNull(policy['in_force']) ?? mapOf(policy['proposed']);
    final about = mapOf(policy['about']);
    final state = policy['state'];

    return EntryRow(
      lead: GateMark(atGateOf(says['posture']), isPlan: state != 'in_force'),
      name: policyTitle(strings, says),
      about: [
        '${words.word(strings, 'posture', says['posture'])}: '
            '${policyCovers(strings, words, about)}',
        policyIsOf(strings, words, about),
        if (policy['in_force'] != null && policy['proposed'] != null)
          t('changeWaits')
        else if (state == 'in_force')
          if (says['in_force_from'] case final String from)
            t('from', {'on': isolated(formatsOf(context).date(from))}),
      ].join('\n'),
      state: state == 'in_force' || state == 'ended'
          ? null
          : NewsMark(words.word(strings, 'policy_state', state), news: newsOfPolicy(state)),
      goesOn: true,
      onTap: () => desk.open(context, GuardrailPolicyScreen(desk: desk, id: idOf(policy['id']))),
    );
  }
}

/// What was decided for this entity, newest first, and how all of it works.
class _History extends StatefulWidget {
  const _History(this.desk, this.words, this.first, this.entityId);

  final GuardrailDesk desk;
  final GuardrailWords words;

  /// The first page of all of it, as it was answered.
  final Json first;
  final int entityId;

  @override
  State<_History> createState() => _HistoryState();
}

class _HistoryState extends State<_History> {
  Map<String, String> _filters = const {};

  String _t(String key) => Strings.of(context)('legal.guardrail.$key');

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice('operation', _t('operation'), widget.words.operations(strings)),
          FormAsk.choice('effect', _t('outcome'), widget.words.choices(strings, 'effect')),
          // What the assistant only suggested is on no decision, so there is nothing to look for by it.
          FormAsk.choice('finding', _t('found'), [
            for (final one in widget.words.choices(strings, 'finding'))
              if (one.$1 != 'proposed') one,
          ]),
          FormAsk.day('from', _t('fromDay')),
          FormAsk.day('to', _t('toDay')),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
    }
  }

  String _said(Strings strings, String name, String value) => switch (name) {
    'operation' => widget.words.operation(strings, value),
    'from' || 'to' => '${_t('${name}Day')} ${isolated(formatsOf(context).date(value))}',
    _ => widget.words.word(strings, name, value),
  };

  Future<Json> _page(int page) =>
      widget.desk.guardrails.decisions(widget.entityId, filters: _filters, page: page);

  Widget _row(Json decision) {
    final strings = Strings.of(context);

    final effect = decision['effect'];
    final word = widget.words.word(strings, 'effect', effect);
    // Most go ahead, and the mark says how. What was stopped, or let through after all, has its word as well.
    final isUsual = effect == 'warned' || effect == 'proceeded';

    return Padding(
      padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
      child: EntryRow(
        lead: GateMark(atGateOf(effect), says: isUsual ? word : null),
        name: widget.words.subject(strings, decision),
        about: [
          together(strings, [
            if (!isUsual) word,
            if (decision['what'] != null) widget.words.operation(strings, decision['operation']),
          ]),
          together(strings, [
            named(whoTried(strings, widget.words, decision)),
            isolated(formatsOf(context).dateTime('${decision['decided_at']}')),
          ]),
        ].where((line) => line.isNotEmpty).join('\n'),
        goesOn: true,
        onTap: () => widget.desk.open(
          context,
          GuardrailDecisionScreen(desk: widget.desk, id: idOf(decision['id'])),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final narrowed = _filters.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Before the list and not after it: the list reads on as far as somebody scrolls.
        ExplainNotes([
          for (final key in const [
            'reaches_only_this_platform',
            'without_a_policy',
            'overrides_end',
          ])
            widget.words.sentence(strings, key),
        ], title: _t('howItWorks')),
        // Before the first decision there is nothing to narrow.
        if (!narrowed && listOf(widget.first['data']).isEmpty)
          Tile(
            title: _t('history'),
            child: ProseText(_t('noHistory'), style: context.type.bodyMedium),
          )
        else ...[
          Padding(
            padding: EdgeInsets.fromLTRB(Tile.room.left, Space.four, Tile.room.right, 0),
            child: Headline(
              _t('history'),
              beside: narrowed
                  ? WordLink(
                      strings('legal.frame.clearFilters'),
                      onPressed: () => _narrow(const {}),
                    )
                  : null,
            ),
          ),
          NarrowedBy(
            said: {
              for (final MapEntry(key: name, :value) in _filters.entries)
                name: _said(strings, name, value),
            },
            onMore: _more,
            onDrop: (name) => _narrow({..._filters, name: ''}),
          ),
          AsyncSection<Json>(
            key: ValueKey(_filters.toString()),
            initial: narrowed ? null : widget.first,
            load: () => _page(1),
            rows: 4,
            builder: (context, answer) => listOf(answer['data']).isEmpty
                ? Tile(child: ProseText(_t('noneMatch'), style: context.type.bodyMedium))
                : PagedRows(
                    first: answer,
                    page: _page,
                    row: _row,
                    line: (_) => const SizedBox.shrink(),
                  ),
          ),
        ],
      ],
    );
  }
}
