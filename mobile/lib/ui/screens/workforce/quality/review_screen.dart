/// One review, in the order it is read in: which work and why it is looked at, the result itself, its checks,
/// and then the verdict, given or to be given. Whoever may not give it reads why.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show pickAsk, picked, rowsAsk;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'quality_words.dart';
import 'result_whole.dart';
import 'review_parts.dart';

class ReviewScreen extends StatefulWidget {
  const ReviewScreen(this.review, {super.key, required this.auth, required this.filters});

  final int review;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ReviewScreen> createState() => _ReviewScreenState();
}

class _ReviewScreenState extends State<ReviewScreen> {
  final _foot = FootActs();

  /// What was written into a verdict that did not go through, because the result had changed.
  Json? _written;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(BuildContext context, Object? link) =>
      workforceLink(context, link as String?, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.quality.item',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final quality = QualityRepository(office.desk);

      return [
        RecordSection(
          missing: qualitySay(Strings.of(context), 'review.notThere'),
          load: () => quality.review(widget.review),
          builder: (context, review) {
            final may = listOfActs(review);

            return SaysItsActs(
              _foot,
              acts: [
                if (may.contains('give')) _give(context, quality, review),
                if (may.contains('set_aside')) _setAside(context, quality, review),
              ],
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: _parts(context, review, mayGive: may.contains('give')),
              ),
            );
          },
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, Json review, {required bool mayGive}) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'review.$key', args);
    final theme = Theme.of(context).textTheme;
    final waits = mapOf(review['state'])['code'] == 'waiting';
    final (order, result) = (mapOf(review['order']), mapOf(review['result']));
    final before = rowsOf(review['before']);

    return [
      if (_written != null)
        NoteBox(
          tone: Urgency.warning,
          title: strings('workforce.phone.gov.changed'),
          lines: [strings('workforce.phone.gov.changedBody')],
        ),
      SectionCard(
        title: isolated(order['title'] as String? ?? t('noTitle')),
        subtitle: saidIn(strings, review['kind']),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            Text(t('madeBy'), style: theme.bodySmall),
            WhoLine(
              review['made_by'],
              size: 32,
              onTap: _tap(context, mapOf(review['made_by'])['to']),
            ),
            if (waits) ...[
              Text(t('waitsFor'), style: theme.bodySmall),
              WhoLine(review['reviewer'], size: 32),
              FactRow(t('askedFor'), value: saidIn(strings, review['why'])),
              QuietLine(t('lookedAtBy', {'level': saidIn(strings, review['level']) ?? ''})),
            ],
            if (_tap(context, order['to']) case final open?) LinkLine(t('toWork'), open),
            if (_tap(context, result['to']) case final open?) LinkLine(t('toResult'), open),
          ],
        ),
      ),
      if (!waits)
        SectionCard(
          title: t('verdict'),
          child: ReviewSaid(review, auth: widget.auth, filters: widget.filters),
        ),
      if (mapOf(review['kind'])['code'] == 'third_look')
        SectionCard(
          title: qualitySay(strings, 'two.title'),
          subtitle: qualitySay(strings, 'two.how'),
          child: _TwoResults(review),
        ),
      SectionCard(
        title: t('result', {'n': countOf(context, result['number'])}),
        subtitle: result['made_at'] == null ? null : momentOf(context, result['made_at']),
        child: ResultInWhole(mapOf(result['content'])),
      ),
      SectionCard(
        title: qualitySay(strings, 'checks.title'),
        child: CheckRows(
          rowsOf(review['checks']),
          aside: {
            for (final one in rowsOf(mapOrNull(review['set_aside'])?['checks'])) '${one['key']}',
          },
        ),
      ),
      if (waits && !mayGive)
        NoteBox(
          title: t('notYours'),
          lines: [for (final one in rowsOf(review['why_not'])) saidIn(strings, one) ?? ''],
        ),
      if (before.isNotEmpty)
        Card(
          clipBehavior: Clip.antiAlias,
          child: Folded(
            title: strings.plural('workforce.quality.review.before', before.length),
            flush: true,
            children: [
              for (final one in before) ReviewRow(one, auth: widget.auth, filters: widget.filters),
            ],
          ),
        ),
    ];
  }

  PageAct _give(BuildContext context, QualityRepository quality, Json review) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'give.$key');
    final kind = mapOf(review['kind'])['code'];
    final choices = mapOf(review['choices']);
    List<(String, String, String?)> words(Object? many) => [
      for (final one in rowsOf(many)) ('${one['code']}', saidIn(strings, one) ?? '', null),
    ];
    bool asksWhy(Json answers) => kind == 'third_look' || answers['verdict'] == 'cannot_say';
    bool finds(Json answers) =>
        (kind == 'due' || kind == 'sample') &&
        '${answers['verdict'] ?? ''}'.isNotEmpty &&
        answers['verdict'] != 'cannot_say';
    String called(Object? many, Object? code) =>
        saidIn(strings, rowsOf(many).where((one) => one['code'] == code).firstOrNull) ?? '';

    return PageAct.asking(t('act'), (page) async {
      final done = await showSheet<Object>(
        page,
        FormSheet(
          title: t('title'),
          body: t('how'),
          action: t('act'),
          held: _written ?? const {},
          asks: (answers) => [
            FormAsk.choice('verdict', t('verdict'), words(review['verdicts']), required: true),
            if (mapOf(review['level'])['code'] == 'qualified')
              FormAsk.words(
                'qualification',
                t('qualification'),
                hint: t('qualificationHint'),
                required: true,
              ),
            if (finds(answers))
              rowsAsk(
                'findings',
                t('findings'),
                hint: t('findingsHint'),
                add: t('addFinding'),
                of: (_) => [
                  FormAsk.choice('issue', t('issue'), words(choices['issues']), required: true),
                  FormAsk.choice(
                    'severity',
                    t('severity'),
                    words(choices['severities']),
                    required: true,
                  ),
                  FormAsk.words('said', t('said'), lines: 3),
                  FormAsk.yes('task', t('task')),
                ],
                said: (row) => called(choices['issues'], row['issue']),
                detail: (row) => together(strings, [
                  called(choices['severities'], row['severity']),
                  row['said'] as String?,
                ]),
              ),
            if (asksWhy(answers))
              noteAsk('why', t('why'))
            else
              noteAsk('note', t('note'), hint: t('noteHint'), required: false),
          ],
          send: (answers) async {
            String? typed(String name) => switch ('${answers[name] ?? ''}'.trim()) {
              '' => null,
              final said => said,
            };
            final findings = finds(answers) ? rowsOf(answers['findings']) : const <Json>[];
            try {
              await quality.give(review, {
                'verdict': answers['verdict'],
                'note': typed(asksWhy(answers) ? 'why' : 'note'),
                'qualification': ?typed('qualification'),
                if (findings.isNotEmpty) 'findings': findings,
              });

              return true;
            } on ApiException catch (cause) {
              // It is another result by now, or somebody was quicker: what stands has to be read again.
              if (cause.status == 409) return answers;
              rethrow;
            }
          },
        ),
      );
      if (done == null || !page.mounted) return;
      setState(() => _written = done is Map ? mapOf(done) : null);
      done == true ? await settledOn(page, t('done')) : await SectionedPage.refresh(page);
    });
  }

  PageAct _setAside(BuildContext context, QualityRepository quality, Json review) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'review.$key');
    final may = {for (final one in listOf(review['may_be_set_aside'])) '$one'};

    return askAct(
      t('asideAct'),
      title: t('asideTitle'),
      body: t('asideBody'),
      held: {'checks': may.toList()},
      asks: () async =>
          (_) => [
            pickAsk('checks', t('asideWhich'), [
              for (final one in rowsOf(review['checks']))
                if (may.contains(one['key'])) ('${one['key']}', namedIn(strings, one), null),
            ], required: true),
            noteAsk('why', t('asideWhy'), hint: t('asideHint')),
          ],
      send: (answers) =>
          quality.setAside(review, picked(answers['checks']), '${answers['why']}'.trim()),
      done: t('asideDone'),
    );
  }
}

/// Two accepted results that give the same figure otherwise: where they differ, and the other one in whole.
class _TwoResults extends StatelessWidget {
  const _TwoResults(this.review);

  final Json review;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'two.$key');
    final differences = rowsOf(review['differences']);
    final beside = mapOrNull(review['beside']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        if (review['beside_is_hidden'] == true) ProseText(t('hidden')),
        for (final one in differences)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(
                saidIn(strings, one['label']) ?? t('figure'),
                value: one['as_of'] == null ? null : dayOf(context, one['as_of']),
                quiet: true,
              ),
              for (final side in const ['this', 'other'])
                FactRow(
                  t(side),
                  value: resultValue(context, {
                    'value': one[side],
                    'currency': one['currency'],
                    'unit': one['unit'],
                  }),
                ),
            ],
          ),
        if (differences.isEmpty && beside != null) ProseText(t('noDifference')),
        if (beside != null) ...[
          ProseText(
            isolated('${mapOf(beside['order'])['title'] ?? qualitySay(strings, 'review.noTitle')}'),
            style: Theme.of(context).textTheme.titleSmall,
          ),
          WhoLine(beside['made_by'], size: 28),
          Folded(
            title: t('whole'),
            bare: true,
            children: [ResultInWhole(mapOf(beside['content']))],
          ),
        ],
      ],
    );
  }
}
