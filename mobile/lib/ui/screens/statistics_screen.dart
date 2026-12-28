/// The Statistics Centre — مركز الإحصاء.
///
/// Not a second dashboard. The dashboard answers "does anything need me today"; this answers
/// "what has the business been doing", over whatever history has been imported, at whatever
/// grain the period deserves. Its panels are declared on the server, so this screen knows
/// how to draw a panel without knowing which panels exist.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/ask_about.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/passage.dart';
import '../kit/signs.dart';
import '../widgets/analysis.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'explorer_screen.dart';
import 'filter_sheet.dart';
import '../kit/sheet.dart' show openBareSheet;

class StatisticsScreen extends StatefulWidget {
  const StatisticsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<StatisticsScreen> createState() => _StatisticsScreenState();
}

class _StatisticsScreenState extends State<StatisticsScreen> {
  final _view = GlobalKey<AsyncViewState<StatisticsCentre>>();
  String? _section;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  /// Every panel re-reads when the filters change, so the whole Centre is one filter set.
  /// The key changes with the filters, which is what makes the panel cards reload.
  String get _stamp {
    final filters = widget.filters;
    return '${filters.preset}|${filters.tax}|${filters.currency}|'
        '${(filters.companyIds.toList()..sort()).join(',')}|'
        '${filters.customStart}|${filters.customEnd}';
  }

  Future<void> _openTaxSheet(StatisticsCentre centre) async {
    final strings = Strings.of(context);

    await openBareSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 20, bottom: 6),
              child: Text(
                strings('statistics.taxPresentation'),
                style: Theme.of(sheetContext).textTheme.titleMedium,
              ),
            ),
            RadioGroup<String>(
              groupValue: widget.filters.tax,
              onChanged: (value) {
                if (value != null) widget.filters.setTax(value);
                Navigator.of(sheetContext).pop();
              },
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final option in centre.taxPresentations)
                    RadioListTile<String>(
                      value: option.id,
                      title: Text(option.name(strings.isArabic)),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('statistics.title')),
        actions: [
          AskAboutButton(
            auth: widget.auth,
            filters: widget.filters,
            subject: AskSubject(kind: AskSubject.dashboard, label: strings('statistics.title')),
            compact: true,
          ),
          FilterButton(filters: widget.filters),
        ],
      ),
      body: AsyncView<StatisticsCentre>(
        key: _view,
        load: () => widget.auth.intelligence.centre(widget.filters.analyticsQuery),
        builder: (context, centre, state) {
          final sections = centre.sections.where((s) => s.panels.isNotEmpty).toList();

          if (sections.isEmpty) {
            return ListView(
              padding: const EdgeInsets.all(24),
              children: [
                const SizedBox(height: 60),
                StateBlock(
                  state: LoadState.empty,
                  title: strings('statistics.nothingPermitted'),
                  body: strings('statistics.nothingPermittedBody'),
                ),
              ],
            );
          }

          final current = sections.firstWhere(
            (s) => s.id == _section,
            orElse: () => sections.first,
          );

          return ListView(
            padding: pageRoom(context),
            children: [
              if (state == LoadState.offline)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: StateBlock(state: LoadState.offline, onRetry: () async => _reload()),
                ),

              // What history there is to ask about, and the one control that is specific to
              // this Centre. The period, companies and currency live in the shared sheet.
              Row(
                children: [
                  Expanded(
                    child: Text(
                      centre.hasCoverage
                          ? strings('statistics.coverage', {
                              'from': formats.date(centre.coverageEarliest),
                              'to': formats.date(centre.coverageLatest),
                            })
                          : strings('statistics.noCoverage'),
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: TypeStep.zero, color: colors.subtle),
                    ),
                  ),
                  if (centre.hasCoverage)
                    TextButton(
                      onPressed: () => widget.filters.setCustom(
                        DateTime.parse(centre.coverageEarliest!),
                        DateTime.parse(centre.coverageLatest!),
                      ),
                      child: Text(
                        strings('range.all_time'),
                        style: const TextStyle(fontSize: TypeStep.zero),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 6),
              // The way to the explorer stands here in words: with one more button in the bar no
              // room was left there for the title.
              Wrap(
                children: [
                  TextButton.icon(
                    onPressed: () => _openTaxSheet(centre),
                    icon: const Icon(Signs.percent, size: 16),
                    label: Text(
                      strings('taxPresentation.${widget.filters.tax}'),
                      style: const TextStyle(fontSize: TypeStep.one, fontWeight: FontWeight.w500),
                    ),
                  ),
                  TextButton.icon(
                    onPressed: () => openPage(
                      context,
                      ExplorerScreen(auth: widget.auth, filters: widget.filters),
                    ),
                    icon: const Icon(Signs.insight, size: 16),
                    label: Text(
                      strings('explorer.title'),
                      style: const TextStyle(fontSize: TypeStep.one, fontWeight: FontWeight.w500),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),

              SizedBox(
                height: 48,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  children: [
                    for (final section in sections)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(end: 8),
                        child: ChoiceChip(
                          label: Text(section.name(strings.isArabic)),
                          selected: section.id == current.id,
                          onSelected: (_) => setState(() => _section = section.id),
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 10),
              Text(
                current.about(strings.isArabic),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 12),

              for (final panel in current.panels)
                Padding(
                  padding: const EdgeInsets.only(bottom: 14),
                  child: StatisticsPanelCard(
                    key: ValueKey('${panel.id}:$_stamp'),
                    auth: widget.auth,
                    filters: widget.filters,
                    panel: panel,
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}

/// One declared panel, loaded on its own.
///
/// Each panel is its own request, so a panel whose data is not there says so without taking
/// the rest of the section down with it, and a slow one does not hold up the fast ones.
class StatisticsPanelCard extends StatefulWidget {
  const StatisticsPanelCard({
    super.key,
    required this.auth,
    required this.filters,
    required this.panel,
    this.previewRows = 6,
  });

  final AuthController auth;
  final FiltersController filters;
  final StatisticsPanelInfo panel;
  final int previewRows;

  @override
  State<StatisticsPanelCard> createState() => _StatisticsPanelCardState();
}

class _StatisticsPanelCardState extends State<StatisticsPanelCard> {
  late Future<AnalysisResult> _answer = _load();

  Future<AnalysisResult> _load() =>
      widget.auth.intelligence.panel(widget.panel.id, widget.filters.analyticsQuery);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final arabic = strings.isArabic;

    return SectionCard(
      title: widget.panel.name(arabic),
      subtitle: widget.panel.about(arabic),
      child: FutureBuilder<AnalysisResult>(
        future: _answer,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Skeleton(height: 13),
                SizedBox(height: 10),
                Skeleton(height: 13),
                SizedBox(height: 10),
                Skeleton(height: 13, width: 180),
              ],
            );
          }

          if (snapshot.hasError) {
            return Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton.icon(
                onPressed: () => setState(() => _answer = _load()),
                icon: const Icon(Signs.sync, size: 16),
                label: Text(strings('app.retry')),
              ),
            );
          }

          final result = snapshot.data!;
          final line = result.isSeries && !result.hasSeveralLines;
          final hidden = result.totalGroups - widget.previewRows;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AnalysisBlock(
                result: result,
                view: widget.panel.visualisation,
                maxRows: line ? null : widget.previewRows,
              ),
              if (!line && hidden > 0) ...[
                const SizedBox(height: 4),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: TextButton(
                    onPressed: () => openPage(
                      context,
                      PanelScreen(auth: widget.auth, filters: widget.filters, panel: widget.panel),
                    ),
                    child: Text(
                      strings.plural('statistics.showAll', result.totalGroups),
                      style: const TextStyle(fontSize: TypeStep.one),
                    ),
                  ),
                ),
              ],
              if (result.conditions.sourceSentences(arabic).isNotEmpty) ...[
                const SizedBox(height: 4),
                Text(
                  result.conditions.sourceSentences(arabic).first,
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(fontSize: TypeStep.zero, color: colors.subtle, height: 1.5),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

/// One panel on its own screen: every row, and the controls to re-ask it differently.
class PanelScreen extends StatefulWidget {
  const PanelScreen({super.key, required this.auth, required this.filters, required this.panel});

  final AuthController auth;
  final FiltersController filters;
  final StatisticsPanelInfo panel;

  @override
  State<PanelScreen> createState() => _PanelScreenState();
}

class _PanelScreenState extends State<PanelScreen> {
  final _view = GlobalKey<AsyncViewState<AnalysisResult>>();
  String _direction = 'desc';
  int _limit = 50;
  String? _grain;

  static const _limits = [10, 20, 50, 100];

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  Map<String, dynamic> get _query => {
    ...widget.filters.analyticsQuery,
    'direction': _direction,
    'limit': _limit,
    if (_grain != null) 'grain': _grain,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(widget.panel.name(arabic)),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<AnalysisResult>(
        key: _view,
        load: () => widget.auth.intelligence.panel(widget.panel.id, _query),
        builder: (context, result, state) => ListView(
          padding: pageRoom(context),
          children: [
            Text(
              widget.panel.about(arabic),
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(color: PremierColors.of(context).muted),
            ),
            const SizedBox(height: 12),

            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                // Sorting happens on the server, across everything the filters cover — not
                // across the rows this screen happens to be holding.
                ChoiceChip(
                  label: Text(strings('statistics.highestFirst')),
                  selected: _direction == 'desc',
                  onSelected: (_) => setState(() => _direction = 'desc'),
                ),
                ChoiceChip(
                  label: Text(strings('statistics.lowestFirst')),
                  selected: _direction == 'asc',
                  onSelected: (_) => setState(() => _direction = 'asc'),
                ),
                for (final limit in _limits)
                  ChoiceChip(
                    label: Text(strings.plural('statistics.nRows', limit)),
                    selected: _limit == limit,
                    onSelected: (_) => setState(() => _limit = limit),
                  ),
              ],
            ),
            const SizedBox(height: 8),
            FilledButton.tonal(onPressed: _reload, child: Text(strings('explorer.run'))),
            const SizedBox(height: 16),

            if (state == LoadState.offline)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: StateBlock(state: LoadState.offline, onRetry: () async => _reload()),
              ),

            SectionCard(
              child: AnalysisBlock(result: result, view: widget.panel.visualisation),
            ),

            for (final sentence in result.conditions.sourceSentences(arabic)) ...[
              const SizedBox(height: 10),
              Text(
                sentence,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: PremierColors.of(context).subtle,
                  height: 1.5,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
