/// What stands over a page while the phone is out of reach and shows what was said last.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../data/last_answers.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show Urgency;
import '../kit/kit.dart' show Again, Space;
import '../screens/legal/act_sheet.dart' show NoteBox, formatsOf;
import 'primitives.dart';
import 'states.dart';

/// Over an answer that is the last one the phone had and not what is so now: since when, and how long ago that is.
/// Nothing where the answer is new.
class OldNote extends StatelessWidget {
  const OldNote(this.answer, {super.key});

  final Object? answer;

  @override
  Widget build(BuildContext context) {
    final at = LastAnswers.heardAt(answer);
    if (at == null) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final (unit, amount) = Formats.age(
      LastAnswers.now().difference(at).inSeconds.clamp(0, 1 << 40),
    );

    return Semantics(
      liveRegion: true,
      child: NoteBox(
        tone: Urgency.warning,
        lines: [
          strings('app.heardLast', {
            'age': unit == 'second'
                ? strings('app.justNow')
                : strings.plural('freshness.${unit}sAgo', amount),
            'when': isolated(formatsOf(context).dateTime(at.toUtc().toIso8601String())),
          }),
        ],
        action: Padding(
          padding: const EdgeInsets.only(top: Space.one),
          child: Again(
            strings('app.retry'),
            onPressed: () =>
                context.findAncestorStateOfType<AsyncSectionState<dynamic>>()?.refresh(),
          ),
        ),
      ),
    );
  }
}
