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
import '../widgets/company_chip.dart';
import '../widgets/primitives.dart' show UprightIcon, isolated;

/// Which of the sheet's sections the reader asked for.
///
/// The sheet has always opened at the top, which is the period — and that is how the company
/// switcher came to feel missing. It has been inside this sheet the whole time, below the
/// period chips, reachable only by a reader who went looking for the date range first. The
/// scope control passes [FilterSection.companies] and the sheet scrolls there.
enum FilterSection { period, companies }

/// The control that states which companies the figures cover, and changes them.
///
/// Note 1, in the owner's words: "show an option at the top for the data by company — I pick one
/// company or two or all. So there are no numbers where we do not know which company they are
/// coming from. … And of course the right to change which companies are shown from anywhere,
/// not only on the home page."
///
/// ## Where it is put, and why that is not where the web puts it
///
/// The web twin, `components/ScopePill.vue`, is placed once in `PageHeader.vue` and reaches all
/// thirty-eight reporting screens through it, stating the scope in words beside the date pill.
/// This app has no such shared header — every screen builds its own `Scaffold` and its own
/// `AppBar`, and the shell beneath them is an `IndexedStack` with a navigation bar and no bar of
/// its own, so a shell-level bar would be a second bar stacked above each screen's. What this
/// app does have is [FilterButton], already in the `actions` of twenty-one reporting screens
/// across eleven files, most of which belong to other hands. So the control rides with it: a
/// screen that can already change the period can now say and change the companies, with no edit
/// on those screens and no copy of the visibility rule in their widget trees. The two record
/// lists that carried no filter button at all — invoices and products — were given this control
/// directly, which is the same change the web made when it stopped gating its pill on
/// `showRange`.
///
/// ## Why [compact] exists, which the web needs no equivalent of
///
/// It was measured. A toolbar is a fixed 56 points high and as wide as the phone, and this
/// product's main screens already put three controls in it. At one and a half times the text
/// size — the configuration that once cut "Dashboard" down to "Dashbo…", see [ScreenTitle] —
/// the period control alone is 169 points wide and this one in full is 148, which with two icon
/// buttons overflows a 390-point bar by 23 points. The web header wraps onto a second line and
/// has no such ceiling.
///
/// So where the period is already present this states the scope as a count beside the glyph, and
/// says it in full in its tooltip and to a screen reader; where there is room it states it in
/// words, and in the company's own colour when the scope is a single company. What is NOT given
/// up is the naming: the companies behind the figures are named in full on every record row and,
/// on the home screen, under the headline figure — see `_scopeChips` in `dashboard_screen.dart`.
/// A count in a toolbar is a control; the names are on the screen below it.
///
/// It draws nothing for a reader with one company: they have nothing to choose between, and a
/// control with one option is not a control. [configuration] suppresses it on a screen that
/// configures rather than reports, as the web suppresses it under `/admin` — beside the heading
/// "Users", "All companies" asserts that the list below it is filtered by company, which it is
/// not.
class ScopePill extends StatelessWidget {
  const ScopePill({
    super.key,
    required this.filters,
    this.configuration = false,
    this.compact = false,
  });

  final FiltersController filters;

  /// True on a screen that configures rather than reports.
  final bool configuration;

  /// The narrow form, for a toolbar that already carries the period control. See the note above.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListenableBuilder(
      listenable: filters,
      builder: (context, _) {
        if (configuration || !companyScopeControlVisible(filters.available)) {
          return const SizedBox.shrink();
        }

        final scope = companyScope(filters.available, filters.companyIds);

        /*
         * Whether the single chosen company can actually be named.
         *
         * `CompanyChip` draws nothing for a company the grant does not hold — it has no honest
         * name or colour for one — and a control whose only content was that chip would then be
         * a glyph with no words in it. The server intersects the selection this app sends with
         * the reader's own grant, so the case is rare rather than impossible (a stored selection
         * is read back before the grant arrives), and the control falls back to counting, which
         * is true whatever the company turns out to be called.
         */
        final named =
            !compact &&
            scope.kind == CompanyScopeKind.one &&
            filters.available.any((company) => company.id == scope.id);

        final spoken = '${strings('scope.companiesShown')}: ${_spoken(strings, scope, named)}';

        return Tooltip(
          // The full statement, for the compact form where the words are a count — and harmless
          // where they are not, since it repeats what is on screen.
          message: spoken,
          child: TextButton.icon(
            onPressed: () => showFilterSheet(context, filters, section: FilterSection.companies),
            // Upright: the glyph depicts a building, and a mirrored building is a different
            // drawing rather than the same one read from the other side.
            icon: const UprightIcon(Icons.business_rounded, size: 18),
            style: TextButton.styleFrom(
              padding: EdgeInsetsDirectional.symmetric(horizontal: compact ? 6 : 8),
              visualDensity: const VisualDensity(horizontal: -2, vertical: -1),
            ),
            // No node of its own: the button is what has to say it.
            label: Semantics(
              label: spoken,
              child: ExcludeSemantics(
                child: ConstrainedBox(
                  // A ceiling rather than a width: the title still has to fit beside it. 150
                  // is what "2 companies" measures at one and a half times the text size, so
                  // the statement is never cut at the sizes this product's readers use; a long
                  // company name is cut, and spelled out in full inside the sheet this opens.
                  constraints: BoxConstraints(maxWidth: compact ? 36 : 150),
                  child: named
                      // One company is drawn as its own chip, so the colour the owner chose for
                      // it is carried by the control that names it as well as by the rows
                      // underneath. The chip is inside this widget's own semantics label, so it
                      // adds none of its own.
                      ? CompanyChip(
                          companyId: scope.id,
                          companies: filters.available,
                          dense: true,
                          labelled: false,
                        )
                      : Text(
                          compact ? _counted(strings, scope) : _written(strings, scope),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w600,
                            height: 1.15,
                          ),
                        ),
                ),
              ),
            ),
          ),
        );
      },
    );
  }

  /// "All companies" or a count. Not used for a single named company, which is its chip.
  static String _written(Strings strings, CompanyScope scope) => switch (scope.kind) {
    CompanyScopeKind.none => strings('filters.companies'),
    CompanyScopeKind.all => strings('filters.allCompanies'),
    _ => strings.plural('filters.nCompanies', scope.count),
  };

  /// How many companies the figures cover, as a bare grouped numeral.
  ///
  /// Grouped and isolated through `Formats`, not interpolated: a raw `int` in an Arabic line is
  /// how a number ends up at the wrong end of it.
  static String _counted(Strings strings, CompanyScope scope) => scope.kind == CompanyScopeKind.none
      ? ''
      : Formats(strings.locale.languageCode).count(scope.count);

  /// What a screen reader is told, and what the tooltip says — the company's name included
  /// wherever the control is about exactly one. The chip's own label is suppressed so that the
  /// word "company" is not said twice.
  String _spoken(Strings strings, CompanyScope scope, bool named) {
    if (scope.kind == CompanyScopeKind.one) {
      for (final company in filters.available) {
        if (company.id == scope.id) return company.displayName;
      }
    }

    return _written(strings, scope);
  }
}

class FilterButton extends StatelessWidget {
  const FilterButton({super.key, required this.filters, this.configuration = false});

  final FiltersController filters;

  /// Passed through to [ScopePill]: true on a screen that configures rather than reports.
  final bool configuration;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      // Compact, because the period beside it is already 169 points wide at one and a half
      // times the text size and the title still has to fit. See [ScopePill].
      ScopePill(filters: filters, configuration: configuration, compact: true),
      _PeriodButton(filters: filters),
    ],
  );
}

class _PeriodButton extends StatelessWidget {
  const _PeriodButton({required this.filters});

  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListenableBuilder(
      listenable: filters,
      builder: (context, _) {
        final period = Text(
          strings('range.${filters.preset}'),
          textWidthBasis: TextWidthBasis.longestLine,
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
              // A long one goes on two lines, so that the title beside it can still be read.
              ? FittedBox(
                  fit: BoxFit.scaleDown,
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 108),
                    child: period,
                  ),
                )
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

Future<void> showFilterSheet(
  BuildContext context,
  FiltersController filters, {
  FilterSection section = FilterSection.period,
}) => showModalBottomSheet<void>(
  context: context,
  isScrollControlled: true,
  showDragHandle: true,
  builder: (context) => _FilterSheet(filters: filters, section: section),
);

class _FilterSheet extends StatefulWidget {
  const _FilterSheet({required this.filters, this.section = FilterSection.period});

  final FiltersController filters;

  /// Which section the reader asked for. The sheet always *contains* all of them; this decides
  /// only where it is scrolled to when it opens.
  final FilterSection section;

  @override
  State<_FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<_FilterSheet> {
  /// The companies section, so the sheet can be opened on it.
  ///
  /// A key rather than a scroll offset: the period section above it is a `Wrap` of fifteen
  /// chips plus a custom-range chip, and its height depends on the language, the text size and
  /// how the chips happen to fall. Any offset computed here would be right on one phone.
  final _companiesSection = GlobalKey();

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

  @override
  void initState() {
    super.initState();
    if (widget.section == FilterSection.companies) {
      /*
       * Scrolled after the first frame, because the section has no position until it has been
       * laid out — and deliberately with a duration, so the reader sees the sheet move rather
       * than finding it already somewhere other than the top and wondering what they missed.
       *
       * `currentContext` is null when the section is not in the tree, which is the whole of a
       * one-company reader's case: the section is behind `available.length > 1`, and nothing
       * should be scrolled to. The scope control that sends readers here is behind the same
       * condition, so in practice this is only the belt to that brace.
       */
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final section = _companiesSection.currentContext;
        if (section == null || !mounted) return;
        Scrollable.ensureVisible(
          section,
          alignment: 0.06,
          duration: const Duration(milliseconds: 240),
          curve: Curves.easeOutCubic,
        );
      });
    }
  }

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

  bool get _everyCompany => _companies.length == widget.filters.available.length;

  void _choose(Set<int> companies) => setState(
    () => _companies
      ..clear()
      ..addAll(companies),
  );

  /// Every company there is, named one by one: a request that names none is answered for one.
  Widget _allCompanies(Strings strings) => FilterChip(
    label: Text(strings('filters.allCompanies')),
    selected: _everyCompany,
    onSelected: (_) => _choose({for (final company in widget.filters.available) company.id}),
  );

  Widget _companyChip(Company company) => FilterChip(
    label: Text(company.displayName),
    selected: !_everyCompany && _companies.contains(company.id),
    onSelected: (_) => _choose(
      companyTapped(
        {..._companies},
        company.id,
        available: widget.filters.available.length,
        canCombine: widget.filters.canCombine,
      ),
    ),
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
  void _takeWhole(CompanyAccount account) => _choose(account.companyIds);

  Future<void> _pickRange() async {
    final now = DateTime.now();
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(now.year - 5),
      lastDate: now,
      // A range to begin with: the days still to choose are named in letters too faint to read.
      initialDateRange:
          _custom ??
          DateTimeRange(start: DateTime(now.year, now.month), end: DateUtils.dateOnly(now)),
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
                // Keyed so that a reader sent here by the scope control lands on this heading
                // rather than at the top of the period chips above it. The key is on the
                // heading and not on the chips, so what scrolls into view is the word
                // "Companies" and then its controls, rather than controls with no heading.
                Text(
                  key: _companiesSection,
                  strings('filters.companies'),
                  style: Theme.of(context).textTheme.labelSmall,
                ),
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
                      if (filters.canCombine) _allCompanies(strings),
                      for (final company in filters.available) _companyChip(company),
                    ],
                  )
                else ...[
                  if (filters.canCombine) _allCompanies(strings),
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
                if (_companies.length > 1) ...[
                  const SizedBox(height: 10),
                  Text(strings('filters.addedUp'), style: Theme.of(context).textTheme.bodySmall),
                ],
                for (final pair in filters.keptTwiceIn(_companies)) ...[
                  const SizedBox(height: 6),
                  Text(
                    strings('filters.keptTwice', {
                      'one': isolated(pair.one),
                      'other': isolated(pair.other),
                    }),
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(color: PremierColors.of(context).warning),
                  ),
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
