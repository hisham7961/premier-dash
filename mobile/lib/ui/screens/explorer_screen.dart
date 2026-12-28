/// The Data Explorer — مستكشف البيانات.
///
/// The Statistics Centre asks the questions someone already decided were worth asking. This
/// asks the ones the owner thinks of on the way to a meeting: pick the figures, pick what to
/// break them down by, run it, and keep it if it was worth keeping.
///
/// A saved question is a structured document the server validates and stores by version —
/// never a query, never anything executable — and every run of it resolves against the
/// reader's own permissions and companies afresh.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/analysis.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import '../kit/sheet.dart' show openBareSheet;

/// What the Explorer needs before it can offer anything: the figures and the breakdowns
/// this reader may use.
typedef _Vocabulary = ({List<MetricInfo> metrics, List<DimensionInfo> dimensions});

class ExplorerScreen extends StatefulWidget {
  const ExplorerScreen({super.key, required this.auth, required this.filters, this.opening});

  final AuthController auth;
  final FiltersController filters;

  /// A saved question to open on arrival, when the reader came here from one.
  final SavedAnalysis? opening;

  @override
  State<ExplorerScreen> createState() => _ExplorerScreenState();
}

class _ExplorerScreenState extends State<ExplorerScreen> {
  final List<String> _metrics = [];
  final List<String> _dimensions = [];
  String _grain = 'none';
  String _direction = 'desc';
  int _limit = 20;
  String _view = 'table';

  AnalysisResult? _result;
  ApiException? _error;
  bool _running = false;

  /// The definition the answer on screen was actually computed under. Saving stores this,
  /// not whatever the controls say now: the controls move after a run, and a saved question
  /// that does not reproduce the table it was saved from is worse than no saved question.
  Map<String, dynamic>? _ran;

  /// Typed to the answer, so a chip or a filter change reaches the real state rather than
  /// resolving to null and changing nothing.
  final _vocabulary = GlobalKey<AsyncViewState<_Vocabulary>>();

  static const _views = ['table', 'bar', 'line', 'area'];
  static const _grains = ['none', 'day', 'week', 'month', 'quarter', 'year'];
  static const _limits = [10, 20, 50, 100];

  @override
  void initState() {
    super.initState();
    final opening = widget.opening;
    if (opening != null) _adopt(opening.definition);
    widget.filters.addListener(_filtersMoved);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_filtersMoved);
    super.dispose();
  }

  /// The filter sheet moved the period, the companies, the currency or the tax presentation.
  ///
  /// Which figures and breakdowns this reader may use is asked once per window, so it is
  /// asked again; and the answer below was computed under the window that has just gone, so
  /// it is cleared rather than left sitting under a chip that now reads differently. The
  /// controls themselves are the reader's own and are kept (FLU-01).
  void _filtersMoved() {
    if (!mounted) return;
    setState(() {
      _asked++;
      _running = false;
      _result = null;
      _ran = null;
      _error = null;
    });
    _vocabulary.currentState?.refresh();
  }

  /// Takes a stored definition as the state of the controls, so reopening a question shows
  /// how it was asked rather than only what it answered.
  void _adopt(Map<String, dynamic> definition) {
    _metrics
      ..clear()
      ..addAll(((definition['metrics'] as List?) ?? const []).map((m) => '$m'));
    _dimensions
      ..clear()
      ..addAll(((definition['dimensions'] as List?) ?? const []).map((d) => '$d'));
    _grain = '${definition['grain'] ?? 'none'}';
    _direction = '${definition['direction'] ?? 'desc'}';
    _limit = definition['limit'] as int? ?? 20;
    _view = '${definition['visualisation'] ?? 'table'}';
  }

  Map<String, dynamic> get _definition => {
    ...widget.filters.analyticsQuery,
    'metrics': _metrics,
    'dimensions': _dimensions,
    if (_grain != 'none') 'grain': _grain,
    'direction': _direction,
    'limit': _limit,
    'visualisation': _view,
  };

  /// Which question is current. The answer to an older one is dropped.
  int _asked = 0;

  Future<void> _run() async {
    if (_metrics.isEmpty) return;

    final asked = ++_asked;

    setState(() {
      _running = true;
      _error = null;
    });

    final definition = _definition;

    try {
      final result = await widget.auth.intelligence.explore({'definition': definition});
      if (!mounted || asked != _asked) return;
      setState(() {
        _result = result;
        _ran = definition;
        _running = false;
      });
    } on ApiException catch (cause) {
      if (!mounted || asked != _asked) return;
      setState(() {
        _error = cause;
        _running = false;
      });
    }
  }

  Future<void> _pickMetrics(List<MetricInfo> available) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final groups = <String, List<MetricInfo>>{};
    for (final metric in available) {
      groups.putIfAbsent(metric.group, () => []).add(metric);
    }

    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.75,
        maxChildSize: 0.95,
        builder: (context, controller) => StatefulBuilder(
          builder: (context, refresh) => ListView(
            controller: controller,
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
            children: [
              Text(strings('explorer.figures'), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 4),
              Text(
                strings('explorer.figuresHint'),
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(color: PremierColors.of(context).muted),
              ),
              const SizedBox(height: 14),
              for (final group in groups.entries) ...[
                Text(
                  strings.or('metricGroup.${group.key}', group.key),
                  style: Theme.of(context).textTheme.labelSmall,
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final metric in group.value)
                      FilterChip(
                        label: Text(metric.name(arabic)),
                        tooltip: metric.about(arabic),
                        selected: _metrics.contains(metric.id),
                        onSelected: (_) => refresh(() {
                          setState(() {
                            _metrics.contains(metric.id)
                                ? _metrics.remove(metric.id)
                                : _metrics.add(metric.id);
                            // A breakdown the remaining figures cannot carry is dropped
                            // rather than sent and refused.
                            _dimensions.removeWhere((d) => !_supported(available).contains(d));
                          });
                        }),
                      ),
                  ],
                ),
                const SizedBox(height: 16),
              ],
            ],
          ),
        ),
      ),
    );
  }

  /// The breakdowns every chosen figure supports. Asking for one that only some of them
  /// support would answer for some columns and not others.
  Set<String> _supported(List<MetricInfo> available) {
    final chosen = available.where((m) => _metrics.contains(m.id)).toList();
    if (chosen.isEmpty) return {};
    return chosen.map((m) => m.dimensions.toSet()).reduce((all, next) => all.intersection(next));
  }

  Future<void> _pickDimensions(_Vocabulary vocabulary) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final supported = _supported(vocabulary.metrics);

    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        maxChildSize: 0.95,
        builder: (context, controller) => StatefulBuilder(
          builder: (context, refresh) => ListView(
            controller: controller,
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
            children: [
              Text(strings('explorer.breakdown'), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 4),
              Text(
                strings('explorer.breakdownHint'),
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(color: PremierColors.of(context).muted),
              ),
              const SizedBox(height: 14),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final dimension in vocabulary.dimensions)
                    Builder(
                      builder: (context) {
                        // A breakdown the imported data cannot support is offered disabled
                        // with the reason, never silently missing and never answering with
                        // an empty table.
                        final usable = dimension.available && supported.contains(dimension.id);
                        final why = !dimension.available
                            ? (dimension.unavailableReason ??
                                  strings('explorer.dimensionUnavailable'))
                            : supported.contains(dimension.id)
                            ? null
                            : strings('explorer.dimensionUnsupported');

                        return Tooltip(
                          message: why ?? '',
                          child: FilterChip(
                            label: Text(
                              dimension.name(arabic),
                              style: usable
                                  ? null
                                  : const TextStyle(decoration: TextDecoration.lineThrough),
                            ),
                            selected: _dimensions.contains(dimension.id),
                            onSelected: usable
                                ? (_) => refresh(() {
                                    setState(() {
                                      _dimensions.contains(dimension.id)
                                          ? _dimensions.remove(dimension.id)
                                          : _dimensions.add(dimension.id);
                                    });
                                  })
                                : null,
                          ),
                        );
                      },
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _save() async {
    final strings = Strings.of(context);
    final nameField = TextEditingController();
    final descriptionField = TextEditingController();
    var shared = false;

    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, refresh) => AlertDialog(
          title: Text(strings('explorer.saveTitle')),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: nameField,
                autofocus: true,
                decoration: InputDecoration(labelText: strings('explorer.name')),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: descriptionField,
                maxLines: 2,
                decoration: InputDecoration(labelText: strings('explorer.description')),
              ),
              const SizedBox(height: 4),
              CheckboxListTile(
                value: shared,
                contentPadding: EdgeInsets.zero,
                title: Text(
                  strings('explorer.share'),
                  style: const TextStyle(fontSize: TypeStep.one),
                ),
                subtitle: Text(
                  strings('explorer.shareHint'),
                  style: const TextStyle(fontSize: TypeStep.zero),
                ),
                onChanged: (value) => refresh(() => shared = value ?? false),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(false),
              child: Text(strings('app.cancel')),
            ),
            FilledButton(
              onPressed: () => Navigator.of(dialogContext).pop(true),
              child: Text(strings('explorer.save')),
            ),
          ],
        ),
      ),
    );

    if (saved != true || !mounted) return;
    final name = nameField.text.trim();
    if (name.isEmpty) return;

    try {
      await widget.auth.intelligence.save(
        name: name,
        description: descriptionField.text.trim().isEmpty ? null : descriptionField.text.trim(),
        shared: shared,
        definition: _ran ?? _definition,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(Strings.of(context)('explorer.saved'))));
    } on ApiException catch (cause) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(cause.message)));
    }
  }

  Future<void> _openSaved() async {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.6,
        maxChildSize: 0.9,
        builder: (context, controller) => StatefulBuilder(
          builder: (context, refresh) => FutureBuilder<List<SavedAnalysis>>(
            future: widget.auth.intelligence.saved(),
            builder: (context, snapshot) {
              if (snapshot.connectionState != ConnectionState.done) {
                return ListView(
                  controller: controller,
                  padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                  children: const [PanelSkeleton(panel: false, rows: 5, scrollable: false)],
                );
              }

              final questions = snapshot.data ?? const <SavedAnalysis>[];

              return ListView(
                controller: controller,
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                children: [
                  Text(
                    strings('explorer.savedTitle'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 12),
                  if (questions.isEmpty)
                    Text(
                      strings('explorer.noneSaved'),
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(color: PremierColors.of(context).muted),
                    ),
                  for (final question in questions)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(question.name),
                      subtitle: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          if (question.description.isNotEmpty)
                            Text(
                              question.description,
                              style: const TextStyle(fontSize: TypeStep.zero),
                            ),
                          FactsLine([
                            if (!question.mine && question.author != null)
                              strings('explorer.sharedBy', {'name': question.author}),
                            if (question.lastRunAt != null)
                              strings('explorer.lastRun', {
                                'when': formats.dateTime(question.lastRunAt),
                              }),
                          ], style: const TextStyle(fontSize: TypeStep.zero)),
                        ],
                      ),
                      trailing: question.mine
                          ? IconButton(
                              icon: const Icon(Signs.trash, size: 20),
                              tooltip: strings('app.delete'),
                              onPressed: () async {
                                await widget.auth.intelligence.remove(question.id);
                                refresh(() {});
                              },
                            )
                          : null,
                      onTap: () {
                        Navigator.of(context).pop();
                        setState(() => _adopt(question.definition));
                        _run();
                      },
                    ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('explorer.title')),
        actions: [
          IconButton(
            tooltip: strings('explorer.savedTitle'),
            icon: const Icon(Signs.bookmark),
            onPressed: _openSaved,
          ),
          FilterButton(filters: widget.filters),
        ],
      ),
      body: AsyncView<_Vocabulary>(
        key: _vocabulary,
        load: () async {
          final query = widget.filters.analyticsQuery;
          final metrics = await widget.auth.intelligence.metrics(query);
          final dimensions = await widget.auth.intelligence.dimensions(query);
          return (metrics: metrics, dimensions: dimensions);
        },
        builder: (context, vocabulary, state) {
          final chosenMetrics = vocabulary.metrics.where((m) => _metrics.contains(m.id));
          final chosenDimensions = vocabulary.dimensions.where((d) => _dimensions.contains(d.id));

          return ListView(
            padding: pageRoom(context),
            children: [
              Text(
                strings('explorer.intro'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 14),

              _Chooser(
                label: strings('explorer.figures'),
                value: chosenMetrics.isEmpty
                    ? strings('explorer.pickFigures')
                    : chosenMetrics.map((m) => m.name(arabic)).join(arabic ? '، ' : ', '),
                empty: chosenMetrics.isEmpty,
                onTap: () => _pickMetrics(vocabulary.metrics),
              ),

              // Which of the chosen figures the tax switch cannot move. Only revenue and the
              // invoiced total have a gross sibling recorded against them; an average order
              // value, a margin or a profit is computed from net columns and stays net
              // whatever the switch says. Shown under the figures, where they were chosen,
              // because a gross revenue beside a net average otherwise reads as one basis.
              if (widget.filters.tax != 'excluding')
                Builder(
                  builder: (context) {
                    final stayed = chosenMetrics.where((m) => m.staysNetUnderGross).toList();

                    if (stayed.isEmpty) return const SizedBox.shrink();

                    return Padding(
                      padding: const EdgeInsetsDirectional.only(top: 8),
                      child: Text(
                        strings
                            .or(
                              'explorer.staysNet',
                              arabic
                                  ? 'تبقى بدون الضريبة لأنها لا تُحتسب على أساس إجمالي: {metrics}.'
                                  : 'Stays net of tax, having no gross basis: {metrics}.',
                            )
                            .replaceFirst(
                              '{metrics}',
                              stayed.map((m) => m.name(arabic)).join(arabic ? '، ' : ', '),
                            ),
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                      ),
                    );
                  },
                ),

              const SizedBox(height: 8),
              _Chooser(
                label: strings('explorer.breakdown'),
                value: chosenDimensions.isEmpty
                    ? strings('explorer.noBreakdown')
                    : chosenDimensions.map((d) => d.name(arabic)).join(arabic ? '، ' : ', '),
                empty: chosenDimensions.isEmpty,
                onTap: _metrics.isEmpty ? null : () => _pickDimensions(vocabulary),
              ),

              // The rest of the controls only matter once there is something to run. Before
              // a figure is chosen they are four rows of chips in front of an empty answer.
              if (_metrics.isNotEmpty) ...[
                const SizedBox(height: 14),
                _ChipRow(
                  label: strings('explorer.bucket'),
                  options: [
                    for (final grain in _grains)
                      (
                        id: grain,
                        label: strings(grain == 'none' ? 'explorer.noBucket' : 'grain.$grain'),
                      ),
                  ],
                  selected: _grain,
                  onSelect: (value) => setState(() => _grain = value),
                ),
                const SizedBox(height: 10),
                _ChipRow(
                  label: strings('explorer.order'),
                  options: [
                    (id: 'desc', label: strings('statistics.highestFirst')),
                    (id: 'asc', label: strings('statistics.lowestFirst')),
                  ],
                  selected: _direction,
                  onSelect: (value) => setState(() => _direction = value),
                ),
                const SizedBox(height: 10),
                _ChipRow(
                  label: strings('explorer.rows'),
                  options: [
                    for (final limit in _limits)
                      (id: '$limit', label: strings.plural('statistics.nRows', limit)),
                  ],
                  selected: '$_limit',
                  onSelect: (value) => setState(() => _limit = int.parse(value)),
                ),
                const SizedBox(height: 10),
                _ChipRow(
                  label: strings('explorer.shape'),
                  options: [
                    for (final view in _views) (id: view, label: strings('explorer.view.$view')),
                  ],
                  selected: _view,
                  onSelect: (value) => setState(() => _view = value),
                ),
              ],

              const SizedBox(height: 18),
              Row(
                children: [
                  Expanded(
                    child: FilledButton(
                      onPressed: _metrics.isEmpty || _running ? null : _run,
                      style: FilledButton.styleFrom(
                        backgroundColor: PremierColors.of(context).brand,
                      ),
                      child: _running
                          ? const SizedBox(
                              height: 16,
                              width: 16,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : Text(strings('explorer.run')),
                    ),
                  ),
                  if (_result != null) ...[
                    const SizedBox(width: 10),
                    OutlinedButton.icon(
                      onPressed: _save,
                      icon: const Icon(Signs.bookmarkAdd, size: 18),
                      label: Text(strings('explorer.save')),
                    ),
                  ],
                ],
              ),

              if (_error != null) ...[
                const SizedBox(height: 18),
                SectionCard(
                  child: Text(
                    _error!.message,
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(color: PremierColors.of(context).negative),
                  ),
                ),
              ],

              if (_result != null) ...[
                const SizedBox(height: 18),
                SectionCard(
                  child: AnalysisBlock(result: _result!, view: _view),
                ),
              ],

              if (_result == null && _error == null) ...[
                const SizedBox(height: 40),
                StateBlock(
                  state: LoadState.empty,
                  title: strings('explorer.nothingYet'),
                  body: strings('explorer.nothingYetBody'),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

/// A row that opens a picker and shows what is currently picked.
class _Chooser extends StatelessWidget {
  const _Chooser({required this.label, required this.value, required this.empty, this.onTap});

  final String label;
  final String value;
  final bool empty;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        decoration: BoxDecoration(
          color: context.shades.up,
          borderRadius: BorderRadius.circular(Corner.inner),
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontSize: TypeStep.zero, color: colors.muted),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    value,
                    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                      fontSize: TypeStep.one,
                      color: empty ? colors.subtle : colors.text,
                    ),
                  ),
                ],
              ),
            ),
            Icon(Signs.down, size: 20, color: colors.subtle),
          ],
        ),
      ),
    );
  }
}

/// A labelled row of single-choice chips.
class _ChipRow extends StatelessWidget {
  const _ChipRow({
    required this.label,
    required this.options,
    required this.selected,
    required this.onSelect,
  });

  final String label;
  final List<({String id, String label})> options;
  final String selected;
  final void Function(String) onSelect;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: Theme.of(context).textTheme.labelSmall),
      const SizedBox(height: 8),
      Wrap(
        spacing: 8,
        runSpacing: 8,
        children: [
          for (final option in options)
            ChoiceChip(
              label: Text(option.label),
              selected: option.id == selected,
              onSelected: (_) => onSelect(option.id),
            ),
        ],
      ),
    ],
  );
}
