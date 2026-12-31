/// What the picture of an office tells of its people, in words: how many work now, whoever needs somebody, and how all
/// of them stand, each with their faces.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/picture.dart';
import '../../../kit/kit.dart' hide Figure, SignMark;
import '../../../office/office_session.dart';
import '../../../office/sign_mark.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show showSheet;
import '../../legal/compliance_pieces.dart' show FirstFew;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/who.dart';
import 'office_pieces.dart';
import 'office_words.dart';

/// How many are at work now, large, and of how many.
class AtWorkNow extends StatelessWidget {
  const AtWorkNow(this.picture, {super.key});
  final OfficePicture picture;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final counts = picture.counts;
    String said(Object? n) => officeSay(strings, 'now', {
      'n': n,
      'of': (counts['employees'] as num) + (counts['people'] as num),
    });

    return Semantics(
      label: said(counts['at_work']),
      child: ExcludeSemantics(
        child: Row(
          spacing: Space.three,
          children: [
            Text(countOf(context, counts['at_work'] as num), style: FigureSize.lead.style(context)),
            Flexible(child: ProseText(said('').trim(), style: context.type.titleSmall)),
          ],
        ),
      ),
    );
  }
}

/// Whoever waits for somebody, under the one word for what they wait for, on lime where this reader may do something
/// about it. A press goes to them in the picture.
class NeedsSomebody extends StatelessWidget {
  const NeedsSomebody(this.session, {super.key, this.grip});
  final OfficeSession session;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final people = needsSomebody(session.figures);
    if (people.isEmpty) {
      return Tile(
        grip: grip,
        child: BesideGrip(
          grip,
          child: Text(officeSay(strings, 'needs.none'), style: context.type.titleSmall),
        ),
      );
    }
    final kinds = {for (final one in people) one['being'] == 'ai'};

    return Tile(
      rank: people.any((one) => listOf(one['may']).isNotEmpty) ? Rank.signal : Rank.usual,
      grip: grip,
      child: FirstFew(
        count: people.length,
        most: people.length == 5 ? 5 : 4,
        builder: (context, shown, more) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  Expanded(
                    child: Semantics(
                      header: true,
                      child: Text(
                        officeSay(strings, 'needs.title'),
                        style: context.type.titleMedium,
                      ),
                    ),
                  ),
                  Text(countOf(context, people.length), style: FigureSize.high.style(context)),
                ],
              ),
            ),
            for (final (said, some) in alike(
              people.take(shown),
              (one) => saidIn(strings, one['said']) ?? '',
            )) ...[
              StandsSo(signOf(some.first), said),
              for (final one in some)
                PersonTile(
                  one,
                  isStateSaid: true,
                  isKindSaid: kinds.length == 1,
                  onTap: () => session.choose('${one['id']}'),
                ),
            ],
            if (kinds.length == 1)
              QuietWords(officeSay(strings, kinds.single ? 'needs.allAi' : 'needs.allHuman')),
            ...more,
          ],
        ),
      ),
    );
  }
}

/// [all] as they come, those beside each other of whom [of] says the same taken together.
List<(String, List<Figure>)> alike(Iterable<Figure> all, String Function(Figure one) of) {
  final groups = <(String, List<Figure>)>[];
  for (final one in all) {
    final said = of(one);
    if (groups.lastOrNull?.$1 == said) {
      groups.last.$2.add(one);
    } else {
      groups.add((said, [one]));
    }
  }

  return groups;
}

/// A state as its sign and its word, over whoever stands so.
class StandsSo extends StatelessWidget {
  const StandsSo(this.sign, this.said, {super.key});
  final OfficeSign sign;
  final String said;

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.two,
    children: [
      SignMark(sign, size: 20),
      Expanded(child: ProseText(said, style: context.type.titleSmall)),
    ],
  );
}

/// How everybody in view stands: a line for each state, with its sign, the faces of whoever stands so, and how many
/// they are. A press on one leaves only them.
class HowAllStand extends StatelessWidget {
  const HowAllStand(this.session, {super.key, this.rank = Rank.usual, this.lead, this.grip});

  final OfficeSession session;
  final Rank rank;

  /// Over the lines, where they lead the page.
  final Widget? lead;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: rank,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = officeSay(strings, 'counts.label');
        final legend = WordLink(
          officeSay(strings, 'legend.open'),
          onPressed: () => showSheet<void>(context, _Legend(isPicture: !session.isPlan)),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ?lead,
            Semantics(header: true, child: Text(title, style: context.type.titleMedium)),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (one, count) in standingsOf(session.figures))
                  _Standing(session, one, count),
              ],
            ),
            if (grip == null)
              Align(alignment: AlignmentDirectional.centerStart, child: legend)
            else
              AboveGrip(grip, child: legend),
          ],
        );
      },
    ),
  );
}

class _Standing extends StatelessWidget {
  const _Standing(this.session, this.standing, this.count);
  final OfficeSession session;
  final OfficeStanding standing;
  final int count;

  static const double _face = 28;
  static const double _step = 19;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isOpen = session.counted == standing;
    final all = [
      for (final one in session.figures)
        if (standing.holds(one)) ?Somebody.from(one),
    ];
    final words = Text(
      officeSay(strings, 'standings.${standing.name}'),
      style: context.type.bodyMedium?.copyWith(
        color: count == 0 ? context.shades.text2 : null,
        fontWeight: isOpen ? FontWeight.w600 : null,
      ),
    );

    return Semantics(
      button: count > 0,
      selected: isOpen,
      child: InkWell(
        onTap: count == 0 ? null : () => session.open(standing),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Container(
          constraints: const BoxConstraints(minHeight: 48),
          decoration: isOpen
              ? BoxDecoration(
                  color: context.shades.up,
                  borderRadius: BorderRadius.circular(Corner.inner),
                )
              : null,
          padding: EdgeInsets.symmetric(horizontal: isOpen ? Space.two : 0, vertical: 6),
          child: Row(
            spacing: Space.two,
            children: [
              SignMark(standing.sign, size: 20),
              Expanded(child: words),
              // As many faces as there is room for; the figure beside them says how many there are.
              if (all.isNotEmpty)
                ExcludeSemantics(
                  child: SizedBox(
                    width: _face + _step * (all.length.clamp(1, 7) - 1),
                    height: _face,
                    child: Stack(
                      children: [
                        for (final (at, who) in all.take(7).indexed)
                          PositionedDirectional(
                            start: at * _step,
                            child: Container(
                              padding: const EdgeInsets.all(1.5),
                              decoration: BoxDecoration(
                                color: context.shades.tile,
                                borderRadius: BorderRadius.circular(_face * (who.isAi ? 0.3 : 0.5)),
                              ),
                              child: WhoFace(who, size: _face - 3, isMarked: false),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ConstrainedBox(
                constraints: const BoxConstraints(minWidth: 26),
                child: Text(
                  countOf(context, count),
                  textAlign: TextAlign.end,
                  style: FigureSize.row.style(context),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Legend extends StatelessWidget {
  const _Legend({required this.isPicture});
  final bool isPicture;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.85),
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 28),
        children: [
          Text(officeSay(strings, 'legend.title'), style: context.type.titleLarge),
          const SizedBox(height: 8),
          for (final one in OfficeStanding.values)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 12,
                children: [
                  SignMark(one.sign, size: 22),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          officeSay(strings, 'standings.${one.name}'),
                          style: context.type.titleSmall,
                        ),
                        QuietWords(officeSay(strings, 'legend.${one.name}')),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          const SizedBox(height: 14),
          Text(officeSay(strings, 'legend.more'), style: context.type.titleMedium),
          for (final one in [
            'lamp',
            if (isPicture) ...['folders', 'cards', 'carries'],
            'lantern',
          ])
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: ProseText(
                officeSay(strings, 'legend.seen.$one'),
                style: context.type.bodyMedium,
              ),
            ),
        ],
      ),
    );
  }
}
