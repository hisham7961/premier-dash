/// Where two sides of the money do not agree, the largest differences first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/rows.dart' show EntryRow, RowPanel;
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'money_parts.dart';

class CasesScreen extends StatefulWidget {
  const CasesScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `kind`, `state`, `currency` and `sort`, as a link named them.
  final Map<String, String> start;

  @override
  State<CasesScreen> createState() => _CasesScreenState();
}

class _CasesScreenState extends State<CasesScreen> {
  Json _meta = const {};

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.cases',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];
      String t(String key) => moneySay(strings, key);
      VoidCallback? opens(String path) => enterpriseLink(
        context,
        '$path?entity=$entity',
        auth: widget.auth,
        filters: widget.filters,
      );
      final open = rowsOf(_meta['open']);
      final explained = _meta['explained'];

      return [
        // How much the two sides do not agree by, and over how many cases: the question of the screen,
        // answered before the register that holds them one by one. It was a card of label-and-value rows
        // under a paragraph and a button, so the amount a reader came for was the fourth thing on it.
        if (open.isNotEmpty)
          RowPanel(
            title: t('state'),
            foot: explained is int && explained > 0
                ? Text(
                    '${t('onItsWay')}: ${isolated('$explained')}',
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  )
                : null,
            children: [
              for (final one in open)
                EntryRow(
                  name: strings.plural('enterprise.ties.openCases', idOf(one['count'])),
                  figure: MetricText(Metric.from(one['amount'])),
                ),
            ],
          ),
        CenterList(
          // The register is the page: its name stands in the bar above and is not said twice.
          title: '',
          counted: (context, total) => strings.plural('enterprise.ties.counted', total),
          // Looking again is an act on this register, so it stands on the register's own line rather than
          // in a bar of its own above everything the page says.
          act: widget.auth.user?.can('enterprise.reconcile') ?? false
              ? ActBar(
                  others: [pressAct(t('look'), send: money.look, done: t('looking'))],
                )
              : null,
          start: widget.start,
          filters: [
            FormAsk.choice('kind', t('kind'), [
              for (final one in rowsOf(_meta['kinds']))
                if (one['count'] != 0 || one['key'] == widget.start['kind'])
                  ('${one['key']}', titleIn(strings, one), null),
              if (widget.start['kind'] case final named? when _meta.isEmpty) (named, '…', null),
            ]),
            FormAsk.choice('state', t('state'), [
              for (final one in rowsOf(_meta['states']))
                ('${one['key']}', titleIn(strings, one), null),
              if (widget.start['state'] case final named? when _meta.isEmpty) (named, '…', null),
            ]),
            FormAsk.choice('sort', t('sort'), [
              for (final one in const ['amount', 'age', 'moved']) (one, t('sorts.$one'), null),
            ]),
          ],
          ask: (narrowed, page) async {
            final answer = await money.cases(narrowed, page);
            if (mounted) setState(() => _meta = mapOf(answer['meta']));

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'noCases'),
          // What holds for every row of the register, and what the page is for, stand over the rows and
          // open on a press: they were a paragraph above the figures a reader came to read.
          notes: (_) => [t('subtitle'), t('order')],
          row: (one) => CaseTile(one, onTap: opens('/enterprise/cases/${one['id']}')),
        ),
        // Where the register leads on. A row that opens a page is a row, not a button in a line of its own.
        RowPanel(
          children: [
            for (final (path, words) in [
              ('/enterprise/money', t('follow')),
              ('/enterprise/cases/tolerances', t('pages.tolerances')),
            ])
              if (opens(path) case final go?) EntryRow(name: words, onTap: go, goesOn: true),
          ],
        ),
      ];
    },
  );
}
