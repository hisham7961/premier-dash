/// The products whose missing registration or licence matters first, and why each stands where it
/// does.
///
/// The order is the server's, from what the books sell and have to buy. A reader who may not see that
/// gets the list in its plain order, and which permission it takes. Two Odoo accounts are two lists:
/// a place among the sales of both would be a figure of neither.
library;

import 'dart:math' as math;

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
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'product_markets_screen.dart';
import 'product_pieces.dart' show newsOfSignal;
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
          if (accounts.isEmpty) _nothing(context, strings('legal.products.first.noBooks')),
          for (final account in accounts)
            ..._ofAccount(
              context,
              account,
              most: most,
              named: accounts.length > 1,
              // A year of sales is behind the order, so the server keeps it until something changes.
              workedOut: account == accounts.last
                  ? switch (mapOf(answer['meta'])['worked_out_at']) {
                      final String at => strings('legal.frame.workedOutAt', {
                        'when': isolated(formatsOf(context).dateTime(at)),
                      }),
                      _ => null,
                    }
                  : null,
            ),
        ],
      );
    },
  );

  Widget _nothing(
    BuildContext context,
    String words, {
    String? whose,
    List<String> restsOn = const [],
  }) => RowPanel(
    title: Strings.of(context)('legal.products.first.title'),
    about: whose,
    foot: restsOn.isEmpty
        ? _toAll(context)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [SmallWords(restsOn), ?_toAll(context)],
          ),
    children: [
      Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: ProseText(words, style: context.type.bodyMedium),
      ),
    ],
  );

  /// From the page of one company to every product.
  Widget? _toAll(BuildContext context) => widget.entity == null
      ? null
      : LeadsOn(
          Strings.of(context)('legal.products.title'),
          () => openAndReturn(context, LegalModule.products.screen(widget.auth, widget.filters)),
        );

  /// What a file lacks, and what sells with no file at all: the second is neither lacking nor in
  /// order. The bars of both are on one scale, so that a reader sees which of the two weighs more.
  List<Widget> _ofAccount(
    BuildContext context,
    Json account, {
    required int most,
    required bool named,
    required String? workedOut,
  }) {
    final strings = Strings.of(context);
    final onFile = mapOf(account['on_file']);
    final without = mapOrNull(account['without_a_file']);
    final rows = rowsOf(onFile['rows']);
    final whose = named
        ? strings('legal.products.first.ofAccount', {
            'account': isolated('${account['name']}'),
            'companies': together(strings, [
              for (final company in listOf(account['companies'])) isolated('$company'),
            ]),
          })
        : null;
    final scale = [
      0.01,
      for (final row in [...rows, ...rowsOf(without?['rows'])]) ?_share(row),
    ].reduce(math.max);
    // A rule that asks for several of them, and is the only one, is named once under them.
    final rules = [
      for (final row in rows)
        for (final lack in rowsOf(row['lacks'])) ?_ruleOf(strings, lack),
    ];
    final rule = rules.length > 1 && rules.toSet().length == 1 ? rules.first : null;
    final foot = [
      for (final note in whatItRestsOn(strings, formatsOf(context), account)) note,
      if (rule != null) '${strings('legal.law.rule')}: ${isolated(rule)}',
      ?workedOut,
    ];

    // One product alone needs no second piece: what the order rests on stands at its foot.
    final isAlone = rows.length == 1 && widget.entity == null;

    Widget rest(Cuts? grip) => Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: ProseText(foot.firstOrNull ?? '', style: context.type.bodyMedium),
            ),
            for (final row in rows.skip(1))
              _row(context, account, row, scale: scale, hidesRule: rule != null),
            ..._rest(context, onFile, most),
            SmallWords(foot.skip(1).toList()),
            ?_toAll(context),
          ],
        ),
      ),
    );

    // What sells with no file: on a tablet it takes the room under the shorter of the two that lead.
    final unopened = [
      if (without != null)
        RowPanel(
          title: strings('legal.products.first.unopened'),
          about: [?whose, strings('legal.products.first.unopenedNote')].join('\n'),
          foot: switch (_rest(context, without, most)) {
            [final way, ...] => way,
            _ => null,
          },
          children: [
            if (rowsOf(without['rows']).isEmpty)
              ProseText(
                strings(_view.isEmpty ? 'legal.products.first.unopenedNone' : 'legal.view.nothing'),
                style: context.type.bodyMedium,
              ),
            for (final row in rowsOf(without['rows'])) _row(context, account, row, scale: scale),
          ],
        ),
    ];

    return [
      if (rows.isEmpty)
        _nothing(
          context,
          strings(_view.isEmpty ? 'legal.products.first.openNone' : 'legal.view.nothing'),
          whose: whose,
          restsOn: foot,
        )
      else
        ...gripped(
          context,
          above: (grip) => _first(
            context,
            account,
            rows.first,
            grip,
            whose: whose,
            hidesRule: rule != null,
            restsOn: isAlone ? foot : const [],
          ),
          below: isAlone ? null : rest,
          beneath: unopened,
        ),
      if (rows.isEmpty) ...unopened,
    ];
  }

  static double? _share(Json row) => double.tryParse('${mapOf(row['sales'])['share']}');

  void _open(BuildContext context, Json row) => openAndReturn(
    context,
    ProductMarketsScreen(auth: widget.auth, filters: widget.filters, id: idOf(row['id'])),
  );

  /// Its number and why it stands where it does: each reason on a line, a company's under its name.
  List<String> _known(BuildContext context, Json account, Json row) {
    final strings = Strings.of(context);
    final parts = standsFor(strings, formatsOf(context), row, account);
    final number = row['reference'] == null ? null : isolated('${row['reference']}');

    return [
      ?number,
      for (final part in parts) ...[
        if (part.company case final company?) isolated(company),
        ...part.lines,
      ],
    ];
  }

  /// The product that comes first: its name, why it does, and each market that still asks for a paper.
  Widget _first(
    BuildContext context,
    Json account,
    Json row,
    Cuts? grip, {
    required String? whose,
    required bool hidesRule,
    required List<String> restsOn,
  }) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.products.first.title'),
      about: [?whose, orderOf(strings, account)].join('\n'),
      block: (hues) => hues.amber,
      grip: grip,
      onOpen: (_) => _open(context, row),
      openSays: isolated('${row['name']}'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            NameText(isolated('${row['name']}'), style: context.type.headlineSmall),
            SmallWords(_known(context, account, row)),
            _Lacks(rowsOf(row['lacks']), hidesRule: hidesRule),
            AboveGrip(grip, child: SmallWords([strings('legal.products.first.note'), ...restsOn])),
          ],
        ),
      ),
    );
  }

  /// One after it: its name, its share of what is sold as a bar, and what is missing where.
  Widget _row(
    BuildContext context,
    Json account,
    Json row, {
    required double scale,
    bool hidesRule = false,
  }) {
    final lacks = rowsOf(row['lacks']);
    final share = _share(row);

    return EntryRow(
      name: isolated('${row['name']}'),
      about: _known(context, account, row).join('\n').ifAny,
      goesOn: true,
      onTap: () => _open(context, row),
      beneath: lacks.isEmpty && share == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (share != null)
                  InHue(
                    (hues) => hues.amber,
                    child: Bullet(value: share, of: scale, high: 8),
                  ),
                if (lacks.isNotEmpty) _Lacks(lacks, hidesRule: hidesRule),
              ],
            ),
    );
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
            ? Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(strings('app.more'), onPressed: () => _more(most)),
              )
            : SmallWords([
                strings('legal.products.first.most', {
                  'n': formats.count(shown),
                  'total': formats.count(total),
                }),
              ]),
    ];
  }
}

String? _ruleOf(Strings strings, Json lack) =>
    titleOf(strings, lack['rule'] == null ? null : mapOf(lack['rule']));

/// The papers a product lacks. Markets in which the same one stands the same way share a line.
class _Lacks extends StatelessWidget {
  const _Lacks(this.lacks, {required this.hidesRule});

  final List<Json> lacks;

  /// The rule is one for the whole list, and named under it.
  final bool hidesRule;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final alike = <(String, String, Signal, String?, String?), List<String>>{};
    for (final lack in lacks) {
      final (state, signal) = lackState(strings, lack);
      final until = lack['expires_on'] as String?;
      final rule = hidesRule ? null : _ruleOf(strings, lack);
      (alike[(lackedPaper(strings, lack), state, signal, until, rule)] ??= []).add(
        named(soldTo(strings, lack['market'])),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final MapEntry(key: (paper, state, signal, until, rule), value: places)
            in alike.entries)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FigureRow(
                start: ProseText(
                  strings('legal.products.inMarket', {
                    'market': together(strings, places),
                    'state': paper,
                  }),
                  style: context.type.bodyMedium,
                ),
                end: NewsMark(state, news: newsOfSignal(signal)),
              ),
              SmallWords([
                if (until != null)
                  strings('legal.products.first.until', {'on': formatsOf(context).date(until)}),
                if (rule != null) isolated(rule),
              ]),
            ],
          ),
      ],
    );
  }
}
