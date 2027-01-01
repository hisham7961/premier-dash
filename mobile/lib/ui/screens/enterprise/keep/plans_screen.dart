/// The plans of a company for the day something is gone. Is work going on again before it hurts, and which plan is only a
/// promise? Then all of them by name, and what has no plan yet, the thing that matters most first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'keep_parts.dart';
import 'plans_lead.dart';

const _news = {'never_tried': News.watch, 'due': News.critical, 'not_agreed': News.watch};

class PlansScreen extends StatelessWidget {
  const PlansScreen({super.key, required this.auth, required this.filters, this.thing});

  final AuthController auth;
  final FiltersController filters;

  /// What a plan is to be written for, where a link came from it.
  final int? thing;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.plans',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);
      final company = subject.companies.firstOrNull?['id'];

      return [
        AsyncSection<(Json, Json)>(
          key: ValueKey('${subject.desk}'),
          rows: 7,
          panel: true,
          load: () => (keep.plans(), keep.things()).wait,
          builder: (context, told) => _Plans(
            told.$1,
            told.$2,
            keep: keep,
            thing: thing,
            open: (link) => enterpriseLink(context, link, auth: auth, filters: filters),
            approvals: approvalsLink(context, company, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Plans extends StatelessWidget {
  const _Plans(
    this.told,
    this.needed, {
    required this.keep,
    required this.thing,
    required this.open,
    required this.approvals,
  });

  final Json told;
  final Json needed;
  final KeepRepository keep;
  final int? thing;
  final VoidCallback? Function(String link) open;
  final VoidCallback? approvals;

  static const _weights = ['critical', 'important', 'helpful'];

  List<Json> get _plans => rowsOf(told['data']);
  List<Json> get _running => [
    for (final one in _plans)
      if (one['is_over'] != true) one,
  ];
  List<Json> get _things => [
    for (final one in rowsOf(mapOf(needed['data'])['things']))
      if (one['state'] == 'stands') one,
  ];
  bool get _mayKeep => mapOf(told['meta'])['may_keep'] == true;

  /// What nobody planned for, by how much it matters.
  List<Json> get _bare => [
    for (final weight in [..._weights, null])
      for (final one in _things)
        if (one['plan'] == null && (weight ?? one['weight']) == one['weight'])
          if (weight != null || !_weights.contains(one['weight'])) one,
  ];

  VoidCallback? _open(Json plan) => open('/enterprise/excellence/plans/${plan['id']}');

  PageAct _write(Strings strings, {Object? thing}) => PlanForm(strings, keep).begin([
    for (final one in _things) ('${one['id']}', saidBy(strings, one['name']) ?? '', null),
  ], thing: _things.any((one) => '${one['id']}' == '$thing') ? idOf(thing) : null);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final mayWrite = _mayKeep && _things.isNotEmpty;

    if (_plans.isEmpty) {
      final ways = _things.isEmpty ? open('/enterprise/excellence/hangs-on') : null;

      return LeadWords(
        t(_things.isEmpty ? 'noPlansNoThings' : 'noPlans'),
        name: t('allPlans'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(t('plansSay')),
            if (mayWrite)
              ActBar(first: _write(strings, thing: thing), isStep: true)
            else if (ways != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(t('pages.hangsOn'), onPressed: ways),
              ),
          ],
        ),
      );
    }
    final (next, bare) = (nextOf(_running), _bare);
    final first = next == null ? bare.firstOrNull : null;
    final rest = first == null ? bare : bare.skip(1);
    final hasLead = _running.isNotEmpty;
    Widget lead(Cuts? grip) => HowSoon([
      for (final one in _running)
        if (one['back_within_minutes'] != null)
          (
            name: '${one['name']}',
            back: idOf(one['back_within_minutes']),
            bears: switch (_things
                .where((its) => '${its['plan']}' == '${one['id']}')
                .firstOrNull?['bears_minutes']) {
              null => null,
              final minutes => idOf(minutes),
            },
            isTried: one['is_tried'] == true,
            onOpen: _open(one),
          ),
    ], grip: grip);
    Widget? below(BuildContext context, Cuts? grip) => next != null
        ? WantedPlan(next, mayKeep: _mayKeep, open: _open(next), approvals: approvals, grip: grip)
        : first != null
        ? _unplanned(context, first, grip)
        : null;

    return Sides.led([
      if (hasLead)
        if ((next ?? first) != null && Gripping.isFor(context))
          Gripping(above: lead, below: (grip) => below(context, grip)!)
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), ?below(context, null)],
          ),
      _all(context, mayWrite ? _write(strings, thing: thing) : null, wanted: next),
      if (rest.isNotEmpty)
        RowPanel(
          title: t('withoutPlan'),
          children: [
            for (final one in rest)
              if (_mayKeep)
                FoldRow(
                  name: isolated(saidBy(strings, one['name']) ?? ''),
                  about: _weighs(strings, one),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      if (one['note'] != null) ProseText('${one['note']}'),
                      ActBar(firm: false, first: _write(strings, thing: one['id'])),
                    ],
                  ),
                )
              else
                EntryRow(
                  name: isolated(saidBy(strings, one['name']) ?? ''),
                  about: _weighs(strings, one),
                ),
          ],
        ),
    ]);
  }

  /// How much it matters, and how long the company can go without it.
  String? _weighs(Strings strings, Json one) {
    final said = [
      ?saidBy(strings, one['weight_title']),
      if (one['bears_minutes'] != null)
        keepSay(strings, 'bearsOnly', {'span': span(strings, one['bears_minutes'])}),
    ];

    return said.isEmpty ? null : listed(strings, said);
  }

  /// Where every plan is as it should be, the first thing nobody planned for is what wants somebody.
  Widget _unplanned(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: _mayKeep ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(keepSay(strings, 'withoutPlan'))),
            ProseText(
              isolated(saidBy(strings, one['name']) ?? ''),
              style: FigureSize.head.words(context),
            ),
            if (_weighs(strings, one) case final words?) Text(words),
            if (_mayKeep) ActBar(first: _write(strings, thing: one['id'])),
          ],
        ),
      ),
    );
  }

  /// Every plan by its name, with what is lost at most. What they share is said once under them.
  Widget _all(BuildContext context, PageAct? write, {Json? wanted}) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final state = _shared([for (final one in _plans) one['state']]);
    final owner = _shared([for (final one in _plans) one['owner']]);
    final usual = _plans.where((one) => state != null && one['state'] == state).firstOrNull;
    final shared = [
      if (usual != null)
        strings('enterprise.ground.usualRow', {
          'label': t('stateIs'),
          'value': saidBy(strings, usual['state_title']),
        }),
      if (owner != null) t('ownedByAll', {'name': isolated('$owner')}),
    ];

    return RowPanel(
      title: t('allPlans'),
      foot: shared.isEmpty && write == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                if (shared.isNotEmpty) ProseText(shared.join(' '), style: context.type.bodySmall),
                if (write != null) ActBar(others: [write]),
              ],
            ),
      children: [
        for (final one in _plans)
          EntryRow(
            name: isolated('${one['name']}'),
            about: [
              t('forWhat', {'what': isolated(saidBy(strings, one['for']) ?? '')}),
              if (one['owner'] != null && one['owner'] != owner)
                t('ownedBy', {'name': isolated('${one['owner']}')}),
              if (one['last_tried'] != null)
                t('lastTried', {
                  'day': dayIn(strings, one['last_tried']),
                  'how': saidBy(strings, one['last_outcome']),
                }),
              // How soon work goes on stands in the drawing.
              if (one['version'] != null &&
                  (one['back_within_minutes'] == null || one['is_over'] == true))
                '${t('backWithinIs')}: ${span(strings, one['back_within_minutes'])}',
              [
                    if (one['version'] != null)
                      '${t('losesIs')}: ${span(strings, one['loses_at_most_minutes'])}',
                    if (one['review_on'] != null)
                      t('reviewLine', {'day': dayIn(strings, one['review_on'])}),
                  ].indexed
                  .map((its) => its.$1 == 0 ? its.$2 : amidLine(its.$2))
                  .join(strings.isArabic ? '، ' : ', '),
              // What the plan on lime wants is said there.
              if (one['id'] != wanted?['id'])
                if (one['waits'] == true)
                  t('waits')
                else if (one['has_draft'] == true)
                  t('hasDraft'),
            ].where((its) => its.isNotEmpty).join('\n'),
            state: one['state'] == state || one['state'] == 'tried' || one['id'] == wanted?['id']
                ? null
                : NewsMark(
                    saidBy(strings, one['state_title']) ?? '',
                    news: _news[one['state']] ?? News.calm,
                  ),
            goesOn: true,
            onTap: _open(one),
          ),
      ],
    );
  }

  /// What more than half of three rows and more agree on.
  static Object? _shared(List<Object?> all) {
    for (final one in all.nonNulls) {
      final times = all.where((other) => other == one).length;
      if (times > 2 && times * 2 > all.length) return one;
    }

    return null;
  }
}
