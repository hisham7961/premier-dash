/// The employees of an office as one team: their portraits, together with those who are at the same thing now, and
/// whose work did not hold in everything that was measured of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide together;
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/amounts.dart' show CountedDisc;
import '../parts/states.dart';
import '../parts/who.dart';
import '../quality/quality_words.dart' show countsSaid;
import 'staff_words.dart';

/// The employees among the figures of `GET now`.
List<Json> teamOf(Json? now) => [
  for (final one in rowsOf(now?['figures']))
    if (one['being'] == 'ai') one,
];

/// Whatever a reader may not see, or cannot be had, is not there: the page stands without it.
Future<Json?> ifOpen(Future<Json> Function() ask) async {
  try {
    return await ask();
  } on ApiException {
    return null;
  }
}

/// What this reader may not see is not there. That it could not be had is another matter, and is said by the page.
Future<Json?> ifMay(Future<Json> Function() ask) async {
  try {
    return await ask();
  } on ApiException catch (cause) {
    if (!cause.isForbidden) rethrow;

    return null;
  }
}

/// The one measure that says how good somebody's work was: what was right the first time, else the first that was
/// counted. The web reads it the same way (`lib/workforce/quality.js`).
Json? theMeasure(Object? measures) {
  final counted = [
    for (final one in rowsOf(measures))
      if (one['more_is_better'] == true &&
          one['numerator'] != null &&
          (one['denominator'] as num? ?? 0) > 0)
        one,
  ];

  return counted.where((one) => one['key'] == 'accepted_first_time').firstOrNull ??
      counted.firstOrNull;
}

/// How many there are, and every portrait with its name under the word for what it is at. Whoever waits for a person
/// stands first, whoever is free or off last.
class TeamNow extends StatelessWidget {
  const TeamNow(this.team, {super.key, required this.count, required this.open, this.grip});

  final List<Json> team;
  final int count;

  /// The way to the page of one of them.
  final VoidCallback? Function(String? link) open;
  final Cuts? grip;

  static const _order = [Signal.danger, Signal.warning, Signal.info, Signal.positive, Signal.none];

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final by = <String, List<Json>>{};
        for (final one in team) {
          (by['${one['state']}'] ??= []).add(one);
        }
        int rank(String state) => _order.indexOf(stateLook(StateOf.figure, state).$1);
        final groups = by.entries.toList()
          ..sort((one, other) {
            final first = rank(one.key).compareTo(rank(other.key));

            return first != 0 ? first : other.value.length.compareTo(one.value.length);
          });

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.center,
              spacing: Space.three,
              children: [
                Expanded(child: Headline(peopleSay(strings, 'employees.inOffice'))),
                Text('$count', style: FigureSize.lead.style(context)),
              ],
            ),
            LayoutBuilder(
              builder: (context, room) {
                final letters = MediaQuery.textScalerOf(context).scale(1);
                final across = (room.maxWidth / (54 * letters)).floor().clamp(3, 14);
                final wide = room.maxWidth / across;

                return Wrap(
                  runSpacing: Space.three,
                  children: [
                    for (final MapEntry(key: state, value: some) in groups)
                      SizedBox(
                        // One or two share a line with the next, and their word still has room over them.
                        width: wide * (some.length * 2 <= across ? (across / 2).floor() : across),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: Space.one,
                          children: [
                            Semantics(header: true, child: StateMark(StateOf.figure, state)),
                            Wrap(
                              runSpacing: Space.one,
                              children: [
                                for (final one in some)
                                  SizedBox(
                                    width: wide,
                                    child: Portrait(one, open: open),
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
            if (grip != null) const SizedBox(height: Space.six),
          ],
        );
      },
    ),
  );
}

/// Somebody as a portrait over their name, for many who stand beside each other and are told apart by their faces.
class Portrait extends StatelessWidget {
  const Portrait(this.one, {super.key, this.open, this.press, this.size = 44, this.lines = 1});

  final Json one;

  /// The way to their own page, or [press] where a press does something else with them.
  final VoidCallback? Function(String? link)? open;
  final VoidCallback? press;
  final double size;

  /// How many lines the name may take: colleagues have two names and more.
  final int lines;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(one);
    if (who == null) return const SizedBox.shrink();
    final onTap = press ?? open?.call(who.to);

    return MergeSemantics(
      child: Semantics(
        button: onTap != null,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.small),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 2,
            children: [
              WhoFace(who, size: size, isMarked: false),
              Text(
                isolated(who.name(strings)),
                maxLines: lines,
                overflow: TextOverflow.ellipsis,
                style: context.type.bodySmall,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Several of them, as many to a line as there is room for.
class Portraits extends StatelessWidget {
  const Portraits(this.all, {super.key, required this.open});

  final List<Json> all;
  final VoidCallback? Function(String? link) open;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final letters = MediaQuery.textScalerOf(context).scale(1);
      final across = (room.maxWidth / (54 * letters)).floor().clamp(3, 14);

      return Wrap(
        runSpacing: Space.two,
        children: [
          for (final one in all)
            SizedBox(
              width: room.maxWidth / across,
              child: Portrait(one, open: open),
            ),
        ],
      );
    },
  );
}

/// Whose work did not hold in everything, so many of so many, on the hue of what is to be watched; and that all of it
/// held where it did.
class FellShort extends StatelessWidget {
  const FellShort(this.staff, {super.key, required this.open, this.grip});

  /// `staff` of `GET performance`, of whom something was counted.
  final List<Json> staff;
  final VoidCallback? Function(String? link) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final short = [
      for (final one in staff)
        if (theMeasure(one['measures']) case final measure?
            when (measure['numerator'] as num) < (measure['denominator'] as num))
          (who: one['who'], measure: measure),
    ];

    return Tile(
      block: (hues) => short.isEmpty ? hues.teal : hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final name = Headline(peopleSay(strings, 'employees.fellShort'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (grip case final cut?) BesideGrip(cut, child: name) else name,
              if (short.isEmpty)
                Text(peopleSay(strings, 'employees.allHeld'), style: context.type.titleMedium),
              for (final one in short) _row(context, strings, mapOf(one.who), one.measure),
            ],
          );
        },
      ),
    );
  }

  Widget _row(BuildContext context, Strings strings, Json who, Json measure) {
    final one = Somebody.from(who);
    final (held, all) = (measure['numerator'] as num, measure['denominator'] as num);

    return RowTouch(
      onTap: open(who['to'] as String?),
      child: Row(
        spacing: Space.three,
        children: [
          if (one != null) WhoFace(one, size: 48, isMarked: false),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NameText(isolated(one?.name(strings) ?? ''), style: context.type.titleSmall),
                Text(
                  inLanguage(strings, measure['name'], measure['name_ar']) ?? '',
                  style: context.type.bodySmall,
                ),
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.one,
            children: [
              Text(countsSaid(context, measure) ?? '', style: context.type.titleMedium),
              if (all <= 8)
                ExcludeSemantics(
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: 3,
                    children: [
                      for (var n = 0; n < all; n++)
                        CountedDisc(context.shades.text, isWhole: n < held, size: 10),
                    ],
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}
