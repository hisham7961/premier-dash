/// The parts of a review: a line of it in a list, what was said in it, and the checks of a result.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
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

/// A line of a review: which work, why it is looked at, who made it and who looks. A result an AI looked at is
/// said to be that.
class ReviewRow extends StatelessWidget {
  const ReviewRow(this.review, {super.key, required this.auth, required this.filters});

  final Json review;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'review.$key', args);
    final given = review['given_at'];
    final waits = mapOf(review['state'])['code'] == 'waiting';
    final isMine = waits && mapOf(review['reviewer'])['id'] == 'u${auth.user?.id}';
    final issues = {for (final one in rowsOf(review['findings'])) ?saidIn(strings, one['issue'])};

    return RowTile(
      title: isolated(mapOf(review['order'])['title'] as String? ?? t('noTitle')),
      onTap: workforceLink(context, review['to'] as String?, auth: auth, filters: filters),
      chips: [
        review['verdict'] == null
            ? saidMark(strings, 'review', review['state'])
            : saidMark(strings, 'verdict', review['verdict']),
        if (isMine)
          Text(
            t('yours'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w500),
          ),
      ],
      lines: [
        together(strings, [saidIn(strings, review['kind']), saidIn(strings, review['why'])]),
        if (issues.isNotEmpty) formatsOf(context).list(issues.toList()),
        '${t('madeBy')}: ${nameOrNobody(strings, review['made_by'])}',
        '${t(given == null ? 'waitsFor' : 'lookedBy')}: ${nameOrNobody(strings, review['reviewer'])}',
        given == null
            ? t('askedAt', {'when': momentOf(context, review['asked_at'])})
            : t('givenAt', {'when': momentOf(context, given)}),
        for (final one in rowsOf(review['remarks'])) saidIn(strings, one),
      ],
    );
  }
}

/// So many checks, a disc for each that holds and a cross for each that does not, and in words how many of how many.
class ChecksHeld extends StatelessWidget {
  const ChecksHeld(this.checks, {super.key, this.color});

  final List<bool> checks;

  /// The ink of the piece where none is named.
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final color = this.color ?? context.shades.text;
    final says = Strings.of(context)('workforce.work.result.held', {
      'n': countOf(context, checks.where((one) => one).length),
      'of': countOf(context, checks.length),
    });

    return Semantics(
      label: says,
      excludeSemantics: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              for (final isHeld in checks)
                Container(
                  width: 18,
                  height: 18,
                  decoration: BoxDecoration(color: isHeld ? color : null, shape: BoxShape.circle),
                  child: isHeld
                      ? null
                      : UprightIcon(Signs.close, size: 18, color: context.shades.text),
                ),
            ],
          ),
          Text(says, style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// What was said in a review: the verdict, by whom and how, what was found and what became of it.
class ReviewSaid extends StatelessWidget {
  const ReviewSaid(
    this.review, {
    super.key,
    required this.auth,
    required this.filters,
    this.isBeside = false,
  });

  final Json review;

  /// Beside the work it is about: what was said is read there, and how it was looked at waits behind one line.
  final bool isBeside;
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
    final facts = [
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
    ];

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
        if (isBeside)
          Folded(title: t('method'), bare: true, children: facts)
        else
          Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: facts),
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
