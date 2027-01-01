/// What the pages about the legal officer share: the mark on a record it had a hand in, a record it
/// names, and a list that opens on the one row a link was about.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'paper_pieces.dart';

/// That the legal officer made a record, or moved it on: when, what it was doing, and the run it was
/// in. What it makes is a draft or a suggestion, so how the record stood when it left it is said too.
class OfficerMark extends StatelessWidget {
  const OfficerMark(this.trace, {super.key, required this.link});

  /// `from_the_officer` on a record: null for one it had no part in, and then nothing is drawn.
  final Object? trace;

  /// Opens an address on this phone, or null where the reader may not.
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final mark = mapOrNull(trace);
    if (mark == null) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final part = mapOf(mark['part'])['code'] == 'moved' ? 'moved' : 'made';
    final open = link('${mapOf(mark['run'])['to']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        ProseText(
          strings('legal.officer.mark.$part', {
            'date': isolated(formatsOf(context).date(mark['at'] as String?)),
            'step': named(saidOf(strings, mark['because'])),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        if (saidOf(strings, mark['stands_as']) case final state?) StatusChip(state),
        if (open != null) LinkText(strings('legal.officer.mark.run'), onTap: open),
      ],
    );
  }
}

/// When it works, drawn: the hours of a day from left to right with its own standing over the others, or the days of
/// a week where it works on one of them. The words beside it say the same.
class OfficerHours extends StatelessWidget {
  const OfficerHours({super.key, required this.hour, this.weekday});

  final int hour;

  /// Sunday is nought. Null where it works every day.
  final int? weekday;

  @override
  Widget build(BuildContext context) {
    final (own, all) = weekday == null ? (hour, 24) : (weekday!, 7);

    return ExcludeSemantics(
      child: SizedBox(
        height: 56,
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.one,
            children: [
              for (var at = 0; at < all; at++)
                Expanded(
                  child: SizedBox(
                    height: at == own ? 56 : 14,
                    child: DecoratedBox(
                      decoration: bead(
                        context,
                        at == own ? context.hues.aqua.hue : context.hues.mute.hue,
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// One thing the officer does by itself, or that always takes a person: what it is and what it comes
/// to, with anything else there is to say about it here.
class OperationLine extends StatelessWidget {
  const OperationLine(
    this.operation, {
    super.key,
    this.state,
    this.note,
    this.signal = Signal.none,
  });

  /// A row of the one list the server holds.
  final Json operation;
  final String? state;
  final String? note;
  final Signal signal;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          Text(
            inLanguage(strings, operation['label'], operation['label_ar']) ?? '',
            style: text.titleMedium,
          ),
          if (inLanguage(strings, operation['about'], operation['about_ar']) case final about?)
            ProseText(about, style: text.bodyMedium),
          if (note case final words?) ProseText(words, style: text.bodySmall),
          if (state case final words?)
            Align(alignment: AlignmentDirectional.centerStart, child: StateChip(words, signal)),
        ],
      ),
    );
  }
}

/// What a page says before anybody relies on it, at the foot of the piece that says what it was made from.
class FootNote extends StatelessWidget {
  const FootNote(this.words, {super.key});

  /// The facts of [above] in one piece with what is to be known of them.
  static Widget under(String? words, Widget above) => words == null
      ? above
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [above, FootNote(words)],
        );

  final String? words;

  @override
  Widget build(BuildContext context) => words == null
      ? const SizedBox.shrink()
      : ProseText(words!, style: Theme.of(context).textTheme.bodySmall);
}
