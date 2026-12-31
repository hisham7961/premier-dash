/// "Where did this number come from?" — answered beside the number, V3 §29.
///
/// The web attaches `MetricNotes` under every finance section and resolves each figure
/// through `MetricHint`, so a reader at a desk reads the derivation without leaving the
/// figure. The handset published the same catalogue as one index screen under More, and a
/// reader had to leave the figure to reach it. Nothing was unexplained; the explanation was
/// one tap too far away. The owner asked for parity, and this is it.
///
/// ## What this is NOT
///
/// It is not a second copy of the dictionary. Every word shown here is a field of
/// `GET /api/v1/kpis/definitions` — the same answer the web's `useMetricDictionary` loads as
/// its `kpis` source and the same answer `definitions_screen.dart` lists — read into
/// [KpiDefinition] by the model that screen already uses. §29's one rule is that a formula
/// shown must be the formula computed, and the way to keep that true on two clients is for
/// neither of them to hold a formula of its own. The Arabic comes from the dictionary's own
/// `name_ar` / `formula_ar` / `caution_ar`; nothing here translates anything.
///
/// ## Why the figure's own entry, and not an inline note
///
/// §29 asks for the hint "beneath the relevant card" and, in the same breath, not to
/// overload the interface. On a 390-point phone a sentence of grey type under each of eight
/// dense tiles is most of a screen, so the hint is a marker on the tile and a sheet behind
/// it: ⓘ where the figure is, the figure's own entry when it is pressed. The server's own
/// controller anticipated exactly this — "the UI puts this behind the ⓘ on each card".
///
/// ## Permission filtering decides whether there is a marker at all
///
/// The catalogue is filtered server-side to the reader's grants (`KpiDefinitions::visibleTo`),
/// so a figure this reader may not see has no entry. A tile whose key the catalogue does not
/// carry therefore shows no marker — never an empty sheet, and never a marker that opens
/// nothing. That is also the honest behaviour when the request fails: no dictionary, no
/// markers, and the figures above them are unaffected.
///
/// ## Why there is no cache behind this
///
/// The web keys its catalogue cache by company scope and empties it on sign-out, because
/// what it holds is permission-filtered and the next reader on that tab is not this one
/// (`metric-dictionary-cache-outlives-reader-and-company-scope`). The handset has no
/// reader-scoped reset registry to hang a module cache on — the one teardown that exists,
/// `AuthController._endSession`, is reached by nothing from here — so rather than key a
/// cache in a way that could outlive a reader, the dictionary is held in the state of the
/// scope widget and dies with the screen that installed it. A sign-out replaces the whole
/// tree below `homeFor`, so there is no reader-crossing path at all. The cost is one request
/// per screen that asks, and the endpoint's answer depends on the reader alone — no company
/// scope and no period go into it — so there is nothing a company switch can make stale.
library;

import 'dart:math' as math;

import 'package:flutter/rendering.dart' show BoxHitTestResult, RenderProxyBox;
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/definitions.dart';
import '../kit/kit.dart' hide Figure;
import 'primitives.dart';

/// The fields of one entry, in the order they answer the reader's questions: what is it made
/// of, how is it worked out, which date, which currency, and when is there no answer.
///
/// The index screen and the sheet show the same fields in the same order from the same
/// catalogue, because they are the same explanation reached by two routes.
const List<(String, String)> metricDefinitionFields = [
  ('source', 'definitions.source'),
  ('formula', 'definitions.formula'),
  ('date_basis', 'definitions.dateBasis'),
  ('currency', 'definitions.currency'),
  ('unavailable_when', 'definitions.unavailableWhen'),
];

/// The catalogue, loaded once for everything below it.
///
/// Installed by a screen that shows figures; [MetricHint] and [MetricTile] read it from the
/// context and render nothing when it is absent, so a screen that does not install one keeps
/// exactly the behaviour it had before this existed.
class MetricDictionaryScope extends StatefulWidget {
  const MetricDictionaryScope({super.key, required this.load, required this.child, this.reader});

  /// Reads `GET /api/v1/kpis/definitions`. In the app this is
  /// `() => auth.analytics.definitionCatalogue()`; in a test it is whatever answers in its
  /// place.
  ///
  /// A closure rather than a tear-off of that getter chain, and the difference is not style:
  /// `AuthController.analytics` throws `StateError` when no server is configured, so a
  /// tear-off evaluates it while the screen is building and takes the screen down with it —
  /// measured on `compile_test.dart`, which drives every auth stage with no client attached.
  /// Called from [_fetch] inside the guard, where no server means no dictionary and no
  /// markers, which is the same thing a refusal means.
  final Future<DefinitionsAnswer> Function() load;

  /// Who the catalogue was fetched for, when the caller has a name for them.
  ///
  /// The answer is permission-filtered and nothing else, so this is the only thing that can
  /// make it stale. A change refetches. It is a belt to the braces of the widget's own
  /// lifetime: signing out replaces the tree below `homeFor`, which disposes this state and
  /// the catalogue with it.
  final String? reader;

  final Widget child;

  /// One figure's entry, or null when the reader may not see that figure, when the
  /// catalogue has not arrived, or when no scope is installed above [context].
  ///
  /// Reading it registers a dependency, so a tile built before the answer arrives paints its
  /// marker when it does.
  static KpiDefinition? entryOf(BuildContext context, String? key) {
    if (key == null || key.isEmpty) return null;

    return context.dependOnInheritedWidgetOfExactType<_MetricDictionary>()?.byKey[key];
  }

  @override
  State<MetricDictionaryScope> createState() => _MetricDictionaryScopeState();
}

class _MetricDictionaryScopeState extends State<MetricDictionaryScope> {
  Map<String, KpiDefinition> _byKey = const {};

  @override
  void initState() {
    super.initState();
    _fetch();
  }

  @override
  void didUpdateWidget(MetricDictionaryScope old) {
    super.didUpdateWidget(old);
    // Deliberately not on `load`: the repository is constructed on each access of
    // `auth.analytics`, so the tear-off is a different object on every build and comparing
    // it would refetch the catalogue once per frame.
    if (old.reader != widget.reader) {
      _byKey = const {};
      _fetch();
    }
  }

  Future<void> _fetch() async {
    final asked = widget.reader;

    try {
      final answer = await widget.load();
      if (!mounted || widget.reader != asked) return;

      setState(() {
        _byKey = {for (final entry in answer.definitions) entry.key: entry};
      });
    } catch (_) {
      // Everything, not `on Exception`: `StateError` for no server configured is an Error
      // rather than an Exception, and a screen full of figures must not be taken down by the
      // absence of the sentences under them. A missing dictionary is not an error worth
      // showing either: the markers do not appear and every figure above them is
      // unaffected. The reader loses an explanation they can still reach from More, not a
      // number.
      if (!mounted || widget.reader != asked) return;
      setState(() => _byKey = const {});
    }
  }

  @override
  Widget build(BuildContext context) => _MetricDictionary(byKey: _byKey, child: widget.child);
}

class _MetricDictionary extends InheritedWidget {
  const _MetricDictionary({required this.byKey, required super.child});

  final Map<String, KpiDefinition> byKey;

  @override
  bool updateShouldNotify(_MetricDictionary old) => !identical(old.byKey, byKey);
}

/// The ⓘ beside a figure, or nothing at all.
///
/// Nothing at all is the common case and the important one: no scope installed, catalogue
/// not arrived, or — the one that matters — a figure this reader's role hides, which the
/// server answers by leaving it out of the catalogue entirely.
class MetricHint extends StatelessWidget {
  const MetricHint({super.key, required this.metricKey, this.size = 14});

  /// The dictionary key, e.g. `gross_profit` — the same key the web's hint resolves.
  final String? metricKey;

  final double size;

  @override
  Widget build(BuildContext context) {
    final entry = MetricDictionaryScope.entryOf(context, metricKey);
    if (entry == null) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return _Reach(
      child: Semantics(
        button: true,
        // Named for the figure, so a reader moving through a grid of eight tiles by voice
        // hears which one each marker explains rather than "button" eight times.
        label: '${strings('hint.open')} — ${entry.titleIn(strings.locale.languageCode)}',
        child: Tooltip(
          message: strings('hint.open'),
          child: InkResponse(
            onTap: () => showMetricHints(context, [entry]),
            radius: size + 8,
            // A 14-point glyph with 4 points of padding on each side, which is 22 points of a
            // dense tile's label line — measured, because the first version took 30 and pushed
            // a label that fitted at one and a half times the text size over into an ellipsis.
            // [_Reach] takes the thumb that lands beside it, without a point more in the line.
            child: Padding(
              padding: const EdgeInsets.all(4),
              child: Icon(Signs.info, size: size, color: colors.subtle),
            ),
          ),
        ),
      ),
    );
  }
}

/// Opens what [metricKey] means, for a row that leads to its own explanation wherever it is pressed. Null where the
/// reader's catalogue has nothing on it.
VoidCallback? explains(BuildContext context, String? metricKey) =>
    switch (MetricDictionaryScope.entryOf(context, metricKey)) {
      final entry? => () => showMetricHints(context, [entry]),
      null => null,
    };

/// The marker for a whole card, where the figures in it are rows rather than tiles.
///
/// The web's shape: one disclosure under the card, one entry per figure in it. Keys the
/// catalogue does not carry are dropped, and when none of them survives there is no marker —
/// an empty "how is this measured?" is worse than no offer, because the reader opens it to
/// find out they cannot find out.
class MetricHintGroup extends StatelessWidget {
  const MetricHintGroup({super.key, required this.metrics, this.size = 18});

  final List<String> metrics;
  final double size;

  @override
  Widget build(BuildContext context) {
    final known = <KpiDefinition>[];
    final seen = <String>{};
    for (final key in metrics) {
      if (!seen.add(key)) continue;
      final entry = MetricDictionaryScope.entryOf(context, key);
      if (entry != null) known.add(entry);
    }

    if (known.isEmpty) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return _Reach(
      child: Semantics(
        button: true,
        label: strings('hint.card'),
        child: Tooltip(
          message: strings('hint.card'),
          child: InkResponse(
            onTap: () => showMetricHints(context, known, title: strings('hint.card')),
            radius: size + 6,
            child: Padding(
              padding: const EdgeInsets.all(6),
              child: Icon(Signs.info, size: size, color: colors.subtle),
            ),
          ),
        ),
      ),
    );
  }
}

/// The entries behind a marker, as a sheet.
///
/// One figure opens on its own name; a card's marker opens on the card's heading with each
/// figure under its own. The last line points at the index under More, which this does not
/// replace: the sheet explains the figure in front of the reader, the index answers "what
/// else is there".
Future<void> showMetricHints(BuildContext context, List<KpiDefinition> entries, {String? title}) {
  final strings = Strings.of(context);
  final locale = strings.locale.languageCode;

  // One figure is what its sheet is called; of several each begins with its own name.
  final only = title == null && entries.length == 1 ? entries.single.titleIn(locale) : null;

  return openSheet<void>(
    context,
    title: title ?? only,
    half: entries.length > 2 ? 0.7 : 0.56,
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final entry in entries) ...[
          if (only == null)
            Text(
              entry.titleIn(locale),
              textDirection: directionOf(entry.titleIn(locale)),
              textAlign: readersEdge(context),
              style: context.type.titleMedium,
            ),
          Text(
            // The identifier, which is what an export column or an API answer calls this
            // figure. Always left to right: it is code, not prose.
            entry.key,
            textDirection: TextDirection.ltr,
            textAlign: readersEdge(context),
            style: context.type.labelSmall?.copyWith(color: context.shades.text3),
          ),
          const SizedBox(height: Space.three),
          MetricDefinitionBody(definition: entry, locale: locale),
          // The next one begins with its own name: room parts them, and no line.
          if (entry != entries.last) const SizedBox(height: 28),
        ],
        const SizedBox(height: Space.one),
        Text(
          strings('hint.index'),
          style: context.type.labelSmall?.copyWith(color: context.shades.text3),
        ),
      ],
    ),
  );
}

/// One figure's explanation, laid out the one way this app lays it out.
///
/// Shared by the index screen and the sheet so the two cannot drift: a figure explained in
/// two places must be explained in the same words, in the same order, with the same caution.
class MetricDefinitionBody extends StatelessWidget {
  const MetricDefinitionBody({super.key, required this.definition, required this.locale});

  final KpiDefinition definition;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final caution = definition.say('caution', locale);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final (field, labelKey) in metricDefinitionFields)
          if (definition.say(field, locale) case final text?)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings(labelKey),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      fontSize: TypeStep.zero,
                      fontWeight: FontWeight.w500,
                      color: colors.muted,
                    ),
                  ),
                  const SizedBox(height: 2),
                  // An English sentence inside the Arabic page keeps its own punctuation at
                  // its own end: the catalogue falls back to English where a translation is
                  // missing, so mixed direction is the normal case here, not an edge one.
                  Text(
                    text,
                    textDirection: directionOf(text),
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontSize: TypeStep.one),
                  ),
                ],
              ),
            ),
        if (caution != null)
          StateLine([Caution(title: strings('definitions.caution'), body: caution)], inFull: true),
      ],
    );
  }
}

/// A small mark that is met by a thumb: a touch within 24 points of its middle is its own, as far as the line it stands
/// in reaches, and it takes no more room for it.
class _Reach extends SingleChildRenderObjectWidget {
  const _Reach({required super.child});

  @override
  RenderProxyBox createRenderObject(BuildContext context) => _RenderReach();
}

class _RenderReach extends RenderProxyBox {
  @override
  bool hitTest(BoxHitTestResult result, {required Offset position}) {
    final beyond = math.max(0.0, (48 - size.shortestSide) / 2);
    if (size.isEmpty || !(Offset.zero & size).inflate(beyond).contains(position)) return false;
    return super.hitTest(result, position: size.center(Offset.zero));
  }
}
