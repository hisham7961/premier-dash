/// What difference may pass, up to where one person decides alone, and what waits for a second person.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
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
import 'money_parts.dart';

class TolerancesScreen extends StatelessWidget {
  const TolerancesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.tolerances',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final money = MoneyRepository(subject.desk);
      final acts = MoneyActs(strings, money);
      final entity = subject.companies.single['id'];
      String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
      VoidCallback? opens(Object? id) => enterpriseLink(
        context,
        '/enterprise/cases/$id?entity=$entity',
        auth: auth,
        filters: filters,
      );

      return [
        ProseText(t('tolerancesSubtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          load: money.tolerances,
          builder: (context, told) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final (at, request) in rowsOf(told['requests']).indexed)
                WaitingCard(
                  request,
                  acts: acts,
                  isForemost: at == 0,
                  children: [
                    if (request['amount'] != null)
                      FactRow(t('difference'), child: MetricText(Metric.from(request['amount']))),
                    if (request['case'] != null)
                      if (opens(request['case']) case final open?)
                        Align(
                          alignment: AlignmentDirectional.centerStart,
                          child: TextButton(onPressed: open, child: Text(t('openCase'))),
                        ),
                  ],
                ),
              RowsCard(
                title: t('mayPass'),
                rows: [
                  for (final rule in rowsOf(told['rules']))
                    _rule(context, rule, acts: rule['proposed'] == null ? acts : null),
                ],
              ),
            ],
          ),
        ),
      ];
    },
  );

  static Widget _rule(BuildContext context, Json rule, {MoneyActs? acts}) {
    final strings = Strings.of(context);
    final now = mapOrNull(rule['now']);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);

    return RowTile(
      title: titleIn(strings, rule),
      figure: now == null ? null : MetricText(Metric.from(now['amount'])),
      lines: [
        if (now == null) t(rule['key'] == 'by_hand' ? 'nobodyAlone' : 'smallestCoin'),
        if (now?['percent'] != null) t('orPercent', {'percent': isolated('${now!['percent']}')}),
        if (now != null)
          together(strings, [
            t('approvedBy'),
            isolated('${now['approved_by']}'),
            isolated(formatsOf(context).date('${now['since']}')),
          ]),
        if (acts == null) t('waitsForOther'),
      ],
      children: [
        if (acts != null) ActBar(others: [acts.propose(rule)]),
      ],
    );
  }
}
