/// Concentration — التركّز. V3 §34 on the handset.
///
/// One question: how much of a figure rests on how few. The answer is a sentence — "23 of 54
/// customers carry 81.4% of revenue" — and everything below it exists to let a reader check
/// that sentence and find the names in it.
///
/// The screen is arranged around the one thing a Pareto reading gets wrong when it is drawn
/// carelessly: the denominator. Shares here are shares of the POSITIVE contribution, because
/// a cumulative share cannot run to a hundred if something in it subtracts. Whatever fell
/// outside that — a customer who bought nothing, one whose returns outweighed their orders,
/// one whose figures could not be measured — is counted in a class of its own, printed, and
/// never folded back in. The net figure sits beside the shares so the two can be compared,
/// and the sentence saying why they differ is on the screen, not in a tooltip.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/concentration.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/choice_menu.dart' show showChoiceSheet;
import '../widgets/primitives.dart' show ProseText, ScreenTitle, isolated;
import '../widgets/states.dart';
import 'filter_sheet.dart';

/// The classes that are part of the ranking, in reading order, then the three outside it.
const _ranked = ['a', 'b', 'c'];

class ConcentrationScreen extends StatefulWidget {
  const ConcentrationScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ConcentrationScreen> createState() => _ConcentrationScreenState();
}

class _ConcentrationScreenState extends State<ConcentrationScreen> {
  final _view = GlobalKey<AsyncViewState<Concentration>>();

  AbcOptions? _options;
  Object? _optionsFailure;
  String? _metric;
  String? _dimension;

  @override
  void initState() {
    super.initState();
    _companies = {...widget.filters.companyIds};
    widget.filters.addListener(_onFilters);
    _loadOptions();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  Set<int> _companies = const {};

  /// What can be ranked is each company's own.
  void _onFilters() {
    _reload();
    if (setEquals(_companies, widget.filters.companyIds)) return;
    _companies = {...widget.filters.companyIds};
    _loadOptions();
  }

  /// The choices come from the server, which is the only thing that knows which of the
  /// ninety-two figures have parts that add to a whole — and which breakdowns each of those
  /// figures can actually be cut by.
  Future<void> _loadOptions() async {
    final asked = _companies;
    try {
      final options = await widget.auth.intelligence.concentrationOptions(
        widget.filters.analyticsQuery,
      );
      if (!mounted || asked != _companies) return;

      setState(() {
        _options = options;
        _metric ??= options.metrics.isEmpty ? null : options.metrics.first.id;
        final entities = options.entitiesFor(_metric);
        _dimension ??= entities.isEmpty ? null : entities.first.id;
      });
    } catch (cause) {
      if (!mounted || asked != _companies) return;
      setState(() => _optionsFailure = cause);
    }
  }

  /// Changing the figure can invalidate the breakdown: a measure read from invoices cannot be
  /// grouped by a dimension only sales orders carry. The chooser moves to one the figure
  /// accepts rather than asking for a pairing the server will refuse.
  void _chooseMetric(String id) {
    final entities = (_options ?? const AbcOptions()).entitiesFor(id);
    setState(() {
      _metric = id;
      if (entities.isNotEmpty && !entities.any((e) => e.id == _dimension)) {
        _dimension = entities.first.id;
      }
    });
    _reload();
  }

  Future<void> _pick(
    String title,
    String? value,
    List<AbcChoice> choices,
    ValueChanged<String> onChoose,
  ) async {
    final arabic = Strings.of(context).isArabic;
    final chosen = await showChoiceSheet<String>(
      context,
      title: title,
      value: value,
      choices: [for (final one in choices) (one.id, one.labelText(arabic), null)],
    );
    if (chosen != null && chosen != value && mounted) onChoose(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    return CenterLight(
      HouseCenter.sales,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings('abc.title')),
          actions: [FilterButton(filters: widget.filters)],
        ),
        body: switch ((_options, _optionsFailure)) {
          (_, final Object failure) => StateBlock.ofFailure(
            failure,
            title: strings('abc.optionsFailed'),
            onRetry: () async {
              setState(() => _optionsFailure = null);
              await _loadOptions();
            },
          ),
          (null, _) => const PageShape(hasDrawing: true),
          (final AbcOptions ready, _) when _metric == null || _dimension == null => StateBlock(
            state: LoadState.empty,
            title: strings('abc.noChoicesTitle'),
            body: ready.eligibilityText(arabic) ?? strings('abc.noChoicesBody'),
          ),
          (final AbcOptions ready, _) => AsyncView<Concentration>(
            key: _view,
            also: () => (_metric, _dimension),
            skeleton: const PageShape(hasDrawing: true),
            load: () => widget.auth.intelligence.concentration(
              widget.filters.analyticsQuery,
              metric: _metric!,
              dimension: _dimension!,
            ),
            builder: (context, result, state) {
              final measure = ready.metric(_metric!)?.labelText(arabic) ?? _metric!;
              final groups = ready.entitiesFor(_metric);
              final group = groups.where((one) => one.id == _dimension).firstOrNull;

              return _Body(
                result: result,
                scope: ScopeLine([
                  ScopePick(
                    label: strings('abc.metricLabel'),
                    value: measure,
                    onTap: () =>
                        _pick(strings('abc.metricLabel'), _metric, ready.metrics, _chooseMetric),
                  ),
                  ScopePick(
                    label: strings('abc.dimensionLabel'),
                    value: group?.labelText(arabic) ?? _dimension!,
                    onTap: () => _pick(strings('abc.dimensionLabel'), _dimension, groups, (id) {
                      setState(() => _dimension = id);
                      _reload();
                    }),
                  ),
                ]),
              );
            },
          ),
        },
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.result, required this.scope});

  final Concentration result;
  final Widget scope;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    if (!result.available) {
      return PageBody(
        scope: scope,
        pieces: [
          Blank(
            title: strings('abc.unavailableTitle'),
            body: result.detailText(arabic) ?? strings('abc.unavailableBody'),
          ),
        ],
      );
    }

    final formats = Formats(strings.locale.languageCode);
    // A count in a sentence, grouped and, in Arabic, kept from resolving against the words around it.
    String counted(int value) => arabic ? isolated(formats.count(value)) : formats.count(value);
    final top = result.classOf('a');
    final bands = [for (final id in _ranked) ?result.classOf(id)];
    final outside = result.classes.where((one) => !_ranked.contains(one.id)).toList();
    final basis = result.basisText(arabic);
    final boundary = result.thresholds?.boundaryText(arabic);

    return PageBody(
      hasSides: true,
      scope: scope,
      pieces: [
        Sides([
          if (top?.share case final share?)
            _Lead(
              says: strings('abc.headline', {
                'n': counted(top!.count),
                'total': counted(result.rankedEntities),
                // Rounded in a sentence; the share itself stands unrounded with its class.
                'share': '${Decimal.tryParse(share)?.roundTo(1) ?? share}',
              }),
              bands: bands,
              all: result.rankedEntities,
            ),
          Aside(
            Tile(
              title: strings('abc.rankingTitle'),
              about: strings('abc.curveSubtitle', {
                'n': counted(result.entries.where((one) => one.ranked).length),
                'total': counted(result.rankedEntities),
              }),
              matter: (hues) => hues.violet,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final band in bands)
                    _Band(
                      band,
                      total: result.rankedEntities,
                      entries: [
                        for (final one in result.entries)
                          if (one.classId == band.id) one,
                      ],
                      isOpen: band.id == 'a',
                    ),
                ],
              ),
            ),
          ),
          // Everything the share could not account for, named rather than dropped. A ranking that leaves it out reads
          // as though the figure were all accounted for.
          if (result.hasUnranked)
            Tile(
              title: strings('abc.outsideTitle'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final band in outside)
                    if (band.count > 0)
                      _Outside(band, [
                        for (final one in result.entries)
                          if (one.classId == band.id) one,
                      ]),
                  if (result.netTotal case final net?)
                    EntryRow(name: strings('abc.netBeside'), figure: Figure(net)),
                ],
              ),
            ),
          if (basis != null || boundary != null)
            Tile(
              child: FoldRow(
                name: strings('abc.boundaryTitle'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    for (final sentence in [?basis, ?boundary])
                      ProseText(sentence, style: context.type.bodySmall),
                  ],
                ),
              ),
            ),
        ]),
      ],
    );
  }
}

/// The answer in one sentence, and drawn: the few in the band above, what they bring in the band below.
class _Lead extends StatelessWidget {
  const _Lead({required this.says, required this.bands, required this.all});

  final String says;
  final List<AbcClass> bands;
  final int all;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    double share(AbcClass band) => (double.tryParse(band.share ?? '') ?? 0) / 100;

    return Tile(
      rank: Rank.lead,
      matter: (hues) => hues.violet,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Text(says, style: context.type.headlineMedium),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _side(context, strings('abc.howMany')),
                Carry([
                  for (final band in bands)
                    if (band.count > 0)
                      Carrier(
                        band.labelText(strings.isArabic),
                        of: all == 0 ? 0 : band.count / all,
                        brings: share(band),
                        many: formats.count(band.count),
                        much: '${(share(band) * 100).round()}%',
                      ),
                ], says: says),
                _side(context, strings('abc.howMuch')),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _side(BuildContext context, String words) =>
      Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2));
}

/// One class: how many are in it, what they bring, and under a press each of them.
class _Band extends StatelessWidget {
  const _Band(this.band, {required this.total, required this.entries, this.isOpen = false});

  final AbcClass band;
  final int total;
  final List<AbcEntry> entries;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final largest = entries.isEmpty ? 0.0 : double.tryParse(entries.first.share ?? '') ?? 0;

    return FoldRow(
      name: band.labelText(arabic),
      about: strings('abc.bandCount', {
        'n': formats.count(band.count),
        'total': formats.count(total),
      }),
      figure: band.contribution == null ? null : Figure(band.contribution!),
      under: band.share == null ? null : '\u2066${band.share}%\u2069',
      isOpen: isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (band.descriptionText(arabic) case final about?)
            ProseText(about, style: context.type.bodySmall),
          ShortList([for (final entry in entries) _Entry(entry, of: largest)], first: 8),
        ],
      ),
    );
  }
}

/// A class outside the share: how many are in it and why they are, and under a press each of them.
class _Outside extends StatelessWidget {
  const _Outside(this.band, this.entries);

  final AbcClass band;
  final List<AbcEntry> entries;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = band.labelText(strings.isArabic);
    final about = band.descriptionText(strings.isArabic);
    final many = Formats(strings.locale.languageCode).count(band.count);
    if (entries.isEmpty) return EntryRow(name: name, about: about, figureText: many);

    return FoldRow(
      name: name,
      about: about,
      figureText: many,
      within: (context) => ShortList([for (final entry in entries) _Entry(entry, of: 0)], first: 8),
    );
  }
}

/// One of them: what they bring, their share, and how far the running total has come with them.
class _Entry extends StatelessWidget {
  const _Entry(this.entry, {required this.of});

  final AbcEntry entry;
  final double of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final about = [
      if (entry.cumulativeShare case final upTo?) strings('abc.cumulativeTo', {'share': upTo}),
      // Two equal figures are two equal figures, whatever order they came in.
      if (entry.tied) strings('abc.tied'),
    ].join(' · ');

    return EntryRow(
      name: entry.label,
      // Whoever is outside the share has no place in the order.
      lead: !entry.ranked
          ? null
          : SizedBox(
              width: 24,
              child: Text(
                '${entry.rank}',
                style: context.type.labelLarge?.copyWith(color: context.shades.text3),
                textDirection: TextDirection.ltr,
              ),
            ),
      about: about.isEmpty ? null : about,
      figure: Figure(entry.contribution, size: FigureSize.dense),
      under: entry.share == null ? null : '\u2066${entry.share}%\u2069',
      beneath: entry.share == null
          ? null
          : Bullet(value: double.tryParse(entry.share!), of: of, high: 6),
    );
  }
}
