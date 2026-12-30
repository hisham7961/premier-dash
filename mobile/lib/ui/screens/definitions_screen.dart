/// How figures are calculated — طريقة احتساب الأرقام.
///
/// An executive dashboard that cannot explain its own numbers is a dashboard nobody should
/// act on, and that holds on a phone as much as at a desk. Every figure the app can show has
/// an entry here: where it is read from, how it is worked out, which date it is counted
/// against, what happens to the currency, when it cannot be produced at all, and what to
/// read with care.
///
/// The server filters the catalogue to what the caller may see, so the explanations never
/// describe a figure this reader's role hides. The phone does no filtering of its own — it
/// would be a second opinion on the same permission, and the wrong one.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/definitions.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart' show ScreenTitle;
import '../widgets/states.dart';

class DefinitionsScreen extends StatefulWidget {
  const DefinitionsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<DefinitionsScreen> createState() => _DefinitionsScreenState();
}

class _DefinitionsScreenState extends State<DefinitionsScreen> {
  final _view = GlobalKey<AsyncViewState<DefinitionsAnswer>>();
  final _search = TextEditingController();

  String _query = '';

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.overview,
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('definitions.title'))),
      body: AsyncView<DefinitionsAnswer>(
        key: _view,
        skeleton: const PageShape(),
        load: widget.auth.analytics.definitionCatalogue,
        builder: (context, answer, state) => _page(context, answer),
      ),
    ),
  );

  Widget _page(BuildContext context, DefinitionsAnswer answer) {
    final strings = Strings.of(context);
    final locale = strings.locale.languageCode;
    final matching = [
      for (final one in answer.definitions)
        if (one.matches(_query)) one,
    ];

    return PageBody(
      hasSides: true,
      // Where the figures come from is to be known and is no answer: one line under the search, which opens.
      cautions: [
        Caution(
          title: strings('list.figuresTitle'),
          body: strings('definitions.intro'),
          points: [?answer.noteIn(locale)],
          news: News.calm,
          sign: Signs.info,
        ),
      ],
      pieces: [
        Sides([
          // The reader came for one figure: the way to find it leads.
          Aside(
            Tile(
              rank: Rank.lead,
              title: strings.plural('definitions.count', matching.length, {
                'n': '${matching.length}',
              }),
              child: Builder(
                builder: (context) => FindField(
                  says: strings('app.search'),
                  controller: _search,
                  ground: Ground.raised(context),
                  // The catalogue arrives whole in one answer, so it is narrowed as the reader types.
                  onChanged: (value) => setState(() => _query = value),
                ),
              ),
            ),
          ),
          if (matching.isEmpty)
            Tile(
              child: Blank(
                title: strings('definitions.noMatch'),
                body: _query.isEmpty ? null : strings('definitions.noMatchBody'),
                sign: Signs.search,
              ),
            )
          else
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final matter in _Matter.values)
                  if ([
                        for (final one in matching)
                          if (_Matter.of(one.key) == matter) one,
                      ]
                      case final within when within.isNotEmpty)
                    Tile(
                      title: matter.words == null ? null : strings(matter.words!),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [for (final one in within) _entry(one, locale)],
                      ),
                    ),
              ],
            ),
        ]),
      ],
    );
  }

  Widget _entry(KpiDefinition one, String locale) => FoldRow(
    key: ValueKey(one.key),
    name: one.titleIn(locale),
    within: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // The same body the hint sheet shows beside the figure itself, so the index and the sheet
        // cannot explain one figure in two ways.
        MetricDefinitionBody(definition: one, locale: locale),
        // What an export's column or an answer of the interface calls it.
        Text(
          one.key,
          textDirection: TextDirection.ltr,
          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
        ),
      ],
    ),
  );
}

/// What a figure is about, in the words of the centre that shows it. One the app does not know stands
/// at the end without a name over it, and is never left out.
enum _Matter {
  sales('nav.sales', {
    'confirmed_orders',
    'order_count',
    'average_order_value',
    'net_invoiced_sales',
    'credit_notes',
  }),
  customers('nav.customers', {'active_customers', 'new_vs_returning'}),
  finance('nav.finance', {
    'ledger_revenue',
    'cost_of_sales',
    'gross_profit',
    'gross_margin_percent',
    'operating_expenses',
    'unclassified_expenses',
    'operating_profit',
    'net_profit',
  }),
  position('dashboard.position', {
    'collections',
    'receivables',
    'receivables_ageing',
    'payables',
    'cash_position',
  }),
  stock('nav.stock', {'stock_value', 'estimated_stock_value'}),
  others(null, {});

  const _Matter(this.words, this.keys);

  final String? words;
  final Set<String> keys;

  static _Matter of(String key) =>
      values.firstWhere((one) => one.keys.contains(key), orElse: () => others);
}
