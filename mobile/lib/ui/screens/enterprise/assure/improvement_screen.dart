/// One improvement from what was seen to what was learned: where it stands, what it is worth, what it hangs on, and
/// what this reader may do now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show listed;
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show ViewFigure, figureSaid;
import 'assure_parts.dart';
import 'improvement_acts.dart';

class ImprovementScreen extends StatelessWidget {
  const ImprovementScreen(this.improvement, {super.key, required this.auth, required this.filters});

  final int improvement;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.improvement',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = ImprovementsRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$improvement'),
          rows: 8,
          load: () => repository.one(improvement),
          builder: (context, told) => _Improvement(
            told,
            acts: ImprovementActs(Strings.of(context), repository, told),
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
            pageOf: (id) => '/enterprise/excellence/improvements/$id?entity=$entity',
          ),
        ),
      ];
    },
  );
}

class _Improvement extends StatelessWidget {
  const _Improvement(this.one, {required this.acts, required this.opens, required this.pageOf});

  final Json one;
  final ImprovementActs acts;
  final VoidCallback? Function(String? link) opens;
  final String Function(Object? id) pageOf;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    String day(Object? on) => dayIn(strings, on) ?? '';
    final asked = mapOrNull(one['asked']);
    final joined = mapOrNull(one['joined_to']);
    final lesson = mapOrNull(one['lesson']);
    final outcome = one['outcome'];
    final measure = mapOrNull(one['measure']);
    final options = rowsOf(one['options']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: isolated(saidBy(strings, one['title']) ?? ''),
          head: [
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                StateChip(t('stages.${one['stage']}'), Signal.info),
                if (outcome != null)
                  StateChip(t('outcomes.$outcome'), outcomeSignals[outcome] ?? Signal.none),
              ],
            ),
            if (joined != null)
              ProseText(t('joinedTo'))
            else if (one['stage'] == 'dropped' && one['ended_why'] != null)
              ProseText(t('droppedWhy', {'text': isolated('${one['ended_why']}')})),
            if (asked != null)
              ProseText(t(asked['where'] == 'board' ? 'waitsBoard' : 'waitsApproval')),
            FactRow(t('leads'), value: '${mapOf(one['owner'])['name'] ?? t('nobody')}'),
            if (one['assignee'] != null)
              FactRow(t('does'), value: '${mapOf(one['assignee'])['name']}'),
            FactRow(t('kind'), value: t('kinds.${one['kind']}')),
            FactRow(t('cause'), value: t('causes.${one['cause']}')),
            FactRow(t('about'), value: '${one['about']}'),
            FactRow(
              t('seenIn'),
              value: listed(strings, [for (final area in listOf(one['areas'])) t('areas.$area')]),
            ),
            FactRow(
              t('days'),
              value: t('span', {'from': day(one['from_day']), 'to': day(one['until_day'])}),
            ),
            if (measure != null) FactRow(t('judgedBy'), value: saidBy(strings, measure['name'])),
            if (one['approved_by'] != null)
              FactRow(t('approvedBy'), value: '${one['approved_by']}'),
            if (one['done_on'] != null) FactRow(t('doneOn'), value: day(one['done_on'])),
            if (one['look_on'] != null) FactRow(t('lookOn'), value: day(one['look_on'])),
          ],
          rows: [
            if (joined != null)
              RowTile(
                title: saidBy(strings, joined['title']) ?? '',
                onTap: opens(pageOf(joined['id'])),
              ),
            if (asked != null && opens('${asked['link']}') != null)
              RowTile(title: t('openRequest'), onTap: opens('${asked['link']}')),
          ],
          foot: [
            ActBar(
              first: acts.first,
              others: acts.some(const ['ask_no_more', 'to_board', 'assign', 'hand', 'drop']),
            ),
          ],
        ),
        RowsCard(
          title: t('worth'),
          note: t('worthSays'),
          rows: [for (final value in rowsOf(one['values'])) _Worth(value)],
          foot: [
            ActBar(others: acts.some(const ['recommend', 'judge_by', 'measure', 'verify'])),
          ],
        ),
        if (rowsOf(one['earlier']) case final earlier when earlier.isNotEmpty)
          RowsCard(title: t('earlier'), rows: [for (final value in earlier) _Worth(value)]),
        RowsCard(
          title: t('found'),
          head: [
            ProseText(one['found'] == null ? t('notFound') : isolated('${one['found']}')),
            if (one['done_note'] != null) ProseText(isolated('${one['done_note']}')),
          ],
          rows: [
            for (final (at, option) in options.indexed)
              RowTile(
                title: isolated('${option['name']}'),
                lines: [isolated('${option['says']}')],
                chips: [if (at == one['recommended']) StateChip(t('recommended'), Signal.info)],
              ),
          ],
          foot: [
            ActBar(others: acts.some(const ['find', 'look_into'])),
          ],
        ),
        if (lesson != null)
          RowsCard(
            title: t('lesson'),
            head: [
              ProseText(isolated('${lesson['text']}')),
              ProseText(t('lessonStates.${lesson['state']}')),
              if (lesson['by'] != null)
                ProseText(t('lessonBy', {'name': isolated('${lesson['by']}')})),
              if (lesson['read_by'] != null)
                ProseText(t('lessonRead', {'name': isolated('${lesson['read_by']}')})),
            ],
            foot: [
              ActBar(others: acts.some(const ['write_lesson', 'read_lesson'])),
            ],
          ),
        RowsCard(
          title: t('overlaps'),
          note: t('overlapsSay'),
          rows: [for (final its in rowsOf(one['overlaps'])) _overlap(strings, its)],
          foot: [
            ActBar(others: acts.some(const ['say_overlap', 'join'])),
          ],
        ),
        RowsCard(
          title: t('hangsOn'),
          empty: t('hangsNothing'),
          rows: [
            for (final its in rowsOf(one['links']))
              RowTile(
                title: saidBy(strings, its['name']) ?? t('hidden'),
                lines: [t('links.${its['kind']}')],
                onTap: opens(its['link'] as String?),
              ),
          ],
          foot: [
            ActBar(others: acts.some(const ['link'])),
          ],
        ),
        if (rowsOf(one['before']) case final before when before.isNotEmpty)
          RowsCard(
            title: t('before'),
            note: t('beforeSays'),
            rows: [
              for (final its in before)
                RowTile(
                  title: saidBy(strings, its['title']) ?? '',
                  chips: [
                    if (its['outcome'] != null)
                      StateChip(
                        t('outcomes.${its['outcome']}'),
                        outcomeSignals[its['outcome']] ?? Signal.none,
                      ),
                  ],
                  lines: [isolated('${its['lesson']}'), day(its['ended_on'])],
                  onTap: opens(pageOf(its['id'])),
                ),
            ],
          ),
        RowsCard(
          title: t('history'),
          rows: [
            for (final step in rowsOf(one['steps']))
              RowTile(
                title: t('steps.${step['what']}'),
                lines: [
                  t(step['by'] == null ? 'stepAlone' : 'stepBy', {
                    'name': isolated('${step['by']}'),
                    'when': isolated(formatsOf(context).dateTime('${step['at']}')),
                  }),
                  if (step['why'] != null) isolated('${step['why']}'),
                ],
              ),
          ],
        ),
      ],
    );
  }

  Widget _overlap(Strings strings, Json its) {
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final other = mapOf(its['with']);

    return RowTile(
      title: saidBy(strings, other['title']) ?? '',
      chips: [
        StateChip(
          t('overlapStates.${its['state']}'),
          its['state'] == 'asked' ? Signal.warning : Signal.none,
        ),
      ],
      lines: [
        if (its['share'] != null)
          t(its['is_later'] == true ? 'shareLater' : 'shareEarlier', {'share': '${its['share']}'}),
        its['why'] == null
            ? t('seenBy.${its['seen_by']}')
            : t('whyLine', {
                'text': isolated('${its['why']}'),
                'name': isolated('${its['by'] ?? t('somebody')}'),
              }),
      ],
      onTap: opens(pageOf(other['id'])),
    );
  }
}

/// One of the five words. They stand under each other and are never added.
class _Worth extends StatelessWidget {
  const _Worth(this.value);

  final Json value;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    String day(Object? on) => dayIn(strings, on) ?? '';
    if (value['version'] == null) {
      return RowTile(title: t('words.${value['kind']}'), lines: [t('notYet')], quiet: true);
    }
    final ground = mapOf(value['ground']);
    final moved = mapOrNull(value['moved']);
    final knowsCost = value['cost_said'] != null;
    String figure(Object? read) => mapOrNull(mapOrNull(read)?['value']) == null
        ? t('unread')
        : figureSaid(strings, Metric.from(mapOf(read)['value']));

    return RowTile(
      title: t('words.${value['kind']}'),
      figure: ViewFigure(Metric.from(value['amount'])),
      chips: [if (moved != null) StateChip(t('movedTo'), Signal.warning)],
      lines: [
        t('grounds.${ground['by']}', {
          'name': saidBy(strings, ground['name']) ?? '',
          'before': figure(ground['before']),
          'after': figure(ground['after']),
        }),
        t('span', {'from': day(value['from_day']), 'to': day(value['until_day'])}),
        value['by'] == null
            ? t('readBy', {'day': day(value['at'])})
            : t('writtenBy', {'name': isolated('${value['by']}'), 'day': day(value['at'])}),
        if (value['note'] != null) t('noteLine', {'text': isolated('${value['note']}')}),
        if (value['beside'] != null) t('besideLine', {'text': isolated('${value['beside']}')}),
      ],
      children: [
        FactRow(
          t('cost'),
          quiet: true,
          value: knowsCost ? null : t('costUnknown'),
          child: knowsCost ? ViewFigure(Metric.from(value['cost'])) : null,
        ),
        if (knowsCost) FactRow(t('net'), quiet: true, child: ViewFigure(Metric.from(value['net']))),
        if (moved != null)
          FactRow(t('movedTo'), quiet: true, child: ViewFigure(Metric.from(moved['amount']))),
      ],
    );
  }
}
