/// What went wrong with a product: the recalls and the reports of harm, each register opening on what is still open.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadCount, PartLead, gripped;
import 'common_asks.dart';
import 'market_pieces.dart';
import 'product_case_lead.dart';
import 'product_case_sheets.dart';
import 'product_pieces.dart' show newsOfSignal;
import 'product_recall_screen.dart';
import 'product_report_screen.dart';

export 'product_case_sheets.dart' show Known, recallSheet, reportSheet;
export 'product_recall_screen.dart';
export 'product_report_screen.dart';

// ─── The two registers ───

(String, List<(String, String)>) _segments(Strings strings) =>
    ('open', [('1', strings('legal.products.onlyOpen')), ('', strings('app.all'))]);

class ProductRecallsScreen extends StatelessWidget {
  const ProductRecallsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.recalls.$key');

    return PlainPage(
      title: strings('legal.products.tabs.recalls'),
      about: said('subtitle'),
      hasSides: true,
      adding: !auth.may('legal.manage_obligations')
          ? null
          : (
              label: said('add'),
              sheet: () => recallSheet(context, auth),
              then: (made) =>
                  openPage<void>(context, caseScreen(made as Json, auth: auth, filters: filters)),
            ),
      regions: (context) => [
        FindList(
          hasSides: true,
          title: said('listed'),
          segments: _segments(strings),
          start: const {'open': '1'},
          ask: ProductFilesRepository(auth.api).recalls,
          none: (narrowed) => said(narrowed.isEmpty ? 'none' : 'noneOpen'),
          lead: (context, open, meta) => open.isEmpty
              ? [_NoneOpen(strings('legal.products.openRecalls'), said('noneOpen'))]
              : gripped(
                  context,
                  above: (grip) => _OpenRecalls(open, total: _total(meta, open), grip: grip),
                  below: (grip) => _Lots(open, grip: grip),
                ),
          row: (row, _) => EntryRow(
            name: isolated('${row['title']}'),
            about: [
              together(strings, [
                named(row['reference']),
                said('kind.${row['kind']}'),
                formatsOf(context).date('${row['opened_at']}'),
              ]),
              together(strings, [
                named(row['product']),
                for (final market in rowsOf(row['markets'])) ?nameOf(strings, market),
              ]),
            ].join('\n'),
            state: NewsMark(
              said('state.${row['state']}'),
              news: newsOfSignal(recallSignal(row['state'])),
            ),
            goesOn: true,
            onTap: () => openAndReturn(
              context,
              ProductRecallScreen(auth: auth, filters: filters, id: idOf(row['id'])),
            ),
          ),
        ),
      ],
    );
  }
}

/// The register says that a report exists, how serious it was and where it stands, and nothing
/// about the person.
class ProductReportsScreen extends StatelessWidget {
  const ProductReportsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.reports.$key');

    return PlainPage(
      title: strings('legal.products.tabs.reports'),
      about: said('subtitle'),
      hasSides: true,
      adding: !auth.may('legal.manage_obligations')
          ? null
          : (
              label: said('add'),
              sheet: () => reportSheet(context, auth),
              then: (made) =>
                  openPage<void>(context, caseScreen(made as Json, auth: auth, filters: filters)),
            ),
      regions: (context) => [
        FindList(
          hasSides: true,
          title: said('listed'),
          segments: _segments(strings),
          start: const {'open': '1'},
          ask: ProductFilesRepository(auth.api).reports,
          none: (narrowed) => said(narrowed.isEmpty ? 'none' : 'noneOpen'),
          lead: (context, open, meta) => open.isEmpty
              ? [_NoneOpen(strings('legal.products.openReports'), said('noneOpen'))]
              : gripped(
                  context,
                  above: (grip) => _OpenReports(open, total: _total(meta, open), grip: grip),
                  below: (grip) => _Worst(_worstOf(open), auth: auth, filters: filters, grip: grip),
                ),
          row: (row, _) => EntryRow(
            name: isolated('${row['product']}'),
            about: together(strings, [
              named(row['reference']),
              inLanguage(strings, row['market'], row['market_ar']),
              formatsOf(context).date('${row['reported_on']}'),
            ]),
            beneath: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                NewsMark(
                  said('howSerious.${row['severity']}'),
                  news: newsOfSignal(severitySignal(row['severity'])),
                ),
                NewsMark(said('state.${row['state']}')),
              ],
            ),
            goesOn: true,
            onTap: () => openAndReturn(
              context,
              ProductReportScreen(auth: auth, filters: filters, id: idOf(row['id'])),
            ),
          ),
        ),
      ],
    );
  }
}

int _total(Json meta, List<Json> rows) => (meta['total'] as num?)?.toInt() ?? rows.length;

/// How bad each of them is, from the worst down. What nobody knows stands before what is known to be light.
const _byWeight = ['fatal', 'life_threatening', 'serious', 'not_known', 'not_serious'];

/// The worst of them, and of those the one that waits longest.
Json _worstOf(List<Json> open) =>
    ([...open]..sort((a, b) {
          final by = _byWeight
              .indexOf('${a['severity']}')
              .compareTo(_byWeight.indexOf('${b['severity']}'));

          return by != 0 ? by : '${a['reported_on']}'.compareTo('${b['reported_on']}');
        }))
        .first;

/// Nothing is open: the answer, and nothing drawn for it.
class _NoneOpen extends StatelessWidget {
  const _NoneOpen(this.title, this.says);

  final String title;
  final String says;

  @override
  Widget build(BuildContext context) => Tile(
    title: title,
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const LeadCount(0),
          ProseText(says, style: context.type.bodyMedium),
        ],
      ),
    ),
  );
}

/// How many recalls are open, and how far each of them is on its way.
class _OpenRecalls extends StatelessWidget {
  const _OpenRecalls(this.open, {required this.total, this.grip});

  final List<Json> open;
  final int total;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => PartLead(
    title: Strings.of(context)('legal.products.openRecalls'),
    answer: LeadCount(total),
    grip: grip,
    beneath: [
      for (final row in open.take(3))
        Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              NameText(isolated('${row['title']}'), style: context.type.titleSmall),
              CaseWay(wayOfRecall(Strings.of(context), row), at: stepOfRecall(row['state'])),
            ],
          ),
        ),
    ],
  );
}

/// The lots that are taken back or put right, large, for this is what is read out on the telephone; with the product and
/// the markets it is in.
class _Lots extends StatelessWidget {
  const _Lots(this.open, {this.grip});

  final List<Json> open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.recalls.$key');

    return Tile(
      block: (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(said('batches'))),
            for (final row in open)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (rowsOf(row['batches']).isEmpty)
                    ProseText(strings('legal.shared.notRecorded'), style: context.type.titleLarge),
                  for (final batch in rowsOf(row['batches']))
                    Text(isolated('${batch['batch']}'), style: FigureSize.head.style(context)),
                  ProseText(
                    together(strings, [
                      named(row['product']),
                      for (final market in rowsOf(row['markets'])) ?nameOf(strings, market),
                    ]),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

/// How many reports of harm are open, and since when each of them waits: hatched where nobody knows how bad it is.
class _OpenReports extends StatelessWidget {
  const _OpenReports(this.open, {required this.total, this.grip});

  final List<Json> open;
  final int total;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stays = <Stay>[
      for (final row in open.take(5))
        (
          name: together(strings, [
            strings('legal.products.reports.howSerious.${row['severity']}'),
            named(row['product']),
          ]),
          from: DateTime.tryParse('${row['reported_on']}'),
          until: null,
          isKnown: row['severity'] != 'not_known',
        ),
    ];
    final first = Stays.firstOf(stays);

    return PartLead(
      title: strings('legal.products.openReports'),
      answer: LeadCount(total),
      grip: grip,
      beneath: [
        if (first != null)
          Builder(
            builder: (context) => InHue(
              (hues) => hues.coral,
              child: Stays(
                stays,
                starts: formatsOf(context).date(isoDay(first)),
                ends: strings('legal.shared.today'),
              ),
            ),
          ),
      ],
    );
  }
}

/// The report to look at first.
class _Worst extends StatelessWidget {
  const _Worst(this.row, {required this.auth, required this.filters, this.grip});

  final Json row;
  final AuthController auth;
  final FiltersController filters;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isBad = _byWeight.indexOf('${row['severity']}') < 3;
    String said(String key) => strings('legal.products.reports.$key');

    return Tile(
      block: (hues) => isBad ? hues.coral : hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(said('first'))),
            Text(said('howSerious.${row['severity']}'), style: FigureSize.high.words(context)),
            EntryRow(
              name: isolated('${row['product']}'),
              about: together(strings, [
                said('state.${row['state']}'),
                strings.plural(
                  'legal.shared.daysAgo',
                  DateTime.parse(today).difference(DateTime.parse('${row['reported_on']}')).inDays,
                ),
              ]),
              goesOn: true,
              onTap: () => openAndReturn(
                context,
                ProductReportScreen(auth: auth, filters: filters, id: idOf(row['id'])),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The page of what one of the two sheets answered with. Only a report says how serious it was.
Widget caseScreen(Json made, {required AuthController auth, required FiltersController filters}) {
  final id = idOf(made['id']);

  return made.containsKey('severity')
      ? ProductReportScreen(auth: auth, filters: filters, id: id)
      : ProductRecallScreen(auth: auth, filters: filters, id: id);
}
