/// Every product against the markets it is sold in.
///
/// A market nobody has opened a file for reads "Not recorded". That is the answer for most products
/// on most days, and it never reads as permission.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, RowsCard, StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart' show SaidText;
import 'product_cases_screen.dart';
import 'product_file_screen.dart';
import 'product_makers_screen.dart';
import 'product_markets_screen.dart';
import 'product_trade.dart';
import 'products_first.dart';

class ProductsScreen extends StatelessWidget {
  const ProductsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.products,
    title: Strings.of(context)('legal.products.title'),
    auth: auth,
    filters: filters,
    follows: const {ViewPart.place, ViewPart.day},
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () => ProductFilesRepository(auth.api).summary(subject.view),
        panel: true,
        rows: 4,
        builder: (context, summary) =>
            _Summary(summary, viewed: subject.viewed, auth: auth, filters: filters),
      ),
      ProductsToSeeTo(auth: auth, filters: filters, view: subject.view),
      _EveryProduct(view: subject.view, auth: auth, filters: filters),
    ],
  );
}

class _Summary extends StatelessWidget {
  const _Summary(this.summary, {required this.viewed, required this.auth, required this.filters});

  final Json summary;
  final bool viewed;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final counts = fileCounts(summary['statuses']);
    int count(String name) => (summary[name] as num?)?.toInt() ?? 0;
    final (all, onFile) = (count('products'), count('products_on_file'));
    final danger = PremierColors.of(context).negative;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.products.onFile'),
          metric: counted(onFile),
          kind: MetricKind.count,
          scope: [
            ProseText(
              strings('legal.products.ofBooks', {'n': formats.count(all)}),
              style: theme.textTheme.bodySmall,
            ),
            if (all > onFile)
              ProseText(
                strings.plural('legal.products.notOnFile', all - onFile),
                style: theme.textTheme.bodySmall,
              ),
          ],
        ),
        FigureStrip(
          figures: [
            StripFigure(
              strings('legal.products.supported'),
              counted(counts.supported),
              kind: MetricKind.count,
            ),
            StripFigure(
              strings('legal.products.unfinished'),
              counted(counts.unfinished),
              kind: MetricKind.count,
            ),
            StripFigure(
              strings('legal.products.troubled'),
              counted(counts.troubled),
              kind: MetricKind.count,
              tone: danger,
            ),
          ],
        ),
        WaysOn([
          (
            title: strings('legal.products.openRecalls'),
            figure: formats.count(count('open_recalls')),
            signal: count('open_recalls') > 0 ? Signal.danger : Signal.none,
            page: () => ProductRecallsScreen(auth: auth, filters: filters),
          ),
          (
            title: strings('legal.products.openReports'),
            figure: formats.count(count('open_reports')),
            signal: count('open_reports') > 0 ? Signal.warning : Signal.none,
            page: () => ProductReportsScreen(auth: auth, filters: filters),
          ),
          (
            title: strings('legal.products.tabs.parties'),
            figure: null,
            signal: Signal.none,
            page: () => ProductMakersScreen(auth: auth, filters: filters),
          ),
        ]),
        _RunningOut(summary, viewed: viewed, auth: auth, filters: filters),
      ],
    );
  }
}

/// What runs out soon, or already has: the soonest first, and each opens the file it belongs to.
class _RunningOut extends StatelessWidget {
  const _RunningOut(
    this.summary, {
    required this.viewed,
    required this.auth,
    required this.filters,
  });

  final Json summary;
  final bool viewed;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rows = rowsOf(summary['expiring']);
    final total = (summary['expiring_total'] as num?)?.toInt() ?? rows.length;
    final within = {'n': summary['expiring_within_days']};

    return FirstFew(
      count: rows.length,
      most: 4,
      builder: (context, shown, more) => RowsCard(
        title: strings('legal.products.expiring'),
        note: rows.isEmpty ? null : strings('legal.products.expiringNote', within),
        empty: viewed
            ? strings('legal.view.nothing')
            : strings('legal.products.expiringNone', within),
        rows: [
          for (final row in rows.take(shown))
            RecordRow(
              title: isolated('${row['product']}'),
              end: SaidChip(timeLeft(strings, row['days'])),
              lines: [
                together(strings, [
                  inLanguage(strings, row['market'], row['market_ar']),
                  paperName(strings, row),
                  formats.date('${row['on']}'),
                ]),
              ],
              onTap: () => openAndReturn(
                context,
                ProductFileScreen(auth: auth, filters: filters, id: idOf(row['file_id'])),
              ),
            ),
        ],
        foot: [
          ...more,
          if (total > rows.length)
            ProseText(
              strings('legal.products.expiringMore', {
                'n': formats.count(rows.length),
                'total': formats.count(total),
              }),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        ],
      ),
    );
  }
}

class _EveryProduct extends StatelessWidget {
  const _EveryProduct({required this.view, required this.auth, required this.filters});

  final Map<String, String> view;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    String market(Object? id, Json meta) =>
        nameOf(
          strings,
          rowsOf(meta['markets']).where((row) => '${row['id']}' == '$id').firstOrNull,
        ) ??
        '';

    return FindList(
      title: strings('legal.products.all'),
      note: strings('legal.products.allNote'),
      hint: strings('legal.products.search'),
      ask: (query) =>
          ProductFilesRepository(auth.api)
              .products({'sort': 'name', 'direction': 'asc', ...view, ...query}),
      filters: (_) => [FormAsk.yes('on_file', strings('legal.products.onlyOnFile'))],
      said: (name, _, _) => name == 'on_file' ? strings('legal.products.onlyOnFile') : null,
      none: (_) => strings('legal.products.noneFound'),
      notes: (meta) {
        final (shown, total) = (
          rowsOf(meta['markets']).length,
          (meta['markets_total'] as num?)?.toInt() ?? 0,
        );

        return [
          if (total > shown)
            strings('legal.products.marketsLeftOut', {
              'shown': formats.count(shown),
              'total': formats.count(total),
            }),
          ...salesNotes(strings, formats, meta['sales']),
        ];
      },
      row: (row, meta) {
        final sold = soldWithoutLine(strings, row['sold_without']);
        final held = [
          for (final square in rowsOf(row['markets']))
            if (square['state'] != 'not_recorded') square,
        ];

        return RecordRow(
          title: isolated('${row['name']}'),
          lines: [row['reference'] == null ? null : isolated('${row['reference']}')],
          // What most rows say is said quietly, so that the ones with a file are seen.
          end: held.isEmpty
              ? Text(
                  strings('legal.products.state.not_recorded'),
                  style: Theme.of(context).textTheme.bodySmall,
                )
              : null,
          chips: [
            for (final square in held)
              StateChip(
                strings('legal.products.inMarket', {
                  'market': market(square['jurisdiction_id'], meta),
                  'state': strings('legal.products.state.${square['state']}'),
                }),
                standingSignal(square['state']),
              ),
          ],
          children: [if (sold != null) SaidText((text: sold, tone: Urgency.warning))],
          onTap: () => openAndReturn(
            context,
            ProductMarketsScreen(auth: auth, filters: filters, id: idOf(row['id'])),
          ),
        );
      },
    );
  }
}
