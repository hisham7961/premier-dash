/// What stands beside a plan: what it takes for granted and what could go wrong, what a look at it found, and
/// what hangs on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import 'plan_screen.dart' show ShowVersion;
import 'plans_words.dart';

int _idOf(Json one) => (one['id'] as num).toInt();

/// What a version takes for granted, each with how it is known and what watches it, and what could go wrong
/// with what is done then.
class PlanDoubts extends StatelessWidget {
  const PlanDoubts(this.plan, {super.key, required this.desk});

  final Json plan;
  final PlansDesk desk;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'doubts.$key', args);

  static String _level(BuildContext context, Object? level) => levels.contains(level)
      ? Strings.of(context)('strategy.parts.severity.$level')
      : _t(context, 'notSaid');

  @override
  Widget build(BuildContext context) {
    final version = mapOf(plan['version']);
    final risks = rowsOf(version['risks']);
    final steps = [for (final level in levels) _level(context, level)];
    int? place(Object? level) => switch (levels.indexOf('$level')) {
      -1 => null,
      final at => at,
    };
    final placed = [
      for (final one in risks)
        if (levels.contains(one['likelihood']) && levels.contains(one['effect']))
          (
            name: '${one['text']}',
            across: place(one['effect']),
            up: place(one['likelihood']),
            onTap: null,
          ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: _t(context, 'assumptions'),
          note: _t(context, 'assumptionsNote'),
          empty: _t(context, 'noAssumptions'),
          rows: [
            for (final one in rowsOf(version['assumptions'])) _assumption(context, version, one),
          ],
        ),
        RowsCard(
          title: _t(context, 'risks'),
          empty: _t(context, 'noRisks'),
          rows: [for (final one in risks) _risk(context, one)],
        ),
        if (placed.length > 1)
          SectionCard(
            child: StepMatrix(
              entries: placed,
              across: say(context, 'form.effect'),
              up: say(context, 'form.likelihood'),
              acrossSteps: steps,
              upSteps: steps,
            ),
          ),
      ],
    );
  }

  /// What the figure stood at when the line was written: a sum in its currency, or a number.
  static String? _stood(Object? was) => switch (mapOf(was)['value']) {
    {'money': final Object? money, 'currency': final Object? currency} => amountOf(money, {
      'currency': currency,
    }),
    final Object? value => amountOf(value, const {}),
  };

  Widget _assumption(BuildContext context, Json version, Json one) {
    final figure = sentence(context, one['figure']);
    final expected = amountOf(one['expected'], countedIn(one));
    final evidence = listOf(one['evidence_ids']);

    return RowTile(
      title: asSaid(one['text']) ?? '',
      chips: [
        StateChip(codeSaid(context, one['basis']), switch (codeOf(one['basis'])) {
          'verified' => Signal.positive,
          'quoted' || 'observed' => Signal.info,
          'assumed' => Signal.warning,
          _ => Signal.none,
        }),
      ],
      lines: [
        if (asSaid(one['source']) case final source?) _t(context, 'source', {'name': source}),
        if (figure == null)
          _t(context, 'notWatched')
        else
          _t(
            context,
            expected == null
                ? 'watchedOnly'
                : one['tolerance'] == null
                ? 'watched'
                : 'watchedWithin',
            {
              'figure': isolated(figure),
              'expected': expected,
              'span': say(context, 'form.spans.${one['over']}'),
              'percent': shareIn(context, one['tolerance']),
            },
          ),
        if (_stood(one['was']) case final was?) _t(context, 'was', {'was': was}),
      ],
      children: [
        if (evidence.isNotEmpty)
          LinkLine(
            Strings.of(context)('strategy.parts.evidence.open'),
            () => showEvidence(
              context,
              load: () => desk.repository.evidence(_idOf(plan), version['version'], one['key']),
              what: '${one['text']}',
            ),
          ),
      ],
    );
  }

  Widget _risk(BuildContext context, Json one) {
    final answer = asSaid(one['answer']);

    return RowTile(
      title: asSaid(one['text']) ?? '',
      lines: [
        _t(context, 'riskIs', {
          'likelihood': _level(context, one['likelihood']),
          'effect': _level(context, one['effect']),
        }),
        if (answer != null) _t(context, 'answer', {'answer': answer}),
        if (personOf(one['person']) case final name?) _t(context, 'person', {'name': name}),
      ],
      children: [
        if (answer == null)
          SaidLines(
            _t(context, 'noAnswer'),
            isInTheWay: const {'high', 'medium'}.contains(one['effect']),
            isQuiet: true,
          ),
      ],
    );
  }
}

/// What a look at the plan found: what was assumed and what is so now, what that touches, and what could be
/// done. It ends in a draft somebody hands in or in a reason for leaving things as they are.
class PlanReviews extends StatelessWidget {
  const PlanReviews(this.plan, {super.key, required this.desk, required this.onShow});

  final Json plan;
  final PlansDesk desk;
  final ShowVersion onShow;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'reviews.$key', args);

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    rows: 4,
    load: () => desk.repository.reviews(_idOf(plan)),
    builder: (context, reviews) {
      final isInForce = plan['version_in_force'] != null;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          SectionCard(
            title: _t(context, 'title'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                PageNote(_t(context, 'subtitle')),
                if (reviews.isEmpty) ProseText(_t(context, isInForce ? 'none' : 'notYet')),
                if (desk.mayPrepare && isInForce)
                  ActBar(
                    firm: false,
                    first: pressAct(
                      _t(context, 'look'),
                      send: () => desk.repository.look(_idOf(plan)),
                      done: _t(context, 'looks'),
                    ),
                  ),
              ],
            ),
          ),
          for (final one in reviews) _review(context, one),
        ],
      );
    },
  );

  Widget _review(BuildContext context, Json one) {
    final isOpen = codeOf(one['state']) == 'open';
    final day = isolated(dayOf(context, one['on']) ?? notKnown(context));
    final draft = one['draft_version'];

    return RowsCard(
      title: _t(context, 'of', {'day': day, 'n': isolated('${one['of_version']}')}),
      most: 5,
      head: [
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [
            StateChip(codeSaid(context, one['state']), signalOfReview(codeOf(one['state']))),
            if (one['needs_approval'] == true && isOpen)
              StateChip(say(context, 'difference.needsApproval'), Signal.warning),
          ],
        ),
        if (asSaid(one['decided_by']) case final name?)
          PageNote(
            _t(context, 'decided', {
              'name': name,
              'at': isolated(moment(context, one['decided_at']) ?? notKnown(context)),
            }),
          ),
        if (one['decided_because'] case final String why when why.isNotEmpty) QuoteText(why),
      ],
      rows: [for (final found in rowsOf(one['found'])) _found(context, found)],
      foot: [
        if (isWithheld(one['withheld']))
          PageNote(sayMany(context, 'reviews.withheld', one['withheld'])),
        if (isOpen && draft is num)
          LinkLine(
            _t(context, 'toDraft', {'n': isolated('$draft')}),
            () => onShow(draft.toInt(), tab: 'versions'),
          ),
        if (isOpen && desk.mayPrepare)
          ActBar(
            firm: false,
            first: askAct(
              _t(context, 'setAside'),
              body: _t(context, 'setAsideBody'),
              asks: () async =>
                  (_) => [reasonAsk(context)],
              send: (answers) => desk.repository.setAside(
                _idOf(plan),
                one['id'],
                typedIn(answers['because']) ?? '',
              ),
              done: _t(context, 'isSetAside'),
            ),
          ),
      ],
    );
  }

  /// A day or an amount as the server compared them: `2027-06-30`, `7600.000 KWD`, or a question mark for
  /// what is not known.
  static String _shown(BuildContext context, Object? value) {
    final said = '$value';
    if (said == '?') return notKnown(context);
    if (RegExp(r'^\d{4}-\d\d-\d\d$').hasMatch(said)) return isolated(dayOf(context, said)!);
    final [amount, ...unit] = said.split(' ');

    return Decimal.tryParse(amount) == null
        ? isolated(said)
        : amountOf(amount, {'currency': unit.firstOrNull}) ?? isolated(said);
  }

  Widget _found(BuildContext context, Json found) {
    final (was, now) = (found['was'], found['now']);
    final ways = sentencesOf(Strings.of(context), found['ways']);

    return RowTile(
      title: sentence(context, found['said']) ?? '',
      lines: [
        if (was != null || now != null)
          _t(context, was == null ? 'nowOnly' : (now == null ? 'wasOnly' : 'wasNow'), {
            'was': _shown(context, was),
            'now': _shown(context, now),
          }),
        sentence(context, found['effect']),
      ],
      children: [if (ways.isNotEmpty) SaidLines(ways, title: _t(context, 'ways'))],
    );
  }
}

/// The question a refusal and the like cannot do without.
FormAsk reasonAsk(BuildContext context) => noteAsk(
  'because',
  Strings.of(context)('strategy.parts.decision.reason'),
  hint: Strings.of(context)('strategy.parts.decision.reasonHint'),
);

/// What hangs on the plan: opportunities, findings and decisions by the part of it they belong to, its
/// analyses, and the tasks given for it.
class PlanLinks extends StatelessWidget {
  const PlanLinks(this.plan, {super.key, required this.desk});

  final Json plan;
  final PlansDesk desk;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'links.$key', args);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      AsyncSection<Json>(
        load: () => desk.repository.links(_idOf(plan)),
        builder: (context, answer) {
          final items = rowsOf(answer['items']);

          return RowsCard(
            title: _t(context, 'title'),
            note: _t(context, 'subtitle'),
            empty: _t(context, 'none'),
            most: 10,
            rows: [for (final link in rowsOf(answer['links'])) _link(context, link, items)],
            foot: [if (desk.mayPrepare) PageNote(_t(context, 'linkedOnTheWeb'))],
          );
        },
      ),
      AsyncSection<Json>(
        load: () => desk.repository.analyses({'plan': '${plan['id']}'}, 1),
        builder: (context, answer) {
          final rows = rowsOf(answer['data']);
          final total = shareOf(mapOf(answer['meta'])['total']) ?? rows.length;

          return RowsCard(
            title: _t(context, 'analyses'),
            empty: _t(context, 'noAnalyses'),
            most: 10,
            rows: [
              for (final one in rows)
                RowTile(
                  title: asSaid(one['name']) ?? '',
                  lines: [codeSaid(context, one['kind'])],
                  onTap: desk.tap(context, '/strategy/analyses/${one['id']}'),
                ),
            ],
            foot: [
              if (total > rows.length)
                PageNote(
                  _t(context, 'analysesMore', {
                    'shown': countOf(context, rows.length),
                    'n': countOf(context, total),
                  }),
                ),
            ],
          );
        },
      ),
      AsyncSection<List<Json>>(
        load: () => desk.repository.tasks(_idOf(plan)),
        builder: (context, tasks) => RowsCard(
          title: _t(context, 'tasks'),
          empty: _t(context, 'noTasks'),
          most: 10,
          rows: [for (final one in tasks) _task(context, one)],
        ),
      ),
    ],
  );

  Widget _link(BuildContext context, Json link, List<Json> items) {
    final record = mapOrNull(link['record']);
    final item = items
        .where((it) => it['item'] == link['item'] && it['key'] == link['item_key'])
        .firstOrNull;
    final because = link['because'];

    return RowTile(
      title: asSaid(record?['title']) ?? _t(context, 'withheld'),
      chips: [
        StateChip(codeSaid(context, link['role']), switch (codeOf(link['role'])) {
          'serves' => Signal.positive,
          'threatens' => Signal.warning,
          _ => Signal.info,
        }),
      ],
      lines: [
        '${say(context, 'items.${link['item']}')}: '
            '${asSaid(item?['name']) ?? _t(context, 'goneItem')}',
        sentence(context, record?['about']),
      ],
      onTap: desk.tap(context, record?['link'] as String?),
      acts: [
        if (desk.mayPrepare)
          askAct(
            _t(context, 'takeOff'),
            body: _t(context, 'takeOffBody'),
            danger: true,
            asks: () async =>
                (_) => const <FormAsk>[],
            send: (_) => desk.repository.takeOff(_idOf(plan), link['id']),
            done: _t(context, 'takenOff'),
          ),
      ],
      children: [if (because is String && because.isNotEmpty) QuoteText(because)],
    );
  }

  Widget _task(BuildContext context, Json task) {
    final whose = task['assigned_to'];
    final name = asSaid(whose is Map ? whose['name'] : whose);

    return RowTile(
      title: asSaid(task['title']) ?? '',
      chips: [
        StateChip(
          _t(context, 'taskStates.${task['state']}'),
          task['state'] == 'done' ? Signal.positive : Signal.info,
        ),
      ],
      lines: [
        if (name == null) _t(context, 'taskForNobody') else _t(context, 'taskFor', {'name': name}),
        if (dayOf(context, task['target_on']) case final day?)
          _t(context, 'taskDue', {'day': isolated(day)}),
      ],
    );
  }
}
