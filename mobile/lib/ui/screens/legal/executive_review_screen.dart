/// One review by the executives: what it concludes over what was found open, why it cannot be said gripping into that, and
/// then each step with what it found, the figures it read and the rules it rests on.
///
/// What could not be found out stands with the conclusion. A review that missed something is not to be read as one that
/// found nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workspace_repository.dart';
import '../../../core/money.dart' show Decimal;
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'audit_pieces.dart' show Following;
import 'compliance_pieces.dart' show RecordName;
import 'officer_pieces.dart' show FootNote;
import 'paper_pieces.dart';
import 'review_pieces.dart';
import 'review_steps.dart';

class ExecutiveReviewScreen extends StatelessWidget {
  const ExecutiveReviewScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? values]) => strings('legal.workspace.review.$key', values);

    return RecordPage<Json>(
      title: said('plain'),
      hasSides: true,
      load: () => WorkspaceRepository(desk.auth.api, desk.entityId).review(id),
      words: () async => const {},
      open: (other) => ExecutiveReviewScreen(desk: desk, id: other),
      notFound: (title: said('notHere'), body: said('notHereBody')),
      regions: (context, review, _) => [
        Following(
          going: review['is_over'] == false,
          again: (context) => RecordPage.of(context).again(),
          child: Sides([
            ..._opens(context, review),
            ReviewSteps(review, desk: desk),
            Aside(_Facts(review)),
          ]),
        ),
      ],
    );
  }

  /// What it concludes and what is open, and why it cannot be said gripping into that.
  List<Widget> _opens(BuildContext context, Json review) {
    final strings = Strings.of(context);
    final conclusion = mapOf(review['conclusion']);
    final reasons = [for (final one in rowsOf(conclusion['because'])) ?reasonOf(strings, one)];

    return gripped(
      context,
      above: (grip) => _lead(context, review, grip),
      below: reasons.isEmpty
          ? null
          : (grip) => Tile(
              block: (hues) => hues.amber,
              grip: grip,
              child: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    BesideGrip(
                      grip,
                      child: Headline(
                        strings('legal.workspace.review.because'),
                        beside: Digits(
                          Decimal.tryParse(reasons.length)!,
                          style: FigureSize.head.style(context),
                        ),
                      ),
                    ),
                    ShortList(first: 3, [
                      for (final reason in reasons)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: Space.one),
                          child: ProseText(reason, style: context.type.bodyMedium),
                        ),
                    ]),
                  ],
                ),
              ),
            ),
    );
  }

  Widget _lead(BuildContext context, Json review, Cuts? grip) {
    final strings = Strings.of(context);
    final open = rowsOf(mapOf(review['conclusion'])['open']);
    final told = standingOf(strings, review);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              strings('legal.workspace.review.title', {
                'date': isolated(formatsOf(context).dateTime(review['asked_at'] as String?)),
              }),
              about: [desk.entityName(strings)],
            ),
            ConclusionWord(told.word, about: told.why),
            if (review['is_over'] == false) StepsOnWay(rowsOf(review['steps'])),
            if (open.isEmpty)
              AboveGrip(grip, child: const SizedBox.shrink())
            else
              _Open(open, grip: grip),
          ],
        ),
      ),
    );
  }
}

/// What was found open, the most of it first, and the rest of it one press away beside the piece that grips in.
class _Open extends StatefulWidget {
  const _Open(this.open, {this.grip});

  final List<Json> open;
  final Cuts? grip;

  @override
  State<_Open> createState() => _OpenState();
}

class _OpenState extends State<_Open> {
  static const _first = 4;
  bool _isWhole = false;

  static int _count(Json one) => idOf(one['count'] ?? 1);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = [...widget.open]..sort((a, b) => _count(b).compareTo(_count(a)));
    final isShort = !_isWhole && all.length > _first + 1;

    return InHue(
      (hues) => hues.coral,
      child: Unfold(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(header: true, child: SmallWords([strings('legal.workspace.review.open')])),
            Bars([
              for (final one in isShort ? all.take(_first) : all)
                Bar(saidOf(strings, one) ?? '', Decimal.tryParse(_count(one))),
            ]),
            AboveGrip(
              widget.grip,
              child: isShort
                  ? LeadsOn.more(
                      strings('statistics.showAll', {'n': all.length}),
                      () => setState(() => _isWhole = true),
                    )
                  : const SizedBox.shrink(),
            ),
          ],
        ),
      ),
    );
  }
}

/// When it was asked for and by whom, when it ended, and what it looked at.
class _Facts extends StatelessWidget {
  const _Facts(this.review);

  final Json review;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.workspace.review.$key');
    final period = mapOf(review['period']);

    return Tile(
      child: FootNote.under(
        saidOf(strings, review['statement']),
        Pairs([
          (said('period'), formats.range(period['from'] as String?, period['to'] as String?) ?? ''),
          (
            said('ahead'),
            strings.plural('legal.workspace.review.days', idOf(review['days_ahead'] ?? 0)),
          ),
          (
            said('asked'),
            together(strings, [
              isolated(formats.dateTime(review['asked_at'] as String?)),
              saidOf(strings, review['cause']),
            ]),
          ),
          if (review['asked_by'] case final String who) (said('by'), named(who)),
          if (review['finished_at'] case final String at)
            (
              said('ended'),
              together(strings, [
                isolated(formats.dateTime(at)),
                // One that ended as it should says so with its day.
                if (mapOf(review['state'])['code'] != 'finished') saidOf(strings, review['state']),
              ]),
            ),
        ]),
      ),
    );
  }
}
