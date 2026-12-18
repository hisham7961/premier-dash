/// Period, companies, currency and tax basis — the four controls every analytics screen shares.
///
/// One sheet rather than a control bar on each screen: on a phone the figures deserve the
/// width, and a filter that is set once should stay set as the owner moves between screens.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';

class FilterButton extends StatelessWidget {
  const FilterButton({super.key, required this.filters});

  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListenableBuilder(
      listenable: filters,
      builder: (context, _) => TextButton.icon(
        onPressed: () => showFilterSheet(context, filters),
        icon: const Icon(Icons.tune_rounded, size: 18),
        label: Text(
          strings('range.${filters.preset}'),
          style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
        ),
      ),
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
  late String? _currency = widget.filters.currency;
  DateTimeRange? _custom;

  void _apply() {
    final filters = widget.filters;
    if (_preset == 'custom' && _custom != null) {
      filters.setCustom(_custom!.start, _custom!.end);
    } else {
      filters.setPreset(_preset);
    }
    filters.setCompanies(_companies);
    filters.setTaxBasis(_taxBasis);
    filters.setCurrency(_currency);
    Navigator.of(context).pop();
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
                      _custom == null
                          ? strings('range.custom')
                          : '${_custom!.start.toIso8601String().substring(0, 10)} → '
                                '${_custom!.end.toIso8601String().substring(0, 10)}',
                    ),
                    onPressed: _pickRange,
                  ),
                ],
              ),

              if (filters.available.length > 1) ...[
                const SizedBox(height: 18),
                Text(strings('filters.companies'), style: Theme.of(context).textTheme.labelSmall),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    FilterChip(
                      label: Text(strings('filters.allCompanies')),
                      selected: _companies.isEmpty,
                      onSelected: (_) => setState(_companies.clear),
                    ),
                    for (final company in filters.available)
                      FilterChip(
                        label: Text(company.displayName),
                        selected: _companies.contains(company.id),
                        onSelected: (_) => setState(() {
                          _companies.contains(company.id)
                              ? _companies.remove(company.id)
                              : _companies.add(company.id);
                        }),
                      ),
                  ],
                ),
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
                onSelectionChanged: (value) => setState(() => _taxBasis = value.first),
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
