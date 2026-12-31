/// One plan: what holds today, the draft of the next version, how trying it went, and what was before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart' show severalAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'keep_parts.dart';

const _outcomes = {'held': Signal.positive, 'partly': Signal.warning, 'not_held': Signal.danger};

class PlanScreen extends StatelessWidget {
  const PlanScreen(this.plan, {super.key, required this.auth, required this.filters});

  final int plan;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.plan',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$plan'),
          rows: 8,
          load: () => keep.plan(plan),
          builder: (context, told) => _Plan(told, keep: keep),
        ),
      ];
    },
  );
}

class _Plan extends StatelessWidget {
  const _Plan(this.one, {required this.keep});

  final Json one;
  final KeepRepository keep;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final now = versionThat(one, 'in_force');
    final draft = versionThat(one, 'draft');
    final waiting = versionThat(one, 'waiting');
    final isOver = one['is_over'] == true;
    final may = one['may_keep'] == true && !isOver;
    final form = PlanForm(strings, keep);
    final others = [
      for (final its in rowsOf(one['versions']))
        if (its['id'] != now?['id'] && its['id'] != draft?['id']) its,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: isolated('${one['name']}'),
          head: [
            if (isOver)
              ProseText(
                t('planOver', {
                  'name': isolated('${one['ended_by'] ?? t('somebody')}'),
                  'why': isolated('${one['ended_why']}'),
                }),
              )
            else if (now != null && one['is_tried'] != true)
              StateChip(t('neverTriedMeans'), Signal.warning),
            if (one['is_due'] == true) StateChip(t('dueMeans'), Signal.warning),
            if (waiting != null) ProseText(t('versionWaits', {'n': '${waiting['version']}'})),
            FactRow(t('planFor'), value: saidBy(strings, one['for'])),
            if (one['owner'] != null) FactRow(t('owner'), value: '${one['owner']}'),
            if (now != null) ...[
              FactRow(t('backWithinIs'), value: span(strings, now['back_within_minutes'])),
              FactRow(t('losesIs'), value: span(strings, now['loses_at_most_minutes'])),
              FactRow(t('since'), value: dayIn(strings, now['from'])),
              FactRow(t('reviewOn'), value: dayIn(strings, now['review_on'])),
              if (now['decided_by'] != null)
                FactRow(t('approvedBy'), value: '${now['decided_by']}'),
            ],
          ],
          foot: [
            if (may)
              ActBar(
                first: rowsOf(one['versions']).any((its) => its['from'] != null)
                    ? _tried(strings)
                    : null,
                others: [
                  if (draft == null && waiting == null) form.write(one, now, isDraft: false),
                  _handTo(strings),
                  _end(strings),
                ],
              ),
          ],
        ),
        if (now != null)
          _Says(now, title: t('holds', {'n': '${now['version']}'}), note: t('peopleDoIt'))
        else if (!isOver)
          ProseText(t('noneHolds')),
        if (draft != null)
          _Says(
            draft,
            title: t('draftOf', {'n': '${draft['version']}'}),
            note: t('draftSays'),
            head: [
              ProseText(t('becauseLine', {'text': isolated('${draft['because']}')})),
              ProseText(
                t('aims', {
                  'back': span(strings, draft['back_within_minutes']),
                  'loses': span(strings, draft['loses_at_most_minutes']),
                }),
              ),
            ],
            foot: [
              if (may)
                ActBar(
                  first: askForYes(
                    strings,
                    today: one['today'],
                    send: (said) => keep.ask(one, draft, said),
                  ),
                  others: [form.write(one, draft, isDraft: true)],
                ),
            ],
          ),
        RowsCard(
          title: t('trials'),
          note: t('trialsSay'),
          empty: t('neverTried'),
          rows: [for (final its in rowsOf(one['exercises'])) _trial(strings, its)],
        ),
        if (others.isNotEmpty) OtherVersions(others),
      ],
    );
  }

  Widget _trial(Strings strings, Json its) {
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    String by(Object? name) => isolated('${name ?? t('somebody')}');

    return RowTile(
      title: listed(strings, [
        saidBy(strings, its['kind_title']) ?? '',
        dayIn(strings, its['on_day']) ?? '',
      ]),
      chips: [
        StateChip(
          saidBy(strings, its['outcome_title']) ?? '',
          _outcomes[its['outcome']] ?? Signal.none,
        ),
      ],
      lines: [
        t('playedLine', {'text': isolated('${its['played']}')}),
        t('foundLine', {'text': isolated('${its['found']}')}),
        if (its['follows'] != null) t('followsLine', {'text': isolated('${its['follows']}')}),
        if (its['took_minutes'] != null)
          t('tookLine', {'span': span(strings, its['took_minutes'])}),
        t('byOfVersion', {'name': by(its['recorded_by']), 'n': '${its['version']}'}),
        if (its['decision'] != null)
          t('decisionLine', {
            'name': by(its['decided_by']),
            'text': isolated('${its['decision']}'),
          }),
      ],
      children: [
        if (its['may_decide'] == true)
          ActBar(
            firm: false,
            first: askAct(
              t('decideDo'),
              title: t('decideTitle'),
              body: t('decideMeans'),
              about: its['id'],
              asks: () async =>
                  (_) => [noteAsk('decision', t('decision'))],
              send: (answers) => keep.decideOn(its, '${answers['decision']}'.trim()),
              done: t('kept'),
            ),
          ),
      ],
    );
  }

  PageAct _tried(Strings strings) {
    String t(String key) => keepSay(strings, key);
    List<(String, String, String?)> of(String group, List<String> keys) => [
      for (final key in keys) (key, t('$group.$key'), null),
    ];

    return askAct(
      t('trialDo'),
      title: t('trialTitle'),
      body: t('trialMeans'),
      held: {'on_day': one['today']},
      asks: () async {
        final papers = papersIn(await keep.choices());

        return (answers) => [
          FormAsk.choice(
            'kind',
            t('trialKind'),
            of('trialKinds', const ['tabletop', 'partly', 'whole', 'for_real']),
            required: true,
          ),
          FormAsk.day('on_day', t('trialDay'), required: true),
          noteAsk('played', t('played')),
          noteAsk('found', t('foundOut')),
          noteAsk('follows', t('follows'), required: false),
          FormAsk.choice(
            'outcome',
            t('outcome'),
            of('outcomes', const ['held', 'partly', 'not_held']),
            required: true,
          ),
          if (answers['kind'] != null && answers['kind'] != 'tabletop')
            FormAsk.words('took_minutes', t('took'), hint: t('tookHint'), number: true),
          if (papers.isNotEmpty) severalAsk('papers', t('papers'), papers),
        ];
      },
      send: (answers) => keep.tried(one, saidIn(answers)),
      done: t('kept'),
    );
  }

  PageAct _handTo(Strings strings) => askAct(
    keepSay(strings, 'handDo'),
    title: keepSay(strings, 'handTitle'),
    held: {if (one['owner_id'] != null) 'owner_id': '${one['owner_id']}'},
    asks: () async {
      final offered = await keep.choices();

      return (_) => [ownerAsk(strings, offered, 'ownerHint')];
    },
    send: (answers) => keep.handTo(one, saidIn(answers)),
    done: keepSay(strings, 'kept'),
  );

  PageAct _end(Strings strings) => askAct(
    keepSay(strings, 'endDo'),
    title: keepSay(strings, 'endTitle'),
    record: isolated('${one['name']}'),
    body: keepSay(strings, 'endMeans'),
    danger: true,
    asks: () async =>
        (_) => [noteAsk('why', keepSay(strings, 'why'))],
    send: (answers) => keep.end(one, saidIn(answers)),
    done: keepSay(strings, 'kept'),
  );
}

/// What one version says: its words, its steps and its papers.
class _Says extends StatelessWidget {
  const _Says(
    this.version, {
    required this.title,
    required this.note,
    this.head = const [],
    this.foot = const [],
  });

  final Json version;
  final String title;
  final String note;
  final List<Widget> head;
  final List<Widget> foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: title,
      note: note,
      head: [...head, if (version['says'] != null) ProseText('${version['says']}')],
      rows: [
        StepsOf(rowsOf(version['steps'])),
        for (final paper in rowsOf(version['papers']))
          RowTile(title: paperNamed(strings, paper), lines: [keepSay(strings, 'papers')]),
      ],
      foot: foot,
    );
  }
}
