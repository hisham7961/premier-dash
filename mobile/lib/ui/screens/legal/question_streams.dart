/// The questions that can be put at once, and the way each of them runs down into the place where one writes: a
/// thread in the hue of its matter, which joins those of the questions over it. The same streams as on the web
/// (`components/assistant/QuestionStreams.vue`), laid down the edge of the page from which it is read.
library;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';

/// The hue of what each question is about: of a company in the law, of the business to the assistant. One that is not named here is chalk.
Color _matterOf(BuildContext context, String intent) => switch (intent) {
  'standing' => context.hues.teal.hue,
  'due' => context.hues.sky.hue,
  'missing' => context.hues.amber.hue,
  'risks' || 'owed' => context.hues.coral.hue,
  'sold' => context.hues.violet.hue,
  'goods' => context.hues.amber.hue,
  'runs' => context.hues.aqua.hue,
  _ => context.shades.text2,
};

/// The questions under each other. [onAsk] puts one of them; without it they are read and cannot be pressed, and what
/// would run stands still.
class StreamedQuestions extends StatelessWidget {
  const StreamedQuestions(this.questions, {super.key, required this.onAsk, this.grip});

  final List<({String intent, String words})> questions;
  final ValueChanged<String>? onAsk;
  final Cuts? grip;

  static const double _edge = 64;

  /// How far the threads run on under the last question.
  static const double _foot = 28;

  @override
  Widget build(BuildContext context) {
    final hues = [for (final one in questions) _matterOf(context, one.intent)];
    Widget threads(int upTo, {bool leaves = false}) =>
        Streams(hues.take(upTo).toList(), leaves: leaves, isStill: onAsk == null);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in questions.indexed)
          Stack(
            children: [
              PositionedDirectional(
                start: 0,
                top: 0,
                bottom: 0,
                width: _edge,
                child: threads(at + 1),
              ),
              Padding(
                padding: const EdgeInsetsDirectional.only(start: _edge),
                child: _Question(one.words, onTap: onAsk == null ? null : () => onAsk!(one.intent)),
              ),
            ],
          ),
        AboveGrip(
          grip,
          child: SizedBox(
            width: _edge,
            height: grip?.bottomEnd == null
                ? _foot
                : grip!.bottomEnd!.height.clamp(_foot, double.infinity),
            child: threads(questions.length, leaves: true),
          ),
        ),
      ],
    );
  }
}

class _Question extends StatelessWidget {
  const _Question(this.words, {required this.onTap});

  final String words;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final isOpen = onTap != null;

    return Semantics(
      button: isOpen,
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.inner),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48),
            child: Padding(
              padding: const EdgeInsetsDirectional.symmetric(
                horizontal: Space.two,
                vertical: Space.two,
              ),
              child: Row(
                spacing: Space.two,
                children: [
                  Expanded(
                    child: Text(
                      words,
                      style: isOpen
                          ? context.type.titleMedium
                          : context.type.titleSmall?.copyWith(color: context.shades.text2),
                    ),
                  ),
                  if (isOpen) Icon(Signs.onward, size: 20, color: context.shades.text2),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
