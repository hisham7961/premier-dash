/// How the matters of a tower stand: what wants a decision, what is to be watched, what is as it is and what is in
/// order. As piles the reader chooses from, or as one lane for a company beside others.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../parts/told.dart';

/// The states in the order they are read: what presses first, and what nothing is known of last.
const towerStates = ['act', 'watch', 'plain', 'good', 'unknown'];

HueStep hueOfStanding(String state, Spectrum hues) => switch (state) {
  'act' => hues.coral,
  'watch' => hues.amber,
  'plain' => hues.sky,
  'good' => hues.teal,
  _ => hues.mute,
};

String standingSaid(BuildContext context, String state) => Strings.of(context)(
  state == 'plain' ? 'strategy.phone.tower.plain' : 'strategy.parts.tower.$state',
);

/// The cards of a tower by how they stand, without a state nothing stands in.
Map<String, List<Json>> byStanding(Iterable<Json> cards) => {
  for (final state in towerStates)
    if ([
          for (final card in cards)
            if ((card['state'] ?? 'unknown') == state) card,
        ]
        case final own when own.isNotEmpty)
      state: own,
};

/// One piece for one matter. What nothing is known of is an outline and never a full one.
class _Piece extends StatelessWidget {
  const _Piece(this.state, {required this.high, this.wide});

  final String state;
  final double high;
  final double? wide;

  @override
  Widget build(BuildContext context) {
    final hue = hueOfStanding(state, context.hues);
    final isKnown = state != 'unknown';

    return Container(
      height: high,
      width: wide,
      decoration: isKnown
          ? BoxDecoration(
              borderRadius: BorderRadius.circular(Corner.tile),
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [hue.from, hue.to],
              ),
            )
          : bead(context, null, corner: Corner.tile, edge: hue.hue, width: 1.5),
    );
  }
}

/// The piles beside each other, each with its count and its name. One is chosen, and its matters stand under it.
class StandingPiles extends StatelessWidget {
  const StandingPiles(this.cards, {super.key, required this.chosen, required this.onChoose});

  final Map<String, List<Json>> cards;
  final String chosen;
  final ValueChanged<String> onChoose;

  @override
  Widget build(BuildContext context) {
    final most = cards.values.fold(1, (most, own) => own.length > most ? own.length : most);
    // As high as the page has room for, however many there are of the largest.
    final high = (108 / most - Space.one).clamp(3.0, 9.0);

    return LayoutBuilder(
      builder: (context, room) {
        final (scaler, tall) = _namesIn(context, room.maxWidth / cards.length - Space.two);

        return Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            for (final MapEntry(key: state, value: own) in cards.entries)
              Expanded(child: _pile(context, state, own.length, high, scaler, tall)),
          ],
        );
      },
    );
  }

  /// How large the names may be so that none breaks inside a word, and how high the highest of them is then: all of them
  /// take that height, or the piles over them would not stand on one line.
  (TextScaler, double) _namesIn(BuildContext context, double wide) {
    final names = [for (final state in cards.keys) standingSaid(context, state)];
    TextPainter laid(String words, TextScaler scaler, double most) => TextPainter(
      text: TextSpan(text: words, style: context.type.bodySmall),
      textDirection: Directionality.of(context),
      textAlign: TextAlign.center,
      textScaler: scaler,
    )..layout(maxWidth: most);
    double read(TextPainter one, double Function(TextPainter one) what) {
      final found = what(one);
      one.dispose();

      return found;
    }

    final longest = [
      for (final name in names)
        for (final word in name.split(' '))
          read(laid(word, TextScaler.noScaling, double.infinity), (one) => one.width),
    ].fold(1.0, (a, b) => a > b ? a : b);
    final asked = MediaQuery.textScalerOf(context).scale(100) / 100;
    final fits = (wide - 1) / longest;
    final scaler = TextScaler.linear(asked < fits ? asked : fits);
    final tall = [for (final name in names) read(laid(name, scaler, wide), (one) => one.height)]
        .fold(0.0, (a, b) => a > b ? a : b);

    return (scaler, tall);
  }

  Widget _pile(
    BuildContext context,
    String state,
    int many,
    double high,
    TextScaler scaler,
    double tall,
  ) => Semantics(
    button: true,
    selected: state == chosen,
    label: '${standingSaid(context, state)}: ${countOf(context, many)}',
    excludeSemantics: true,
    onTap: () => onChoose(state),
    child: InkWell(
      onTap: () => onChoose(state),
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: Space.one, vertical: Space.two),
        decoration: BoxDecoration(
          color: state == chosen ? context.shades.line : null,
          borderRadius: BorderRadius.circular(Corner.inner),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.one,
          children: [
            for (var one = 0; one < many; one++) _Piece(state, high: high, wide: Space.six),
            Text(countOf(context, many), style: context.type.titleLarge),
            SizedBox(
              height: tall,
              child: Text(
                standingSaid(context, state),
                textAlign: TextAlign.center,
                textScaler: scaler,
                style: context.type.bodySmall?.copyWith(
                  color: state == chosen ? context.shades.text : null,
                ),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// All matters of one company in one line, what presses first.
class StandingLane extends StatelessWidget {
  const StandingLane(this.cards, {super.key});

  final Iterable<Json> cards;

  @override
  Widget build(BuildContext context) {
    final standing = byStanding(cards);

    return Semantics(
      label: [
        for (final MapEntry(key: state, value: own) in standing.entries)
          '${standingSaid(context, state)}: ${countOf(context, own.length)}',
      ].join(Strings.of(context).isArabic ? '، ' : ', '),
      child: Row(
        spacing: 3,
        children: [
          for (final MapEntry(key: state, value: own) in standing.entries)
            for (var one = 0; one < own.length; one++) Expanded(child: _Piece(state, high: 14)),
        ],
      ),
    );
  }
}
