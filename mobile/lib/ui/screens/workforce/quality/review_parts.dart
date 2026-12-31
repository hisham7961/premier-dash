/// The parts of a review: a line of it in a list, what was said in it, and the checks of a result.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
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

/// The reason nearly all of these have, in words, for the one place where it is said for them.
String? usualReason(Strings strings, List<Json> reviews) {
  final one = reviews.where(_isUsual).firstOrNull;

  return one == null
      ? null
      : together(strings, [
          saidIn(strings, one['kind']),
          if (saidIn(strings, one['why']) case final why?) amidLine(why),
        ]);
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

/// What was said in a review: the verdict, by whom and how, what was found and what became of it.
class ReviewSaid extends StatelessWidget {
  const ReviewSaid(this.review, {super.key, required this.auth, required this.filters});

  final Json review;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'review.$key', args);
    final theme = Theme.of(context).textTheme;
    final severity = mapOrNull(review['severity']);
    final aside = mapOrNull(review['set_aside']);
    final isGiven = review['verdict'] != null;
    final findings = rowsOf(review['findings']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        Wrap(
          spacing: Space.two,
          runSpacing: 4,
          children: [
            isGiven
                ? saidMark(strings, 'verdict', review['verdict'])
                : saidMark(strings, 'review', review['state']),
            if (severity != null && severity['code'] != 'note')
              saidMark(strings, 'severity', severity),
          ],
        ),
        Text(t(isGiven ? 'lookedBy' : 'waitsFor'), style: theme.bodySmall),
        WhoLine(review['reviewer'], size: 32),
        if (review['answers_to'] case final who?) ...[
          Text(t('answersTo'), style: theme.bodySmall),
          WhoLine(who, size: 32),
        ],
        for (final one in rowsOf(review['remarks'])) ProseText(saidIn(strings, one) ?? ''),
        if (review['note'] case final String note when note.isNotEmpty) QuoteText(note),
        if (findings.isNotEmpty) Text(t('findings'), style: theme.titleSmall),
        for (final one in findings)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              saidMark(strings, 'severity', one['severity']),
              Text(
                saidIn(strings, one['issue']) ?? '',
                style: theme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
              ),
              if (one['said'] case final String said when said.isNotEmpty) QuoteText(said),
              if (workforceLink(
                    context,
                    mapOrNull(one['order'])?['to'] as String?,
                    auth: auth,
                    filters: filters,
                  )
                  case final open?)
                LinkLine(t('findingTask'), open)
              else if (one['order'] == null && one['not_given'] != null)
                QuietLine('${t('noTask')} ${saidIn(strings, one['not_given']) ?? ''}'),
            ],
          ),
        if (aside != null) ...[
          QuietLine(
            t('setAside', {
              'checks': formatsOf(context)
                  .list([for (final one in rowsOf(aside['checks'])) namedIn(strings, one)]),
              'who': nameOrNobody(strings, aside['by']),
              'when': momentOf(context, aside['at']),
            }),
          ),
          if (aside['why'] case final String why when why.isNotEmpty) QuoteText(why),
        ],
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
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
              if (value != null) FactRow(t(label), value: value),
          ],
        ),
      ],
    );
  }
}

/// The checks of a result. What fails or has something to say is read first; those that hold are counted.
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
    final speaking = [..._of('failed'), ..._of('noted')];
    final theme = Theme.of(context).textTheme;
    Widget said(Json one, {bool isMarked = false}) {
      final saw = mapOf(one['saw']);
      final compared = saw['compared'] as num? ?? 0;

      return Padding(
        padding: const EdgeInsets.only(bottom: 10),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Text(
              namedIn(strings, one),
              style: theme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
            ),
            if (isMarked) saidMark(strings, 'check', one['state']),
            ProseText(
              saidIn(strings, one['why']) ?? howIn(strings, one) ?? '',
              style: theme.bodySmall,
            ),
            if (compared > 0)
              QuietLine(
                t('compared', {
                  'n': countOf(context, compared),
                  'same': countOf(context, saw['agreed']),
                }),
              ),
            if (aside.contains(one['key'])) QuietLine(t('wasSetAside')),
          ],
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (checks.isEmpty)
          ProseText(t('none'))
        else if (speaking.isEmpty)
          SaidMark(t('allHold'), Signal.positive, Signs.check),
        for (final one in speaking) said(one, isMarked: true),
        for (final (state, words) in const [('passed', 'hold'), ('not_applicable', 'apart')])
          if (_of(state) case final many when many.isNotEmpty)
            Folded(
              title: strings.plural('workforce.quality.checks.$words', many.length),
              bare: true,
              children: [for (final one in many) said(one)],
            ),
      ],
    );
  }
}
