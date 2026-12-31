/// The box a question about a company is written in, and the shape of the questions and of the box while it is not known
/// whether anything can be asked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';

/// The box, with its act under the thumb. [onNew] begins another conversation, where one is open.
class QuestionBox extends StatelessWidget {
  const QuestionBox({
    super.key,
    required this.words,
    required this.focus,
    required this.refusals,
    required this.onAsk,
    this.onNew,
    this.grip,
  });

  final TextEditingController words;
  final FocusNode focus;
  final List<String> refusals;
  final VoidCallback onAsk;
  final VoidCallback? onNew;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: ExcludeSemantics(
              child: Text(Strings.of(context)('assistant.ask'), style: context.type.labelLarge),
            ),
          ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          _field(context),
          ValueListenableBuilder(
            valueListenable: words,
            builder: (context, written, _) => Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                Act(
                  Strings.of(context)('assistant.send'),
                  kind: ActKind.main,
                  // Without a word in it the box is what is wanted first.
                  onPressed: written.text.trim().length < 2 ? focus.requestFocus : onAsk,
                ),
                if (onNew case final another?)
                  Act(Strings.of(context)('legal.workspace.ask.start'), onPressed: another),
              ],
            ),
          ),
        ],
      ),
    ),
  );

  Widget _field(BuildContext context) => ValueListenableBuilder(
    valueListenable: words,
    builder: (context, written, _) {
      final typed = written.text.trim();
      final large = context.type.titleLarge;

      return Semantics(
        label: Strings.of(context)('assistant.ask'),
        child: TextField(
          controller: words,
          focusNode: focus,
          minLines: 2,
          maxLines: 6,
          style: large,
          cursorColor: context.shades.text,
          textInputAction: TextInputAction.send,
          textDirection: typed.isEmpty ? null : directionOf(typed),
          onSubmitted: (_) => onAsk(),
          decoration: InputDecoration(
            hintText: Strings.of(context)('legal.workspace.ask.placeholder'),
            hintMaxLines: 6,
            hintStyle: large?.copyWith(color: context.shades.text2),
            border: InputBorder.none,
            enabledBorder: InputBorder.none,
            focusedBorder: InputBorder.none,
            filled: false,
            contentPadding: EdgeInsets.zero,
          ),
        ),
      );
    },
  );
}

/// The questions on their way.
class QuestionsComing extends StatelessWidget {
  const QuestionsComing(this.grip, {super.key});

  final Cuts? grip;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Tile(
      rank: Rank.lead,
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.five,
        children: [
          const Shape(width: 180),
          for (final width in const [200.0, 160.0, 140.0, 220.0, 150.0])
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 64),
              child: Shape(height: 24, width: width),
            ),
          AboveGrip(grip),
        ],
      ),
    ),
  );
}

/// The box on its way, where it may turn out that there is none.
class QuestionBoxComing extends StatelessWidget {
  const QuestionBoxComing(this.grip, {super.key});

  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        BesideGrip(grip, child: const Shape(width: 96)),
        const Shape(height: 22),
        const Shape(height: 22, width: 180),
        const Shape(height: 44, width: 88, radius: Corner.inner),
      ],
    ),
  );
}
