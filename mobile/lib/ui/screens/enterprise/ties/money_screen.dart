/// Begin with a number and follow the money, or see how much of it hangs together.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'money_parts.dart';

class MoneyScreen extends StatefulWidget {
  const MoneyScreen({super.key, required this.auth, required this.filters, this.number = ''});

  final AuthController auth;
  final FiltersController filters;

  /// What is looked for at once, as a link named it.
  final String number;

  @override
  State<MoneyScreen> createState() => _MoneyScreenState();
}

class _MoneyScreenState extends State<MoneyScreen> {
  late final _typed = TextEditingController(text: widget.number);
  late String _number = widget.number.trim();

  @override
  void dispose() {
    _typed.dispose();
    super.dispose();
  }

  void _find() => setState(() => _number = _typed.text.trim());

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.money',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];
      String t(String key) => moneySay(strings, key);

      return [
        ProseText(t('moneySubtitle')),
        TextField(
          controller: _typed,
          decoration: InputDecoration(labelText: t('number'), helperText: t('numberHint')),
          textInputAction: TextInputAction.search,
          onSubmitted: (_) => _find(),
        ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: FilledButton(onPressed: _find, child: Text(t('find'))),
        ),
        if (_number.isNotEmpty)
          AsyncSection<List<Json>>(
            key: ValueKey('${subject.desk}$_number'),
            rows: 2,
            load: () => money.find(_number),
            builder: (context, sides) => RowsCard(
              title: t('found'),
              empty: t('notFound'),
              rows: [
                for (final side in sides)
                  SideTile(
                    side,
                    onTap: enterpriseLink(
                      context,
                      wayOf(side, entity),
                      auth: widget.auth,
                      filters: widget.filters,
                    ),
                  ),
              ],
            ),
          ),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 4,
          load: money.agreed,
          builder: (context, told) => _Agreed(told),
        ),
      ];
    },
  );
}

/// How much of what came in is tied, and what cannot be, with the reason.
class _Agreed extends StatelessWidget {
  const _Agreed(this.told);

  final Json told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final meta = mapOf(told['meta']);
    Widget part(String key, Object? count, Object? amount) => FactRow(
      '${moneySay(strings, key)} (${isolated('$count')})',
      value: amount == null ? isolated('$count') : null,
      child: amount == null ? null : MetricText(Metric.from(amount)),
    );

    return RowsCard(
      title: moneySay(strings, 'agreedTitle'),
      note: moneySay(strings, 'agreedNote', {
        'from': isolated(formats.date('${meta['from']}')),
        'to': isolated(formats.date('${meta['to']}')),
      }),
      empty: moneySay(strings, 'nothingAsked'),
      rows: [
        for (final one in rowsOf(told['data']))
          RowTile(
            title: titleIn(strings, one['dataset']),
            lines: [if (one['why'] != null) saidBy(strings, one['why'])],
            children: [
              part('all', one['count'], one['amount']),
              part('tied', one['tied'], one['tied_amount']),
              if (one['cannot'] != 0) part('cannotBe', one['cannot'], one['cannot_amount']),
            ],
          ),
      ],
    );
  }
}
