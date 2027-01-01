/// What the parts of an area's page are laid out with: the answer that leads, what grips into it, and small words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Json;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'compliance_pieces.dart' show ActBar, PageAct;
import 'scenario_words.dart' show liesIn;

/// The part that leads and the one that waits: into each other on a phone, one under the other where big letters leave no
/// room for that. Without a second one the first stands whole. [beneath] follows them, on a tablet in the
/// two columns they head.
List<Widget> gripped(
  BuildContext context, {
  required Widget Function(Cuts? grip) above,
  required Widget Function(Cuts? grip)? below,
  double deep = 62,
  List<Widget> beneath = const [],
}) => [
  if (Gripping.isFor(context) && (below != null || beneath.isNotEmpty))
    Gripping(above: above, below: below, deep: deep, beneath: beneath)
  else ...[
    above(null),
    ?below?.call(null),
    ...beneath,
  ],
];

/// The black piece of a part: what is asked, the answer, what is drawn of it, and one line at its foot.
class PartLead extends StatelessWidget {
  const PartLead({
    super.key,
    required this.title,
    required this.answer,
    this.grip,
    this.beneath = const [],
    this.foot,
  });

  final String title;
  final Widget answer;
  final Cuts? grip;
  final List<Widget> beneath;

  /// Beside what grips into it.
  final String? foot;

  @override
  Widget build(BuildContext context) => Tile(
    title: title,
    rank: Rank.lead,
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        // The context of the piece, so that all of it takes the ink of the black ground.
        Builder(builder: (_) => answer),
        ...beneath,
        if (foot != null || grip != null)
          AboveGrip(grip, child: foot == null ? null : SmallWords([foot])),
      ],
    ),
  );
}

/// A count at the size of an answer, and of how many it is.
class LeadCount extends StatelessWidget {
  const LeadCount(this.count, {super.key, this.of});

  final int count;
  final String? of;

  @override
  Widget build(BuildContext context) => Text.rich(
    TextSpan(
      children: [
        TextSpan(text: formatsOf(context).count(count), style: FigureSize.lead.style(context)),
        if (of case final words?)
          TextSpan(
            text: ' $words',
            style: context.type.titleLarge?.copyWith(color: context.shades.text2),
          ),
      ],
    ),
  );
}

/// Words that lead on, their first letter on the edge the page is read from and not where the ground of a button begins.
class LeadsOn extends StatelessWidget {
  const LeadsOn(this.words, this.onPressed, {super.key}) : _goes = true;

  /// The same where more of it comes to stand in its place, and no other page.
  const LeadsOn.more(this.words, this.onPressed, {super.key}) : _goes = false;

  final bool _goes;
  final String words;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: _goes ? WordLink.on(words, onPressed: onPressed) : WordLink(words, onPressed: onPressed),
  );
}

/// One part of what the black piece counts, pressed there: the mark it has in the drawing, its word and how many it holds.
class LeadPress extends StatelessWidget {
  const LeadPress(
    this.words,
    this.count, {
    super.key,
    required this.hue,
    required this.onTap,
    this.isChosen = false,
    this.isUpright = false,
  });

  final String words;
  final String count;

  /// None where nobody can tell: a ring, as among the dots.
  final HueStep Function(Spectrum hues)? hue;
  final VoidCallback onTap;
  final bool isChosen;

  /// The word under its count, where a few of them share the line.
  final bool isUpright;

  /// Up to four in one line, each as wide as the next; under each other where the letters are large.
  static Widget line(BuildContext context, List<LeadPress> each) =>
      MediaQuery.textScalerOf(context).scale(1) > 1.3 || each.length > 4
      ? Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          children: [for (final one in each) one._laid(isUpright: false)],
        )
      : IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [for (final one in each) Expanded(child: one._laid(isUpright: true))],
          ),
        );

  LeadPress _laid({required bool isUpright}) =>
      LeadPress(words, count, hue: hue, onTap: onTap, isChosen: isChosen, isUpright: isUpright);

  @override
  Widget build(BuildContext context) {
    final mark = Container(
      width: 11,
      height: 11,
      decoration: bead(
        context,
        hue?.call(context.hues).hue,
        edge: hue == null ? context.shades.text2 : null,
        width: 1.5,
      ),
    );

    return Semantics(
      button: true,
      selected: isChosen,
      child: Material(
        color: Ground.raised(context),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(isUpright ? Corner.inner : Corner.pill),
          side: isChosen ? BorderSide(color: context.shades.text, width: 1.5) : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 44),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
              child: isUpright
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          spacing: Space.two,
                          children: [
                            mark,
                            Flexible(child: Text(count, style: context.type.titleSmall)),
                          ],
                        ),
                        Text(words, style: context.type.bodySmall),
                      ],
                    )
                  : Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.two,
                      children: [
                        mark,
                        Flexible(child: Text(words, style: context.type.bodyMedium)),
                        Text(count, style: context.type.titleSmall),
                      ],
                    ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Quiet lines under each other. What is empty is left out.
class SmallWords extends StatelessWidget {
  const SmallWords(this.lines, {super.key}) : _isFoot = false;

  /// At the foot of a panel of rows, which leaves the room beneath its last row to the row itself.
  const SmallWords.foot(this.lines, {super.key}) : _isFoot = true;

  final List<String?> lines;
  final bool _isFoot;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.only(bottom: _isFoot ? Space.two : 0),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        for (final line in lines.nonNulls)
          if (line.isNotEmpty) ProseText(line, style: context.type.bodySmall),
      ],
    ),
  );
}

/// The one act of a piece that waits, or of a panel, in its head or at its foot.
Widget actsOf({PageAct? first, List<PageAct> others = const [], bool firm = true}) =>
    ActBar(first: first, others: others, firm: firm);

/// Adds to a list, from the head of its panel.
Widget addsTo(String words, VoidCallback onPressed) => Act(words, onPressed: onPressed);

/// Those of a list that ask nothing of anybody: one line with their names that opens on them.
class CalmLine extends StatelessWidget {
  const CalmLine(this.word, this.names, this.rows, {super.key, this.isOpen = false});

  final String word;
  final List<String?> names;
  final List<Widget> rows;
  final bool isOpen;

  @override
  Widget build(BuildContext context) => FoldRow(
    name: word,
    about: liesIn(Strings.of(context), names),
    figureText: formatsOf(context).count(rows.length),
    isOpen: isOpen,
    // Open, each name stands on its own row.
    isAboutKept: false,
    within: (context) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
  );
}

/// The state every one of [rows] has, or null where they differ or there is only one.
Object? sharedState(List<Json> rows, Object? Function(Json row) of) {
  final states = {for (final row in rows) of(row)};

  return rows.length > 1 && states.length == 1 ? states.single : null;
}

/// How many there are, large, and beside it the same as dots, so that both take one line of the window. Where the letters
/// are large the dots stand under the figure.
class FigureBeside extends StatelessWidget {
  const FigureBeside(this.count, this.dots, {super.key});

  final int count;
  final Widget dots;

  @override
  Widget build(BuildContext context) {
    final figure = LeadCount(count);

    return MediaQuery.textScalerOf(context).scale(1) > 1.3
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [figure, dots],
          )
        : Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            spacing: Space.five,
            children: [
              figure,
              Expanded(child: dots),
            ],
          );
  }
}

/// Builds a piece for whether there is room for two columns, with letters that leave it.
class InWindow extends StatelessWidget {
  const InWindow(this.piece, {super.key});

  final Widget Function(bool isWide) piece;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) => piece(room.maxWidth >= Gripping.beside && Gripping.isFor(context)),
  );
}
