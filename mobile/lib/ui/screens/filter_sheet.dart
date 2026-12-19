/// Period, companies, currency and tax basis — the four controls every analytics screen shares.
///
/// One sheet rather than a control bar on each screen: on a phone the figures deserve the
/// width, and a filter that is set once should stay set as the owner moves between screens.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart' show isolated;

class FilterButton extends StatelessWidget {
  const FilterButton({super.key, required this.filters});

  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListenableBuilder(
      listenable: filters,
      builder: (context, _) {
        final period = Text(
          strings('range.${filters.preset}'),
          style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, height: 1.15),
        );

        /*
         * Whose figures these are — V3 §7's "display company and source connection labels
         * wherever ambiguity is possible", on the one control that is in every app bar.
         *
         * Only for a reader who holds companies in more than one connected Odoo account, and
         * only where the selection sits inside one of them; `activeAccountName` is null
         * otherwise, and the button is then the single line it has always been. So nothing
         * changes for the common case of one account.
         */
        final account = filters.activeAccountName;

        return TextButton.icon(
          onPressed: () => showFilterSheet(context, filters),
          icon: const Icon(Icons.tune_rounded, size: 18),
          label: account == null
              ? period
              : ConstrainedBox(
                  // An account name can be long and the period is the button's first duty, so
                  // the name is what gives way.
                  constraints: const BoxConstraints(maxWidth: 124),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      period,
                      Text(
                        // A name typed in either script keeps its own direction inside a bar
                        // laid out in the other, without dragging the line's alignment with it.
                        isolated(account),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w500,
                          height: 1.1,
                          color: PremierColors.of(context).muted,
                        ),
                      ),
                    ],
                  ),
                ),
        );
      },
    );
  }
}

Future<void> showFilterSheet(BuildContext context, FiltersController filters) =>
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => _FilterSheet(filters: filters),
    );

class _FilterSheet extends StatefulWidget {
  const _FilterSheet({required this.filters});

  final FiltersController filters;

  @override
  State<_FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<_FilterSheet> {
  late String _preset = widget.filters.preset;
  late final Set<int> _companies = {...widget.filters.companyIds};
  late String _taxBasis = widget.filters.taxBasis;

  /// The engine's four-valued tax presentation as it stood when the sheet opened.
  ///
  /// The control below has two positions — excluding and including — and the model has four:
  /// the Reports Centre, Statistics and the Explorer all offer `tax_only` and `breakdown`
  /// as well. Writing the two-valued control back on every Apply projected four onto two, so
  /// a reader who had chosen a VAT breakdown and then changed nothing but the date lost it
  /// and the figures reverted to excluding-tax with nothing on screen to say so. This holds
  /// the presentation, and the control replaces it only when the reader moves the control.
  late String _tax = widget.filters.tax;

  late String? _currency = widget.filters.currency;
  DateTimeRange? _custom;

  /// One reader action, one question.
  ///
  /// This used to call four notifying setters in a row. Twenty-four widgets listen to the
  /// filter controller and the shell keeps four tabs mounted, so a single Apply fired
  /// seventeen requests and three of the four waves named a scope nobody had selected
  /// (FLT-004). `apply` moves all five fields and notifies once, or — when nothing moved —
  /// not at all.
  void _apply() {
    widget.filters.apply(
      preset: _preset,
      customStart: _custom?.start,
      customEnd: _custom?.end,
      companies: _companies,
      tax: _tax,
      currency: _currency,
    );
    Navigator.of(context).pop();
  }

  /// "Every company I may see", which is sent as no company filter at all.
  Widget _allCompanies(Strings strings) => FilterChip(
    label: Text(strings('filters.allCompanies')),
    selected: _companies.isEmpty,
    onSelected: (_) => setState(_companies.clear),
  );

  Widget _companyChip(Company company) => FilterChip(
    label: Text(company.displayName),
    selected: _companies.contains(company.id),
    onSelected: (_) => setState(() {
      _companies.contains(company.id) ? _companies.remove(company.id) : _companies.add(company.id);
    }),
  );

  /// Whether this account's heading is a control or only a label.
  ///
  /// "Select this account" means "select every company in it", and selecting more than one
  /// company is `reports.view_combined` (V3 §8), which the server enforces on every request —
  /// so an affordance that builds that selection for a reader who may not hold it is an
  /// affordance that only produces a refusal. An account holding a single company is not a
  /// combination, so its heading stays a control for everyone.
  bool _mayTakeWhole(CompanyAccount account) =>
      account.companies.length == 1 || widget.filters.canCombine;

  /// Exactly this account's companies — no more, and not added to what was already chosen.
  void _takeWhole(CompanyAccount account) {
    setState(() {
      _companies
        ..clear()
        ..addAll(account.companyIds);
    });
  }

  Future<void> _pickRange() async {
    final now = DateTime.now();
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(now.year - 5),
      lastDate: now,
      initialDateRange: _custom,
    );
    if (picked == null) return;
    setState(() {
      _custom = picked;
      _preset = 'custom';
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final filters = widget.filters;
    final currencies = {
      for (final company in filters.available)
        if (company.currency != null) company.currency!,
    }.toList()..sort();

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
          left: 20,
          right: 20,
          bottom: 20 + MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(strings('filters.title'), style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 16),

              Text(strings('filters.period'), style: Theme.of(context).textTheme.labelSmall),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final preset in FiltersController.presets)
                    ChoiceChip(
                      label: Text(strings('range.$preset')),
                      selected: _preset == preset,
                      onSelected: (_) => setState(() => _preset = preset),
                    ),
                  ActionChip(
                    avatar: const Icon(Icons.date_range_rounded, size: 16),
                    label: Text(
                      // The dates the reader has just chosen, in their own language and as
                      // one isolated run. Two bare ISO dates around an arrow had their ends
                      // swapped in an Arabic paragraph, so the control confirmed back
                      // something other than what was set.
                      _custom == null
                          ? strings('range.custom')
                          : formats.range(
                                  _custom!.start.toIso8601String(),
                                  _custom!.end.toIso8601String(),
                                ) ??
                                strings('range.custom'),
                    ),
                    onPressed: _pickRange,
                  ),
                ],
              ),

              /*
               * `available` is the reader's PERMITTED companies — the grant the session
               * payload carries, which the shell fills this with. It used to be filled from a
               * silent `GET /api/v1/companies`, which answers with the RESOLVED scope: a single
               * company for any reader without a stored multi-company choice. This gate was
               * therefore false for a default reader however many companies they held, and
               * took the whole company section with it — the chips, the account headings and
               * the select-all. A switcher has to offer what the reader may choose.
               */
              if (filters.available.length > 1) ...[
                const SizedBox(height: 18),
                Text(strings('filters.companies'), style: Theme.of(context).textTheme.labelSmall),
                const SizedBox(height: 8),

                /*
                 * One connected Odoo account is the common case, and a heading that is always
                 * the same word is noise — so with one account this is exactly the flat row of
                 * chips it has always been, "All companies" sharing it. The grouping appears
                 * only once there are two, which is also when the reader needs it: two accounts
                 * can hold companies whose names read as one.
                 */
                if (!filters.spansAccounts)
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      _allCompanies(strings),
                      for (final company in filters.available) _companyChip(company),
                    ],
                  )
                else ...[
                  _allCompanies(strings),
                  for (final account in filters.accounts) ...[
                    if (account.name != null) ...[
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              // A name typed in either script keeps its own direction inside a
                              // sheet laid out in the other, without dragging the line's
                              // alignment with it.
                              isolated(account.name!),
                              style: Theme.of(context).textTheme.labelSmall,
                            ),
                          ),
                          // Present only where it can produce a selection the reader may hold.
                          // Where it cannot, the account's name stays as a heading: the reader
                          // is still told which account these companies are in, which is the
                          // part of V3 §7 that was missing.
                          if (_mayTakeWhole(account))
                            TextButton(
                              onPressed: () => _takeWhole(account),
                              style: TextButton.styleFrom(
                                padding: const EdgeInsetsDirectional.symmetric(horizontal: 8),
                                minimumSize: const Size(0, 32),
                                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                              ),
                              child: Text(
                                strings('filters.selectConnection'),
                                style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                              ),
                            ),
                        ],
                      ),
                    ] else
                      const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [for (final company in account.companies) _companyChip(company)],
                    ),
                  ],
                ],
              ],

              const SizedBox(height: 18),
              Text(strings('filters.taxBasis'), style: Theme.of(context).textTheme.labelSmall),
              const SizedBox(height: 8),
              SegmentedButton<String>(
                segments: [
                  ButtonSegment(
                    value: 'excluding_tax',
                    label: Text(strings('filters.excludingTax')),
                  ),
                  ButtonSegment(
                    value: 'including_tax',
                    label: Text(strings('filters.includingTax')),
                  ),
                ],
                selected: {_taxBasis},
                onSelectionChanged: (value) => setState(() {
                  _taxBasis = value.first;
                  // The reader moved the two-valued control, so the four-valued presentation
                  // follows it — the same rule `setTax` applies in the other direction.
                  _tax = _taxBasis == 'including_tax' ? 'including' : 'excluding';
                }),
              ),

              if (currencies.length > 1) ...[
                const SizedBox(height: 18),
                Text(strings('filters.currency'), style: Theme.of(context).textTheme.labelSmall),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: [
                    // No override is a choice, and it needs a chip of its own. Without one the
                    // row showed nothing selected in the normal case, and a reader who had
                    // picked a currency could only get back by tapping that chip a second
                    // time, which nothing on the screen suggests.
                    ChoiceChip(
                      label: Text(strings('filters.currencyDefault')),
                      selected: _currency == null,
                      onSelected: (_) => setState(() => _currency = null),
                    ),
                    for (final code in currencies)
                      ChoiceChip(
                        label: Text(code),
                        selected: _currency == code,
                        onSelected: (_) => setState(() => _currency = code),
                      ),
                  ],
                ),
              ],

              const SizedBox(height: 22),
              FilledButton(
                onPressed: _apply,
                style: FilledButton.styleFrom(backgroundColor: PremierColors.of(context).brand),
                child: Text(strings('filters.apply')),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
