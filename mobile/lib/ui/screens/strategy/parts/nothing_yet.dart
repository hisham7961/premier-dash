/// A register on the first day of a house: nothing was ever written into it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText;
import '../../legal/act_sheet.dart' show Acts;
import '../../legal/compliance_pieces.dart' show PageAct;

/// What leads a page whose register never held anything: that it holds nothing, what fills it, and the act that begins it,
/// over the outline of the rows that will stand there. The list itself stays away with it, for there is nothing to
/// search and nothing to narrow. A register that is only narrowed to nothing keeps its line and says so itself.
class NothingYet extends StatelessWidget {
  const NothingYet(this.words, {super.key, this.more, this.begins, this.act});

  /// The first sentence leads, whatever follows it stands under it.
  final String words;
  final String? more;

  /// The act that begins the register, where this reader may do it.
  final PageAct? begins;

  /// Another way from here, beside it.
  final Widget? act;

  @override
  Widget build(BuildContext context) {
    final end = words.indexOf('. ');
    final leads = end < 0 ? words : words.substring(0, end + 1);
    final under = [if (end >= 0) words.substring(end + 2), ?more].where((one) => one.isNotEmpty);

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(leads, style: context.type.headlineSmall),
            for (final one in under)
              ProseText(one, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
            if (begins != null || act != null)
              Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Wrap(
                    spacing: Space.two,
                    runSpacing: Space.two,
                    children: [if (begins case final first?) _Begin(first), ?act],
                  ),
                ),
              ),
            const Padding(
              padding: EdgeInsets.only(top: Space.four),
              child: ExcludeSemantics(child: _RowsToCome()),
            ),
          ],
        ),
      ),
    );
  }
}

/// The act on lime. It is shut and turns while its form asks the server what can be chosen, and says what went wrong.
class _Begin extends StatefulWidget {
  const _Begin(this.does);

  final PageAct does;

  @override
  State<_Begin> createState() => _BeginState();
}

class _BeginState extends State<_Begin> with Acts {
  @override
  Widget build(BuildContext context) => Act(
    key: const ValueKey('begins'),
    widget.does.label,
    sign: Signs.add,
    kind: ActKind.main,
    isUnderWay: busy,
    onPressed: busy ? null : () => act(() async => widget.does.form!(context)),
  );
}

/// Three rows in outline, each fainter than the one over it. They hold no words, so nobody takes them for rows that load.
class _RowsToCome extends StatelessWidget {
  const _RowsToCome();

  @override
  Widget build(BuildContext context) {
    final line = context.shades.text3;
    Widget bar(double share) => FractionallySizedBox(
      widthFactor: share,
      child: Container(
        height: Space.two,
        decoration: bead(context, null, edge: line),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        for (final (faint, name, about) in const [
          (0.6, 0.55, 0.8),
          (0.35, 0.4, 0.65),
          (0.18, 0.5, 0.7),
        ])
          Opacity(
            opacity: faint,
            child: Row(
              spacing: Space.three,
              children: [
                Container(
                  width: Space.five,
                  height: Space.five,
                  decoration: bead(context, null, edge: line),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.two,
                    children: [bar(name), bar(about)],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
