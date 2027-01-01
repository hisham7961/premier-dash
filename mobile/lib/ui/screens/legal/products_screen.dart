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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadCount, SmallWords, gripped;
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'product_cases_screen.dart';
import 'product_file_screen.dart';
import 'product_makers_screen.dart';
import 'product_markets_screen.dart';
import 'product_pieces.dart';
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
    hasSides: true,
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

  int _count(String name) => (summary[name] as num?)?.toInt() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final makers = Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
      child: EntryRow(
        name: strings('legal.products.tabs.parties'),
        about: strings('legal.products.parties.subtitle'),
        goesOn: true,
        onTap: () => openAndReturn(context, ProductMakersScreen(auth: auth, filters: filters)),
      ),
    );

    final isBare =
        !viewed &&
        _count('products') > 0 &&
        _count('products_on_file') == 0 &&
        rowsOf(summary['expiring']).isEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Before the first file there is nothing that could end: how many products wait for one leads then.
        ...gripped(
          context,
          above: (grip) =>
              isBare ? _onFile(context, grip: grip, leads: true) : _endings(context, grip),
          below: (grip) => _open(context, grip),
          beneath: [if (!isBare) _onFile(context), makers],
        ),
      ],
    );
  }

  /// What ended and what is about to, a line each along its days. The soonest are sent first, so how many ended is known
  /// where they reach past today or are all there are.
  Widget _endings(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final rows = rowsOf(summary['expiring']);
    final total = (summary['expiring_total'] as num?)?.toInt() ?? rows.length;
    final within = {'n': summary['expiring_within_days']};
    final over = rows.where((row) => ((row['days'] as num?) ?? 0) < 0).length;
    final ended = over < rows.length || total <= rows.length ? over : null;
    final isOver = ended != null && ended > 0;
    final formats = formatsOf(context);

    return Tile(
      title: strings(isOver ? 'legal.products.ended' : 'legal.products.expiring'),
      about: isOver || rows.isEmpty ? null : strings('legal.products.expiringNote', within),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (rows.isEmpty)
              AboveGrip(
                grip,
                child: ProseText(
                  viewed
                      ? strings('legal.view.nothing')
                      : strings('legal.products.expiringNone', within),
                  style: context.type.titleMedium,
                ),
              )
            else ...[
              Wrap(
                spacing: Space.six,
                runSpacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  LeadCount(isOver ? ended : total),
                  if (isOver && total > ended)
                    BesideAnswers([
                      (
                        words: strings('legal.products.endsWithin', within),
                        figure: formats.count(total - ended),
                        news: News.calm,
                      ),
                    ]),
                ],
              ),
              PapersAlong(
                [
                  for (final row in rows)
                    (
                      name: isolated('${row['product']}'),
                      under: together(strings, [
                        paperName(strings, row),
                        inLanguage(strings, row['market'], row['market_ar']),
                      ]),
                      days: (row['days'] as num?)?.toInt() ?? 0,
                      on: row['on'],
                      onOpen: () => openAndReturn(
                        context,
                        ProductFileScreen(auth: auth, filters: filters, id: idOf(row['file_id'])),
                      ),
                    ),
                ],
                says: strings('legal.products.expiring'),
                grip: grip,
                foot: total > rows.length
                    ? strings('legal.products.expiringMore', {
                        'n': formats.count(rows.length),
                        'total': formats.count(total),
                      })
                    : null,
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// What is open against the products: on coral while something is, quiet where nothing is.
  Widget _open(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final (recalls, reports) = (_count('open_recalls'), _count('open_reports'));

    return Tile(
      block: recalls + reports > 0 ? (hues) => hues.coral : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.products.openNow'))),
            CountedWays([
              (
                words: strings('legal.products.openRecalls'),
                count: recalls,
                onOpen: () =>
                    openAndReturn(context, ProductRecallsScreen(auth: auth, filters: filters)),
              ),
              (
                words: strings('legal.products.openReports'),
                count: reports,
                onOpen: () =>
                    openAndReturn(context, ProductReportsScreen(auth: auth, filters: filters)),
              ),
            ]),
          ],
        ),
      ),
    );
  }

  /// How few of the products have a file at all, and how those files stand.
  Widget _onFile(BuildContext context, {Cuts? grip, bool leads = false}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final counts = fileCounts(summary['statuses']);
    final (all, onFile) = (_count('products'), _count('products_on_file'));
    final kinds = <(String, int, HueStep Function(Spectrum hues))>[
      (strings('legal.products.supported'), counts.supported, (hues) => hues.teal),
      (strings('legal.products.unfinished'), counts.unfinished, (hues) => hues.amber),
      (strings('legal.products.troubled'), counts.troubled, (hues) => hues.coral),
    ].where((one) => one.$2 > 0).toList();

    return Tile(
      title: strings('legal.products.onFile'),
      rank: leads ? Rank.lead : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Wrap(
              spacing: Space.three,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (leads)
                  LeadCount(onFile)
                else
                  Text(
                    isolated(formats.count(onFile)),
                    style: FigureSize.high.style(context).copyWith(height: 1.1),
                  ),
                ProseText(
                  strings('legal.products.ofBooks', {'n': formats.count(all)}),
                  style: context.type.bodySmall,
                ),
              ],
            ),
            if (kinds.isNotEmpty) ...[
              // A product may have several files: the dots are files, and their count is not the one above them.
              Text(
                '${strings('legal.products.one.filesOpen')}: '
                '${isolated(formats.count(kinds.fold<int>(0, (sum, one) => sum + one.$2)))}',
                style: context.type.titleSmall,
              ),
              CountDots(kinds, says: strings('legal.products.one.filesOpen')),
              DrawingKey([
                for (final (name, count, hue) in kinds)
                  ('$name: ${isolated(formats.count(count))}', hue(context.hues).hue),
              ]),
            ],
            if (all > onFile)
              SmallWords([strings.plural('legal.products.notOnFile', all - onFile)]),
            if (leads)
              AboveGrip(
                grip,
                child: SmallWords([
                  strings('legal.products.expiringNone', {'n': summary['expiring_within_days']}),
                ]),
              ),
          ],
        ),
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

        final named = [for (final row in rowsOf(meta['markets'])) ?nameOf(strings, row)];

        return [
          if (named.isNotEmpty)
            strings('legal.products.unnamed', {'markets': together(strings, named)})
          else if (total == 0)
            strings('legal.products.allNote'),
          if (total > shown)
            strings('legal.products.marketsLeftOut', {
              'shown': formats.count(shown),
              'total': formats.count(total),
            }),
          ...salesNotes(strings, formats, meta['sales']),
        ];
      },
      row: (row, meta) {
        final held = [
          for (final square in rowsOf(row['markets']))
            if (square['state'] != 'not_recorded') square,
        ];

        // Which markets were looked at stands once over the rows, so a product without a file has no word of its own.
        final news = [
          for (final square in held)
            if (standingSignal(square['state']) case final signal
                when signal == Signal.warning || signal == Signal.danger)
              (square, signal),
        ];
        // Most products have no file anywhere: then where one is sold is a quiet line, and a warning only beside a file.
        final places = {
          for (final line in soldWithout(row['sold_without'])) soldTo(strings, line['country']),
        }.toList();
        final sold = held.isEmpty ? null : soldWithoutLine(strings, row['sold_without']);
        String standing(Json square) => strings('legal.products.inMarket', {
          'market': market(square['jurisdiction_id'], meta),
          'state': strings('legal.products.state.${square['state']}'),
        });

        return Padding(
          padding: const EdgeInsets.symmetric(horizontal: Space.four),
          child: EntryRow(
            name: isolated('${row['name']}'),
            about: together(strings, [
              if (row['reference'] != null) isolated('${row['reference']}'),
              for (final square in held)
                if (!news.any((one) => one.$1 == square)) standing(square),
              if (held.isEmpty && places.isNotEmpty)
                strings('legal.products.trade.soldBeside', {'country': together(strings, places)}),
            ]).ifAny,
            goesOn: true,
            beneath: news.isEmpty && sold == null
                ? null
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      for (final (square, signal) in news)
                        NewsMark(standing(square), news: newsOfSignal(signal)),
                      if (sold != null) NewsMark(sold, news: News.watch),
                    ],
                  ),
            onTap: () => openAndReturn(
              context,
              ProductMarketsScreen(auth: auth, filters: filters, id: idOf(row['id'])),
            ),
          ),
        );
      },
    );
  }
}
