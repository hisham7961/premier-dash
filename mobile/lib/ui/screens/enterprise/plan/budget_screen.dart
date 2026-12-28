/// One version of a budget, beside what holds and beside every version that was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/budgets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf, sayDone;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../views/view_block.dart';
import '../views/view_scope.dart';
import '../enterprise_page.dart';
import 'plan_parts.dart';

class BudgetScreen extends StatelessWidget {
  const BudgetScreen(this.version, {super.key, required this.auth, required this.filters});

  final int version;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.budget',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final its = BudgetsRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk} $version'),
          rows: 6,
          load: () => its.one(version),
          builder: (context, told) => _told(context, its, entity, told),
        ),
      ];
    },
  );

  Widget _told(BuildContext context, BudgetsRepository its, Object? entity, Json told) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
    final formats = formatsOf(context);
    final one = mapOf(told['data']);
    final versions = rowsOf(one['versions']);
    final holds = versions.where((its) => stateIn(its) == 'approved').firstOrNull;
    final inWork = versions.any((its) => const {'draft', 'asked'}.contains(stateIn(its)));
    final rates = mapOf(one['rates']);
    final covers = one['covers'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: t('version', {'n': isolated('${one['number']}')}),
          rows: [
            RowTile(
              title: titledPlan(strings, one),
              figure: MetricText(amountIn(one, one['total'])),
              chips: [stateOfPlan(strings, one)],
              lines: [
                monthsOf(formats, one['starts_on'], one['ends_on']),
                '${one['why']}',
                if (covers is Map)
                  '${t('madeOfWhat', {'what': inWords(strings, covers['dimension'])})}: '
                      '${[for (final its in rowsOf(covers['members'])) inWords(strings, its)].join(' · ')}',
                '${titled(strings, one['spread'])} · ${t('counted')}: ${titled(strings, one['basis'])} · ${inWords(strings, one['tax'])}',
                if (rates.isNotEmpty)
                  '${t('rates')}: ${[for (final rate in rates.entries) isolated('1 ${rate.key} = ${rate.value} ${one['currency']}')].join(' · ')}',
                ...signedPlan(context, one),
                if (one['holds_from'] != null)
                  t('holdsFromDay', {'day': isolated(formats.date('${one['holds_from']}'))}),
              ],
              children: [
                if (mapOf(told['meta'])['may_plan'] == true)
                  if (stateIn(one) == 'draft')
                    ActBar(
                      first: _ask(strings, its, one),
                      others: [_change(strings, its, one), _throwAway(strings, its, one)],
                    )
                  else if (!inWork)
                    ActBar(
                      first: writeAmounts(
                        strings,
                        its,
                        mapOf(one['about']),
                        label: t('revise'),
                        held: {'total': '${one['total']}'},
                      ),
                    ),
              ],
            ),
          ],
        ),
        RowsCard(
          title: t('byPeriod'),
          rows: [
            for (final period in rowsOf(one['periods']))
              RowTile(
                title: monthsOf(formats, period['start'], period['end']),
                figure: MetricText(amountIn(one, period['amount'])),
                lines: [
                  for (final other in versions)
                    if (other['id'] != one['id'])
                      for (final its in rowsOf(other['periods']))
                        if (its['start'] == period['start'])
                          '${t('version', {'n': isolated('${other['number']}')})}: ${saidAmount(context, other, its['amount'])}',
                  if (period['holds'] case final Map held when holds != null)
                    '${t('measuredAgainst')}: ${saidAmount(context, one, held['amount'])}',
                ],
              ),
          ],
        ),
        if (stateIn(one) == 'approved')
          AsyncSection<Json>(
            key: const ValueKey('goes'),
            rows: 4,
            load: () => its.goesTo(version),
            builder: (context, told) => _goes(context, its, told),
          ),
        ProseText(t(holds == null ? 'nothingHolds' : 'versionsMean')),
        if (versions.length > 1)
          RowsCard(
            title: t('versions'),
            rows: [
              for (final other in versions)
                RowTile(
                  title: t('version', {'n': isolated('${other['number']}')}),
                  onTap: other['id'] == one['id']
                      ? null
                      : enterpriseLink(
                          context,
                          '/enterprise/budgets/${other['id']}?entity=$entity',
                          auth: auth,
                          filters: filters,
                        ),
                  figure: MetricText(amountIn(other, other['total'])),
                  chips: [stateOfPlan(strings, other)],
                  lines: ['${other['why']}', ...signedPlan(context, other)],
                  quiet: stateIn(other) == 'replaced',
                ),
            ],
          ),
      ],
    );
  }

  /// Where it is going, in the parts every view is made of, with what a person may write of the periods to come.
  Widget _goes(BuildContext context, BudgetsRepository its, Json told) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final data = mapOf(told['data']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(planWord(strings, 'goesMeans')),
        for (final block in rowsOf(data['blocks']))
          ViewScope(
            auth: auth,
            filters: filters,
            companies: const [],
            child: ViewBlockCard(ViewBlock.from(block)),
          ),
        if (mapOf(told['meta'])['may_keep'] == true)
          ActBar(
            first: askAct(
              planWord(strings, 'keep'),
              title: planWord(strings, 'keepTitle'),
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
            ),
          ),
      ],
    );
  }

  PageAct _ask(Strings strings, BudgetsRepository its, Json one) => askAct(
    planWord(strings, 'ask'),
    title: planWord(strings, 'askTitle'),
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
