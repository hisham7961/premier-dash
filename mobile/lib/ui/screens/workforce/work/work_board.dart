/// The work of an office seen at once: four columns, a disc for each piece of it, and what waits for the reader.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../parts/amounts.dart' show StepsDone;
import '../parts/moments.dart';
import '../parts/who.dart';
import '../parts/work.dart' show standsSaid;
import 'work_words.dart';

/// How many there are of one part of the board, or of what waits, as the server counted them.
int manyOf(Object? one) => (mapOf(one)['total'] as num? ?? 0).toInt();

/// The part a board opens on: what is held up is read first, and else the first part that has anything.
String partFirstRead(Map<String, Json> parts) => [
  'held_up',
  ...boardParts,
].firstWhere((part) => manyOf(parts[part]) > 0, orElse: () => boardParts.first);

/// Now, held up, next and done side by side. The column that is chosen is the one whose rows stand beneath.
class WorkColumns extends StatelessWidget {
  const WorkColumns(
    this.parts, {
    super.key,
    required this.chosen,
    required this.onChoose,
    this.foot,
    this.asOf,
    this.grip,
  });

  final Map<String, Json> parts;
  final String chosen;
  final void Function(String part) onChoose;

  /// Said beneath where no other piece grips into this one.
  final String? foot;
  final Object? asOf;
  final Cuts? grip;

  static const double _disc = 10;
  static const double _gap = 4;
  static const _each = [1, 2, 5, 10, 20, 50, 100, 500, 1000];

  static HueStep _hue(BuildContext context, String part) => switch (part) {
    'now' => context.hues.sky,
    'held_up' => context.hues.amber,
    'done' => context.hues.teal,
    _ => context.hues.mute,
  };

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    padding: const EdgeInsets.all(Space.three),
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final top = parts.values.fold(1, (most, one) => manyOf(one) > most ? manyOf(one) : most);
        final each = _each.firstWhere((n) => top / n <= 50, orElse: () => _each.last);

        return LayoutBuilder(
          builder: (context, room) {
            // Large letters take two columns in a line.
            final across = room.maxWidth / 4 < MediaQuery.textScalerOf(context).scale(72) ? 2 : 4;
            final wide = (room.maxWidth - (across - 1) * Space.one) / across;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (var from = 0; from < boardParts.length; from += across)
                  IntrinsicHeight(
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        for (final part in boardParts.skip(from).take(across))
                          SizedBox(width: wide, child: _column(context, part, each)),
                      ],
                    ),
                  ),
                AboveGrip(
                  grip,
                  child: Padding(
                    padding: const EdgeInsetsDirectional.symmetric(horizontal: Space.two),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.one,
                      children: [
                        if (each > 1)
                          Text(
                            strings('workforce.phone.ops.disc', {'n': each}),
                            style: context.type.bodySmall,
                          ),
                        if (foot case final said?) Text(said, style: context.type.bodyMedium),
                        if (asOf != null)
                          Text(
                            workSay(strings, 'board.asOf', {'when': momentOf(context, asOf)}),
                            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                          ),
                      ],
                    ),
                  ),
                ),
              ],
            );
          },
        );
      },
    ),
  );

  Widget _column(BuildContext context, String part, int each) {
    final strings = Strings.of(context);
    final many = manyOf(parts[part]);
    final isChosen = part == chosen;
    final name = workSay(strings, 'board.$part');
    final discs = many == 0 ? 0 : (many / each).round().clamp(1, 60);

    return Semantics(
      button: true,
      selected: isChosen,
      label: '$name: $many',
      onTap: () => onChoose(part),
      excludeSemantics: true,
      child: InkWell(
        onTap: () => onChoose(part),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: isChosen ? context.shades.up : null,
            borderRadius: BorderRadius.circular(Corner.inner),
          ),
          child: Padding(
            padding: const EdgeInsets.all(Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('$many', style: FigureSize.high.style(context)),
                Text(
                  name,
                  style: context.type.bodySmall?.copyWith(
                    color: isChosen ? context.shades.text : context.shades.text2,
                  ),
                ),
                const SizedBox(height: Space.two),
                Wrap(
                  spacing: _gap,
                  runSpacing: _gap,
                  children: [
                    for (var n = 0; n < discs; n++)
                      Container(
                        width: _disc,
                        height: _disc,
                        decoration: BoxDecoration(
                          color: _hue(context, part).hue,
                          shape: BoxShape.circle,
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// What waits for the reader: the first of it with its act, and how much there is of each kind.
class WaitsForYou extends StatelessWidget {
  const WaitsForYou(this.groups, {super.key, required this.tap, required this.onMine, this.grip});

  /// `yours` of the board, those that hold something.
  final List<Json> groups;
  final Tap tap;

  /// The way to everything the reader has in hand themselves.
  final VoidCallback onMine;
  final Cuts? grip;

  static const _asked = {'asks_you', 'to_approve', 'to_review', 'stands_still'};

  /// The first piece somebody asks the reader about, and what is asked of it.
  static (Json group, Json row)? firstOf(List<Json> groups) => [
    for (final group in groups)
      if (_asked.contains(group['what']))
        for (final row in rowsOf(group['rows'])) (group, row),
  ].firstOrNull;

  /// All the others that are asked about, in the order of the board.
  static List<Json> othersOf(List<Json> groups) => [
    for (final group in groups)
      if (_asked.contains(group['what'])) ...rowsOf(group['rows']),
  ].skip(1).toList();

  /// How many there are of them, with those the board does not bring.
  static int manyAsked(List<Json> groups) => [
    for (final group in groups)
      if (_asked.contains(group['what'])) manyOf(group),
  ].fold(0, (sum, many) => sum + many);

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final name = Headline(workSay(strings, 'yours.title'));
        final first = firstOf(groups);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            if (first case (final group, final row)) ..._first(context, group, row),
            Wrap(
              spacing: Space.five,
              runSpacing: Space.two,
              children: [
                for (final group in groups)
                  MergeSemantics(
                    child: InkWell(
                      onTap: group['what'] == 'yours' ? onMine : null,
                      borderRadius: BorderRadius.circular(Corner.small),
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(minHeight: 48),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${manyOf(group)}', style: FigureSize.head.style(context)),
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  inLanguage(strings, group['label'], group['label_ar']) ?? '',
                                  style: context.type.bodySmall,
                                ),
                                if (group['what'] == 'yours') UprightIcon(Signs.onward, size: 14),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          ],
        );
      },
    ),
  );

  List<Widget> _first(BuildContext context, Json group, Json row) {
    final strings = Strings.of(context);
    final order = rowOfWork(strings, row);
    final who = Somebody.from(order['who']);
    final open = tap(order['to'] as String?);
    final why = sentenceOf(strings, order['why']);
    final title = inLanguage(strings, order['title'], order['title_ar']) ?? '';

    return [
      Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          if (who != null) WhoFace(who, size: 44, isMarked: false),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                NameText(isolated(title), style: context.type.titleLarge),
                Text(
                  together(strings, [
                    if (who != null) isolated(who.name(strings)),
                    if (order['from'] case final String from) from,
                    if (order['since'] != null) momentOf(context, order['since']),
                  ]),
                  style: context.type.bodySmall,
                ),
                if (standsSaid(context, order) case final stands when stands.isNotEmpty)
                  Text(stands, style: context.type.bodyMedium),
                if (why != null) ProseText(why, style: context.type.bodyMedium),
                if (order['steps_known'] != null)
                  StepsDone(
                    done: (order['steps_done'] as num?)?.toInt(),
                    known: (order['steps_known'] as num?)?.toInt(),
                  ),
              ],
            ),
          ),
        ],
      ),
      if (open != null)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(
            workSay(strings, 'yours.act.${group['what']}'),
            kind: ActKind.main,
            onPressed: open,
          ),
        ),
    ];
  }
}
