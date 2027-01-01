/// One product: its file in each market, what it is made of, what is said about it, its batches, and
/// what has gone wrong with it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../record_detail_screens.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show gripped;
import 'choosing.dart';
import 'common_asks.dart';
import 'compliance_pieces.dart' show FactRow, StateChip;
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_cases_screen.dart';
import 'product_file_screen.dart';
import 'product_pieces.dart' show newsOfSignal;
import 'product_places.dart';
import 'product_trade.dart';
import 'searched_list.dart' show bothOf;

const _roles = ['importer', 'manufacturer', 'distributor', 'authorised_representative'];

/// The roles a business can have in a market, the usual one first.
List<Choice> rolesOf(Asking asking) => asking.named(_roles, 'legal.products.role');

class ProductMarketsScreen extends StatelessWidget {
  const ProductMarketsScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final api = ProductFilesRepository(auth.api);

    return RecordPage<bool>(
      title: strings('legal.products.title'),
      hasSides: true,
      load: () => api.product(id),
      words: () async => true,
      notFound: (
        title: strings('legal.products.one.missing'),
        body: strings('legal.products.one.missingWhy'),
      ),
      open: (id) => ProductMarketsScreen(auth: auth, filters: filters, id: id),
      regions: (context, product, _) => [
        _Markets(product, auth: auth, filters: filters),
        if (auth.opensPage('product'))
          WaysOn([
            (
              title: strings('legal.products.backToBooks'),
              figure: null,
              signal: Signal.none,
              page: () => RecordDetailScreen.product(
                auth: auth,
                id: id,
                title: '${product['name']}',
                filters: filters,
              ),
            ),
          ]),
      ],
    );
  }
}

/// A file's row, on a product's page and on the product's own page beside its sales.
class MarketRow extends StatelessWidget {
  const MarketRow(this.file, {super.key, required this.onTap, this.entity = true});

  final Json file;
  final VoidCallback onTap;

  /// Say whose file it is, where more than one entity can have one.
  final bool entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final standing = mapOf(file['status'])['status'];
    final next = mapOrNull(file['next_expiry']);
    final role = strings('legal.products.role.${file['role']}');
    final sold = besideTheFile(strings, formatsOf(context), file);

    return RecordRow(
      title: nameOf(strings, file['market']) ?? '',
      end: StateChip(strings('legal.products.state.$standing'), standingSignal(standing)),
      lines: [
        entity
            ? strings('legal.products.file.as', {
                'role': role,
                'entity': named(file['legal_entity']),
              })
            : role,
        ...sold,
      ],
      onTap: onTap,
      children: [
        if (next != null)
          SaidText((
            text: strings(
              'legal.products.one.${(next['days'] as num) < 0 ? 'ranOut' : 'runsOutNext'}',
              {'what': paperName(strings, next), 'when': timeLeft(strings, next['days']).text},
            ),
            tone: timeLeft(strings, next['days']).tone,
          )),
      ],
    );
  }
}

class _Markets extends StatelessWidget {
  const _Markets(this.product, {required this.auth, required this.filters});

  final Json product;
  final AuthController auth;
  final FiltersController filters;

  /// [sold] is a line of what is sold where, for a file that is opened because of it.
  Widget _sheet(BuildContext context, [Json? sold]) {
    final strings = Strings.of(context);
    final asking = Asking(context, auth);
    Json held(List<Choice> holders, List<Choice> places) {
      final sellers = [
        for (final holder in holders)
          if (holder.$1.endsWith(':${sold?['company_id']}')) holder,
      ];
      final country = places
          .where((place) => place.$1 == '${mapOf(sold?['country'])['id']}')
          .firstOrNull;

      return {
        ...Asking.onlyHolder(sellers.isEmpty ? holders : sellers),
        'jurisdiction_id': ?country,
      };
    }

    return ReadySheet<(List<Choice>, List<Choice>)>(
      load: () => bothOf(asking.holders(), asking.places()),
      builder: (context, known) => AskSheet(
        title: strings('legal.products.one.openFile'),
        about: '${product['name']}',
        body: strings('legal.products.one.openFileIntro'),
        action: strings('legal.products.one.openFileDo'),
        held: held(known.$1, known.$2),
        asks: (_) => [
          asking.holder(known.$1),
          pickAsk(
            'jurisdiction_id',
            strings('legal.products.market'),
            choices: known.$2,
            required: true,
          ),
          pickAsk(
            'role',
            strings('legal.products.roleLabel'),
            choices: rolesOf(asking),
            required: true,
          ),
        ],
        send: (body) => ProductFilesRepository(auth.api).open(idOf(product['id']), heldBy(body)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final files = rowsOf(product['files']);
    final open = openCases(product);
    Future<void> toFile(Object? id) =>
        openAndReturn(context, ProductFileScreen(auth: auth, filters: filters, id: idOf(id)));
    // Where a country without a file has the act under its own name, the one for any market is named as another.
    final hasOwn = soldWithout(rowsOf(mapOf(product['trade'])['countries']))
        .any((line) => line['file'] == null);
    Widget opener({Json? sold, bool primary = false}) => ActRow([
      RecordAct.asking(
        strings('legal.products.one.${sold == null && hasOwn ? 'openAnother' : 'openFile'}'),
        () => _sheet(context, sold),
        primary: primary,
      ),
    ], done: (answer) => toFile((answer as Json)['id']));
    final mayOpen = auth.may('legal.manage_documents');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => SellsWhere(
            product,
            grip: grip,
            onFile: toFile,
            open: mayOpen ? (line) => opener(sold: line) : null,
            opener: mayOpen ? opener(primary: files.isEmpty) : null,
          ),
          below: open.isEmpty ? null : (grip) => _open(context, grip, open),
          beneath: [_Parts(product, auth: auth, filters: filters)],
        ),
      ],
    );
  }

  /// The recalls and reports of harm that are open, before anything that is closed.
  Widget _open(
    BuildContext context,
    Cuts? grip,
    List<({bool isRecall, Json row, String on})> open,
  ) {
    final strings = Strings.of(context);

    return Tile(
      block: (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.products.openNow'))),
            for (final (:isRecall, :row, :on) in open)
              _Happened(isRecall: isRecall, row: row, on: on, auth: auth, filters: filters),
          ],
        ),
      ),
    );
  }
}

class _Parts extends StatelessWidget {
  const _Parts(this.product, {required this.auth, required this.filters});

  final Json product;
  final AuthController auth;
  final FiltersController filters;

  int get _id => idOf(product['id']);
  ProductFilesRepository get _api => ProductFilesRepository(auth.api);

  /// What came back is the new row and not the product, so the page is read again.
  Future<Object?> _then(Future<Json> answer) async {
    await answer;

    return true;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final mayWrite = auth.may('legal.manage_documents');
    final mayReport = auth.may('legal.manage_obligations');
    final versions = rowsOf(product['formulations']);
    final current = versions.where((version) => version['is_current'] == true).firstOrNull;
    final earlier = versions.where((version) => version['is_current'] != true).toList();
    final claims = rowsOf(product['claims']);
    final all = happenedTo(product);
    final happened = all.where((one) => !isOpenCase(one)).toList();
    final itself = (_id, '${product['name']}');

    return FoldedParts([
      (
        title: strings('legal.products.one.composition'),
        said: current == null
            ? strings('legal.shared.nothingRecorded')
            : strings('legal.shared.version', {'v': current['version']}),
        children: [
          if (current == null)
            ProseText(strings('legal.products.one.compositionNone'))
          else ...[
            ProseText(
              strings('legal.products.one.recordedOn', {
                'on': formats.date('${current['recorded_at']}'),
                'who': named(current['recorded_by']),
              }),
              style: Theme.of(context).textTheme.bodySmall,
            ),
            for (final one in rowsOf(current['ingredients'])) IngredientRow(one),
          ],
          for (final version in earlier) _EarlierVersion(version),
          ActRow([
            if (mayWrite)
              RecordAct.asking(
                strings('legal.products.one.recordVersion'),
                () => _versionSheet(context, current),
              ),
          ]),
        ],
      ),
      (
        title: strings('legal.products.one.claims'),
        said: recorded(strings, claims.length),
        children: [
          if (claims.isEmpty) ProseText(strings('legal.products.one.claimsNone')),
          for (final (index, claim) in claims.indexed) ...[
            if (index > 0) const SizedBox(height: Space.two),
            _ClaimRow(
              claim,
              product: product,
              retire: mayWrite && claim['retired_at'] == null
                  ? RecordAct.asking(
                      strings('legal.products.one.retire'),
                      () => AskSheet(
                        title: strings('legal.products.one.retire'),
                        about: isolated(inLanguage(strings, claim['text'], claim['text_ar']) ?? ''),
                        body: strings('legal.products.one.retireIntro'),
                        action: strings('legal.products.one.retireDo'),
                        send: (_) => _then(_api.retireClaim(idOf(claim['id']))),
                      ),
                      quiet: true,
                    )
                  : null,
            ),
          ],
          ActRow([
            if (mayWrite)
              RecordAct.asking(
                strings('legal.products.one.recordClaim'),
                () => _claimSheet(context),
              ),
          ]),
        ],
      ),
      (
        title: strings('legal.products.one.batches'),
        // They are read when it is opened, so it says what each of them tells and not how many there are.
        said: strings('legal.products.one.batchesHold'),
        children: [
          AsyncSection<Json>(
            load: () => _api.batches(_id),
            builder: (context, stock) => _Batches(stock, auth: auth, filters: filters),
          ),
        ],
      ),
      // Where every case is open they all stand above, and only whoever may record one finds something here.
      if (all.isEmpty || happened.isNotEmpty || mayReport)
        (
          title: strings('legal.products.one.history'),
          said: switch ((all.length, happened.length)) {
            (final every, final closed) when every == closed => recorded(strings, every),
            (_, 0) => null,
            (_, final closed) =>
              '${strings('legal.products.one.closed')}: ${isolated(formats.count(closed))}',
          },
          children: [
            if (all.isEmpty) ProseText(strings('legal.products.one.historyNone')),
            for (final (:isRecall, :row, :on) in happened)
              _Happened(isRecall: isRecall, row: row, on: on, auth: auth, filters: filters),
            ActRow(
              [
                if (mayReport) ...[
                  RecordAct.asking(
                    strings('legal.products.reports.add'),
                    () => reportSheet(context, auth, product: itself),
                  ),
                  RecordAct.asking(
                    strings('legal.products.recalls.add'),
                    () => recallSheet(context, auth, product: itself),
                  ),
                ],
              ],
              done: (answer) =>
                  openAndReturn(context, caseScreen(answer as Json, auth: auth, filters: filters)),
            ),
          ],
        ),
    ]);
  }

  /// The version before is where the next one starts: most changes touch one line of it.
  Widget _versionSheet(BuildContext context, Json? now) {
    final strings = Strings.of(context);
    final asking = Asking(context, auth);
    String said(String key) => strings('legal.products.one.$key');

    return ReadySheet<List<Choice>>(
      load: asking.holders,
      builder: (context, holders) => AskSheet(
        title: strings('legal.products.one.recordVersion'),
        body: strings('legal.products.one.recordVersionIntro'),
        action: strings('app.save'),
        held: {
          ...Asking.onlyHolder(holders),
          if (now != null)
            'ingredients': [
              for (final one in rowsOf(now['ingredients']))
                {
                  for (final name in ['name', 'identifier', 'purpose'])
                    if (one[name] != null) name: one[name],
                  if (one['percentage'] != null) 'percentage': plainDecimal(one['percentage']),
                },
            ],
        },
        asks: (_) => [
          asking.holder(holders),
          linesAsk(
            'ingredients',
            said('ingredients'),
            add: said('addIngredient'),
            required: true,
            asks: (_) => [
              FormAsk.words('name', said('ingredient'), required: true),
              FormAsk.words('percentage', said('share'), number: true),
              FormAsk.words('identifier', said('identifier')),
              FormAsk.words('purpose', said('purpose')),
            ],
            said: (line) => (
              '${line['name'] ?? ''}',
              line['percentage'] == null ? said('shareUnknown') : '${line['percentage']}%',
            ),
          ),
          if (now != null) FormAsk.words('reason', said('whyChanged'), lines: 2, required: true),
        ],
        send: (body) => _then(_api.recordComposition(_id, heldBy(body))),
      ),
    );
  }

  Widget _claimSheet(BuildContext context) {
    final strings = Strings.of(context);
    final asking = Asking(context, auth);

    return ReadySheet<List<Choice>>(
      load: asking.holders,
      builder: (context, holders) => AskSheet(
        title: strings('legal.products.one.recordClaim'),
        body: strings('legal.products.one.recordClaimIntro'),
        action: strings('app.save'),
        held: Asking.onlyHolder(holders),
        asks: (_) => [
          asking.holder(holders),
          ...inBoth(strings, 'text', strings('legal.products.one.claim'), lines: 2),
        ],
        oneOf: const [
          {'text', 'text_ar'},
        ],
        send: (body) => _then(_api.recordClaim(_id, heldBy(body))),
      ),
    );
  }
}

/// One ingredient and how much of it there is.
class IngredientRow extends StatelessWidget {
  const IngredientRow(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final share = plainDecimal(one['percentage']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: Text(isolated('${one['name']}'), style: theme.textTheme.bodyLarge),
            end: ProseText(
              share == null ? strings('legal.products.one.shareUnknown') : '$share%',
              style: theme.textTheme.bodyMedium,
            ),
          ),
          if (together(strings, [named(one['identifier']), named(one['purpose'])]) case final more
              when more.isNotEmpty)
            ProseText(more, style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }
}

class _EarlierVersion extends StatelessWidget {
  const _EarlierVersion(this.version);

  final Json version;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return FoldedPart(
      title: strings('legal.shared.version', {'v': version['version']}),
      said: version['reason'] == null ? null : named(version['reason']),
      children: [for (final one in rowsOf(version['ingredients'])) IngredientRow(one)],
    );
  }
}

class _ClaimRow extends StatelessWidget {
  const _ClaimRow(this.claim, {required this.product, required this.retire});

  final Json claim;
  final Json product;
  final RecordAct? retire;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String market(Object? id) =>
        nameOf(
          strings,
          rowsOf(product['files'])
              .where((file) => mapOf(file['market'])['id'] == id)
              .firstOrNull?['market'],
        ) ??
        '';

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Text(
            isolated(inLanguage(strings, claim['text'], claim['text_ar']) ?? ''),
            style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
          ),
          if (claim['retired_at'] case final String on)
            ProseText(
              strings('legal.products.one.retired', {'on': formatsOf(context).date(on)}),
              style: theme.textTheme.bodySmall,
            ),
          for (final verdict in rowsOf(claim['markets']))
            FactRow(
              market(verdict['jurisdiction_id']),
              child: StateChip(
                strings('legal.products.file.verdict.${verdict['verdict']}'),
                verdictSignal(verdict['verdict']),
              ),
            ),
          ActRow([retire]),
        ],
      ),
    );
  }
}

class _Batches extends StatelessWidget {
  const _Batches(this.stock, {required this.auth, required this.filters});

  final Json stock;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final rows = rowsOf(stock['batches']);
    if (rows.isEmpty) {
      return ProseText(inLanguage(strings, stock['state_text'], stock['state_text_ar']) ?? '');
    }

    final history = mapOf(stock['history']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(
          inLanguage(strings, history['text'], history['text_ar']) ?? '',
          style: theme.textTheme.bodySmall,
        ),
        const SizedBox(height: 6),
        for (final (index, batch) in rows.indexed) ...[
          if (index > 0) const SizedBox(height: Space.two),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 3,
              children: [
                Text(
                  isolated('${batch['name']}'),
                  style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
                ),
                FactRow(
                  strings('legal.products.one.expires'),
                  value: batch['expires_on'] == null
                      ? strings('legal.shared.notRecorded')
                      : formats.date('${batch['expires_on']}'),
                  quiet: batch['expires_on'] == null,
                ),
                FactRow(
                  strings('legal.products.one.onHand'),
                  value: isolated(quantityOf(formats, batch['on_hand'])),
                ),
                for (final place in rowsOf(batch['places']))
                  FactRow(
                    isolated('${place['location']}'),
                    value: isolated(quantityOf(formats, place['quantity'])),
                    quiet: true,
                  ),
                for (final recall in rowsOf(batch['recalls']))
                  LinkText(
                    '${strings('legal.products.one.recall')} ${named(recall['reference'])}',
                    onTap: () => openPage<void>(
                      context,
                      ProductRecallScreen(auth: auth, filters: filters, id: idOf(recall['id'])),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}

class _Happened extends StatelessWidget {
  const _Happened({
    required this.isRecall,
    required this.row,
    required this.on,
    required this.auth,
    required this.filters,
  });

  final bool isRecall;
  final Json row;
  final String on;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final id = idOf(row['id']);
    final signal = isRecall
        ? (row['is_settled'] == true ? Signal.none : Signal.danger)
        : (row['state'] == 'closed' ? Signal.none : severitySignal(row['severity']));

    return EntryRow(
      name: isRecall
          ? isolated('${row['title']}')
          : strings('legal.products.reports.howSerious.${row['severity']}'),
      state: NewsMark(
        isRecall
            ? strings('legal.products.recalls.state.${row['state']}')
            : strings('legal.products.reports.state.${row['state']}'),
        news: newsOfSignal(signal),
      ),
      about: together(strings, [named(row['reference']), formatsOf(context).date(on)]),
      goesOn: true,
      onTap: () => openAndReturn(
        context,
        isRecall
            ? ProductRecallScreen(auth: auth, filters: filters, id: id)
            : ProductReportScreen(auth: auth, filters: filters, id: id),
      ),
    );
  }
}
