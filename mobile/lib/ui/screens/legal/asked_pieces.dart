/// One thing that was asked between a business and its adviser, and what was said to it. Both sides read these, on the page
/// of a question and on that of a request.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/legal_products.dart' show timeLeft;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf, isoDay;
import 'area_pieces.dart' show SmallWords, gripped;
import 'compliance_pieces.dart' show LeadWord;
import 'form_asks.dart' show today;
import 'holds_along.dart' show Hold;

/// The piece that leads and the one that holds it, on a phone. Where there is room for two they stand beside each other,
/// and [under] the second, but for those that [isUnderFirst] keeps under the first.
List<Widget> askedAndSaid(
  BuildContext context, {
  required Widget Function(Cuts? grip) first,
  required Widget Function(Cuts? grip)? second,
  List<Widget> under = const [],
  bool Function(int at)? isUnderFirst,
}) => MediaQuery.sizeOf(context).width >= Sides.window
    ? [
        Sides([
          first(null),
          if (second != null) Aside(second(null)),
          for (final (at, piece) in under.indexed)
            isUnderFirst?.call(at) ?? false ? piece : Aside(piece),
        ]),
      ]
    : [...gripped(context, above: first, below: second), ...under];

/// What was asked, on black: how far its day is, the words of it, and the days between asking and answering.
class AskedPiece extends StatelessWidget {
  const AskedPiece({
    super.key,
    required this.name,
    this.about,
    required this.words,
    required this.asked,
    required this.askedOn,
    required this.isOpen,
    this.wantedOn,
    this.wanted,
    this.answeredOn,
    this.over,
    this.because,
    this.under,
    this.foot,
    this.grip,
    this.isFirst = true,
  });

  final String name;
  final String? about;

  /// What was asked, in the words of whoever asked it.
  final String words;

  /// By whom and when, in a sentence.
  final String asked;
  final Object? askedOn;
  final bool isOpen;
  final Object? wantedOn;

  /// The day it is wanted by, in a sentence.
  final String? wanted;
  final Object? answeredOn;

  /// How it ended, where nobody answers it any more, and why.
  final String? over;
  final String? because;

  /// Built on the ground of the piece, so that its words have that ink.
  final List<Widget> Function(BuildContext context)? under;
  final Widget? foot;
  final Cuts? grip;

  /// Nothing stands over it. Otherwise its name stands beside the foot of what does.
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final now = DateTime.parse(today());
    final until = Hold.day(wantedOn);
    // With nothing to open, who asked stands in the foot that the next piece holds.
    final isHeld = isFirst && grip != null && foot == null;
    final left = isOpen && until != null ? until.difference(now).inDays : null;

    return Tile(
      title: isFirst ? name : null,
      about: isFirst ? about : null,
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              if (!isFirst) BesideGrip(grip, child: Headline(name, about: about)),
              if (left != null)
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(wanted!, style: context.type.bodySmall),
                      left < 0
                          ? LeadWord(timeLeft(strings, left).text, late: true)
                          : LeadWord(
                              left == 0
                                  ? strings('legal.when.today')
                                  : strings.plural('legal.when.ahead', left),
                            ),
                    ],
                  ),
                ),
              if (over case final over?)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: [
                    LeadWord(over),
                    if (because case final why?) ProseText(why, style: context.type.bodyMedium),
                  ],
                ),
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: NameText(
                  words,
                  style: isFirst && left == null && over == null
                      ? context.type.headlineSmall
                      : context.type.titleLarge,
                ),
              ),
              ?_days(context, now, until),
              if (!isHeld || (left == null && wanted != null))
                SmallWords([if (!isHeld) asked, if (left == null) wanted]),
              ...?under?.call(context),
              if (isHeld)
                AboveGrip(grip, child: SmallWords([asked]))
              else if (isFirst && grip != null)
                AboveGrip(grip, child: foot)
              else if (foot case final foot?)
                Align(alignment: AlignmentDirectional.centerStart, child: foot),
            ],
          ),
        ),
      ),
    );
  }

  /// From the day it was asked to the day it is wanted by, or was answered. Null where there is only one day.
  Widget? _days(BuildContext context, DateTime now, DateTime? until) {
    final formats = formatsOf(context);
    final from = Hold.day(askedOn);
    final answered = Hold.day(answeredOn);
    if (from == null || (until == null && answered == null)) return null;
    final last = [?until, ?answered, if (isOpen) now].reduce((a, b) => a.isAfter(b) ? a : b);
    if (!from.isBefore(last)) return null;
    final isLate = until != null && (answered ?? (isOpen ? now : until)).isAfter(until);

    return LifeLine(
      from: from,
      to: last,
      starts: formats.date(isoDay(from)),
      ends: last == now && isOpen
          ? Strings.of(context)('legal.when.today')
          : formats.date(isoDay(last)),
      happened: [from, ?answered],
      awaited: [if (until != null && !isLate) until],
      on: isOpen && now.isBefore(last) && from.isBefore(now) ? now : null,
      late: isLate ? until : null,
    );
  }
}

/// What was said to it, on the colour of what it means.
class SaidPiece extends StatelessWidget {
  const SaidPiece({
    super.key,
    required this.name,
    this.about,
    this.word,
    this.words,
    this.isWary = false,
    this.waits = false,
    this.under,
    this.notes = const [],
    this.by,
    this.grip,
  });

  final String name;
  final String? about;

  /// The answer in a word or two, where one was chosen.
  final String? word;

  /// What was written with it.
  final String? words;

  /// Something has to be done before it holds.
  final bool isWary;

  /// The reader closes it, so it stands on the signal.
  final bool waits;

  /// Built on the ground of the piece, so that its words have that ink.
  final List<Widget> Function(BuildContext context)? under;
  final List<String?> notes;

  /// Who said it and when.
  final String? by;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    title: name,
    about: about,
    rank: waits ? Rank.signal : Rank.usual,
    block: waits ? null : (hues) => isWary ? hues.amber : hues.teal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (word case final word?)
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: Text(word, style: FigureSize.high.words(context)),
            ),
          if (words case final words?)
            NameText(
              words,
              style: word == null ? context.type.headlineSmall : context.type.titleMedium,
            ),
          ...?under?.call(context),
          for (final note in notes.nonNulls)
            if (note.isNotEmpty) ProseText(note, style: context.type.bodySmall),
          AboveGrip(grip, child: by == null ? null : ProseText(by!, style: context.type.bodySmall)),
        ],
      ),
    ),
  );
}

/// One of a few answers, each with what it means in sight: what is said is chosen where it is read.
class AnswerInSight extends StatelessWidget {
  const AnswerInSight({
    super.key,
    required this.label,
    required this.choices,
    required this.value,
    required this.onChanged,
    this.hint,
    this.error,
  });

  final String label;
  final List<(String, String, String?)> choices;
  final Object? value;
  final ValueChanged<Object?> onChanged;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Text(label, style: context.type.titleSmall),
      if (hint case final hint?) ProseText(hint, style: context.type.bodySmall),
      // On the ground of a field, as whatever else this form asks to be filled in.
      DecoratedBox(
        decoration: BoxDecoration(
          color: context.shades.up,
          border: Border.all(color: context.shades.edge),
          borderRadius: BorderRadius.circular(Corner.inner),
        ),
        child: Padding(
          padding: const EdgeInsets.all(Space.one),
          child: Choices<String>(choices: choices, chosen: value as String?, onChoose: onChanged),
        ),
      ),
      if (error case final error?)
        Semantics(liveRegion: true, child: NewsMark(error, news: News.critical)),
    ],
  );
}
