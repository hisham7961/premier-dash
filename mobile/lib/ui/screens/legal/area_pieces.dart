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
/// room for that. Without a second one the first stands whole.
List<Widget> gripped(
  BuildContext context, {
  required Widget Function(Cuts? grip) above,
  required Widget Function(Cuts? grip)? below,
  double deep = 62,
}) => [
  if (below == null)
    above(null)
  else if (Gripping.isFor(context))
    Gripping(above: above, below: below, deep: deep)
  else ...[
    above(null),
    below(null),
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
  const LeadsOn(this.words, this.onPressed, {super.key});

  final String words;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: Transform.translate(
      offset: Offset(
        Directionality.of(context) == TextDirection.rtl ? Space.three : -Space.three,
        0,
      ),
      child: WordLink.on(words, onPressed: onPressed),
    ),
  );
}

/// Quiet lines under each other. What is empty is left out.
class SmallWords extends StatelessWidget {
  const SmallWords(this.lines, {super.key});

  final List<String?> lines;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      for (final line in lines.nonNulls)
        if (line.isNotEmpty) ProseText(line, style: context.type.bodySmall),
    ],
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
    within: (context) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
  );
}

/// The state every one of [rows] has, or null where they differ or there is only one.
Object? sharedState(List<Json> rows, Object? Function(Json row) of) {
  final states = {for (final row in rows) of(row)};

  return rows.length > 1 && states.length == 1 ? states.single : null;
}
