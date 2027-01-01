/// What each thing sold is for tax and customs, beside the type the books give it.
///
/// The two are shown together because they are often taken for one another: the books' type settles
/// a stock question, and the other is read in a law and rests on a text.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadCount, LeadPress, PartLead, SmallWords, gripped;
import 'compliance_pieces.dart' show LeadWord;
import 'dated_records.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'supply_acts.dart';

class SupplyKindsScreen extends StatelessWidget {
  const SupplyKindsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.kinds.$key');

    return LegalPage(
      module: LegalModule.crossBorder,
      page: 'legal.supply-kinds',
      title: strings('legal.crossBorder.tabs.kinds'),
      auth: auth,
      filters: filters,
      entity: true,
      hasSides: true,
      regions: (context, subject) {
        final api = CrossBorderRepository(auth.api, subject.entityId);
        // The product that waits on the signal, whose row does not ask the same again.
        Object? waiting;
        Widget kindOf(Json row, {String? usual}) => _Kind(
          row,
          auth: auth,
          entity: subject.entityId,
          isWaiting: row['product_id'] == waiting,
          usual: usual,
        );

        return [
          FindList(
            hasSides: true,
            isCountLed: (_) => true,
            hint: said('search'),
            ask: api.classifications,
            lead: (context, rows, meta) {
              final total = ((meta['total'] as num?)?.toInt() ?? 0);
              final first = auth.may('legal.manage_obligations')
                  ? rows.where((row) => mapOrNull(row['classification']) == null).firstOrNull
                  : null;
              waiting = first?['product_id'];

              return total == 0
                  ? [
                      PartLead(
                        title: said('lead'),
                        answer: LeadWord(said('noProducts')),
                        foot: said('note'),
                      ),
                    ]
                  : gripped(
                      context,
                      above: (grip) =>
                          _Known(((meta['classified'] as num?)?.toInt() ?? 0), total, grip: grip),
                      below: first == null
                          ? null
                          : (grip) =>
                                _Next(first, grip: grip, auth: auth, entity: subject.entityId),
                    );
            },
            filters: (_) => [
              FormAsk.choice('only', said('show'), [
                ('unclassified', said('unclassified'), null),
                ('classified', said('classified'), null),
              ]),
            ],
            said: (name, value, _) => switch ((name, value)) {
              ('only', 'classified') => said('classified'),
              ('only', _) => said('unclassified'),
              _ => null,
            },
            hasRows: (meta) => ((meta['total'] as num?) ?? 0) > 0,
            title: said('title'),
            none: (_) => said('none'),
            row: (row, _) => kindOf(row),
            rowAmong: (row, among) => kindOf(row, usual: _usualInBooks(among)),
            agreed: (rows) => switch (_usualInBooks(rows)) {
              final books? when rows.any((row) => row['books_type'] != books) => strings(
                'legal.law.sameForMost',
                {
                  'name': strings('legal.crossBorder.kinds.inBooks'),
                  'value': _booksKind(strings, books),
                },
              ),
              final books? => strings('legal.crossBorder.kinds.allInBooks', {
                'kind': _booksKind(strings, books),
              }),
              null => null,
            },
          ),
        ];
      },
    );
  }
}

String _booksKind(Strings strings, String books) =>
    strings.or('legal.crossBorder.kinds.books.$books', books);

/// What the books call most of these. Null where no one kind is, and where the books do not say it of every row: a row
/// that says nothing would be taken for one of them.
String? _usualInBooks(List<Json> rows) {
  final kinds = [for (final row in rows) '${row['books_type'] ?? ''}'];

  return kinds.contains('') ? null : usualAmong(kinds);
}

/// Its reference, and what the books call it unless that is the [usual].
String _inBooks(Strings strings, Json product, {String? usual}) {
  final books = '${product['books_type'] ?? ''}';

  return inTurn([
    if (product['reference'] != null) isolated('${product['reference']}'),
    if (books.isNotEmpty && books != usual)
      '${strings('legal.crossBorder.kinds.inBooks')}: ${_booksKind(strings, books)}',
  ]);
}

/// How many of the products have a kind: a dot for each, whole where somebody said what it is and a ring where nobody
/// has. Both parts narrow the rows.
class _Known extends StatelessWidget {
  const _Known(this.known, this.total, {required this.grip});

  final int known;
  final int total;
  final Cuts? grip;

  /// More dots than this cannot be told apart.
  static const _most = 240;

  static HueStep _sky(Spectrum hues) => hues.sky;
  static HueStep _mute(Spectrum hues) => hues.mute;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.kinds.$key');
    final rows = ListNarrowing.of(context);

    Widget part(String only, int count, HueStep Function(Spectrum) hue) {
      final isChosen = rows.narrowed['only'] == only;

      return LeadPress(
        said(only),
        formatsOf(context).count(count),
        hue: hue,
        isChosen: isChosen,
        onTap: () => rows.narrow({'only': isChosen ? '' : only}),
      );
    }

    return PartLead(
      title: said('lead'),
      grip: grip,
      answer: LeadCount(
        known,
        of: strings('legal.centre.ofAll', {'n': formatsOf(context).count(total)}),
      ),
      beneath: [
        if (total <= _most)
          CountDots(
            [(said('classified'), known, _sky), (said('unclassified'), total - known, _mute)],
            unsure: const {1},
            says: said('lead'),
          )
        else
          InHue(_sky, child: ShareDots(known / total * 100, says: said('lead'))),
        Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          children: [part('classified', known, _sky), part('unclassified', total - known, _mute)],
        ),
      ],
      foot: said('note'),
    );
  }
}

/// The first product nobody has said the kind of, asked where it stands.
class _Next extends StatelessWidget {
  const _Next(this.product, {required this.grip, required this.auth, required this.entity});

  final Json product;
  final Cuts? grip;
  final AuthController auth;
  final int entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.crossBorder.supply.notClassified'))),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                NameText(isolated('${product['name']}'), style: context.type.titleLarge),
                SmallWords([_inBooks(strings, product)]),
              ],
            ),
            Act(
              strings('legal.crossBorder.supply.classify'),
              kind: ActKind.main,
              onPressed: () => _classify(context, SupplyActs(context, auth, entity), product),
            ),
          ],
        ),
      ),
    );
  }
}

Future<void> _classify(BuildContext context, SupplyActs acts, Json product) async {
  final done = await showSheet<Object>(context, acts.classify(product).sheet!());
  if (done != null && context.mounted) await SectionedPage.refresh(context);
}

/// A product. One without a kind is asked at its end; one that has it opens on what that rests on, and stands open while
/// nobody has confirmed it.
class _Kind extends StatelessWidget {
  const _Kind(
    this.product, {
    required this.auth,
    required this.entity,
    required this.isWaiting,
    required this.usual,
  });

  final Json product;
  final AuthController auth;
  final int entity;

  /// It stands on the signal already.
  final bool isWaiting;

  /// What the books call most of the rows, said once under them.
  final String? usual;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = SupplyActs(context, auth, entity);
    final mayWrite = auth.may('legal.manage_obligations');
    final name = isolated('${product['name']}');
    final kind = mapOrNull(product['classification']);

    if (kind == null) {
      return EntryRow(
        name: name,
        about: _inBooks(strings, product, usual: usual),
        figure: !mayWrite || isWaiting
            ? Text(strings('legal.crossBorder.supply.notClassified'), style: context.type.bodySmall)
            : WordLink(
                strings('legal.crossBorder.supply.classify'),
                onPressed: () => _classify(context, acts, product),
              ),
      );
    }

    final confirmed = kind['is_confirmed'] == true;
    final (:words, signal: _) = provenanceOf(strings, kind);

    return FoldRow(
      name: name,
      about: _inBooks(strings, product, usual: usual),
      figureText: strings('legal.crossBorder.moves.${kind['kind']}'),
      state: confirmed ? null : NewsMark(words, news: News.watch),
      isOpen: !confirmed,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          SmallWords([
            strings('legal.crossBorder.kinds.restsOnIt', {'basis': named(kind['basis'])}),
            if (kind['legal_source_version_id'] == null) strings('legal.crossBorder.kinds.noText'),
            periodOf(context, kind),
          ]),
          if (mayWrite)
            ActRow([
              if (!confirmed) acts.confirmKind(kind, about: named(product['name'])),
              acts.classify(product),
            ], done: (_) => SectionedPage.refresh(context)),
        ],
      ),
    );
  }
}
