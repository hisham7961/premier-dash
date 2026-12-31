/// The kinds of data as strings of beads, each bead a source, and one of them seen from close by.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import 'trust_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    trustSay(strings, key, args);

/// How a source stands to a kind of data: it counts and that is approved, it counts by the usual rule, or it could.
enum Standing {
  firm('byChoice', 'countsHere'),
  usual('byUsual', 'countsHere'),
  open('couldCount', 'countsNot');

  const Standing(this.key, this.said);

  /// Its words in the key of the drawing, and what is said of one source.
  final String key;
  final String said;
}

/// One kind of data as the server tells it.
class Believed {
  Believed(this.told);

  final Json told;

  String get key => '${told['fact']}';
  String name(Strings strings) => wordsOf(strings, told['title']);
  bool get isTold => told['is_told'] == true;
  Json get now => mapOf(told['now']);
  bool get isApproved => now['is_approved'] == true;
  bool get mayChange => told['may_propose'] == true && isTold;
  List<Json> get choices => rowsOf(told['choices']);
  List<Json> get counted => rowsOf(now['origins']);
  List<Json> get history => rowsOf(told['history']);
  bool get waits => history.any((one) => one['state'] == 'proposed');

  /// The days ahead or behind on which somebody else counts.
  List<Json> get days => switch (rowsOf(told['days'])) {
    final all when all.length > 1 => all,
    _ => const [],
  };

  /// What counts comes first; what is no choice any more and still counts stands with it.
  late final List<(Json, Standing)> sources = () {
    final keys = {for (final one in counted) one['value']};

    return [
      for (final one in counted) (one, isApproved ? Standing.firm : Standing.usual),
      for (final one in choices)
        if (!keys.contains(one['value'])) (one, Standing.open),
    ];
  }();

  /// The one to look at first: a change that waits, then a kind that more could count for than do, then one that several
  /// count for and nobody approved, then whatever nobody approved.
  static Believed? firstOf(List<Believed> all) {
    final open = [
      for (final one in all)
        if (one.isTold && !one.isApproved) one,
    ];

    return all.where((one) => one.waits).firstOrNull ??
        open.where((one) => one.choices.length > one.counted.length).firstOrNull ??
        open.where((one) => one.choices.length > 1).firstOrNull ??
        open.firstOrNull ??
        all.firstOrNull;
  }
}

String whoCounts(Strings strings, List<Json> origins) => origins.isEmpty
    ? _t(strings, 'nobody')
    : together(strings, [for (final one in origins) isolated(wordsOf(strings, one['title']))]);

/// The days a choice holds on, or null for all of them.
String? holdsOn(BuildContext context, Json one) {
  final strings = Strings.of(context);
  String day(Object? on) => isolated(formatsOf(context).dayInList('$on'));

  return switch ((one['from'], one['to'])) {
    (null, null) => null,
    (null, final to) => _t(strings, 'untilOn', {'to': day(to)}),
    (final from, null) => _t(strings, 'fromOn', {'from': day(from)}),
    (final from, final to) => _t(strings, 'fromTo', {'from': day(from), 'to': day(to)}),
  };
}

/// One source on a string: whole where it is approved, a ring by the usual rule, small and faint where it only could count.
class _Bead extends StatelessWidget {
  const _Bead(this.standing, this.size);

  final Standing standing;
  final double size;

  @override
  Widget build(BuildContext context) {
    final hue = context.hues.block == null ? context.hues.teal.hue : context.shades.text;
    final isOpen = standing == Standing.open;

    return SizedBox.square(
      dimension: size,
      child: Center(
        child: Container(
          width: isOpen ? size * 0.5 : size,
          height: isOpen ? size * 0.5 : size,
          decoration: bead(
            context,
            standing == Standing.firm ? hue : null,
            edge: isOpen ? context.shades.text2 : hue,
            width: isOpen ? 1.5 : size * 0.22,
          ),
        ),
      ),
    );
  }
}

/// Every kind of data as a string: as many beads as sources could count for it, those that do at its foot. The finger runs over
/// them, and the piece beneath tells of the one it stands on.
class BeadStrings extends StatelessWidget {
  const BeadStrings(this.all, {super.key, required this.chosen, required this.onChoose});

  final List<Believed> all;
  final Believed? chosen;
  final ValueChanged<Believed> onChoose;

  static const _least = 5;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = all.fold(_least - 1, (most, one) => math.max(most, one.sources.length));
    final at = math.max(0, all.indexWhere((one) => one.key == chosen?.key));
    String said(Believed one) => [
      one.name(strings),
      if (one.isTold) whoCounts(strings, one.counted) else _t(strings, 'notTold'),
    ].join('. ');

    void go(int to) {
      if (to < 0 || to >= all.length || all[to].key == chosen?.key) return;
      Feel.choose();
      onChoose(all[to]);
    }

    return LayoutBuilder(
      builder: (context, room) {
        final slot = room.maxWidth / all.length;
        final size = math.min(18.0, slot - 8);
        final pitch = math.min(size + 8, 160 / most);
        void touched(Offset where) {
          final x = Directionality.of(context) == TextDirection.rtl
              ? room.maxWidth - where.dx
              : where.dx;
          go((x / slot).floor().clamp(0, all.length - 1));
        }

        return Semantics(
          container: true,
          label: _t(strings, 'factsFact'),
          value: said(all[at]),
          increasedValue: at + 1 < all.length ? said(all[at + 1]) : null,
          decreasedValue: at > 0 ? said(all[at - 1]) : null,
          onIncrease: at + 1 < all.length ? () => go(at + 1) : null,
          onDecrease: at > 0 ? () => go(at - 1) : null,
          child: ExcludeSemantics(
            child: GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTapUp: (touch) => touched(touch.localPosition),
              onHorizontalDragUpdate: (touch) => touched(touch.localPosition),
              child: SizedBox(
                height: most * pitch + Space.four,
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final one in all)
                      Expanded(
                        child: _string(context, one, size, pitch, isChosen: one.key == chosen?.key),
                      ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }

  Widget _string(
    BuildContext context,
    Believed one,
    double size,
    double pitch, {
    required bool isChosen,
  }) {
    final (shades, hues) = (context.shades, context.hues);
    final count = one.sources.length;

    return AnimatedContainer(
      duration: glide(context, Time.quick),
      margin: const EdgeInsets.symmetric(horizontal: 1),
      decoration: BoxDecoration(
        color: isChosen ? shades.text.withValues(alpha: 0.16) : null,
        borderRadius: BorderRadius.circular(Corner.small),
      ),
      child: Stack(
        alignment: Alignment.bottomCenter,
        children: [
          Positioned(
            bottom: Space.two,
            child: Container(
              width: 2,
              height: count == 0 ? Space.two : (count - 0.5) * pitch,
              color: count == 0 ? shades.text3 : hues.teal.hue.withValues(alpha: 0.35),
            ),
          ),
          for (final (nth, (_, standing)) in one.sources.indexed)
            Positioned(
              bottom: Space.two + nth * pitch + (pitch - size) / 2,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  color: standing == Standing.open ? null : shades.tile,
                  shape: BoxShape.circle,
                ),
                child: _Bead(standing, size),
              ),
            ),
        ],
      ),
    );
  }
}

/// How many kinds of data a source tells of and on whose choice they count, over the strings of all of them.
class BelievedLead extends StatelessWidget {
  const BelievedLead(
    this.all, {
    super.key,
    required this.chosen,
    required this.onChoose,
    this.grip,
  });

  final List<Believed> all;
  final Believed? chosen;
  final ValueChanged<Believed> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final told = all.where((one) => one.isTold).length;
    final approved = all.where((one) => one.isApproved).length;
    final seen = {
      for (final one in all)
        for (final (_, standing) in one.sources) standing,
    };

    return Tile(
      title: _t(strings, 'facts'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final (type, shades) = (context.type, context.shades);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Row(
                spacing: Space.three,
                children: [
                  Digits(Decimal.tryParse('$told'), style: FigureSize.lead.style(context)),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(_t(strings, 'ofAll', {'n': '${all.length}'}), style: type.titleSmall),
                        ProseText(_t(strings, 'toldFacts'), style: type.bodyMedium),
                      ],
                    ),
                  ),
                ],
              ),
              ProseText(
                '${_t(strings, 'approvedFacts')}: '
                '${approved == 0 ? _t(strings, 'noneApproved') : approved}',
                style: type.bodyMedium?.copyWith(color: shades.text2),
              ),
              BeadStrings(all, chosen: chosen, onChoose: onChoose),
              AboveGrip(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    for (final one in Standing.values)
                      if (seen.contains(one))
                        Row(
                          spacing: Space.two,
                          children: [
                            _Bead(one, 12),
                            Expanded(
                              child: Text(
                                _t(strings, one.key),
                                style: type.bodySmall?.copyWith(color: shades.text2),
                              ),
                            ),
                          ],
                        ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// One string from close by: every source by its name, whether it counts, and the days on which another one does.
class SourcesOf extends StatelessWidget {
  const SourcesOf(this.one, {super.key});

  final Believed one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final type = context.type;
    final hues = context.hues;
    final line = hues.block == null ? hues.teal.hue : context.shades.text;
    if (!one.isTold) return ProseText(_t(strings, 'notTold'), style: type.bodyMedium);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (one.sources.isEmpty) ProseText(_t(strings, 'nobodyChose'), style: type.bodyMedium),
        for (final (nth, (source, standing)) in one.sources.indexed)
          Semantics(
            container: true,
            label: '${wordsOf(strings, source['title'])}. ${_t(strings, standing.said)}',
            excludeSemantics: true,
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  SizedBox(
                    width: 18,
                    child: Stack(
                      alignment: Alignment.center,
                      children: [
                        Positioned.fill(
                          child: FractionallySizedBox(
                            alignment: nth == 0 ? Alignment.bottomCenter : Alignment.topCenter,
                            heightFactor: one.sources.length == 1
                                ? 0
                                : nth == 0 || nth == one.sources.length - 1
                                ? 0.5
                                : 1,
                            child: Center(
                              child: SizedBox(
                                width: 2,
                                height: double.infinity,
                                child: ColoredBox(color: line.withValues(alpha: 0.35)),
                              ),
                            ),
                          ),
                        ),
                        DecoratedBox(
                          decoration: BoxDecoration(
                            color: hues.block?.hue ?? context.shades.tile,
                            shape: BoxShape.circle,
                          ),
                          child: _Bead(standing, 16),
                        ),
                      ],
                    ),
                  ),
                  Expanded(
                    child: Container(
                      alignment: AlignmentDirectional.centerStart,
                      padding: const EdgeInsets.symmetric(vertical: Space.two),
                      child: NameText(
                        wordsOf(strings, source['title']),
                        style: standing == Standing.open ? type.bodyMedium : type.titleSmall,
                      ),
                    ),
                  ),
                  if (standing == Standing.open)
                    Center(child: Text(_t(strings, standing.said), style: type.bodySmall)),
                ],
              ),
            ),
          ),
        if (one.days.isNotEmpty) ...[
          const SizedBox(height: Space.three),
          Text(_t(strings, 'onWhichDays'), style: type.titleSmall),
          for (final stretch in one.days)
            ProseText(
              [
                ?holdsOn(context, stretch),
                whoCounts(strings, rowsOf(stretch['origins'])),
              ].join(': '),
              style: type.bodyMedium,
            ),
        ],
      ],
    );
  }
}
