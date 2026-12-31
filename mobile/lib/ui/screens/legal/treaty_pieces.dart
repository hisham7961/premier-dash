/// What the pages of the treaties draw: a country with its ways to the others, and the rates of a
/// treaty from version to version.
///
/// A whole way is a treaty in force, a hatched one a treaty on record that is not, and to a country
/// nobody looked at there is no way. That none is drawn never says that there is no treaty.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import 'area_pieces.dart' show SmallWords;
import 'dated_records.dart' show periodOf;
import 'market_pieces.dart' show Rights;

/// The version that counts is the one in force, or else the one nearest to it.
Json? standingVersion(Json treaty) {
  final versions = rowsOf(treaty['versions']);

  return versions.where((version) => version['state'] == 'active').firstOrNull ??
      versions.firstOrNull;
}

/// The version of a treaty that has a step before it until its rates count: one that was checked is
/// nearer than a draft.
Json? waitingVersion(Json treaty) {
  final versions = rowsOf(treaty['versions']);

  return versions.where((version) => version['state'] == 'verified').firstOrNull ??
      versions.where((version) => version['state'] == 'draft').firstOrNull;
}

/// Whether the next step of a version is this reader's: a draft is checked and an approval asked for by whoever keeps the
/// countries, and what was approved is put in force by whoever approves rules.
bool isMyStep(AuthController auth, Json version) => switch (version['state']) {
  'draft' => auth.may('legal.manage_jurisdictions'),
  'verified' => switch (mapOrNull(version['approval'])) {
    null => auth.may('legal.manage_jurisdictions'),
    final approval => approval['status'] != 'pending' && auth.may('legal.approve_rules'),
  },
  _ => false,
};

String stateOfVersion(Strings strings, Json version) =>
    strings('legal.crossBorder.treaty.versionState.${version['state']}');

/// What a rate asks for before it holds: the article, the share that must be held, whose income it is.
String termsOfRate(Strings strings, Json rate) {
  String said(String key, [Map<String, Object?> args = const {}]) =>
      strings('legal.crossBorder.treaty.$key', args);

  return together(strings, [
    said('rateLine', {'article': named(rate['article'])}),
    if (rate['minimum_shareholding_percent'] != null)
      said('ifHeld', {'share': percentText(rate['minimum_shareholding_percent'])}),
    if (rate['requires_beneficial_owner'] == true) said('ifOwn'),
    named(rate['condition_note']),
  ]);
}

// ─── One country and its ways ───

/// One country and its ways to the others.
class TreatyWays extends StatefulWidget {
  const TreatyWays({super.key, required this.home, required this.pairs, required this.onOpen});

  final String home;

  /// `{country, coverage, treaties}`, as the server answers them.
  final List<Json> pairs;

  /// Opens the treaties of a pair.
  final void Function(Json pair) onOpen;

  @override
  State<TreatyWays> createState() => _TreatyWaysState();
}

class _TreatyWaysState extends State<TreatyWays> {
  /// As many names as are read in one look. The rest is one press away.
  static const _few = 12;

  bool _showsAll = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    List<Json> those(String coverage) => [
      for (final pair in widget.pairs)
        if (pair['coverage'] == coverage) pair,
    ];
    final joined = [...those('in_force'), ...those('recorded_and_not_in_force')];
    final others = those('none_on_record');
    final shown = _showsAll || others.length <= _few ? others : others.take(_few - 2).toList();
    String countryOf(Json pair) => nameOf(strings, pair['country']) ?? '';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                flex: 4,
                child: Container(
                  constraints: const BoxConstraints(minHeight: 72),
                  alignment: AlignmentDirectional.centerStart,
                  padding: const EdgeInsets.all(Space.three),
                  decoration: bead(context, context.shades.bone, corner: Corner.inner),
                  child: NameText(
                    widget.home,
                    style: context.type.titleMedium?.copyWith(color: context.shades.onBone),
                  ),
                ),
              ),
              Expanded(
                flex: 7,
                child: joined.isEmpty
                    ? const SizedBox.shrink()
                    : Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        spacing: Space.two,
                        children: [
                          for (final pair in joined)
                            _Way(
                              countryOf(pair),
                              word: strings('legal.crossBorder.treaty.state.${pair['coverage']}'),
                              isWhole: pair['coverage'] == 'in_force',
                              onTap: rowsOf(pair['treaties']).isEmpty
                                  ? null
                                  : () => widget.onOpen(pair),
                            ),
                        ],
                      ),
              ),
            ],
          ),
        ),
        if (others.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              Text(
                strings('legal.crossBorder.treaty.state.none_on_record'),
                style: context.type.labelLarge,
              ),
              Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final pair in shown)
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: Space.three,
                        vertical: Space.two,
                      ),
                      decoration: bead(context, null, edge: context.shades.edge),
                      child: NameText(countryOf(pair), style: context.type.bodyMedium),
                    ),
                ],
              ),
              if (shown.length < others.length)
                WordLink.folds(
                  strings('legal.inbox.showAll'),
                  isOpen: false,
                  onPressed: () => setState(() => _showsAll = true),
                ),
            ],
          ),
      ],
    );
  }
}

/// The way to one country and the country at its end.
class _Way extends StatelessWidget {
  const _Way(this.name, {required this.word, required this.isWhole, required this.onTap});

  final String name;
  final String word;
  final bool isWhole;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final sky = context.hues.sky;
    final ink = isWhole ? sky.on : context.shades.text;

    return Semantics(
      button: onTap != null,
      label: together(Strings.of(context), [name, word]),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Row(
          children: [
            Expanded(
              flex: 2,
              child: SizedBox(
                height: 14,
                child: isWhole ? ColoredBox(color: sky.hue) : Hatched(color: sky.hue, step: 5),
              ),
            ),
            Expanded(
              flex: 5,
              child: Container(
                constraints: const BoxConstraints(minHeight: 56),
                padding: const EdgeInsets.all(Space.three),
                decoration: isWhole
                    ? bead(context, sky.hue, corner: Corner.inner)
                    : bead(context, null, corner: Corner.inner, edge: sky.hue),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    NameText(name, style: context.type.titleSmall?.copyWith(color: ink)),
                    Text(word, style: context.type.bodySmall?.copyWith(color: ink)),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// ─── The rates of a treaty ───

/// The rates of a treaty from one version to the next, a line for each payment and its terms. Days run
/// from left to right: what is or was in force is whole, what is not yet is hatched, and a version
/// that says nothing of a payment leaves its place open.
class RatesOverVersions extends StatelessWidget {
  const RatesOverVersions(this.versions, {super.key});

  /// In the order of their first days.
  final List<Json> versions;

  /// The versions that say how the rates run: the one in force, those that wait, and what they
  /// followed. A treaty that has none of these shows the version nearest to it.
  static List<Json> drawnOf(Json treaty) {
    final versions = rowsOf(treaty['versions']);
    int byDay(Json a, Json b) => '${a['effective_from']}'.compareTo('${b['effective_from']}');
    final running = [
      for (final version in versions)
        if (const ['active', 'verified', 'draft'].contains(version['state'])) version,
    ];
    if (running.isEmpty) return [?versions.firstOrNull];
    final before = [
      for (final version in versions)
        if (version['state'] == 'superseded') version,
    ]..sort(byDay);
    final drawn = [
      if (running.length < _most) ...before.reversed.take(_most - running.length),
      ...running,
    ]..sort(byDay);
    if (drawn.length <= _most) return drawn;

    // Of many drafts the one in force and those that come next are drawn.
    final active = drawn.where((one) => one['state'] == 'active');

    return [
      ...active,
      ...drawn.where((one) => one['state'] != 'active').take(_most - active.length),
    ]..sort(byDay);
  }

  static const _most = 3;

  /// A payment under the same terms is one line, whatever its rate.
  static String _lineOf(Json rate) => [
    rate['payment_kind'],
    rate['article'],
    rate['minimum_shareholding_percent'],
    rate['requires_beneficial_owner'],
    rate['condition_note'],
  ].join('|');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final way = Directionality.of(context);
    final lines = <String, Json>{
      for (final version in versions)
        for (final rate in rowsOf(version['rates'])) _lineOf(rate): rate,
    };
    Widget inColumns(List<Widget> cells) => Directionality(
      textDirection: TextDirection.ltr,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 2,
        children: [
          for (final cell in cells)
            Expanded(
              child: Directionality(textDirection: way, child: cell),
            ),
        ],
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        inColumns([
          for (final version in versions)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  stateOfVersion(strings, version),
                  style: context.type.titleSmall,
                  textAlign: TextAlign.left,
                ),
                Text(
                  periodOf(context, version),
                  style: context.type.bodySmall,
                  textAlign: TextAlign.left,
                ),
              ],
            ),
        ]),
        for (final MapEntry(key: line, value: rate) in lines.entries)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                strings('legal.crossBorder.payment.${rate['payment_kind']}'),
                style: context.type.titleSmall,
              ),
              SmallWords([termsOfRate(strings, rate)]),
              const SizedBox(height: Space.two),
              inColumns([
                for (final (at, version) in versions.indexed)
                  _Band(
                    version,
                    rowsOf(version['rates']).where((one) => _lineOf(one) == line).firstOrNull,
                    isFirst: at == 0,
                    isLast: at == versions.length - 1,
                  ),
              ]),
            ],
          ),
      ],
    );
  }
}

class _Band extends StatelessWidget {
  const _Band(this.version, this.rate, {required this.isFirst, required this.isLast});

  final Json version;
  final Json? rate;
  final bool isFirst;
  final bool isLast;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sky = context.hues.sky;
    final radius = BorderRadius.horizontal(
      left: isFirst ? const Radius.circular(Corner.inner) : Radius.zero,
      right: isLast ? const Radius.circular(Corner.inner) : Radius.zero,
    );
    final said = percentText(rate?['rate_percent']);
    if (said == null) return const SizedBox(height: _high);
    final (ground, ink) = switch (version['state']) {
      'active' => (sky.hue, sky.on),
      'superseded' => (context.shades.up, context.shades.text),
      _ => (null, context.shades.text),
    };
    final words = Container(
      constraints: const BoxConstraints(minHeight: _high),
      alignment: Alignment.centerLeft,
      padding: const EdgeInsets.symmetric(horizontal: Space.three),
      child: Text(said, style: FigureSize.head.style(context).copyWith(color: ink)),
    );

    return Semantics(
      label: together(strings, [stateOfVersion(strings, version), said]),
      excludeSemantics: true,
      child: ground == null
          ? Hatched(radius: radius, color: sky.hue.withValues(alpha: 0.34), child: words)
          : DecoratedBox(
              decoration: BoxDecoration(color: ground, borderRadius: radius),
              child: words,
            ),
    );
  }

  static const _high = 56.0;
}
