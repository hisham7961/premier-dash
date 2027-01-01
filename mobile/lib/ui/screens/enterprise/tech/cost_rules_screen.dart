/// Whose a cost is, and by what costs of several projects are divided: what waits for a second person, what holds,
/// and what held.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/technology_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show AskFold, FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show rowsAsk;
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_page.dart';
import '../stretches.dart';
import '../threads.dart';
import 'tech_parts.dart';

class CostRulesScreen extends StatelessWidget {
  const CostRulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.cost_rules',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final its = TechnologyRepository(subject.desk);
      final company = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          panel: true,
          load: its.costRules,
          builder: (context, told) => _Whose(
            rowsOf(told['data']),
            mapOf(told['meta']),
            its: its,
            approvals: approvalsLink(context, company, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );

  static String _called(Strings strings, Json rule) => [
    saidTitle(strings, {'title': rule['about']}),
    if (rule['project'] != null) '${mapOf(rule['project'])['name']}',
  ].join(strings.isArabic ? '، ' : ', ');
}

/// Where each cost goes: every rule that holds on its thread to its project, or to what shared costs are divided by, with
/// the labels that belong to nobody among them. What waits for a second person grips in.
class _Whose extends StatefulWidget {
  const _Whose(this.rules, this.meta, {required this.its, required this.approvals});

  final List<Json> rules;
  final Json meta;
  final TechnologyRepository its;
  final VoidCallback? approvals;

  @override
  State<_Whose> createState() => _WhoseState();
}

class _WhoseState extends State<_Whose> {
  /// How many labels of nobody stand by their names.
  static const _named = 4;

  /// The rule that is read.
  String? _rule;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);
    final acts = widget.meta['may_propose'] == true
        ? _Acts(strings, widget.its, widget.meta)
        : null;
    final mayBegin = acts != null && rowsOf(widget.meta['projects']).isNotEmpty;
    final bar = mayBegin ? ActBar(first: acts.label(), others: [acts.driver()], firm: false) : null;
    final [waits, holds, over] = [
      for (final group in const ['proposed', 'holds', 'over'])
        [
          for (final one in widget.rules)
            if ((const {'proposed', 'holds'}.contains(stateOf(one)) ? stateOf(one) : 'over') ==
                group)
              one,
        ],
    ];

    if (widget.rules.isEmpty) {
      return LeadWords(
        t('noCosts'),
        name: t('costRules'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(t('noCostsMeans')),
            // The first rule begins the page, so its act is the step.
            if (mayBegin) ActBar(first: acts.label(), others: [acts.driver()], isStep: true),
          ],
        ),
      );
    }

    Widget lead(Cuts? grip) => _lead(context, holds, acts, bar, grip);

    final ended = over.isEmpty
        ? null
        : Tile(
            child: FoldRow(
              name: t('endedOnes'),
              figureText: '${over.length}',
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in over)
                    FoldRow(
                      name: CostRulesScreen._called(strings, one),
                      // One was refused, another replaced: that they hold no longer does not say which.
                      state: NewsMark(saidTitle(strings, one['state'])),
                      within: (context) => _all(context, one),
                    ),
                ],
              ),
            ),
          );

    return Sides.led([
      if (waits.isEmpty)
        // What held before is one line: beside the lead it would stand in a column of its own.
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), ?ended],
        )
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => _waiting(context, waits, grip))
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), _waiting(context, waits, null)],
        ),
      if (waits.length > 1)
        RowPanel(
          title: saidTitle(strings, waits.first['state']),
          children: [
            for (final one in waits.take(waits.length - 1))
              FoldRow(
                name: CostRulesScreen._called(strings, one),
                within: (context) => _all(context, one),
              ),
          ],
        ),
      if (waits.isNotEmpty) ?ended,
    ]);
  }

  static final _hues = <HueStep Function(Spectrum)>[
    (hues) => hues.azure,
    (hues) => hues.violet,
    (hues) => hues.teal,
    (hues) => hues.orchid,
    (hues) => hues.amber,
    (hues) => hues.sky,
  ];

  Widget _lead(BuildContext context, List<Json> holds, _Acts? acts, Widget? bar, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);
    final nobodys = rowsOf(widget.meta['labels']);
    final read = holds.where((one) => '${one['id']}' == _rule).firstOrNull;
    // Several projects may have one name, so they are told apart by their number.
    final ends = <Object, List<Json>>{};
    // Whose a cost is comes before what is divided among all.
    for (final one in [
      for (final isShared in const [false, true])
        for (final one in holds)
          if ((one['project'] == null) == isShared) one,
    ]) {
      final key = one['project'] == null
          ? '${mapOf(one['divided_by'])['value']} ${one['measure']}'
          : mapOf(one['project'])['id'] as Object;
      (ends[key] ??= []).add(one);
    }
    Thread thread(Json one) => Thread(
      '${one['id']}',
      saidTitle(strings, {'title': one['about']}),
      about: one['grows'] == null ? null : saidTitle(strings, one['grows']),
      says: one['grows'] == null ? null : saidTitle(strings, one['grows']),
    );

    return Tile(
      title: t('goesTo'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (holds.isEmpty) ProseText(t('noCostsMeans'), style: context.type.bodyMedium),
            Threads(
              [
                for (final (at, its) in ends.values.indexed)
                  if (its.first case final one)
                    ThreadEnd(
                      one['project'] == null
                          ? t('byWhat', {'what': amidLine(saidTitle(strings, one['divided_by']))})
                          : '${mapOf(one['project'])['name']}',
                      _hues[at % _hues.length],
                      [for (final one in its) thread(one)],
                      about: one['project'] == null && one['measure'] != null
                          ? isolated('${one['measure']}')
                          : null,
                      goesOn: one['project'] == null,
                    ),
                if (nobodys.isNotEmpty)
                  ThreadEnd(
                    t('nobodys'),
                    (hues) => hues.mute,
                    [
                      for (final one in nobodys.take(_named))
                        Thread(
                          'nobody ${one['value']}',
                          saidTitle(strings, one),
                          look: ThreadLook.usual,
                        ),
                    ],
                    about: [
                      t('lastDays'),
                      if (nobodys.length > _named)
                        t('andMore', {'n': isolated('${nobodys.length - _named}')}),
                    ].join(strings.isArabic ? '، ' : ', '),
                  ),
              ],
              chosen: _rule,
              onChoose: (rule) => setState(() => _rule = _rule == rule ? null : rule),
            ),
            if (read != null) ...[
              Text(CostRulesScreen._called(strings, read), style: context.type.titleMedium),
              _all(context, read),
              if (acts != null) ActBar(others: [acts.end(read)], firm: false),
            ],
            ?bar,
            AboveGrip(
              grip,
              child: read == null && holds.isNotEmpty
                  ? ProseText(t('chooseCost'), style: context.type.bodySmall)
                  : null,
            ),
          ],
        ),
      ),
    );
  }

  /// The one that was proposed first, with what a second person has to know of it.
  Widget _waiting(BuildContext context, List<Json> waits, Cuts? grip) {
    final strings = Strings.of(context);
    final first = waits.last;
    final way = widget.approvals;

    return Tile(
      rank: way == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(saidTitle(strings, first['state']))),
            Text(CostRulesScreen._called(strings, first), style: FigureSize.head.words(context)),
            _all(context, first),
            if (way != null)
              Act(strings('legal.shared.openApprovals'), kind: ActKind.main, onPressed: way),
          ],
        ),
      ),
    );
  }

  /// All that a rule says besides what it is about.
  static Widget _all(BuildContext context, Json rule) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);
    final shares = rowsOf(rule['shares']);
    final weights = [for (final one in shares) double.tryParse('${one['weight']}') ?? 0];
    final all = weights.fold(0.0, (sum, one) => sum + one);

    return Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (rule['divided_by'] != null)
            Text(
              [
                '${t('dividedBy')}: ${saidTitle(strings, rule['divided_by'])}',
                if (rule['measure'] != null) isolated('${rule['measure']}'),
              ].join(strings.isArabic ? '، ' : ', '),
              style: context.type.titleSmall,
            ),
          for (final (at, one) in shares.indexed)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  t('sharedAs', {'name': '${one['name']}', 'weight': isolated('${one['weight']}')}),
                  style: context.type.bodyMedium,
                ),
                if (all > 0)
                  Stretches([
                    (
                      from: 0,
                      to: weights[at] / all,
                      look: StretchLook.whole,
                      hue: (hues) => hues.azure,
                    ),
                  ], high: 8),
              ],
            ),
          if (rule['grows'] != null)
            Text(saidTitle(strings, rule['grows']), style: context.type.titleSmall),
          ProseText(isolated('${rule['why']}'), style: context.type.bodyMedium),
          Text(
            [
              [
                t('sinceDay', {'day': dayIn(context, rule['from_day'])}),
                if (rule['until_day'] != null)
                  t('untilDay', {'day': dayIn(context, rule['until_day'])}),
              ].join(strings.isArabic ? '، ' : ', '),
              ...signedBy(context, rule),
            ].join('\n'),
            style: context.type.bodySmall,
          ),
        ],
      ),
    );
  }
}

class _Acts {
  const _Acts(this.strings, this.its, this.meta);

  final Strings strings;
  final TechnologyRepository its;
  final Json meta;

  String _t(String key) => techWord(strings, key);

  /// What [isEmpty] says follows where it is left open: it stands on the folded line as well.
  FormAsk _choice(
    String name,
    String label,
    String list, {
    String? hint,
    String? isEmpty,
    bool required = false,
  }) => FormAsk.choice(
    name,
    _t(label),
    choicesIn(strings, meta[list]),
    hint: hint ?? isEmpty,
    emptyMeans: isEmpty,
    required: required,
  );

  bool _isSaid(Json answers, String key) => '${answers[key] ?? ''}'.isNotEmpty;

  PageAct label() => _propose(
    'label',
    (answers) => [
      _choice('project', 'project', 'projects', required: true),
      if (!_isSaid(answers, 'service'))
        _choice('label', 'markedAs', 'labels', hint: _t('markedHint')),
      if (!_isSaid(answers, 'label'))
        _choice('service', 'service', 'services', hint: _t('insteadOfLabel')),
      _choice('grows', 'grows', 'grows', isEmpty: _t('growsHint')),
    ],
    folds: [
      (name: _t('fixedOrNot'), asks: const {'grows'}),
    ],
  );

  PageAct driver() => _propose(
    'driver',
    (answers) => [
      _choice('divided_by', 'dividedBy', 'divided_by', required: true),
      if (answers['divided_by'] == 'use') _choice('measure', 'measure', 'measures', required: true),
      if (answers['divided_by'] == 'named')
        rowsAsk(
          'shares',
          _t('shares'),
          add: _t('addShare'),
          required: true,
          of: (_) => [
            _choice('project', 'project', 'projects', required: true),
            FormAsk.words('weight', _t('shareWeight'), number: true, required: true),
          ],
          row: (answers) => {
            'project': int.parse('${answers['project']}'),
            'weight': '${answers['weight']}'.trim(),
          },
          held: (row) => {...row, 'project': '${row['project']}'},
          said: (row) => saidTitle(
            strings,
            rowsOf(
              meta['projects'],
            ).firstWhere((one) => '${one['value']}' == '${row['project']}', orElse: () => const {}),
          ),
          detail: (row) => isolated('${row['weight']}'),
        ),
      if (!_isSaid(answers, 'service'))
        _choice('category', 'category', 'categories', isEmpty: _t('categoryHint')),
      if (!_isSaid(answers, 'category'))
        _choice('service', 'service', 'services', isEmpty: _t('everyService')),
    ],
    folds: [
      (name: _t('onlySome'), asks: const {'category', 'service'}),
    ],
  );

  PageAct _propose(
    String kind,
    List<FormAsk> Function(Json answers) of, {
    List<AskFold> folds = const [],
  }) => askAct(
    _t(kind),
    title: _t('${kind}Title'),
    body: _t('${kind}Means'),
    folds: folds,
    action: _t('propose'),
    asks: () async =>
        (answers) => [
          ...of(answers),
          FormAsk.day('from_day', _t('from'), required: true),
          noteAsk('why', _t('why'), hint: _t('whyHint')),
        ],
    // Only what is still asked for: a choice that went with another one is not sent.
    send: (answers) => its.proposeCostRule({
      'kind': kind,
      for (final ask in of(answers))
        if (answers[ask.name] case final said? when '$said'.isNotEmpty)
          ask.name: ask.name == 'project' ? int.parse('$said') : said,
      'from_day': answers['from_day'],
      'why': '${answers['why']}'.trim(),
    }),
    done: _t('asked'),
  );

  PageAct end(Json rule) => askAct(
    _t('end'),
    title: _t('endTitle'),
    record: CostRulesScreen._called(strings, rule),
    body: _t('endCostMeans'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => its.endCostRule(rule['id'] as Object),
    done: _t('ended'),
  );
}
