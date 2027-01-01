/// The budgets of a company. Which year does each of them cover, how much does it say, and which does nobody stand behind yet?
/// Then each as it was written, and those one person set without a version.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/budgets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show today;
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'budget_years.dart';
import 'plan_parts.dart';

/// What holds first, then what nobody approved yet. One that no longer holds has no lane.
const _drawn = ['approved', 'asked', 'draft'];
const _listed = ['asked', 'draft', 'approved', 'replaced'];

class BudgetsOfCompanyScreen extends StatelessWidget {
  const BudgetsOfCompanyScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.budgets',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final its = BudgetsRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 7,
          panel: true,
          load: its.all,
          builder: (context, told) => _Budgets(
            told,
            its: its,
            open: (link) => enterpriseLink(
              context,
              '$link${link.contains('?') ? '&' : '?'}entity=$entity',
              auth: auth,
              filters: filters,
            ),
            approvals: approvalsLink(context, entity, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Budgets extends StatelessWidget {
  const _Budgets(this.told, {required this.its, required this.open, required this.approvals});

  final Json told;
  final BudgetsRepository its;
  final VoidCallback? Function(String link) open;
  final VoidCallback? approvals;

  List<Json> get _all => rowsOf(told['data']);
  Json get _meta => mapOf(told['meta']);
  List<Json> get _byHand => rowsOf(_meta['by_hand']);
  bool get _mayPlan => _meta['may_plan'] == true;

  List<Json> _in(String state) => [
    for (final one in _all)
      if (stateIn(one) == state) one,
  ];

  VoidCallback? _open(Json one) => open('/enterprise/budgets/${one['id']}');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
    final write = _mayPlan ? writeBudget(strings, its) : null;
    final hidden = switch (_meta['not_yours']) {
      final int n when n > 0 => t('notYours', {'n': isolated('$n')}),
      _ => null,
    };

    if (_all.isEmpty && _byHand.isEmpty) {
      // Where there are some on figures this reader may not see, nobody is told that none was written.
      return LeadWords(
        hidden ?? t('none'),
        name: t('pages.budgets'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (hidden == null) ProseText(t('noneMeans')),
            if (write != null) ActBar(first: write, isStep: true),
          ],
        ),
      );
    }
    final waits = _in('asked').firstOrNull ?? (_mayPlan ? _in('draft').firstOrNull : null);
    final lanes = [
      for (final state in _drawn)
        for (final one in _in(state)) _lane(context, one),
      for (final one in _byHand) _lane(context, one),
    ];
    Widget lead(Cuts? grip) => _covers(context, lanes, grip);

    return Sides.led([
      if (lanes.isNotEmpty)
        if (waits != null && Gripping.isFor(context))
          Gripping(above: lead, below: (grip) => _waiting(context, waits, grip))
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), if (waits != null) _waiting(context, waits, null)],
          ),
      if (_all.isNotEmpty) _written(context, write, hidden, waits),
      if (_byHand.isNotEmpty)
        RowPanel(
          title: t('byHand'),
          foot: _foot(context, [
            t('byHandMeans'),
            if (_all.isEmpty) ?hidden,
          ], _all.isEmpty ? write : null),
          children: [
            for (final one in _byHand)
              EntryRow(
                name: titledPlan(strings, one),
                about: t('byHandSince', {
                  'from': monthsOf(formatsOf(context), one['starts_on'], one['starts_on']),
                }),
                beneath: _mayPlan
                    ? ActBar(
                        others: [
                          writeAmounts(strings, its, mapOf(one['about']), label: t('revise')),
                        ],
                        firm: false,
                      )
                    : null,
              ),
          ],
        ),
    ]);
  }

  BudgetLane _lane(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final isKept = one['id'] != null;
    final holds = !isKept || stateIn(one) == 'approved';

    return (
      name: titledPlan(strings, one),
      says: holds && isKept
          ? null
          : isKept
          ? titled(strings, one['state'])
          : planWord(strings, 'byHand'),
      amount: amountIn(one, one['total']),
      isEarned: isEarned(one),
      holds: holds,
      periods: periodsFrom('${one['starts_on']}', '${mapOf(one['period_type'])['value']}'),
      onOpen: isKept ? _open(one) : null,
    );
  }

  Widget _covers(BuildContext context, List<BudgetLane> lanes, Cuts? grip) => Tile(
    title: planWord(Strings.of(context), 'covers'),
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BudgetYears(lanes, today: today()),
          AboveGrip(grip),
        ],
      ),
    ),
  );

  /// The one that waits for a second person, or a draft nobody was asked about.
  Widget _waiting(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    final isAsked = stateIn(one) == 'asked';
    final isOurs = isAsked ? approvals != null : _open(one) != null;
    final more = _in(stateIn(one)).length - 1;

    return Tile(
      rank: isOurs ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                titled(strings, one['state']),
                about: more > 0 ? planWord(strings, 'andMore', {'n': '$more'}) : null,
              ),
            ),
            ProseText(titledPlan(strings, one), style: FigureSize.head.words(context)),
            ProseText('${one['why']}'),
            Text(
              [...signedPlan(context, one), ?_held(context, one)].join('\n'),
              style: context.type.bodySmall,
            ),
            Wrap(
              spacing: Space.four,
              runSpacing: Space.two,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (isAsked && approvals != null)
                  Act(
                    strings('legal.shared.openApprovals'),
                    kind: ActKind.main,
                    onPressed: approvals,
                  )
                else if (!isAsked && _open(one) != null)
                  Act(planWord(strings, 'openDraft'), kind: ActKind.main, onPressed: _open(one)),
                if (isAsked)
                  if (_open(one) case final open?)
                    WordLink.on(_version(context, one), onPressed: open),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _foot(BuildContext context, List<String> said, PageAct? act) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      if (said.isNotEmpty) ProseText(said.join(' '), style: context.type.bodySmall),
      if (act != null) ActBar(others: [act]),
    ],
  );

  String _version(BuildContext context, Json one) =>
      planWord(Strings.of(context), 'version', {'n': isolated('${one['number']}')});

  /// What holds for as long as this does not.
  String? _held(BuildContext context, Json one) => switch (one['holds']) {
    final Map held when held['id'] != one['id'] => planWord(Strings.of(context), 'holdsNow', {
      'n': isolated('${held['number']}'),
      'amount': saidAmount(context, one, held['total']),
    }),
    _ => null,
  };

  /// Why each is what it is and who stands behind it. What it amounts to stands in its lane, and the one that waits has its own piece.
  Widget _written(BuildContext context, PageAct? write, String? hidden, Json? waits) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
    final years = {for (final one in _all) monthsOf(formats, one['starts_on'], one['ends_on'])};
    final plan = open('/enterprise/treasury?view=treasury.plan');

    return RowPanel(
      title: t('asWritten'),
      about: years.length == 1 ? years.single : null,
      foot: _foot(context, [
        if (_in('approved').isNotEmpty)
          strings('enterprise.ground.usualRow', {
            'label': t('state'),
            'value': titled(strings, _in('approved').first['state']),
          }),
        ?hidden,
      ], write),
      children: [
        for (final state in _listed)
          for (final one in _in(state).where((one) => one['id'] != waits?['id']))
            EntryRow(
              name: titledPlan(strings, one),
              about: [
                '${one['why']}',
                [
                  if (years.length > 1) monthsOf(formats, one['starts_on'], one['ends_on']),
                  _version(context, one),
                  ...signedPlan(context, one),
                ].join(' · '),
                ?_held(context, one),
              ].join('\n'),
              // What the others amount to stands in their lanes.
              figure: state == 'replaced' ? Figure(amountIn(one, one['total'])) : null,
              state: state == 'approved'
                  ? null
                  : NewsMark(
                      titled(strings, one['state']),
                      news: state == 'asked' ? News.watch : News.calm,
                    ),
              goesOn: true,
              onTap: _open(one),
            ),
        if (plan != null) EntryRow(name: t('openPlan'), goesOn: true, onTap: plan),
      ],
    );
  }
}
