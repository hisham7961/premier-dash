/// One version of a budget. What does it ask of its year, and how is the year going against it? Then what it rests on or needs
/// from somebody, and every version that was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/budgets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf, sayDone;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../views/view_block.dart';
import '../views/view_scope.dart';
import '../enterprise_page.dart';
import 'plan_parts.dart';
import 'where_it_goes.dart';

class BudgetScreen extends StatefulWidget {
  const BudgetScreen(this.version, {super.key, required this.auth, required this.filters});

  final int version;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<BudgetScreen> createState() => _BudgetScreenState();
}

class _BudgetScreenState extends State<BudgetScreen> {
  /// Where it goes, once the piece that leads has it: what is left of it stands further down. Where it did not come, that piece says so.
  Json? _goes;

  int get version => widget.version;
  AuthController get auth => widget.auth;
  FiltersController get filters => widget.filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.budget',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final its = BudgetsRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk} $version'),
          rows: 7,
          panel: true,
          load: () => its.one(version),
          builder: (context, told) => _told(context, its, entity, told),
        ),
      ];
    },
  );

  Widget _told(BuildContext context, BudgetsRepository its, Object? entity, Json told) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
    final one = mapOf(told['data']);
    final state = stateIn(one);
    final versions = rowsOf(one['versions']);
    final inWork = versions.any((its) => const {'draft', 'asked'}.contains(stateIn(its)));
    final mayPlan = mapOf(told['meta'])['may_plan'] == true;
    final approvals = approvalsLink(context, entity, auth: auth, filters: filters);
    final waits = state == 'draft' && mayPlan || state == 'asked';
    final revise = mayPlan && state != 'draft' && !inWork
        ? writeAmounts(
            strings,
            its,
            mapOf(one['about']),
            label: t('revise'),
            held: {'total': '${one['total']}'},
          )
        : null;

    Widget lead(Cuts? grip) => Tile(
      title: titledPlan(strings, one),
      about:
          '${t('version', {'n': isolated('${one['number']}')})} · ${titled(strings, one['state'])}',
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        isEarned(one) ? (hues) => hues.violet : (hues) => hues.coral,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (state == 'approved')
              AsyncSection<Json>(
                key: const ValueKey('goes'),
                called: t('goes'),
                rows: 6,
                load: () async {
                  final answer = await its.goesTo(version);
                  if (mounted) setState(() => _goes = answer);

                  return answer;
                },
                builder: (context, goes) => WhereItGoes(
                  one,
                  goes,
                  keep: mapOf(goes['meta'])['may_keep'] == true
                      ? _keep(context, its, one, mapOf(goes['data']))
                      : null,
                ),
              )
            else
              WhatItPlans(one),
            AboveGrip(grip),
          ],
        ),
      ),
    );
    Widget beside(BuildContext context, Cuts? grip) =>
        waits ? _waiting(context, its, one, approvals, grip) : _says(context, one, revise, grip);

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => beside(context, grip))
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), beside(context, null)],
        ),
      if (state == 'approved')
        if (_goes case final goes?)
          Builder(
            builder: (context) {
              Widget drawn(Json block) => ViewScope(
                auth: auth,
                filters: filters,
                companies: const [],
                child: ViewBlockCard(ViewBlock.from(block)),
              );

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  for (final block in rowsOf(mapOf(goes['data'])['blocks']))
                    if (block['key'] == 'periods')
                      // Its course is drawn above: what is left is the least and the most of each period, and how that was worked out.
                      Tile(
                        child: FoldRow(
                          name: inWords(strings, block['title']),
                          about: [
                            for (final column in rowsOf(block['columns']))
                              if (const {'lowest', 'highest', 'told'}.contains(column['key']))
                                inWords(strings, column['title']),
                          ].join(strings.isArabic ? '، ' : ', '),
                          within: (context) => drawn({...block, 'title': null}),
                        ),
                      )
                    else if (!WhereItGoes.drawn.contains(block['key']))
                      drawn(block),
                ],
              );
            },
          ),
      if (waits) _says(context, one, null, null),
      _versions(context, one, versions, entity),
    ]);
  }

  /// A draft to be asked about, or one that waits for a second person.
  Widget _waiting(
    BuildContext context,
    BudgetsRepository its,
    Json one,
    VoidCallback? approvals,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    final isDraft = stateIn(one) == 'draft';

    return Tile(
      rank: isDraft || approvals != null ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(titled(strings, one['state']))),
            ..._why(context, one),
            if (isDraft) ...[
              ProseText(planWord(strings, 'askMeans')),
              ActBar(
                first: _ask(strings, its, one),
                others: [_change(strings, its, one), _throwAway(strings, its, one)],
              ),
            ] else if (approvals != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  strings('legal.shared.openApprovals'),
                  kind: ActKind.main,
                  onPressed: approvals,
                ),
              ),
          ],
        ),
      ),
    );
  }

  List<Widget> _why(BuildContext context, Json one) => [
    ProseText('${one['why']}', style: context.type.titleMedium),
    if (signedPlan(context, one) case final signed when signed.isNotEmpty)
      Text(signed.join('\n'), style: context.type.bodySmall),
  ];

  /// What it rests on, and what a revision would begin from.
  Widget _says(BuildContext context, Json one, PageAct? revise, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
    final (rates, covers) = (mapOf(one['rates']), one['covers']);
    final isToldAbove = stateIn(one) == 'asked' || stateIn(one) == 'draft' && revise == null;

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(t('whatItSays'))),
          if (!isToldAbove || grip != null) ..._why(context, one),
          Pairs([
            (t('scope'), titled(strings, one['scope'])),
            (t('year'), monthsOf(formats, one['starts_on'], one['ends_on'])),
            if (covers is Map)
              (
                t('madeOfWhat', {'what': inWords(strings, covers['dimension'])}),
                [for (final its in rowsOf(covers['members'])) inWords(strings, its)].join(' · '),
              ),
            (t('spread'), titled(strings, one['spread'])),
            (t('counted'), '${titled(strings, one['basis'])} · ${inWords(strings, one['tax'])}'),
            if (one['holds_from'] != null) (t('holdsFrom'), formats.date('${one['holds_from']}')),
            if (one['alert_at_percent'] != null)
              (
                t('alertAt'),
                [
                  '${one['alert_at_percent']}%',
                  if (one['minds_the_pace'] == true) t('paceToo'),
                ].join(' '),
              ),
            if (rates.isNotEmpty)
              (
                t('rates'),
                [
                  for (final rate in rates.entries)
                    isolated('1 ${rate.key} = ${rate.value} ${one['currency']}'),
                ].join('\n'),
              ),
          ]),
          // With other versions beside it this stands under their list.
          if (stateIn(one) == 'approved' && rowsOf(one['versions']).length < 2)
            ProseText(t('versionsMean'), style: context.type.bodySmall),
          if (revise != null) ActBar(others: [revise]),
        ],
      ),
    );
  }

  /// Every version beside the others, and what each of them says of each period.
  Widget _versions(BuildContext context, Json one, List<Json> versions, Object? entity) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
    final isAlone = versions.length < 2;
    final others = [
      for (final other in versions)
        if (other['id'] != one['id']) other,
    ];

    return RowPanel(
      title: isAlone ? null : t('versions'),
      foot: isAlone ? null : ProseText(t('versionsMean'), style: context.type.bodySmall),
      children: [
        for (final other in others)
          EntryRow(
            name: t('version', {'n': isolated('${other['number']}')}),
            about: ['${other['why']}', ...signedPlan(context, other)].join('\n'),
            figure: Figure(amountIn(other, other['total'])),
            state: NewsMark(
              titled(strings, other['state']),
              news: const {'approved': News.good, 'asked': News.watch}[stateIn(other)] ?? News.calm,
            ),
            goesOn: true,
            onTap: enterpriseLink(
              context,
              '/enterprise/budgets/${other['id']}?entity=$entity',
              auth: auth,
              filters: filters,
            ),
          ),
        FoldRow(
          // What is seen to come period by period has its own line above: this one is what was planned.
          name: t(isAlone ? 'planned' : 'versionsByPeriod'),
          about: isAlone ? t('byPeriod') : null,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final period in rowsOf(one['periods']))
                EntryRow(
                  name: monthsOf(formats, period['start'], period['end']),
                  figure: Figure(amountIn(one, period['amount'])),
                  about: [
                    if (period['pieces'] != null)
                      '${inWords(strings, one['counts'])}: ${isolated(formats.count(num.tryParse('${period['pieces']}') ?? 0))}',
                    for (final other in others)
                      for (final its in rowsOf(other['periods']))
                        if (its['start'] == period['start'])
                          '${t('version', {'n': isolated('${other['number']}')})}: ${saidAmount(context, other, its['amount'])}',
                    if (period['holds'] case final Map held)
                      '${t('measuredAgainst')}: ${saidAmount(context, one, held['amount'])}',
                  ].join('\n'),
                ),
            ],
          ),
        ),
      ],
    );
  }

  /// Keeps where it is going, with what a person may write of the periods to come.
  PageAct _keep(BuildContext context, BudgetsRepository its, Json one, Json data) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    // The months that come next are those a person knows better; the later ones may stay as they are worked out.
    final later = [...rowsOf(data['open']).skip(3)];

    return askAct(
      planWord(strings, 'keep'),
      title: planWord(strings, 'keepTitle'),
      record: _called(strings, one),
      folds: [
        if (later.length > 1)
          (
            name: monthsOf(formats, later.first['start'], later.last['end']),
            asks: {for (final its in later) '${its['start']}'},
          ),
      ],
      body: planWord(strings, 'keepMeans'),
      asks: () async =>
          (_) => [
            for (final one in rowsOf(data['open']))
              FormAsk.words(
                '${one['start']}',
                planWord(strings, 'seenFor', {
                  'period': monthsOf(formats, one['start'], one['end']),
                }),
                number: true,
                emptyMeans: planWord(strings, 'leftEmpty'),
              ),
            FormAsk.words('why', planWord(strings, 'why'), lines: 2),
          ],
      send: (typed) => its.keep(version, {
        if ('${typed['why'] ?? ''}'.isNotEmpty) 'why': typed['why'],
        'amounts': [
          for (final one in rowsOf(data['open']))
            if ('${typed[one['start']] ?? ''}'.isNotEmpty)
              {'start': one['start'], 'amount': '${typed[one['start']]}'},
        ],
      }),
      done: planWord(strings, 'kept'),
    );
  }

  /// What a sheet is about, for the page lies under it.
  String _called(Strings strings, Json one) =>
      '${titledPlan(strings, one)} · ${planWord(strings, 'version', {'n': isolated('${one['number']}')})}';

  PageAct _ask(Strings strings, BudgetsRepository its, Json one) => askAct(
    planWord(strings, 'ask'),
    title: planWord(strings, 'askTitle'),
    record: _called(strings, one),
    body: planWord(strings, 'askMeans'),
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => its.ask(version, one['lock_version'] as int),
    done: planWord(strings, 'asked'),
  );

  PageAct _change(Strings strings, BudgetsRepository its, Json one) {
    final periods = rowsOf(one['periods']);

    return writeAmounts(
      strings,
      its,
      mapOf(one['about']),
      label: planWord(strings, 'change'),
      draft: one,
      held: {
        'spread': mapOf(one['spread'])['value'],
        'total': '${one['total']}',
        'why': one['why'],
        'alert_at_percent': '${one['alert_at_percent']}',
        'minds_the_pace': one['minds_the_pace'],
        'with_pieces': one['counts'] != null,
        for (final (at, its) in periods.indexed) ...{
          'amount_$at': '${its['amount']}',
          if (its['pieces'] != null) 'pieces_$at': '${its['pieces']}',
        },
      },
    );
  }

  PageAct _throwAway(Strings strings, BudgetsRepository its, Json one) =>
      PageAct.asking(planWord(strings, 'throwAway'), (page) async {
        final gone = await askedIn<bool>(
          page,
          'throw',
          title: planWord(strings, 'throwTitle'),
          record: _called(strings, one),
          body: planWord(strings, 'throwMeans'),
          action: planWord(strings, 'throwAway'),
          danger: true,
          asks: (_) => const [],
          send: (_) async {
            await its.throwAway(version, one['lock_version'] as int);

            return true;
          },
        );
        // There is nothing left to show here.
        if (gone == true && page.mounted) {
          sayDone(page, planWord(strings, 'thrown'));
          Navigator.of(page).maybePop().ignore();
        }
      });
}
