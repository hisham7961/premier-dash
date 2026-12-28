/// The products whose missing registration or licence matters first, and why each stands where it
/// does.
///
/// The order is the server's, from what the books sell and have to buy. A reader who may not see that
/// gets the list in its plain order, and which permission it takes. Two Odoo accounts are two lists:
/// a place among the sales of both would be a figure of neither.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FootButton, RowsCard, StateChip;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'product_markets_screen.dart';
import 'product_trade.dart' show soldTo;

class ProductsToSeeTo extends StatefulWidget {
  const ProductsToSeeTo({
    super.key,
    required this.auth,
    required this.filters,
    required this.view,
    this.entity,
  });

  final AuthController auth;
  final FiltersController filters;

  /// What the page is narrowed to. An activity narrows no product, so it is not sent on.
  final Map<String, String> view;

  /// Whose books and files are read, on the page about one entity. Without one it is every company in
  /// view, on the products' own page.
  final int? entity;

  @override
  State<ProductsToSeeTo> createState() => _ProductsToSeeToState();
}

class _ProductsToSeeToState extends State<ProductsToSeeTo> {
  final _section = GlobalKey<AsyncSectionState<Json>>();

  /// How many of each list are asked for: what the server shows first, and then all it gives.
  int? _limit;

  Map<String, String> get _view => {
    for (final part in const [ViewPart.place, ViewPart.day])
      part.parameter: ?widget.view[part.parameter],
  };

  Future<Json> _ask() => ProductFilesRepository(widget.auth.api).priorities({
    ..._view,
    if (widget.entity case final entity?) 'legal_entity_id': '$entity',
    if (_limit case final limit?) 'limit': '$limit',
  });

  void _more(int most) {
    _limit = most;
    _section.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: _section,
    load: _ask,
    rows: 5,
    builder: (context, answer) {
      final accounts = rowsOf(answer['data']);
      final most = (mapOf(answer['meta'])['most'] as num?)?.toInt() ?? 0;
      final strings = Strings.of(context);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (accounts.isEmpty)
            RowsCard(
              title: strings('legal.products.first.title'),
              note: strings('legal.products.first.note'),
              empty: strings('legal.products.first.noBooks'),
            ),
          for (final account in accounts)
            ..._cards(context, account, most: most, named: accounts.length > 1),
          // A year of sales is behind the order, so the server keeps it until something changes.
          if (mapOf(answer['meta'])['worked_out_at'] case final String at when accounts.isNotEmpty)
            ProseText(
              strings('legal.frame.workedOutAt', {
                'when': isolated(formatsOf(context).dateTime(at)),
              }),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        ],
      );
    },
  );

  /// What a file lacks, and what sells with no file at all: the second is neither lacking nor in
  /// order.
  List<Widget> _cards(
    BuildContext context,
    Json account, {
    required int most,
    required bool named,
  }) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final onFile = mapOf(account['on_file']);
    final head = [
      if (named)
        ProseText(
          strings('legal.products.first.ofAccount', {
            'account': isolated('${account['name']}'),
            'companies': together(strings, [
              for (final company in listOf(account['companies'])) isolated('$company'),
            ]),
          }),
          style: Theme.of(context).textTheme.labelLarge,
        ),
    ];

    return [
      RowsCard(
        title: strings('legal.products.first.title'),
        note: '${strings('legal.products.first.note')} ${orderOf(strings, account)}',
        action: widget.entity == null
            ? null
            : (
                strings('legal.products.title'),
                () => openAndReturn(
                  context,
                  LegalModule.products.screen(widget.auth, widget.filters),
                ),
              ),
        head: head,
        empty: strings(_view.isEmpty ? 'legal.products.first.openNone' : 'legal.view.nothing'),
        rows: _rows(context, account, onFile),
        foot: [
          ..._rest(context, onFile, most),
          for (final note in whatItRestsOn(strings, formatsOf(context), account))
            ProseText(note, style: small),
        ],
      ),
      if (account['without_a_file'] != null)
        RowsCard(
          title: strings('legal.products.first.unopened'),
          note: strings('legal.products.first.unopenedNote'),
          head: head,
          empty: strings(
            _view.isEmpty ? 'legal.products.first.unopenedNone' : 'legal.view.nothing',
          ),
          rows: _rows(context, account, mapOf(account['without_a_file'])),
          foot: _rest(context, mapOf(account['without_a_file']), most),
        ),
    ];
  }

  List<Widget> _rows(BuildContext context, Json account, Json list) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);

    return [
      for (final row in rowsOf(list['rows']))
        RecordRow(
          title: isolated('${row['name']}'),
          lines: [row['reference'] == null ? null : isolated('${row['reference']}')],
          onTap: () => openAndReturn(
            context,
            ProductMarketsScreen(auth: widget.auth, filters: widget.filters, id: idOf(row['id'])),
          ),
          children: [
            for (final part in standsFor(strings, formats, row, account)) ...[
              if (part.company case final company?)
                ProseText(isolated(company), style: theme.textTheme.bodySmall),
              for (final line in part.lines) ProseText(line, style: theme.textTheme.bodyMedium),
            ],
            for (final lack in rowsOf(row['lacks'])) _Lack(lack),
          ],
        ),
    ];
  }

  /// The way to the rest, or how much of it is shown where there is more than the server gives.
  List<Widget> _rest(BuildContext context, Json list, int most) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final shown = rowsOf(list['rows']).length;
    final total = (list['total'] as num?)?.toInt() ?? shown;

    return [
      if (shown < total)
        shown < most
            ? FootButton(strings('app.more'), () => _more(most))
            : ProseText(
                strings('legal.products.first.most', {
                  'n': formats.count(shown),
                  'total': formats.count(total),
                }),
                style: Theme.of(context).textTheme.bodySmall,
              ),
    ];
  }
}

/// One paper a market file lacks: where, which, and how it stands.
class _Lack extends StatelessWidget {
  const _Lack(this.lack);

  final Json lack;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final (state, signal) = lackState(strings, lack);

    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          FigureRow(
            start: ProseText(
              strings('legal.products.inMarket', {
                'market': named(soldTo(strings, lack['market'])),
                'state': lackedPaper(strings, lack),
              }),
              style: theme.textTheme.bodyMedium,
            ),
            end: StateChip(state, signal),
          ),
          if (lack['expires_on'] case final on?)
            ProseText(
              strings('legal.products.first.until', {'on': formatsOf(context).date('$on')}),
              style: theme.textTheme.bodySmall,
            ),
          if (titleOf(strings, lack['rule'] == null ? null : mapOf(lack['rule'])) case final rule?)
            ProseText(isolated(rule), style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }
}
