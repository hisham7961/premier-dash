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
import '../kit/bar.dart' show HeadOfPlaces;
import '../kit/head.dart' show BesideInHead;
import '../kit/glide.dart';
import '../kit/act.dart';
import '../kit/signs.dart';
import '../widgets/company_chip.dart';
import '../widgets/company_switch.dart' show CompaniesAtHand;
import '../widgets/primitives.dart' show ProseText, isolated;
import '../kit/segments.dart';
import '../kit/sheet.dart';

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
/// On a tab the companies stand under the thumb, beside the bar ([CompaniesAtHand]), and this draws
/// nothing. Everywhere else it stands in the head of the page: beside the period as a count, which is
/// said in full in its tooltip and to a screen reader, and alone in words. The companies behind the
/// figures are named in full on every record row.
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
        if (configuration ||
            CompaniesAtHand.of(context) ||
            !companyScopeControlVisible(filters.available)) {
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

        return _HeadPill(
          // The full statement, for the compact form where the words are a count.
          says: spoken,
          sign: Signs.building,
          onPressed: () => showFilterSheet(context, filters, section: FilterSection.companies),
          widest: compact ? 40 : 150,
          child: named
              // One company is drawn as its own chip, so the colour the owner chose for it is
              // carried by the control that names it as well as by the rows underneath.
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
  Widget build(BuildContext context) {
    final hasCompanies = !configuration && !CompaniesAtHand.of(context);

    return Row(
      mainAxisSize: MainAxisSize.min,
      spacing: 6,
      children: [
        if (hasCompanies) ScopePill(filters: filters, compact: true),
        // Beside the way back stand the companies, the days in words, and the other buttons of the page.
        _PeriodButton(
          filters: filters,
          beside: 84 + (hasCompanies ? 62 : 0) + 50.0 * BesideInHead.of(context),
        ),
      ],
    );
  }
}

class _PeriodButton extends StatelessWidget {
  const _PeriodButton({required this.filters, required this.beside});

  final FiltersController filters;

  /// How wide all that stands in this head is, but for the days and the name of the page.
  final double beside;

  /// The days in words, and the least a name can be read in.
  static const double _words = 116, _name = 72;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ListenableBuilder(
      listenable: filters,
      builder: (context, _) {
        final period = strings('range.${filters.preset}');

        /*
         * Whose figures these are — V3 §7's "display company and source connection labels
         * wherever ambiguity is possible", on the one control that is in every head.
         *
         * Only for a reader who holds companies in more than one connected Odoo account, and
         * only where the selection sits inside one of them; `activeAccountName` is null
         * otherwise, and the pill then has the single line it has for everybody else.
         */
        final account = filters.activeAccountName;
        // At a large text size on a page that is gone back from, the name of the page needs the room, and the
        // button shows its sign and says the rest.
        final media = MediaQuery.of(context);
        // At the head of a place the days stand with whose figures they are.
        final isSaid = HeadOfPlaces.maybeOf(context)?.whose != null;
        final isTight =
            isSaid ||
            media.size.width / media.textScaler.scale(1) < 290 &&
                (ModalRoute.of(context)?.impliesAppBarDismissal ?? false) ||
            media.size.width - beside - _words < _name;

        return _HeadPill(
          says: account == null ? period : '$period, ${isolated(account)}',
          sign: Signs.period,
          onPressed: () => showFilterSheet(context, filters),
          widest: _words,
          child: isTight
              ? null
              : Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // A long one goes on two lines, so that the title beside it can still be read.
                    Text(period, textWidthBasis: TextWidthBasis.longestLine),
                    if (account != null)
                      Text(
                        // A name typed in either script keeps its own direction inside a bar laid out in
                        // the other, without dragging the line's alignment with it.
                        isolated(account),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: context.type.bodySmall?.copyWith(
                          fontSize: TypeStep.zero,
                          height: 1.2,
                          color: context.shades.text2,
                        ),
                      ),
                  ],
                ),
        );
      },
    );
  }
}

/// A choice in the head of a page: a pill 44 high, as round as the buttons beside it.
class _HeadPill extends StatelessWidget {
  const _HeadPill({
    required this.says,
    required this.sign,
    required this.onPressed,
    required this.widest,
    required this.child,
  });

  final String says;
  final IconData sign;
  final VoidCallback onPressed;

  /// A ceiling for the words: the title still has to fit beside them.
  final double widest;
  final Widget? child;

  @override
  Widget build(BuildContext context) => Tooltip(
    message: says,
    excludeFromSemantics: true,
    child: Semantics(
      container: true,
      button: true,
      label: says,
      onTap: onPressed,
      child: Material(
        color: context.shades.tile.withValues(alpha: 0.82),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(Corner.tile),
          side: BorderSide(color: context.hues.rimB),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onPressed,
          excludeFromSemantics: true,
          child: ExcludeSemantics(
            child: SizedBox(
              height: 44,
              child: Padding(
                // A name on three lines keeps clear of the edge of the pill.
                padding: const EdgeInsets.symmetric(horizontal: 13, vertical: Space.one),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: 7,
                  children: [
                    Icon(sign, size: 18, color: context.shades.text),
                    // At the largest text sizes the words shrink to the pill rather than leave it.
                    if (child case final words?)
                      FittedBox(
                        fit: BoxFit.scaleDown,
                        child: ConstrainedBox(
                          constraints: BoxConstraints(maxWidth: widest),
                          child: DefaultTextStyle.merge(
                            style: context.type.labelLarge?.copyWith(
                              fontSize: TypeStep.one,
                              height: 1.2,
                            ),
                            child: words,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

Future<void> showFilterSheet(
  BuildContext context,
  FiltersController filters, {
  FilterSection section = FilterSection.period,
}) => openBareSheet<void>(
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
          duration: glide(context, Time.base),
          curve: spring,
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
  Widget _allCompanies(Strings strings) => ChoiceRow(
    strings('filters.allCompanies'),
    isChosen: _everyCompany,
    onTap: () => _choose({for (final company in widget.filters.available) company.id}),
  );

  Widget _company(Company company) => ChoiceRow(
    company.displayName,
    isChosen: !_everyCompany && _companies.contains(company.id),
    onTap: () => _choose(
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

    final label = context.type.labelMedium?.copyWith(color: context.shades.text2);

    return AboveKeys(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 18),
            child: Text(strings('filters.title'), style: context.type.titleLarge),
          ),
          const SizedBox(height: Space.two),
          Flexible(
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(18, Space.two, 18, Space.four),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                mainAxisSize: MainAxisSize.min,
                spacing: Space.two,
                children: [
                  // The same fifteen, by what tells them apart: still running, over, or a number of days.
                  for (final (words, presets) in _periods) ...[
                    Text(strings(words), style: label),
                    Wrap(
                      spacing: Space.two,
                      children: [
                        for (final preset in presets)
                          Choice(
                            strings('range.$preset'),
                            isOn: _preset == preset,
                            onChange: (_) => setState(() => _preset = preset),
                          ),
                      ],
                    ),
                  ],
                  ChoiceRow(
                    strings('range.custom'),
                    lead: Icon(
                      Signs.period,
                      size: 20,
                      color: _preset == 'custom' ? context.shades.onBone : context.shades.text2,
                    ),
                    // The dates the reader has just chosen, in their own language and as one isolated run, so
                    // that an Arabic paragraph does not swap their ends.
                    about: _custom == null
                        ? null
                        : formats.range(
                            _custom!.start.toIso8601String(),
                            _custom!.end.toIso8601String(),
                          ),
                    isChosen: _preset == 'custom',
                    onTap: _pickRange,
                  ),
                  // `available` is what the reader may choose, and not what the last answer covered: a switcher
                  // that offered only the resolved scope would never let a default reader leave it.
                  if (filters.available.length > 1) ..._companiesOf(strings, label),
                  const SizedBox(height: Space.two),
                  Text(strings('filters.taxBasis'), style: label),
                  Segments<String>(
                    choices: [
                      ('excluding_tax', strings('filters.excludingTax')),
                      ('including_tax', strings('filters.includingTax')),
                    ],
                    chosen: _taxBasis,
                    onChoose: (value) => setState(() {
                      _taxBasis = value;
                      // The reader moved the two-valued control, so the four-valued presentation
                      // follows it — the same rule `setTax` applies in the other direction.
                      _tax = _taxBasis == 'including_tax' ? 'including' : 'excluding';
                    }),
                  ),
                  if (currencies.length > 1) ...[
                    const SizedBox(height: Space.two),
                    Text(strings('filters.currency'), style: label),
                    Wrap(
                      spacing: Space.two,
                      children: [
                        // No override is a choice and has a chip of its own: without one nothing would look
                        // chosen in the usual case, and a reader who picked a currency would see no way back.
                        for (final code in [null, ...currencies])
                          Choice(
                            code ?? strings('filters.currencyDefault'),
                            isOn: _currency == code,
                            onChange: (_) => setState(() => _currency = code),
                          ),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          ),
          // Under the thumb however long the choices are.
          Padding(
            padding: const EdgeInsets.fromLTRB(18, Space.three, 18, Space.four),
            child: Act(
              strings('filters.apply'),
              kind: ActKind.main,
              isWide: true,
              onPressed: _apply,
            ),
          ),
        ],
      ),
    );
  }

  /// The companies, a row each, under the account they came from where there are several.
  List<Widget> _companiesOf(Strings strings, TextStyle? label) {
    final filters = widget.filters;

    return [
      const SizedBox(height: Space.two),
      // Keyed, so that a reader sent here by the scope control lands on the word and not on nameless choices.
      Text(key: _companiesSection, strings('filters.companies'), style: label),
      if (filters.canCombine) _allCompanies(strings),
      if (!filters.spansAccounts)
        for (final company in filters.available) _company(company)
      else
        for (final account in filters.accounts) ...[
          if (account.name != null)
            Row(
              children: [
                // A name typed in either script keeps its own direction, and the line its edge.
                Expanded(child: Text(isolated(account.name!), style: label)),
                // Only where it can produce a selection the reader may hold. Where it cannot, the name stays a
                // heading, and still says which account these companies are in.
                if (_mayTakeWhole(account))
                  Act(
                    strings('filters.selectConnection'),
                    kind: ActKind.plain,
                    onPressed: () => _takeWhole(account),
                  ),
              ],
            ),
          for (final company in account.companies) _company(company),
        ],
      if (_companies.length > 1)
        ProseText(strings('filters.addedUp'), style: context.type.bodySmall),
      for (final pair in filters.keptTwiceIn(_companies))
        ProseText(
          strings('filters.keptTwice', {'one': isolated(pair.one), 'other': isolated(pair.other)}),
          style: context.type.bodySmall?.copyWith(color: context.shades.watch),
        ),
    ];
  }
}

/// [FiltersController.presets] by what they are: the days of each still run, are over, or are counted back from now.
final _periods = [
  for (final (words, own) in [
    (
      'filters.running',
      (String one) => one.startsWith('this_') || one.endsWith('_to_date') || one == 'today',
    ),
    (
      'filters.over',
      (String one) => one.startsWith('last_') && !one.endsWith('_days') || one == 'yesterday',
    ),
    ('filters.counted', (String one) => one.endsWith('_days')),
  ])
    (
      words,
      [
        for (final one in FiltersController.presets)
          if (own(one)) one,
      ],
    ),
];
