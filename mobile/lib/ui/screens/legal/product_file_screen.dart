/// One product in one market, for one of our entities: how it stands, what the market asks, and
/// everything on file to show for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'paper_pieces.dart';
import 'product_case_parts.dart' show CaseWork;
import 'product_file_acts.dart';
import 'product_file_lead.dart';
import 'product_file_parts.dart';
import 'product_markets_screen.dart';
import 'product_pieces.dart';
import 'product_trade.dart';

class ProductFileScreen extends StatelessWidget {
  const ProductFileScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.products.title'),
      hasSides: true,
      load: () => ProductFilesRepository(auth.api).file(id),
      words: () async => true,
      notFound: (
        title: strings('legal.products.file.missing'),
        body: strings('legal.products.file.missingWhy'),
      ),
      open: (id) => ProductFileScreen(auth: auth, filters: filters, id: id),
      regions: (context, file, _) {
        final acts = ProductFileActs(context, auth, file);

        final asks = asksInOrder(mapOf(file['requirements'])['rows']);
        final missing = asks.where(isMissing).toList();
        final persons = asks.where(isForAPerson).toList();
        final ends = rowsOf(file['expiry'])
          ..sort((a, b) => ((a['days'] as num?) ?? 0).compareTo((b['days'] as num?) ?? 0));
        final goods = tradeFacts(context, file);

        return [
          Sides([
            ...gripped(
              context,
              above: (grip) => FileAnswer(file, grip: grip),
              below: missing.isNotEmpty
                  ? (grip) => FileLacks(missing, acts: acts, grip: grip)
                  : persons.isNotEmpty
                  ? (grip) => FileForAPerson(persons, acts: acts, grip: grip)
                  : null,
            ),
            if (missing.isNotEmpty && persons.isNotEmpty)
              Aside(FileForAPerson(persons, acts: acts)),
            if (FileMeets.hasAny(file)) FileMeets(file),
            if (ends.isNotEmpty) Aside(_Ends(file, ends)),
            if (acts.mayAssign || rowsOf(file['tasks']).isNotEmpty)
              CaseWork(
                strings('legal.products.file.work'),
                rowsOf(file['tasks']),
                auth: auth,
                add: acts.mayAssign ? acts.assign : null,
              ),
            RowPanel(
              title: strings('legal.crossBorder.supply.whatIsKnown'),
              children: [
                for (final part in partsOfFile(context, file, acts, auth: auth, filters: filters))
                  FoldRow(
                    key: ValueKey(part.title),
                    name: part.title,
                    about: part.holds,
                    figureText: part.many,
                    within: (_) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: part.children,
                    ),
                  ),
              ],
            ),
            if (goods.isNotEmpty)
              Aside(
                Tile(
                  title: strings('legal.products.backToBooks'),
                  block: (hues) => hues.amber,
                  child: Builder(
                    builder: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: tradeFacts(context, file),
                    ),
                  ),
                ),
              ),
            Aside(_RestsOn(file, acts: acts)),
            LeadsOn(
              strings('legal.products.file.allMarkets'),
              () => openPage<void>(
                context,
                ProductMarketsScreen(auth: auth, filters: filters, id: idOf(file['product_id'])),
              ),
            ),
          ]),
        ];
      },
    );
  }
}

/// What runs out of it, the soonest first, along its days.
class _Ends extends StatelessWidget {
  const _Ends(this.file, this.ends);

  final Json file;
  final List<Json> ends;

  /// The number it is known by, where it has one.
  String? _number(Json row) {
    final held = switch (row['what']) {
      'document' => file['documents'],
      'site_certificate' => mapOf(file['site_certification'])['certificates'],
      _ => null,
    };
    final number = rowsOf(held).where((one) => one['id'] == row['id']).firstOrNull?['number'];

    return number == null ? null : named(number);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.products.one.next'),
      child: PapersAlong([
        for (final row in ends)
          (
            name: paperName(strings, row),
            under: _number(row),
            days: (row['days'] as num?)?.toInt() ?? 0,
            on: row['on'],
            onOpen: null,
          ),
      ], says: strings('legal.products.one.next')),
    );
  }
}

/// What the answer rests on: whether somebody looked and where, and what the registration is as it was recorded.
class _RestsOn extends StatelessWidget {
  const _RestsOn(this.file, {required this.acts});

  final Json file;
  final ProductFileActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final status = mapOf(file['status']);
    final research = mapOf(file['research']);
    final isSaidAbove = const {'yes', 'no'}.contains(file['supports_selling']);
    String said(String key) => strings('legal.products.file.$key');

    return Tile(
      title: said('research'),
      about: [
        '${strings('legal.products.file.researchState.${research['state']}')}.',
        ?inLanguage(strings, research['note'], research['note_ar']),
      ].join(' '),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          SmallWords([
            if (!isSaidAbove) inLanguage(strings, status['reason'], status['reason_ar']),
            for (final caveat in rowsOf(status['caveats']))
              inLanguage(strings, caveat['text'], caveat['text_ar']),
          ]),
          if (acts.mayWrite) ActRow([RecordAct.asking(said('updateResearch'), acts.research)]),
        ],
      ),
    );
  }
}
