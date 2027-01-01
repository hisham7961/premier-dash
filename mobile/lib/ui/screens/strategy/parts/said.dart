/// The sentences the server says about a record, how sure they are, what they rest on and how old that
/// is: the small parts every page of the center tells the truth with.
library;

import 'dart:math' show min;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/papers.dart' show inLanguage;
import '../../../../models/cross_border.dart' show percentText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show StateChip;
import 'lights.dart';

/// A sentence of the server in the reader's language: `{key, text, text_ar}`, one that carries it under
/// `said`, as a gap does, or plain words somebody wrote, which stay in the language they were written in.
String? sentenceOf(Strings strings, Object? said) => switch (said) {
  '' => null,
  final String words => words,
  {'said': final Object within} => sentenceOf(strings, within),
  {'text': final Object? text} => inLanguage(strings, text, said['text_ar']),
  _ => null,
};

/// A share or a score as the server sends it, a number or its text. Null where it is not known.
num? shareOf(Object? raw) => raw is num ? raw : num.tryParse('$raw');

/// A share out of a hundred. Cut off and never rounded up: all of it is known only where all of it is.
String? shareText(Object? percent) => switch (shareOf(percent)) {
  final num share => percentText(share.floor()),
  null => null,
};

/// A score, which has one decimal at the most: what comes after it is left out, as on the web. 59.96 has not come to 60.
String? pointsText(Strings strings, Object? value) => _numberText(strings, value, most: 1);

/// What a value on an axis or of a piece of evidence is written as: `percent`, or a plain number.
String? valueText(Strings strings, Object? value, [Object? kind]) =>
    switch (_numberText(strings, value, most: 2, isRounded: kind == 'percent')) {
      null => null,
      final written => isolated(kind == 'percent' ? '$written%' : written),
    };

/// The places after the point it was sent with, so that nothing is added to it or taken away.
int placesOf(Object? value) => '$value'.split('.').elementAtOrNull(1)?.length ?? 0;

/// A number without the places it has too many of. They are cut off and nothing is rounded.
String cutTo(Object value, int places) {
  final [whole, ...rest] = '$value'.split('.');
  final kept = rest.isEmpty || places == 0
      ? ''
      : rest.first.substring(0, min(places, rest.first.length));

  return kept.isEmpty ? whole : '$whole.$kept';
}

String? _numberText(Strings strings, Object? value, {required int most, bool isRounded = false}) {
  final number = value == null ? null : Decimal.tryParse(isRounded ? '$value' : cutTo(value, most));
  final trimmed = '$value'.contains('.') ? '$value'.replaceFirst(RegExp(r'0+$'), '') : '$value';

  return number == null
      ? null
      : Formats(strings.locale.languageCode)
            .decimal(number, places: placesOf(trimmed).clamp(0, most));
}

/// One of them or several, without those that say nothing and each only once.
List<String> sentencesOf(Strings strings, Object? said) => {
  for (final one in said is List ? said : [said]) ?sentenceOf(strings, one),
}.toList();

/// Sentences under one another. Nothing where there are none.
class SaidLines extends StatelessWidget {
  const SaidLines(
    this.said, {
    super.key,
    this.title,
    this.isInTheWay = false,
    this.isQuiet = false,
  });

  /// One sentence of the server or a list of them.
  final Object? said;
  final String? title;

  /// They stand in the way of something. The words say it as well.
  final bool isInTheWay;

  /// They explain what stands above them.
  final bool isQuiet;

  @override
  Widget build(BuildContext context) {
    final lines = sentencesOf(Strings.of(context), said);
    if (lines.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: isQuiet ? 3 : 6,
      children: [
        if (title case final words?)
          isInTheWay
              ? NewsMark(words, news: News.critical, size: TypeStep.one)
              : Text(words, style: theme.titleSmall),
        for (final line in lines)
          ProseText(line, style: isQuiet ? theme.bodySmall : theme.bodyMedium),
      ],
    );
  }
}

/// How far a statement can be relied on, in words and never by its colour alone.
Signal signalOfStanding(Object? standing) => switch (standing) {
  'verified_internal' => Signal.positive,
  'conflicting' => Signal.danger,
  'estimated' => Signal.warning,
  'owner_stated' || 'observed_public' => Signal.info,
  _ => Signal.none,
};

/// The same as a hue: teal from the books of the company, sky for what somebody said or what stands on a public page, amber
/// for an estimate, coral where the sources disagree. What was only concluded, and what nobody knows, is an outline.
HueStep? hueOfGround(Object? standing, Spectrum hues) => switch (standing) {
  'verified_internal' => hues.teal,
  'conflicting' => hues.coral,
  'estimated' => hues.amber,
  'owner_stated' || 'observed_public' => hues.sky,
  _ => null,
};

class StandingChip extends StatelessWidget {
  const StandingChip(this.standing, {super.key});

  /// One of the seven of the server.
  final String standing;

  @override
  Widget build(BuildContext context) => StateChip(
    Strings.of(context)('strategy.parts.standing.$standing'),
    signalOfStanding(standing),
  );
}

/// How much something presses, as a hue. Null is a point nothing is told of here.
HueStep? hueOfGravity(Object? severity, Spectrum hues) => switch (severity) {
  'critical' => hues.coral,
  'high' => hues.amber,
  'medium' => hues.sky,
  null => null,
  _ => hues.teal,
};

/// How much something presses, for whatever waits and whatever was found: the light every list of the center has for it,
/// and its word. On a block of colour the light takes the ink of the block.
class SeverityChip extends StatelessWidget {
  const SeverityChip(this.severity, {super.key});

  /// `critical`, `high`, `medium` or `low`.
  final String severity;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      PointLight(hueOfGravity(severity, context.hues), size: Space.two),
      Flexible(
        child: Text(
          Strings.of(context)('strategy.parts.severity.$severity'),
          style: context.type.labelLarge,
        ),
      ),
    ],
  );
}

/// How sure a result is, in steps and in its word, and why behind a press. `{level, because: [{text, text_ar}]}`.
class ConfidenceNote extends StatefulWidget {
  const ConfidenceNote(this.confidence, {super.key});

  final Map<String, dynamic> confidence;

  @override
  State<ConfidenceNote> createState() => _ConfidenceNoteState();
}

class _ConfidenceNoteState extends State<ConfidenceNote> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final level = '${widget.confidence['level'] ?? 'unknown'}';
    final title = strings('strategy.parts.confidence.says', {
      'level': strings('strategy.parts.confidence.$level'),
    });
    final because = sentencesOf(strings, widget.confidence['because']);

    final says = Row(
      spacing: Space.two,
      children: [
        SureSteps(level),
        Flexible(child: Text(title, style: context.type.bodyMedium)),
        if (because.isNotEmpty)
          Icon(_isOpen ? Signs.up : Signs.down, size: 18, color: context.shades.text3),
      ],
    );
    if (because.isEmpty) return says;

    return Unfold(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          MergeSemantics(
            child: Semantics(
              button: true,
              expanded: _isOpen,
              child: InkWell(
                onTap: () => setState(() => _isOpen = !_isOpen),
                borderRadius: BorderRadius.circular(Corner.small),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: Space.seven),
                  child: says,
                ),
              ),
            ),
          ),
          if (_isOpen)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: quietly(context, because),
            ),
        ],
      ),
    );
  }
}

/// From when something is, and that it no longer holds where that is so. A day that is not known says so.
class Freshness extends StatelessWidget {
  const Freshness({super.key, required this.asOf, this.stale});

  final String? asOf;

  /// `out_of_date`, `corrected`, or true where the server only says that it is old. Null while it holds.
  final Object? stale;

  bool get _isOld => stale != null && stale != false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final day = asOf == null
        ? strings('strategy.parts.fresh.unknown')
        : strings('strategy.parts.fresh.asOf', {
            'day': Formats(strings.locale.languageCode).date(asOf),
          });

    if (!_isOld) {
      return Text(day, style: context.type.bodySmall?.copyWith(color: context.shades.text2));
    }

    return NewsMark(
      strings(
        stale == 'corrected' ? 'strategy.parts.evidence.corrected' : 'strategy.parts.fresh.old',
        {'when': day},
      ),
      news: News.watch,
      sign: Signs.clock,
    );
  }
}

/// How much of what counts is known, as a bar with its share in words: whole as far as it is known and hatched beyond, for
/// what is not known is no nought.
class Coverage extends StatelessWidget {
  const Coverage(this.percent, {super.key, this.isPlain = false});

  /// 0 to 100, a number or its text, or null where nobody could say.
  final Object? percent;

  /// In words alone, beside a score or a count: a bar under a figure would be read as that figure.
  final bool isPlain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final known = shareOf(percent);

    final says = Text(
      known == null
          ? strings('strategy.parts.coverage.unknown')
          : strings('strategy.parts.coverage.says', {'share': shareText(known)}),
      style: Theme.of(context).textTheme.bodySmall,
    );
    if (isPlain || known == null) return says;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        says,
        ExcludeSemantics(
          child: Stack(
            children: [
              const Positioned.fill(
                child: Hatched(radius: BorderRadius.all(Radius.circular(Corner.pill))),
              ),
              FractionallySizedBox(
                widthFactor: (known / 100).clamp(0, 1).toDouble(),
                child: Container(
                  height: Space.two,
                  decoration: bead(context, InHue.of(context).hue),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// What a region says where its answer holds nothing: that nothing fits what is chosen above, or that
/// nothing is on record. [otherwise] says what would stand there.
String nothingHere(Strings strings, {required bool isNarrowed, String? otherwise}) => isNarrowed
    ? strings('strategy.parts.region.narrowed')
    : otherwise ?? strings('strategy.parts.region.empty');

/// That part of a region is not open to this reader, and that part of it is old, each in one line with its sign. Nothing
/// where neither is so.
class RegionNotes extends StatelessWidget {
  const RegionNotes({super.key, this.isWithheld = false, this.isStale = false});

  final bool isWithheld;
  final bool isStale;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.one,
    children: [
      if (isStale)
        NewsMark(
          Strings.of(context)('strategy.parts.fresh.region'),
          news: News.watch,
          sign: Signs.clock,
          size: TypeStep.one,
        ),
      if (isWithheld)
        NewsMark(
          Strings.of(context)('strategy.parts.region.withheld'),
          sign: Signs.lock,
          size: TypeStep.one,
        ),
    ],
  );
}
