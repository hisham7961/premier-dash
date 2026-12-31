/// The verdict of a review as the piece beside the result: to be given with the thumb, given and by whom, or waited for
/// from somebody else.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../parts/who.dart';
import 'quality_words.dart';
import 'review_parts.dart';

/// The verdicts that can be given, each a press that asks what belongs to it before anything goes out.
class VerdictToGive extends StatelessWidget {
  const VerdictToGive(this.review, {super.key, required this.onVerdict, this.grip});

  final Json review;
  final void Function(BuildContext context, String code) onVerdict;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final verdicts = rowsOf(review['verdicts']);
        final acts = [
          for (final (at, one) in verdicts.indexed)
            Act(
              saidIn(strings, one) ?? '',
              sign: signIn('verdict', one),
              kind: at == 0 ? ActKind.main : ActKind.usual,
              isWide: true,
              onPressed: () => onVerdict(context, '${one['code']}'),
            ),
        ];
        // Two beside each other where their words are short and the letters no larger than usual.
        final arePairs =
            mapOf(review['kind'])['code'] != 'third_look' &&
            MediaQuery.textScalerOf(context).scale(1) < 1.2;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(qualitySay(strings, 'give.title'))),
            Text(qualitySay(strings, 'give.how'), style: context.type.bodyMedium),
            if (arePairs)
              for (var at = 0; at < acts.length; at += 2)
                Row(
                  spacing: Space.two,
                  children: [
                    Expanded(child: acts[at]),
                    Expanded(child: at + 1 < acts.length ? acts[at + 1] : const SizedBox.shrink()),
                  ],
                )
            else
              ...acts,
          ],
        );
      },
    ),
  );
}

/// What was said, in the hue of the verdict.
class VerdictGiven extends StatelessWidget {
  const VerdictGiven(
    this.review, {
    super.key,
    required this.auth,
    required this.filters,
    this.grip,
  });

  final Json review;
  final AuthController auth;
  final FiltersController filters;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: hueOfVerdict(review['verdict']),
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(qualitySay(Strings.of(context), 'review.verdict'))),
          ReviewSaid(review, auth: auth, filters: filters, isPlain: true),
        ],
      ),
    ),
  );
}

/// Whom it waits for, and why its reader may not give the word.
class VerdictOfAnother extends StatelessWidget {
  const VerdictOfAnother(this.review, {super.key, this.grip});

  final Json review;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => qualitySay(strings, 'review.$key');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('waitsFor'))),
            WhoLine(review['reviewer']),
            Text(t('notYours'), style: context.type.titleSmall),
            for (final one in rowsOf(review['why_not']))
              Text(saidIn(strings, one) ?? '', style: context.type.bodyMedium),
          ],
        );
      },
    ),
  );
}
