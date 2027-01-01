/// One review: what the result answers leads, with the verdict gripping into it, to be given with the thumb or given
/// already; then how it stood its checks, and the whole of it part by part. Whoever may not give a verdict reads why.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show pickAsk, picked, rowsAsk;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/who.dart';
import '../work/result_parts.dart';
import '../work/result_says.dart';
import '../work/work_words.dart' show workSay;
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'quality_words.dart';
import 'review_parts.dart';
import 'two_results.dart';
import 'verdict_pieces.dart';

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
    hasSides: true,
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
              // The verdict is given on the lime piece as well: the foot keeps it in reach and does not outshine it.
              isQuiet: may.contains('give'),
              acts: [
                if (may.contains('give')) _give(context, quality, review),
                if (may.contains('set_aside')) _setAside(context, quality, review),
              ],
              child: _parts(context, quality, review, mayGive: may.contains('give')),
            );
          },
        ),
      ];
    },
  );

  Widget _parts(
    BuildContext context,
    QualityRepository quality,
    Json review, {
    required bool mayGive,
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'review.$key', args);
    final waits = mapOf(review['state'])['code'] == 'waiting';
    final (order, about) = (mapOf(review['order']), mapOf(review['result']));
    final before = rowsOf(review['before']);
    VoidCallback? tap(String? link) => _tap(context, link);
    // The parts of the page of a result read it: here it comes with less around it.
    final result = <String, dynamic>{
      ...mapOf(about['content']),
      'title': order['title'] ?? t('noTitle'),
      'number': about['number'],
      'at': about['made_at'],
      'who': review['made_by'],
    };
    final figures = figuresIn(result);
    final leading = figures.known.firstOrNull;
    final untold = untoldIn(strings, result, figures.unknown);
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    Widget lead([Cuts? grip]) => ResultOpens(
      result,
      leading: leading,
      lines: linesIn(strings, result, figures.known),
      tap: tap,
      grip: grip,
    );
    Widget verdict([Cuts? grip]) => !waits
        ? VerdictGiven(review, auth: widget.auth, filters: widget.filters, grip: grip)
        : mayGive
        ? VerdictToGive(
            review,
            onVerdict: (page, code) => _ask(page, quality, review, code: code),
            grip: grip,
          )
        : VerdictOfAnother(review, grip: grip);

    return Sides([
      if (_written != null)
        NoteBox(
          tone: Urgency.warning,
          title: strings('workforce.phone.gov.changed'),
          lines: [strings('workforce.phone.gov.changedBody')],
        ),
      if (!isWide && Gripping.isFor(context))
        Gripping(above: lead, below: verdict)
      else ...[
        lead(),
        Aside(verdict()),
      ],
      if (mapOf(review['kind'])['code'] == 'third_look') TwoResults(review),
      Aside(
        Tile(
          title: qualitySay(strings, 'checks.title'),
          child: CheckRows(
            rowsOf(review['checks']),
            aside: {
              for (final one in rowsOf(mapOrNull(review['set_aside'])?['checks'])) '${one['key']}',
            },
          ),
        ),
      ),
      if (ResultSpeaks.has(result)) ResultSpeaks(result),
      if (untold.isNotEmpty) ResultUntold(untold),
      for (final part in partsIn(
        strings,
        result,
        figures.known,
        leading,
        workSay(strings, 'result.figures'),
      ))
        ResultPart(part.name, part.figures, part.tables, result: result, tap: tap),
      Aside(ResultFolds(result)),
      Aside(
        RowPanel(
          children: [
            // Of a verdict that was given the same facts stand under it.
            if (waits) ...[
              FoldRow(
                name: t('about'),
                about: together(strings, [
                  saidIn(strings, review['kind']),
                  if (saidIn(strings, review['why']) case final why?) amidLine(why),
                ]),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    if (mayGive)
                      WhoLine(
                        review['reviewer'],
                        beneath: Text(t('waitsFor'), style: context.type.bodySmall),
                      ),
                    Pairs(factsOfReview(context, review)),
                  ],
                ),
              ),
            ],
            for (final (word, link) in [('toWork', order['to']), ('toResult', about['to'])])
              if (_tap(context, link) case final open?)
                EntryRow(name: t(word), goesOn: true, onTap: open),
            if (before.isNotEmpty)
              FoldRow(
                name: strings.plural('workforce.quality.review.before', before.length),
                about: usualReason(strings, before),
                within: (_) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final one in before)
                      ReviewRow(one, auth: widget.auth, filters: widget.filters),
                  ],
                ),
              ),
          ],
        ),
      ),
    ]);
  }

  PageAct _give(BuildContext context, QualityRepository quality, Json review) => PageAct.asking(
    qualitySay(Strings.of(context), 'give.act'),
    (page) => _ask(page, quality, review),
  );

  /// What a verdict is given with. [code] is the one that was pressed: it can still be changed there.
  Future<void> _ask(
    BuildContext page,
    QualityRepository quality,
    Json review, {
    String? code,
  }) async {
    final strings = Strings.of(page);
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

    final done = await showSheet<Object>(
      page,
      FormSheet(
        title: t('title'),
        body: t('how'),
        action: t('act'),
        about: isolated(
          mapOf(review['order'])['title'] as String? ?? qualitySay(strings, 'review.noTitle'),
        ),
        held: {...?_written, 'verdict': ?code},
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
