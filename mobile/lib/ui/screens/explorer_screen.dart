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
import '../kit/kit.dart';
import '../widgets/analysis.dart';
import '../widgets/primitives.dart' show ProseText, ScreenTitle;
import '../widgets/states.dart';
import 'filter_sheet.dart';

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
    // Some hundred of them: found by their words, since nobody scrolls through that many.
    var asked = '';
    bool isAsked(MetricInfo one) =>
        asked.isEmpty || '${one.name(arabic)} ${one.about(arabic)}'.toLowerCase().contains(asked);

    await openSheet<void>(
      context,
      title: strings('explorer.figures'),
      about: strings('explorer.figuresHint'),
      half: 0.75,
      builder: (context) => StatefulBuilder(
        builder: (context, turn) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            FindField(
              says: strings('app.search'),
              onChanged: (words) => turn(() => asked = words.trim().toLowerCase()),
            ),
            if (!available.any(isAsked))
              Blank(
                title: strings('search.nothing', {'term': asked}),
                sign: Signs.search,
                room: Room.row,
              ),
            for (final (group, own) in [
              for (final MapEntry(:key, :value) in groups.entries)
                (key, value.where(isAsked).toList()),
            ].where((one) => one.$2.isNotEmpty)) ...[
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: Text(
                  strings.or('metricGroup.$group', group),
                  style: context.type.labelLarge?.copyWith(color: context.shades.text2),
                ),
              ),
              Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final metric in own)
                    Tooltip(
                      message: metric.about(arabic),
                      child: Choice(
                        metric.name(arabic),
                        isOn: _metrics.contains(metric.id),
                        onChange: (isOn) => turn(
                          () => setState(() {
                            isOn ? _metrics.add(metric.id) : _metrics.remove(metric.id);
                            // A breakdown the remaining figures cannot carry is dropped, and not sent and refused.
                            _dimensions.removeWhere((one) => !_supported(available).contains(one));
                          }),
                        ),
                      ),
                    ),
                ],
              ),
            ],
          ],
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
    // A breakdown the imported data cannot carry is there with its reason: never missing without a word, and never
    // answering with an empty table.
    String? whyNot(DimensionInfo one) => !one.available
        ? one.unavailableReason ?? strings('explorer.dimensionUnavailable')
        : supported.contains(one.id)
        ? null
        : strings('explorer.dimensionUnsupported');
    final refused = <String, List<DimensionInfo>>{};
    for (final one in vocabulary.dimensions) {
      if (whyNot(one) case final why?) refused.putIfAbsent(why, () => []).add(one);
    }

    await openSheet<void>(
      context,
      title: strings('explorer.breakdown'),
      about: strings('explorer.breakdownHint'),
      half: 0.7,
      builder: (context) => StatefulBuilder(
        builder: (context, turn) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final one in vocabulary.dimensions)
                  if (whyNot(one) == null)
                    Choice(
                      one.name(arabic),
                      isOn: _dimensions.contains(one.id),
                      onChange: (isOn) => turn(
                        () => setState(
                          () => isOn ? _dimensions.add(one.id) : _dimensions.remove(one.id),
                        ),
                      ),
                    ),
              ],
            ),
            for (final MapEntry(key: why, value: own) in refused.entries)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  ProseText(
                    why,
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                  Wrap(
                    spacing: Space.two,
                    runSpacing: Space.two,
                    children: [
                      for (final one in own) Choice(one.name(arabic), isOn: false, onChange: null),
                    ],
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  /// Over which days it is cut, which come first, how many, and as what it is drawn.
  void _pickWays() {
    openSheet<void>(
      context,
      title: Strings.of(context)('explorer.how'),
      fits: true,
      builder: (context) => StatefulBuilder(
        builder: (context, turn) {
          final strings = Strings.of(context);
          Widget named<T>(String name, List<(T, String)> choices, T chosen, ValueChanged<T> set) =>
              NamedField(
                strings(name),
                child: Segments<T>(
                  isWide: true,
                  choices: choices,
                  chosen: chosen,
                  onChoose: (value) => turn(() => setState(() => set(value))),
                ),
              );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              named<String>(
                'explorer.bucket',
                [
                  for (final one in _grains)
                    (one, strings(one == 'none' ? 'explorer.noBucket' : 'grain.$one')),
                ],
                _grain,
                (value) => _grain = value,
              ),
              named<String>(
                'explorer.order',
                [
                  ('desc', strings('statistics.highestFirst')),
                  ('asc', strings('statistics.lowestFirst')),
                ],
                _direction,
                (value) => _direction = value,
              ),
              named<int>(
                'explorer.rows',
                [for (final one in _limits) (one, strings.plural('statistics.nRows', one))],
                _limit,
                (value) => _limit = value,
              ),
              named<String>(
                'explorer.shape',
                [for (final one in _views) (one, strings('explorer.view.$one'))],
                _view,
                (value) => _view = value,
              ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _save() async {
    final said = await openSheet<({String name, String about, bool isShared})>(
      context,
      title: Strings.of(context)('explorer.saveTitle'),
      fits: true,
      builder: (context) => const _SaveForm(),
    );
    if (said == null || !mounted) return;

    try {
      await widget.auth.intelligence.save(
        name: said.name,
        description: said.about.isEmpty ? null : said.about,
        shared: said.isShared,
        definition: _ran ?? _definition,
      );
      if (mounted) toast(context, Strings.of(context)('explorer.saved'));
    } on ApiException catch (cause) {
      if (mounted) toast(context, cause.message);
    }
  }

  Future<void> _openSaved() async {
    final chosen = await openSheet<SavedAnalysis>(
      context,
      title: Strings.of(context)('explorer.savedTitle'),
      builder: (context) => _Saved(widget.auth),
    );
    if (chosen == null || !mounted) return;
    setState(() => _adopt(chosen.definition));
    await _run();
  }

  /// Something was chosen since the answer below was worked out.
  bool get _isNewer => _ran == null || '$_ran' != '$_definition';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CenterLight(
      HouseCenter.sales,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings('explorer.title')),
          actions: [
            RoundAct(Signs.bookmark, says: strings('explorer.savedTitle'), onPressed: _openSaved),
            FilterButton(filters: widget.filters),
          ],
        ),
        body: AsyncView<_Vocabulary>(
          key: _vocabulary,
          skeleton: const PageShape(),
          load: () async {
            final query = widget.filters.analyticsQuery;
            final metrics = await widget.auth.intelligence.metrics(query);
            final dimensions = await widget.auth.intelligence.dimensions(query);
            return (metrics: metrics, dimensions: dimensions);
          },
          builder: (context, vocabulary, state) => _page(context, vocabulary),
        ),
      ),
    );
  }

  Widget _page(BuildContext context, _Vocabulary vocabulary) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final figures = vocabulary.metrics.where((one) => _metrics.contains(one.id)).toList();
    final groups = vocabulary.dimensions.where((one) => _dimensions.contains(one.id)).toList();
    final result = _result;
    final asks = figures.isEmpty
        ? strings('explorer.pickFigures')
        : formats.list([for (final one in figures) one.name(arabic)]);
    final by = groups.isEmpty
        ? strings('explorer.noBreakdown')
        : formats.list([for (final one in groups) one.name(arabic)]);
    final ways = [
      strings(_grain == 'none' ? 'explorer.noBucket' : 'grain.$_grain'),
      strings(_direction == 'desc' ? 'statistics.highestFirst' : 'statistics.lowestFirst'),
      strings.plural('statistics.nRows', _limit),
      strings('explorer.view.$_view'),
    ].join(' · ');
    // Only revenue and the invoiced total have a gross sibling recorded against them. An average order value, a margin
    // or a profit is worked out of net columns and stays net whatever is chosen, and a gross revenue beside a net
    // average reads as one basis unless it is said.
    final stayed = widget.filters.tax == 'excluding'
        ? const <MetricInfo>[]
        : figures.where((one) => one.staysNetUnderGross).toList();
    final staysNet = stayed.isEmpty
        ? null
        : strings('explorer.staysNet', {
            'metrics': formats.list([for (final one in stayed) one.name(arabic)]),
          });
    void pickFigures() => _pickMetrics(vocabulary.metrics);
    final pickGroups = _metrics.isEmpty ? null : () => _pickDimensions(vocabulary);

    return PageBody(
      hasSides: true,
      isMain: _isNewer,
      // Once there is an answer, it leads, and the question is one line over it.
      scope: result == null
          ? null
          : ScopeLine(
              [
                ScopePick(label: strings('explorer.figures'), value: asks, onTap: pickFigures),
                ScopePick(label: strings('explorer.breakdown'), value: by, onTap: pickGroups),
                ScopePick(
                  label: strings('explorer.how'),
                  value: ways,
                  sign: Signs.tune,
                  isBare: true,
                  onTap: _pickWays,
                ),
              ],
              notes: [?staysNet],
            ),
      doings: [
        if (result != null && !_isNewer)
          Doing(strings('explorer.save'), Signs.bookmarkAdd, _save)
        else ...[
          Doing(
            strings('explorer.run'),
            Signs.insight,
            _metrics.isEmpty ? null : _run,
            isUnderWay: _running,
          ),
          if (result != null) Doing(strings('explorer.save'), Signs.bookmarkAdd, _save),
        ],
      ],
      pieces: [
        if (_error case final error?)
          Tile(
            matter: (hues) => hues.coral,
            child: ProseText(
              error.message,
              style: context.type.bodyMedium?.copyWith(color: context.shades.critical),
            ),
          ),
        if (result == null)
          _Bench(
            asks: asks,
            by: by,
            ways: ways,
            hasFigures: figures.isNotEmpty,
            note: staysNet,
            onFigures: pickFigures,
            onGroups: pickGroups,
            onWays: _metrics.isEmpty ? null : _pickWays,
          )
        else
          _Answer(result, view: _view),
      ],
    );
  }
}

/// The question while it is being put together: what is asked for, by what it is split, and how it is shown.
class _Bench extends StatelessWidget {
  const _Bench({
    required this.asks,
    required this.by,
    required this.ways,
    required this.hasFigures,
    required this.note,
    required this.onFigures,
    required this.onGroups,
    required this.onWays,
  });

  final String asks;
  final String by;
  final String ways;
  final bool hasFigures;
  final String? note;
  final VoidCallback onFigures;
  final VoidCallback? onGroups;
  final VoidCallback? onWays;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      matter: (hues) => hues.violet,
      title: strings('explorer.question'),
      about: strings('explorer.intro'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            _Part(
              Signs.insight,
              strings('explorer.figures'),
              asks,
              isLit: !hasFigures,
              onTap: onFigures,
            ),
            _Part(Signs.rows, strings('explorer.breakdown'), by, onTap: onGroups),
            _Part(Signs.tune, strings('explorer.how'), ways, onTap: onWays),
            if (note case final note?)
              ProseText(note, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          ],
        ),
      ),
    );
  }
}

/// One part of the question. The one that is still wanted is lit.
class _Part extends StatelessWidget {
  const _Part(this.sign, this.name, this.value, {required this.onTap, this.isLit = false});

  final IconData sign;
  final String name;
  final String value;
  final VoidCallback? onTap;
  final bool isLit;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final (ground, ink) = isLit ? (shades.signal, shades.onSignal) : (shades.up, shades.text);
    final isOff = onTap == null;

    return Semantics(
      button: true,
      enabled: !isOff,
      child: Material(
        color: ground,
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.three),
            child: Row(
              spacing: Space.three,
              children: [
                Icon(sign, size: 20, color: isOff ? shades.text3 : ink),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        name,
                        style: context.type.bodySmall?.copyWith(color: isLit ? ink : shades.text2),
                      ),
                      Text(
                        value,
                        style: context.type.titleSmall?.copyWith(color: isOff ? shades.text3 : ink),
                      ),
                    ],
                  ),
                ),
                if (!isOff) Icon(Signs.onward, size: 18, color: ink),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Answer extends StatelessWidget {
  const _Answer(this.result, {required this.view});

  final AnalysisResult result;
  final String view;

  @override
  Widget build(BuildContext context) {
    final leads = !result.isEmpty && AnalysisLead.isFor(result);
    final isCourse = AnalysisBlock.isCourse(result, view);

    return Sides([
      if (leads) AnalysisLead(result: result),
      if (!leads || !result.isSingleFigure)
        Tile(
          child: leads
              ? AnalysisRanking(result: result, first: 12, showBars: view != 'table')
              : AnalysisBlock(result: result, view: view, first: 12, saysScope: false),
        ),
      Aside(
        Tile(
          child: AnalysisConditionsNote(
            result: result,
            plotted: isCourse ? result.metrics.firstOrNull : null,
            andSources: true,
          ),
        ),
      ),
    ]);
  }
}

/// What a question is called when it is kept, and whether colleagues may run it.
class _SaveForm extends StatefulWidget {
  const _SaveForm();

  @override
  State<_SaveForm> createState() => _SaveFormState();
}

class _SaveFormState extends State<_SaveForm> {
  final _name = TextEditingController();
  final _about = TextEditingController();
  bool _isShared = false;

  @override
  void dispose() {
    _name.dispose();
    _about.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        NamedField(
          strings('explorer.name'),
          child: TextField(controller: _name, autofocus: true, onChanged: (_) => setState(() {})),
        ),
        NamedField(
          strings('explorer.description'),
          isAsked: false,
          child: TextField(controller: _about, maxLines: 2),
        ),
        SwitchListTile(
          value: _isShared,
          contentPadding: EdgeInsets.zero,
          title: Text(strings('explorer.share')),
          subtitle: Text(strings('explorer.shareHint'), style: context.type.bodySmall),
          onChanged: (value) => setState(() => _isShared = value),
        ),
        Act(
          strings('explorer.save'),
          kind: ActKind.main,
          isWide: true,
          onPressed: _name.text.trim().isEmpty
              ? null
              : () => Navigator.of(context)
                    .pop((name: _name.text.trim(), about: _about.text.trim(), isShared: _isShared)),
        ),
      ],
    );
  }
}

/// The questions that were kept, one's own and those of colleagues.
class _Saved extends StatefulWidget {
  const _Saved(this.auth);

  final AuthController auth;

  @override
  State<_Saved> createState() => _SavedState();
}

class _SavedState extends State<_Saved> {
  late Future<List<SavedAnalysis>> _all = widget.auth.intelligence.saved();

  Future<void> _remove(SavedAnalysis one) async {
    await widget.auth.intelligence.remove(one.id);
    if (mounted) setState(() => _all = widget.auth.intelligence.saved());
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    return FutureBuilder<List<SavedAnalysis>>(
      future: _all,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) return Shape.rows(4);
        final all = snapshot.data ?? const <SavedAnalysis>[];
        if (all.isEmpty) return Blank(title: strings('explorer.noneSaved'), room: Room.row);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in all)
              EntryRow(
                name: one.name,
                about: [
                  if (one.description.isNotEmpty) one.description,
                  if (!one.mine && one.author != null)
                    strings('explorer.sharedBy', {'name': one.author}),
                  if (one.lastRunAt != null)
                    strings('explorer.lastRun', {'when': formats.dateTime(one.lastRunAt)}),
                ].join(' · '),
                figure: one.mine
                    ? RoundAct(
                        Signs.trash,
                        says: strings('app.delete'),
                        ink: context.shades.critical,
                        onPressed: () => _remove(one),
                      )
                    : null,
                onTap: () => Navigator.of(context).pop(one),
              ),
          ],
        );
      },
    );
  }
}
