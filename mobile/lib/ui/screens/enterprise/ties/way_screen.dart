/// From an order to its money and back: one sale with its words, every record on the way, and what does not agree.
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
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'money_parts.dart';

class WayScreen extends StatelessWidget {
  const WayScreen({
    super.key,
    required this.kind,
    required this.origin,
    required this.number,
    required this.auth,
    required this.filters,
  });

  final String kind;
  final String origin;

  /// The key of the record where it stands.
  final String number;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.money.way',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];
      VoidCallback? opens(String? address) =>
          enterpriseLink(context, address, auth: auth, filters: filters);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$kind$origin$number'),
          rows: 6,
          load: () => money.way(kind, origin, number),
          builder: (context, told) => _Way(
            told,
            acts: MoneyActs(Strings.of(context), money),
            side: (side) => opens(wayOf(side, entity)),
            one: (one) => opens('/enterprise/cases/${one['id']}?entity=$entity'),
          ),
        ),
      ];
    },
  );
}

class _Way extends StatelessWidget {
  const _Way(this.way, {required this.acts, required this.side, required this.one});

  final Json way;
  final MoneyActs acts;
  final VoidCallback? Function(Json side) side;
  final VoidCallback? Function(Json one) one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final start = mapOf(way['start']);
    final sale = mapOrNull(way['sale']);
    final cases = rowsOf(way['cases']);
    final may = mapOf(way['may'])['decide'] == true;
    bool isHere(Json side) => side['key'] == start['key'] && side['origin'] == start['origin'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(title: t('itself'), rows: [SideTile(start)]),
        if (sale != null)
          RowsCard(
            title: t('oneSale'),
            note: t('oneSaleNote'),
            head: [
              for (final word in rowsOf(sale['words'])) ...[
                if (word['hidden'] == true)
                  FactRow(titleIn(strings, word), value: t('hidden'))
                else ...[
                  for (final amount in rowsOf(word['amounts']))
                    FactRow(titleIn(strings, word), child: MetricText(Metric.from(amount))),
                  if (rowsOf(word['amounts']).isEmpty)
                    FactRow(titleIn(strings, word), value: titleIn(strings, word['state']))
                  else
                    ProseText(titleIn(strings, word['state'])),
                ],
              ],
              if (sale['same'] case final int same when same > 0)
                ProseText(strings.plural('enterprise.ties.sameSale', same)),
            ],
          ),
        if (cases.isNotEmpty)
          RowsCard(
            title: t('doesNotAgree'),
            rows: [for (final it in cases) CaseTile(it, onTap: one(it))],
          ),
        RowsCard(
          title: t('onTheWay'),
          rows: [
            for (final level in rowsOf(way['levels'])) ...[
              for (final it in rowsOf(level['sides']))
                SideTile(it, onTap: isHere(it) ? null : side(it)),
              if (idOf(level['count']) - rowsOf(level['sides']).length case final more
                  when more > 0)
                ProseText(t('andMore', {'n': isolated('$more')})),
            ],
          ],
        ),
        RowsCard(
          title: t('whyTied'),
          empty: t('nothingTied'),
          rows: [
            for (final tie in rowsOf(way['ties']))
              TieTile(tie, opens: side, acts: may ? acts : null),
          ],
        ),
      ],
    );
  }
}
