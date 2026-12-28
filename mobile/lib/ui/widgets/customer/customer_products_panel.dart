/// What one customer buys, on their own screen — note ٣'s third request.
///
/// The owner's own words: "بدي تضيفلي خيار المنتجات، يعني لنعرف شو المنتجات اللي بسحبها أو مهتم
/// فيها — يعني إضافة: المنتجات، كل المنتجات اللي بياخذها بفواتيره." The three document cards above
/// this one list invoices, orders and receipts; this one lists the goods inside them, so "what
/// does this customer actually take" stops being a question answered by opening invoices one at a
/// time and keeping a tally by hand.
///
/// ## It is a disclosure, not a card that loads itself
///
/// A distributor's biggest customer has thousands of invoice lines behind this answer, and the
/// customer screen is one `ListView` with its children written out — so every child is built the
/// moment the screen opens, whether or not it is on the glass. A panel that fetched on build
/// would run the whole aggregation for a reader who opened the customer to read a phone number.
/// So the request is made on the first tap and the answer is then kept: `maintainState` holds the
/// subtree while the card is shut, so looking at an invoice and coming back does not fetch again.
/// That is the same lazy-on-first-use behaviour `CustomerDetailPage.vue` gives the web's fourth
/// tab, and the same number of taps: one.
///
/// ## Which invoices, and why the control exists
///
/// The default is every invoice on file rather than the range in the filter sheet, because "every
/// product he takes" is a fact about the customer and not about the month the screen happens to
/// be filtered to — the same choice the segmentation view already makes on the customer list. The
/// owner has an open question on it, so the control is here and the note under it names whichever
/// is being read, taken from the server's own `meta.basis` and never from the value this panel
/// asked for: a list that silently followed, or silently ignored, the period above it would be
/// read as the other one half the time.
///
/// ## It formats and never calculates
///
/// Every figure arrives computed. The money is exact decimal with the server's own precision per
/// figure, the share is a percentage the server worked out to four places, and the quantity is in
/// a unit the server decided is honest. Nothing here multiplies, divides or sums anything, and
/// nothing here turns a refusal into a zero: a value with no exchange rate on file prints the
/// reason it has no figure, a quantity that mixes units that do not convert names those units,
/// and there is no total quantity at all — a customer who takes dressings by the box and powder
/// by the kilogram has no combined count, and the only figure a "total units" line could hold is
/// one that is not true.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/customer_products.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../company_chip.dart';
import '../metrics.dart';
import '../primitives.dart';
import '../reading.dart';
import '../states.dart';

class CustomerProductsPanel extends StatefulWidget {
  const CustomerProductsPanel({
    super.key,
    required this.auth,
    required this.filters,
    required this.customerId,
  });

  final AuthController auth;

  /// The period, currency and tax basis the rest of the screen is read under, and the grant the
  /// company labels are resolved against.
  final FiltersController filters;

  /// The commercial identity, `"<connectionId>:<odooId>"` — not a number. See `CustomerRow.id`.
  final String customerId;

  @override
  State<CustomerProductsPanel> createState() => _CustomerProductsPanelState();
}

class _CustomerProductsPanelState extends State<CustomerProductsPanel>
    with FollowsReading<CustomerProductsPanel> {
  /// Whether the reader has ever opened the card. The request is made on the first tap and the
  /// subtree is kept afterwards; see the note at the top of this file.
  bool _opened = false;

  String _basis = 'all_time';

  Loadable<CustomerProducts> _result = Loadable<CustomerProducts>();

  /// Which question is current. Bumped by every load; an answer carrying anything older is
  /// dropped — the same guard `AsyncView` keeps, and for the same reason: changing the basis and
  /// changing the period both fire a request, and whichever finished last would otherwise be
  /// committed under the label of the other.
  int _generation = 0;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_filtersChanged);
    // §15: a business that calls these Items or Services reads its own word in the heading. The
    // shell fetches the profile, and this redraws the heading if the answer lands while the
    // customer is open. It does not re-fetch anything — only the word around the list changed.
    widget.auth.terminology.addListener(_redraw);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_filtersChanged);
    widget.auth.terminology.removeListener(_redraw);
    super.dispose();
  }

  void _redraw() {
    if (mounted) setState(() {});
  }

  /// The period moved, which matters to this panel only while it is on the period basis — but the
  /// request is remade either way once the card has been opened. The alternative is remembering,
  /// per basis, whether the answer in hand was fetched under the current range, which is state to
  /// get wrong for the sake of one query the server answers off the same aggregate.
  void _filtersChanged() {
    if (_opened) _load();
  }

  @override
  Future<void> refresh() => _load();

  @override
  void forgetAnswer() {
    _generation++;
    _result = Loadable<CustomerProducts>();
  }

  Future<void> _load() async {
    final generation = ++_generation;
    final another = asksAnother();
    setState(() => _result = (another ? Loadable<CustomerProducts>() : _result).loading());

    try {
      final answer = await widget.auth.records.customerProducts(widget.customerId, {
        ...widget.filters.query,
        'basis': _basis,
      });
      if (!mounted || generation != _generation) return;
      setState(() => _result = _result.ready(answer));
    } on ApiException catch (cause) {
      if (!mounted || generation != _generation) return;
      setState(() => _result = _result.failed(cause));
    } catch (cause) {
      if (!mounted || generation != _generation) return;
      setState(
        () =>
            _result = _result.failed(ApiException(status: 500, code: 'client', message: '$cause')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: SectionCard(
        // No title of its own: the disclosure below is this card's heading, so the word is not
        // printed twice with a chevron between the two copies.
        padding: const EdgeInsets.fromLTRB(16, 2, 16, 2),
        child: ExpansionTile(
          tilePadding: EdgeInsets.zero,
          childrenPadding: const EdgeInsets.only(bottom: 10),
          // Keeps the answer while the card is shut. Without it the subtree is discarded on every
          // collapse and the aggregation runs again on the next tap.
          maintainState: true,
          title: Text(
            // The catalogue's own plural through the registry, not a label of this panel's own:
            // a business that renames products renames them here too, in one place.
            widget.auth.terminology.term(
              'products',
              strings('products.title'),
              arabic: strings.isArabic,
            ),
            style: theme.textTheme.titleMedium,
          ),
          subtitle: Text(
            strings('customers.products.intro'),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
          onExpansionChanged: (open) {
            if (!open || _opened) return;
            setState(() => _opened = true);
            _load();
          },
          children: [if (_opened) _body(context)],
        ),
      ),
    );
  }

  Widget _body(BuildContext context) {
    final strings = Strings.of(context);
    final result = _result;
    final answer = result.value;

    if (answer == null) {
      // Nothing to show yet, or nothing to show at all. A skeleton the shape of the rows that are
      // coming, and otherwise the reason — `StateBlock` and not a blank, because an empty card
      // under a heading reading "Products" says this customer buys nothing.
      return result.isLoading || result.state == LoadState.idle
          ? const PanelSkeleton(rows: 3, panel: false, scrollable: false)
          : StateBlock(state: result.state, onRetry: _load);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // Figures that are real and are the previous question's. Drawn above them and never
        // instead of them, which is the rule `AsyncView` applies on every screen that fetches.
        if (result.isStale) ...[
          StaleNotice(state: result.notRefreshed!, onRetry: result.isLoading ? null : _load),
          const SizedBox(height: 10),
        ],
        _basisControl(context),
        const SizedBox(height: 10),
        ..._notes(context, answer),
        const SizedBox(height: 6),
        if (answer.rows.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Text(
              // The refusal, where there was one, rather than "no products". The two are
              // different statements and the server distinguishes them: a null reason means this
              // customer's invoices genuinely name no product.
              answer.isRefused ? _refusal(context, answer) : strings('customers.products.empty'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          )
        else ...[
          for (final row in answer.rows)
            _ProductRow(row: row, answer: answer, filters: widget.filters),
          const Divider(height: 18),
          FigureRow(
            start: Text(
              strings('customers.products.total'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
            // Unavailable the moment one product's value is, and labelled as such: a total
            // missing one product reads as a smaller spend than the customer actually made.
            end: MetricText(answer.total, strong: true),
          ),
        ],
      ],
    );
  }

  /// Which invoices the list is about. Two choices and a label, as a row of chips — the control
  /// the customer list uses for its own two views, so the gesture is the one already learned.
  Widget _basisControl(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          strings('customers.products.basisLabel'),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
        const SizedBox(height: 6),
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [
            for (final option in const ['all_time', 'period'])
              ChoiceChip(
                label: Text(
                  strings(
                    option == 'period'
                        ? 'customers.products.basisPeriod'
                        : 'customers.products.basisAllTime',
                  ),
                ),
                selected: option == _basis,
                onSelected: (_) {
                  if (option == _basis) return;
                  setState(() => _basis = option);
                  _load();
                },
              ),
          ],
        ),
      ],
    );
  }

  /// The sentences under the control: which invoices are being read, what they are read from, and
  /// on which tax basis — then whatever this particular answer has to admit about itself.
  ///
  /// Assembled rather than one sentence per combination, because the parts are independently true:
  /// the basis is the reader's choice and the tax basis is the filter sheet's, and a reader who
  /// changes one should see one clause change.
  List<Widget> _notes(BuildContext context, CustomerProducts answer) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final style = Theme.of(context).textTheme.bodySmall
        ?.copyWith(color: colors.muted, fontSize: TypeStep.zero, height: 1.45);

    String figure(int value) {
      final grouped = formats.count(value);
      return strings.isArabic ? isolated(grouped) : grouped;
    }

    final notes = <String>[
      strings(
        answer.basis == 'period'
            ? 'customers.products.notePeriod'
            : 'customers.products.noteAllTime',
      ),
      strings('customers.products.sourceNote'),
      strings(
        answer.taxBasis == 'including_tax'
            ? 'customers.products.taxIncluded'
            : 'customers.products.taxExcluded',
      ),
      // Lines no product accounts for. Said out loud rather than folded into a product or
      // dropped, so a reader comparing this list against an invoice total can see what is
      // missing from it.
      if (answer.linesWithoutProduct > 0)
        strings('customers.products.withoutProduct', {'count': figure(answer.linesWithoutProduct)}),
      // "The top 100 of 340", only where the list was actually cut.
      if (answer.isTruncated)
        strings('customers.products.showing', {
          'shown': figure(answer.shown),
          'products': figure(answer.products!),
        }),
    ];

    return [
      for (final note in notes)
        Padding(
          padding: const EdgeInsets.only(bottom: 4),
          child: Text(note, style: style),
        ),
      // The refusal sentence, where an answer with rows still carries one. Drawn in the tone that
      // says something did not go as asked; the sentence carries the whole meaning on its own, so
      // a reader who cannot see the colour loses nothing.
      if (answer.isRefused && answer.rows.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(bottom: 4),
          child: Text(_refusal(context, answer), style: style?.copyWith(color: colors.warning)),
        ),
    ];
  }

  /// Why there are no products, in the reader's own language.
  ///
  /// `result_too_large` gets its own sentence because it names the ceiling and says what to do
  /// about it. Every other code the server can answer with — a reader with no company in scope,
  /// a permission the aggregate re-checks — falls back to the dictionary of refusal sentences
  /// every metric on this handset already shares, rather than to a code on screen.
  String _refusal(BuildContext context, CustomerProducts answer) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    if (answer.unavailableReason == 'result_too_large' && answer.ceiling != null) {
      final ceiling = formats.count(answer.ceiling!);
      return strings('customers.products.tooLarge', {
        'ceiling': strings.isArabic ? isolated(ceiling) : ceiling,
      });
    }

    return strings.or('metric.reason.${answer.unavailableReason}', strings('metric.unavailable'));
  }
}

/// One product: what it is, what it came to, and how much of it they took.
///
/// Three lines rather than a table. A phone has no room for six columns, and the one figure a
/// reader of this list is looking for — what this product is worth to the business — belongs
/// beside the name rather than four columns away from it.
class _ProductRow extends StatelessWidget {
  const _ProductRow({required this.row, required this.answer, required this.filters});

  final CustomerProductLine row;

  /// The answer this row came in, for the reporting currency's precision. Read per figure from
  /// the row first and from the answer behind it, never from a literal.
  final CustomerProducts answer;

  /// The reader's grant, for the company labels. See [companyChipsVisible].
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    // Note 6's label, and the one rule that decides whether it is drawn at all. A customer who
    // buys the same dressing from two of the owner's companies gets both chips, because the
    // server says which companies billed it and the row labels itself with all of them rather
    // than claiming one.
    final chips = companyChipsVisible(filters.available, filters.companyIds)
        ? [
            for (final id in row.companyIds)
              CompanyChip(
                companyId: id,
                companies: filters.available,
                dense: true,
                // Read out as part of the row. The word "company" before every name in a list of
                // forty is what makes a screen reader unusable on one.
                labelled: false,
              ),
          ]
        : const <Widget>[];

    final facts = <String>[
      ?_quantityText(strings, row),
      if (row.sharePercent != null)
        strings('customers.products.shareValue', {
          'share': _percentText(strings, formats, row.sharePercent!),
        }),
      if (row.lastInvoiceDate != null)
        strings('customers.products.lastTakenOn', {
          // Isolated in Arabic, never forced left to right: a localised date carries an Arabic
          // month name, and `Formats` says in as many words what forcing the run does to it.
          'date': _isolate(strings, formats.date(row.lastInvoiceDate)),
        }),
    ];

    // Why this product has no figure, rather than a figure of nothing. The same dictionary of
    // refusal sentences every metric on this handset reads, so "no exchange rate on file for
    // this period" says the same thing here as it does on a tile.
    final refusal = row.value.isAvailable
        ? null
        : row.value.reasonText(strings.isArabic, strings.or, strings('metric.unavailable'));

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  // A Latin product name inside an Arabic card otherwise has its trailing
                  // punctuation moved to the other end: "Sterile Gauze 10cm." reads as
                  // ".Sterile Gauze 10cm". The direction is taken from the name itself.
                  row.name,
                  textDirection: directionOf(row.name),
                  style: theme.textTheme.titleSmall,
                ),
              ),
              const SizedBox(width: 10),
              if (row.value.isAvailable)
                MoneyText(
                  row.value.raw,
                  currency: row.value.currency ?? answer.currency,
                  // The server's precision for this figure, with the answer's reporting currency
                  // behind it. Never a literal: a Kuwaiti dinar has three places and a dirham two.
                  decimals: moneyDecimals([row.value.decimals, answer.currencyDecimals]),
                  style: theme.textTheme.bodyLarge?.copyWith(
                    fontSize: TypeStep.one,
                    fontWeight: FontWeight.w500,
                  ),
                )
              else
                Text(
                  strings('metric.unavailable'),
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: colors.muted,
                    fontSize: TypeStep.zero,
                  ),
                ),
            ],
          ),
          if (row.sku != null || chips.isNotEmpty) ...[
            const SizedBox(height: 4),
            Wrap(
              spacing: 6,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (row.sku != null)
                  Text(
                    // A stock code is Latin whichever language the screen is in.
                    row.sku!,
                    textDirection: TextDirection.ltr,
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: colors.muted,
                      fontSize: TypeStep.zero,
                    ),
                  ),
                ...chips,
              ],
            ),
          ],
          if (facts.isNotEmpty) ...[
            const SizedBox(height: 3),
            FactsLine(
              facts,
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.muted,
                fontSize: TypeStep.zero,
              ),
            ),
          ],
          if (refusal != null) ...[
            const SizedBox(height: 3),
            Text(
              refusal,
              style: theme.textTheme.bodySmall?.copyWith(
                color: colors.subtle,
                fontSize: TypeStep.zero,
              ),
            ),
          ],
        ],
      ),
    );
  }

  /// How much of it they took, in a unit it is honestly in — or the units it refused to add.
  ///
  /// Built as one string rather than as a figure widget beside a unit widget: a `Row` is laid out
  /// in the direction of the screen, so two children reading "8 box" in English read "box 8" in
  /// Arabic. The digits are isolated in Arabic for the same reason the counted sentences are.
  ///
  /// Null where there is nothing to say, so the caller can leave the clause out entirely instead
  /// of joining an empty one into the line.
  static String? _quantityText(Strings strings, CustomerProductLine row) {
    if (!row.value.isAvailable && !row.quantity.isAvailable && row.units.isEmpty) return null;

    if (!row.quantity.isAvailable) {
      // Units that do not convert into one another, named. A sum of pieces and kilograms is a
      // fabricated figure with a plausible shape, and saying only "not available" would leave the
      // reader wondering what went wrong rather than knowing what the lines hold.
      //
      // Only for that refusal, though. This branch used to be decided by `row.units` alone, and
      // `units` survives into any later refusal — so a quantity refused because the mirror
      // records no kind of line printed "Units that do not convert: Units", a false statement
      // about a product billed in one unit. Every other reason comes from the same dictionary
      // of sentences the rest of the handset reads.
      if (row.quantity.reason == 'units_do_not_convert' && row.units.isNotEmpty) {
        return strings('customers.products.unitsMixed', {
          'units': row.units.join(strings.isArabic ? '، ' : ', '),
        });
      }

      return row.quantity.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
          strings('metric.unavailable');
    }

    final decimal = row.quantity.decimal;
    if (decimal == null) return null;

    // The server trims a quantity's trailing zeros, so eight boxes arrive as "8" and two and a
    // half kilograms as "2.5"; `displayDecimals` reads the figure's own places back off it rather
    // than printing a fixed two, which would put ".00" on every row of a catalogue sold by the
    // piece.
    final digits = const MoneyFormat().format(decimal, decimals: row.quantity.displayDecimals);
    final shown = _isolate(strings, digits);
    final unit = row.units.length == 1 ? row.units.first : null;
    final figure = switch (unit) {
      final unit? => '$shown $unit',
      null when row.quantity.meta['units_unknown'] == true =>
        '$shown (${strings('metric.unitUnknown')})',
      null => shown,
    };

    // An estimate is never printed bare — `Metric.isEstimate`'s own rule, which this panel was
    // not keeping. A mirror part-way through the full resynchronisation answers `estimated` for
    // a product whose rows are only partly classified, and that figure can be up to three times
    // the truth; printing it as a fact is the defect this work was opened for.
    if (!row.quantity.isEstimate) return figure;

    final basis = row.quantity.basisText(
      strings.isArabic,
      strings.or,
      strings('metric.estimateNote'),
    );

    return '$figure (${strings('metric.estimate')})'
        '${basis == null ? '' : ': $basis'}';
  }

  /// The share, as the server computed it: already a percentage, to four places, of which one is
  /// printed. Never a client multiplying a decimal string by a hundred.
  /// A share of the customer's spend, to one place.
  ///
  /// Through `Formats.decimal` and not `MoneyFormat`: a share is a percentage, and the one
  /// place it is written to is a property of a percentage rather than of a currency. Asking
  /// `MoneyFormat` for a literal precision is what the money-precision guard exists to
  /// catch, and it caught this — correctly, even though no money is involved, because the
  /// next person to read the line cannot tell that from the call.
  static String _percentText(Strings strings, Formats formats, String share) {
    final decimal = Decimal.tryParse(share);
    final digits = decimal == null ? share : formats.decimal(decimal, places: 1);

    return _isolate(strings, '$digits%');
  }

  /// A bare run of figures, pinned where the line around it runs right to left.
  ///
  /// Added in Arabic only, which is where the house rule puts it: a left-to-right run inside a
  /// left-to-right sentence needs no pinning, and two invisible code points in every English
  /// string would land in every assertion for no gain.
  static String _isolate(Strings strings, String text) => strings.isArabic ? isolated(text) : text;
}
