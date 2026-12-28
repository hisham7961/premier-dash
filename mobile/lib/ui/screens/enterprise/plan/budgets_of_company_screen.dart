/// The budgets of a company: what waits for a second person, what is being written, what holds, and what has no version.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/budgets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'plan_parts.dart';

class BudgetsOfCompanyScreen extends StatelessWidget {
  const BudgetsOfCompanyScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.budgets',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      String t(String key, [Map<String, Object?>? args]) => planWord(strings, key, args);
      final its = BudgetsRepository(subject.desk);
      final entity = subject.companies.single['id'];
      VoidCallback? link(String to) =>
          enterpriseLink(context, '$to?entity=$entity', auth: auth, filters: filters);

      return [
        ProseText(t('subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          load: its.all,
          builder: (context, told) {
            final formats = formatsOf(context);
            final all = rowsOf(told['data']);
            final meta = mapOf(told['meta']);
            final byHand = rowsOf(meta['by_hand']);
            final mayPlan = meta['may_plan'] == true;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (mayPlan) ActBar(first: writeBudget(strings, its)),
                if (all.isEmpty && byHand.isEmpty) ProseText('${t('none')} ${t('noneMeans')}'),
                for (final state in const ['asked', 'draft', 'approved', 'replaced'])
                  if (all.where((one) => stateIn(one) == state).toList() case final some
                      when some.isNotEmpty)
                    RowsCard(
                      title: titled(strings, some.first['state']),
                      rows: [
                        for (final one in some)
                          RowTile(
                            title: titledPlan(strings, one),
                            onTap: link('/enterprise/budgets/${one['id']}'),
                            figure: MetricText(amountIn(one, one['total'])),
                            chips: [stateOfPlan(strings, one)],
                            lines: [
                              monthsOf(formats, one['starts_on'], one['ends_on']),
                              t('version', {'n': isolated('${one['number']}')}),
                              '${one['why']}',
                              ...signedPlan(context, one),
                              if (one['holds'] case final Map held when held['id'] != one['id'])
                                t('holdsNow', {
                                  'n': isolated('${held['number']}'),
                                  'amount': saidAmount(context, one, held['total']),
                                }),
                            ],
                          ),
                      ],
                    ),
                if (byHand.isNotEmpty) ...[
                  RowsCard(
                    title: t('byHand'),
                    rows: [
                      for (final one in byHand)
                        RowTile(
                          title: titledPlan(strings, one),
                          figure: MetricText(amountIn(one, one['total'])),
                          lines: [
                            titled(strings, one['period_type']),
                            t('byHandSince', {
                              'from': monthsOf(formats, one['starts_on'], one['starts_on']),
                            }),
                          ],
                          children: [
                            if (mayPlan)
                              ActBar(
                                others: [
                                  writeAmounts(
                                    strings,
                                    its,
                                    mapOf(one['about']),
                                    label: t('revise'),
                                  ),
                                ],
                                firm: false,
                              ),
                          ],
                        ),
                    ],
                  ),
                  ProseText(t('byHandMeans')),
                ],
                if (meta['not_yours'] case final int hidden when hidden > 0)
                  ProseText(t('notYours', {'n': isolated('$hidden')})),
              ],
            );
          },
        ),
      ];
    },
  );
}
