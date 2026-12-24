/// The sentences the server says about a record, how sure they are, what they rest on and how old that
/// is: the small parts every page of the center tells the truth with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show inLanguage;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';

/// A sentence of the server, `{key, text, text_ar}`, in the reader's language.
String? sentenceOf(Strings strings, Object? said) =>
    said is Map ? inLanguage(strings, said['text'], said['text_ar']) : null;

/// A share or a score as the server sends it, a number or its text. Null where it is not known.
num? shareOf(Object? raw) => raw is num ? raw : num.tryParse('$raw');

/// Several of them, without those that say nothing.
List<String> sentencesOf(Strings strings, Object? said) => [
  for (final one in listOf(said)) ?sentenceOf(strings, one),
];

/// Sentences under one another. Nothing where there are none.
class SaidLines extends StatelessWidget {
  const SaidLines(this.said, {super.key, this.title});

  /// The list of the server.
  final Object? said;
  final String? title;

  @override
  Widget build(BuildContext context) {
    final lines = sentencesOf(Strings.of(context), said);
    if (lines.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (title case final words?) Text(words, style: theme.titleSmall),
        for (final line in lines) ProseText(line, style: theme.bodyMedium),
      ],
    );
  }
}

/// How far a statement can be relied on, in words and never by its colour alone.
Signal signalOfStanding(Object? standing) => switch (standing) {
  'verified_internal' => Signal.positive,
  'conflicting' => Signal.danger,
  'inferred' || 'estimated' => Signal.warning,
  'owner_stated' || 'observed_public' => Signal.info,
  _ => Signal.none,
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

/// How sure a result is, and why, behind the word. `{level, because: [{text, text_ar}]}`.
class ConfidenceNote extends StatelessWidget {
  const ConfidenceNote(this.confidence, {super.key});

  final Map<String, dynamic> confidence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final level = '${confidence['level'] ?? 'unknown'}';
    final title = strings('strategy.parts.confidence.says', {
      'level': strings('strategy.parts.confidence.$level'),
    });
    final because = sentencesOf(strings, confidence['because']);

    return because.isEmpty
        ? Text(title, style: Theme.of(context).textTheme.bodyMedium)
        : Folded(
            bare: true,
            title: title,
            children: [for (final line in because) ProseText(line)],
          );
  }
}

/// From when something is, and that it is out of date where it is. A day that is not known says so.
class Freshness extends StatelessWidget {
  const Freshness({super.key, required this.asOf, this.isStale = false});

  final String? asOf;
  final bool isStale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final day = asOf == null
        ? strings('strategy.parts.fresh.unknown')
        : strings('strategy.parts.fresh.asOf', {
            'day': Formats(strings.locale.languageCode).date(asOf),
          });

    return Text(
      isStale ? strings('strategy.parts.fresh.old', {'when': day}) : day,
      style: Theme.of(
        context,
      ).textTheme.bodySmall?.copyWith(color: isStale ? colors.warning : colors.muted),
    );
  }
}

/// How much of what counts is known, as a bar with its share in words.
class Coverage extends StatelessWidget {
  const Coverage(this.percent, {super.key});

  /// 0 to 100, or null where nobody could say.
  final num? percent;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final known = percent;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Text(
          known == null
              ? strings('strategy.parts.coverage.unknown')
              : strings('strategy.parts.coverage.says', {
                  'share': percentText(known),
                }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        if (known != null) ExcludeSemantics(child: ProgressBar(percent: known.toDouble())),
      ],
    );
  }
}
