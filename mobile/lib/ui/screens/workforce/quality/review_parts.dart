/// The parts of a review: a line of it in a list, what was said in it, and the checks of a result.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/moments.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import 'quality_words.dart';

/// The title of the work a review is of, in its own direction.
String titleOfReview(Strings strings, Json review) =>
    isolated(mapOf(review['order'])['title'] as String? ?? qualitySay(strings, 'review.noTitle'));

/// The name of somebody whose face stands beside it.
String bareName(Strings strings, Object? said) => switch (Somebody.from(said)) {
  final who? => isolated(who.name(strings)),
  null => strings('workforce.parts.nobody'),
};

/// It waits, and for this one: `u1`.
bool waitsFor(Json review, String reader) =>
    mapOf(review['state'])['code'] == 'waiting' && mapOf(review['reviewer'])['id'] == reader;

/// Why nearly every result is looked at. A row says only what is another reason.
bool _isUsual(Json review) =>
    mapOf(review['kind'])['code'] == 'due' && mapOf(review['why'])['code'] == 'asked_by_its_risk';

/// What kind of review it is and why it is due, in one.
String reasonOfReview(Strings strings, Json one) => together(strings, [
  saidIn(strings, one['kind']),
  if (saidIn(strings, one['why']) case final why?) amidLine(why),
]);

/// The reason nearly all of these have, in words, for the one place where it is said for them.
String? usualReason(Strings strings, List<Json> reviews) {
  final one = reviews.where(_isUsual).firstOrNull;

  return one == null ? null : reasonOfReview(strings, one);
}

/// A line of a review: which work, who made it and with whom it lies, and its day. Under it only what is out of the
/// usual: another reason, what was found, that an AI looked at it.
class ReviewRow extends StatelessWidget {
  const ReviewRow(this.review, {super.key, required this.auth, required this.filters});

  final Json review;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'review.$key');
    final given = review['given_at'];
    final state = mapOf(review['state'])['code'];
    final verdict = mapOrNull(review['verdict']);
    final isAccepted = verdict?['code'] == 'accepted';
    final issues = {for (final one in rowsOf(review['findings'])) ?saidIn(strings, one['issue'])};
    final further = [
      if (!_isUsual(review))
        together(strings, [
          saidIn(strings, review['kind']),
          if (saidIn(strings, review['why']) case final why?) amidLine(why),
        ]),
      if (issues.isNotEmpty) formatsOf(context).list(issues.toList()),
      for (final one in rowsOf(review['remarks'])) ?saidIn(strings, one),
    ].where((line) => line.isNotEmpty);

    return EntryRow(
      name: titleOfReview(strings, review),
      lead: switch (Somebody.from(review['made_by'])) {
        final who? => Semantics(
          label: who.being(strings),
          child: WhoFace(who, size: 38, isMarked: false),
        ),
        null => null,
      },
      about: together(strings, [
        '${t('madeBy')} ${bareName(strings, review['made_by'])}',
        if (waitsFor(review, 'u${auth.user?.id}'))
          amidLine(t('yours'))
        else
          amidLine(
            '${t(state == 'withdrawn'
                ? 'wasWith'
                : given == null
                ? 'waitsFor'
                : 'lookedBy')} '
            // No face says of the reviewer that it is no person.
            '${Somebody.from(review['reviewer'])?.isAi ?? true ? nameOrNobody(strings, review['reviewer']) : bareName(strings, review['reviewer'])}',
          ),
        if (isAccepted)
          if (saidIn(strings, verdict) case final word?) amidLine(word),
      ]),
      state: verdict != null && !isAccepted
          ? markedIn(strings, 'verdict', verdict)
          : state == 'withdrawn'
          ? markedIn(strings, 'review', review['state'])
          : null,
      figureText: dayInRow(context, given ?? review['asked_at']),
      under: isolated(formatsOf(context).time((given ?? review['asked_at']) as String?)),
      beneath: further.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final line in further) Text(line, style: context.type.bodySmall)],
            ),
      onTap: workforceLink(context, review['to'] as String?, auth: auth, filters: filters),
    );
  }
}

/// What was said in a review: the verdict as its largest words, by whom and when, what was found and what became of it.
/// What the review was asked for stands behind one press.
class ReviewSaid extends StatelessWidget {
  const ReviewSaid(
    this.review, {
    super.key,
    required this.auth,
    required this.filters,
    this.isPlain = false,
  });

  final Json review;
  final AuthController auth;
  final FiltersController filters;

  /// It stands on the hue of its verdict, so that its words take none of their own.
  final bool isPlain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'review.$key', args);
    final severity = mapOrNull(review['severity']);
    final aside = mapOrNull(review['set_aside']);
    final isGiven = review['verdict'] != null;
    final isOver = mapOf(review['state'])['code'] == 'withdrawn';
    final findings = rowsOf(review['findings']);
    final (of, word) = isGiven ? ('verdict', review['verdict']) : ('review', review['state']);
    final ink = isPlain ? context.shades.text : markedIn(strings, of, word).news.of(context.shades);
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Row(
          spacing: Space.two,
          children: [
            UprightIcon(signIn(of, word), size: 28, color: ink),
            Expanded(
              child: Text(
                saidIn(strings, word) ?? strings('strategy.parts.notKnown'),
                style: FigureSize.high.words(context),
              ),
            ),
          ],
        ),
        // Where a fault has the same weight it is said there.
        if (severity != null &&
            severity['code'] != 'note' &&
            !findings.any((one) => mapOf(one['severity'])['code'] == severity['code']))
          Text(saidIn(strings, severity) ?? '', style: context.type.titleSmall),
        WhoLine(
          review['reviewer'],
          beneath: Text(
            together(strings, [
              t(
                isGiven
                    ? 'lookedBy'
                    : isOver
                    ? 'wasWith'
                    : 'waitsFor',
              ),
              momentOf(context, review['given_at'] ?? review['asked_at']),
            ]),
            style: small,
          ),
        ),
        if (review['answers_to'] case final who?)
          WhoLine(who, size: 32, beneath: Text(t('answersTo'), style: small)),
        for (final one in rowsOf(review['remarks']))
          Text(saidIn(strings, one) ?? '', style: context.type.bodyMedium),
        if (review['note'] case final String note when note.isNotEmpty) QuoteText(note),
        for (final one in findings) _Finding(one, auth: auth, filters: filters, isPlain: isPlain),
        if (aside != null) ...[
          Text(
            t('setAside', {
              'checks': formatsOf(context)
                  .list([for (final one in rowsOf(aside['checks'])) namedIn(strings, one)]),
              'who': nameOrNobody(strings, aside['by']),
              'when': momentOf(context, aside['at']),
            }),
            style: small,
          ),
          if (aside['why'] case final String why when why.isNotEmpty) QuoteText(why),
        ],
        FoldRow(name: t('about'), within: (context) => Pairs(factsOfReview(context, review))),
      ],
    );
  }
}

/// What a review was asked for, who has to look, how it was looked at, and its days.
List<(String, String)> factsOfReview(BuildContext context, Json review) {
  final strings = Strings.of(context);

  return [
    for (final (label, value) in [
      ('kind', saidIn(strings, review['kind'])),
      ('askedFor', saidIn(strings, review['why'])),
      ('level', saidIn(strings, review['level'])),
      ('method', saidIn(strings, review['method'])),
      (
        'qualification',
        review['qualification'] == null ? null : isolated('${review['qualification']}'),
      ),
      ('asked', momentOf(context, review['asked_at'])),
      if (review['given_at'] case final at?) ('given', momentOf(context, at)),
    ])
      if (value != null) (qualitySay(strings, 'review.$label'), value),
  ];
}

/// One fault a review found: what it is, how grave, in the words of who found it, and the task it became.
class _Finding extends StatelessWidget {
  const _Finding(this.one, {required this.auth, required this.filters, required this.isPlain});

  final Json one;
  final AuthController auth;
  final FiltersController filters;
  final bool isPlain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final open = workforceLink(
      context,
      mapOrNull(one['order'])?['to'] as String?,
      auth: auth,
      filters: filters,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(saidIn(strings, one['issue']) ?? '', style: context.type.titleSmall),
        if (isPlain)
          Text(saidIn(strings, one['severity']) ?? '', style: context.type.bodySmall)
        else
          markedIn(strings, 'severity', one['severity']),
        if (one['said'] case final String said when said.isNotEmpty) QuoteText(said),
        if (open != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(qualitySay(strings, 'review.findingTask'), onPressed: open),
          )
        else if (one['order'] == null && one['not_given'] != null)
          Text(
            '${qualitySay(strings, 'review.noTask')} ${saidIn(strings, one['not_given']) ?? ''}',
            style: context.type.bodySmall,
          ),
      ],
    );
  }
}

/// The checks of a result: a dot for each that applies, then those that failed or have something to say; the rest are
/// counted and stand behind a press.
class CheckRows extends StatelessWidget {
  const CheckRows(this.checks, {super.key, this.aside = const {}});

  final List<Json> checks;

  /// The keys of those a person set aside.
  final Set<String> aside;

  List<Json> _of(String state) => [
    for (final one in checks)
      if (mapOf(one['state'])['code'] == state) one,
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'checks.$key', args);
    final (failed, noted, passed) = (_of('failed'), _of('noted'), _of('passed'));
    final speaking = [...failed, ...noted];
    Widget said(Json one, {bool isMarked = false}) {
      final saw = mapOf(one['saw']);
      final compared = saw['compared'] as num? ?? 0;

      return EntryRow(
        name: namedIn(strings, one),
        about: saidIn(strings, one['why']) ?? howIn(strings, one),
        state: isMarked ? markedIn(strings, 'check', one['state']) : null,
        beneath: compared <= 0 && !aside.contains(one['key'])
            ? null
            : Text(
                [
                  if (compared > 0)
                    t('compared', {
                      'n': countOf(context, compared),
                      'same': countOf(context, saw['agreed']),
                    }),
                  if (aside.contains(one['key'])) t('wasSetAside'),
                ].join(' '),
                style: context.type.bodySmall,
              ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (checks.isEmpty)
          Text(t('none'), style: context.type.bodyMedium)
        else ...[
          if (speaking.isEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: Text(t('allHold'), style: context.type.titleLarge),
            ),
          CountDots([
            ('failed', failed.length, (hues) => hues.coral),
            ('noted', noted.length, (hues) => hues.sky),
            ('passed', passed.length, (hues) => hues.teal),
          ], says: strings.plural('workforce.quality.checks.hold', passed.length)),
        ],
        for (final one in speaking) said(one, isMarked: true),
        for (final (state, words) in const [('passed', 'hold'), ('not_applicable', 'apart')])
          if (_of(state) case final many when many.isNotEmpty)
            FoldRow(
              name: strings.plural('workforce.quality.checks.$words', many.length),
              within: (_) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in many) said(one)],
              ),
            ),
      ],
    );
  }
}
