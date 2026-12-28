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
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'guardrail_decision_screen.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_form.dart';
import 'guardrail_policy_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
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

/// What waits, and what would happen now.
class _Now extends StatelessWidget {
  const _Now(this.desk, this.words, {required this.standing, required this.holds});

  final GuardrailDesk desk;
  final GuardrailWords words;
  final Json standing;
  final Json holds;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.guardrail.$key', args);

    final facts = mapOf(standing['data']);
    final entity = mapOf(facts['entity']);
    final operations = rowsOf(facts['operations']);
    final answers = operations.expand((one) => rowsOf(one['answers']));
    final waiting = rowsOf(holds['data']);
    final here = [
      for (final hold in waiting)
        if (mapOf(hold['entity'])['id'] == entity['id']) hold,
    ];
    final elsewhere = [
      for (final hold in waiting)
        if (mapOf(hold['entity'])['id'] != entity['id']) hold,
    ];
    final nobodys = rowsOf(mapOf(holds['meta'])['companies_without_an_entity']);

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
        LeadFigure(
          label: t('waiting'),
          metric: counted(facts['waiting']),
          kind: MetricKind.count,
          answer: [
            if (here.firstOrNull case final oldest?)
              ProseText(
                t('oldest', {
                  'at': isolated(formatsOf(context).dateTime('${oldest['decided_at']}')),
                }),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            answers.any(_speaks)
                ? _IfTried(words, outcomesOf(operations))
                : ProseText(
                    words.sentence(strings, 'without_a_policy'),
                    style: Theme.of(context).textTheme.bodyMedium,
                  ),
          ],
          scope: [
            if (nobodys.isNotEmpty)
              ProseText(
                '${words.sentence(strings, 'company_without_a_person')} '
                '${namesOf(context, nobodys)}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
        ),
        if (here.isNotEmpty) _Waiting(desk, words, title: t('waitingHere'), holds: here),
        if (elsewhere.isNotEmpty)
          _Waiting(desk, words, title: t('waitingElsewhere'), holds: elsewhere, whose: true),
        RowsCard(
          title: t('each'),
          rows: [
            for (final one in operations)
              for (final (index, answer) in rowsOf(one['answers']).indexed)
                _operation(context, strings, one, answer, entity, first: index == 0),
          ],
        ),
      ],
    );
  }

  /// Whether an answer has a ground worth reading: a policy, or what the platform says of its own
  /// accord.
  static bool _speaks(Json answer) => answer['policy'] != null || answer['effect'] != 'proceeded';

  /// An operation has a row for each group of companies a policy treats differently.
  Widget _operation(
    BuildContext context,
    Strings strings,
    Json one,
    Json answer,
    Json entity, {
    required bool first,
  }) {
    final policy = mapOrNull(answer['policy']);
    final lately = first ? countsIn(context, words, 'effect', one['decided']) : '';

    return RowTile(
      title: words.operation(strings, one['operation']),
      chips: [OutcomeChip(words, 'would', answer['effect'])],
      lines: [
        if (listOf(one['answers']).length > 1) namesOf(context, rowsOf(answer['companies'])),
        policy == null ? strings('legal.guardrail.noPolicy') : named(policyTitle(strings, policy)),
        if (lately.isNotEmpty) strings('legal.guardrail.lately', {'counts': lately}),
      ],
      onTap: !_speaks(answer)
          ? null
          : () => openPage<void>(
              context,
              WhyScreen(
                desk: desk,
                words: words,
                operation: '${one['operation']}',
                answer: answer,
                entity: entity,
              ),
            ),
    );
  }
}

/// How many operations would meet each outcome.
class _IfTried extends StatelessWidget {
  const _IfTried(this.words, this.counts);

  final GuardrailWords words;
  final Json counts;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        Text(
          Strings.of(context)('legal.guardrail.ifTried'),
          style: theme.textTheme.bodyMedium?.copyWith(color: PremierColors.of(context).muted),
        ),
        Wrap(
          spacing: 18,
          runSpacing: 8,
          children: [
            for (final (code, n) in countsOf(counts))
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 7,
                children: [
                  Flexible(child: OutcomeChip(words, 'would', code)),
                  Text(
                    formatsOf(context).count(n),
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
                ],
              ),
          ],
        ),
      ],
    );
  }
}

/// Operations that wait for a person, oldest first, under the reason each group of them waits for.
/// One opens on its own page, where it is answered.
class _Waiting extends StatelessWidget {
  const _Waiting(
    this.desk,
    this.words, {
    required this.title,
    required this.holds,
    this.whose = false,
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final String title;
  final List<Json> holds;

  /// Name the legal entity in each row: these are not all about the one the page is on.
  final bool whose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return RowsCard(
      title: title,
      rows: [
        for (final group in byReason(holds)) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 3,
              children: [
                Text(words.operation(strings, group.operation), style: theme.textTheme.labelLarge),
                ProseText(labelOf(strings, group.reason, ''), style: theme.textTheme.bodySmall),
              ],
            ),
          ),
          for (final hold in group.holds)
            RowTile(
              title: words.subject(strings, hold),
              lines: [
                if (whose) named(nameOf(strings, hold['entity'])),
                named(whoTried(strings, words, hold)),
                strings('legal.guardrail.since', {
                  'at': isolated(formatsOf(context).dateTime('${hold['decided_at']}')),
                }),
                nextIfNobodyAnswers(context, hold),
                if (mapOf(hold['may'])['own'] == true && answersTo(hold).isEmpty)
                  strings('legal.guardrail.yourOwn'),
              ],
              onTap: () =>
                  desk.open(context, GuardrailDecisionScreen(desk: desk, id: idOf(hold['id']))),
            ),
        ],
      ],
    );
  }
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

    return RowsCard(
      title: t('policies'),
      action: mapOf(answer['meta'])['may_write'] == true
          ? (t('write'), () => _write(context))
          : null,
      empty: t('noPolicies'),
      rows: [
        for (final policy in ranked)
          if (mapOrNull(policy['in_force']) ?? mapOf(policy['proposed']) case final says)
            RowTile(
              title: policyTitle(strings, says),
              quiet: policy['state'] == 'ended',
              chips: [
                OutcomeChip(words, 'posture', says['posture']),
                OutcomeChip(words, 'policy_state', policy['state']),
              ],
              lines: [
                policyCovers(strings, words, mapOf(policy['about'])),
                policyIsOf(strings, words, mapOf(policy['about'])),
                if (policy['in_force'] != null && policy['proposed'] != null)
                  t('changeWaits')
                else if (policy['state'] == 'in_force')
                  t('from', {'on': isolated(formatsOf(context).date('${says['in_force_from']}'))}),
              ],
              onTap: () =>
                  desk.open(context, GuardrailPolicyScreen(desk: desk, id: idOf(policy['id']))),
            ),
      ],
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
    final policy = mapOrNull(decision['policy']);

    return RowTile(
      title: widget.words.subject(strings, decision),
      chips: [OutcomeChip(widget.words, 'effect', decision['effect'])],
      lines: [
        if (decision['what'] != null) widget.words.operation(strings, decision['operation']),
        together(strings, [
          named(whoTried(strings, widget.words, decision)),
          isolated(formatsOf(context).dateTime('${decision['decided_at']}')),
        ]),
        policy == null ? _t('noPolicy') : named(policyTitle(strings, policy)),
      ],
      onTap: () => widget.desk.open(
        context,
        GuardrailDecisionScreen(desk: widget.desk, id: idOf(decision['id'])),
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
        NarrowedBy(
          said: {
            for (final MapEntry(key: name, :value) in _filters.entries)
              name: _said(strings, name, value),
          },
          onMore: _more,
          onDrop: (name) => _narrow({..._filters, name: ''}),
        ),
        FoundList(
          title: _t('history'),
          all: strings('legal.frame.clearFilters'),
          onAll: narrowed ? () => _narrow(const {}) : null,
          child: AsyncSection<Json>(
            key: ValueKey(_filters.toString()),
            initial: narrowed ? null : widget.first,
            load: () => _page(1),
            rows: 4,
            builder: (context, answer) => listOf(answer['data']).isEmpty
                ? Padding(
                    padding: const EdgeInsets.fromLTRB(16, 2, 16, 18),
                    child: ProseText(
                      _t(narrowed ? 'noneMatch' : 'noHistory'),
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                  )
                : PagedRows(first: answer, page: _page, row: _row),
          ),
        ),
        ExplainNotes([
          for (final key in const [
            'reaches_only_this_platform',
            'without_a_policy',
            'overrides_end',
          ])
            widget.words.sentence(strings, key),
        ], title: _t('howItWorks')),
      ],
    );
  }
}
