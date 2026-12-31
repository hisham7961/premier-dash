/// What stands beside a plan: what it takes for granted and what could go wrong, what a look at it found, and
/// what hangs on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../office/brief_points.dart' as words show asSaid;
import '../parts/asked_acts.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import '../../../kit/kit.dart';
import '../office/brief_points.dart' show PointLight;
import '../parts/words.dart' show beside;
import 'plan_acts.dart' show ShowVersion;
import 'plans_words.dart';

int _idOf(Json one) => (one['id'] as num).toInt();

String _doubt(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'doubts.$key', args);

String _level(BuildContext context, Object? level) => levels.contains(level)
    ? Strings.of(context)('strategy.parts.severity.$level')
    : _doubt(context, 'notSaid');

HueStep? _hueOfBasis(Object? basis, Spectrum hues) => switch (basis) {
  'verified' => hues.teal,
  'quoted' || 'observed' => hues.sky,
  'assumed' => hues.amber,
  _ => null,
};

/// The graver of how likely it is and what it would do, where both were said.
HueStep? _hueOfRisk(Json one, Spectrum hues) {
  final both = [one['likelihood'], one['effect']];
  if (!both.every(levels.contains)) return null;

  return both.contains('high') ? hues.coral : (both.contains('medium') ? hues.amber : hues.sky);
}

/// What a version takes for granted, each with how it is known and what watches it, and what could go wrong with what is
/// done then: two rows that open, each with a light for every one.
List<Widget> doubtsOf(
  BuildContext context,
  Json plan, {
  required PlansDesk desk,
  bool isOpen = false,
}) {
  final version = mapOf(plan['version']);
  final assumptions = rowsOf(version['assumptions']);
  final risks = rowsOf(version['risks']);
  Widget lights(List<HueStep?> all) => ExcludeSemantics(
    child: Wrap(spacing: Space.one, children: [for (final one in all) PointLight(one)]),
  );

  return [
    if (assumptions.isEmpty)
      EntryRow(name: _doubt(context, 'assumptions'), about: _doubt(context, 'noAssumptions'))
    else
      FoldRow(
        name: _doubt(context, 'assumptions'),
        figureText: isolated(countOf(context, assumptions.length)),
        beneath: lights([
          for (final one in assumptions) _hueOfBasis(codeOf(one['basis']), context.hues),
        ]),
        isOpen: isOpen,
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            PageNote(_doubt(context, 'assumptionsNote')),
            for (final one in assumptions) _Assumption(one, plan: plan, desk: desk),
          ],
        ),
      ),
    if (risks.isEmpty)
      EntryRow(name: _doubt(context, 'risks'), about: _doubt(context, 'noRisks'))
    else
      FoldRow(
        name: _doubt(context, 'risks'),
        figureText: isolated(countOf(context, risks.length)),
        beneath: lights([for (final one in risks) _hueOfRisk(one, context.hues)]),
        isOpen: isOpen,
        within: (_) => _Risks(risks),
      ),
  ];
}

/// What the figure stood at when the line was written: a sum in its currency, or a number.
String? _stood(Object? was) => switch (mapOf(was)['value']) {
  {'money': final Object? money, 'currency': final Object? currency} => amountOf(money, {
    'currency': currency,
  }),
  final Object? value => amountOf(value, const {}),
};

class _Assumption extends StatelessWidget {
  const _Assumption(this.one, {required this.plan, required this.desk});

  final Json one;
  final Json plan;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) {
    final version = mapOf(plan['version']);
    final figure = sentence(context, one['figure']);
    final expected = amountOf(one['expected'], countedIn(one));
    final evidence = listOf(one['evidence_ids']);

    return EntryRow(
      name: asSaid(one['text']) ?? '',
      lead: PointLight(_hueOfBasis(codeOf(one['basis']), context.hues)),
      about: codeSaid(context, one['basis']),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (asSaid(one['source']) case final source?)
            PageNote(_doubt(context, 'source', {'name': source})),
          PageNote(
            figure == null
                ? _doubt(context, 'notWatched')
                : _doubt(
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
          ),
          if (_stood(one['was']) case final was?) PageNote(_doubt(context, 'was', {'was': was})),
          if (evidence.isNotEmpty)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(
                Strings.of(context)('strategy.parts.evidence.open'),
                onPressed: () => showEvidence(
                  context,
                  load: () => desk.repository.evidence(_idOf(plan), version['version'], one['key']),
                  what: '${one['text']}',
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// What could go wrong: where two or more can be placed, by how likely each is and what it would do, and then each with what
/// is done then.
class _Risks extends StatelessWidget {
  const _Risks(this.risks);

  final List<Json> risks;

  @override
  Widget build(BuildContext context) {
    final steps = [for (final level in levels) _level(context, level)];
    int? place(Object? level) => switch (levels.indexOf('$level')) {
      -1 => null,
      final at => at,
    };
    final entries = <MatrixEntry, Json>{
      for (final one in risks)
        if (levels.contains(one['likelihood']) && levels.contains(one['effect']))
          (
            name: '${one['text']}',
            across: place(one['effect']),
            up: place(one['likelihood']),
            onTap: null,
          ): one,
    };
    final isDrawn = entries.length > 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isDrawn)
          StepMatrix(
            entries: [...entries.keys],
            across: say(context, 'form.effect'),
            up: say(context, 'form.likelihood'),
            acrossSteps: steps,
            upSteps: steps,
            row: (one) => _risk(context, entries[one]!),
          ),
        for (final one in risks)
          if (!isDrawn || !entries.containsValue(one)) _risk(context, one),
      ],
    );
  }

  Widget _risk(BuildContext context, Json one) {
    final answer = asSaid(one['answer']);

    return EntryRow(
      name: asSaid(one['text']) ?? '',
      lead: PointLight(_hueOfRisk(one, context.hues)),
      about: _doubt(context, 'riskIs', {
        'likelihood': _level(context, one['likelihood']),
        'effect': _level(context, one['effect']),
      }),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (answer != null)
            PageNote(_doubt(context, 'answer', {'answer': answer}))
          else
            SaidLines(
              _doubt(context, 'noAnswer'),
              isInTheWay: const {'high', 'medium'}.contains(one['effect']),
              isQuiet: true,
            ),
          if (personOf(one['person']) case final name?)
            PageNote(_doubt(context, 'person', {'name': name})),
        ],
      ),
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
          ShortList(first: 3, [
            for (final one in reviews)
              FoldRow(
                key: ValueKey('review/${one['id']}'),
                name: _t(context, 'of', {
                  'day': isolated(dayOf(context, one['on']) ?? notKnown(context)),
                  'n': isolated('${one['of_version']}'),
                }),
                lead: PointLight(_hueOfReview(codeOf(one['state']), context.hues)),
                about: beside(Strings.of(context), [
                  codeSaid(context, one['state']),
                  if (one['needs_approval'] == true && codeOf(one['state']) == 'open')
                    say(context, 'difference.needsApproval'),
                ]),
                figureText: isolated(countOf(context, rowsOf(one['found']).length)),
                // The last look stands open. The ones before it say their day.
                isOpen: identical(one, reviews.first),
                within: (context) => _review(context, one),
              ),
          ]),
        ],
      );
    },
  );

  static HueStep? _hueOfReview(Object? state, Spectrum hues) => switch (state) {
    'open' => hues.amber,
    'settled' => hues.teal,
    _ => null,
  };

  Widget _review(BuildContext context, Json one) {
    final isOpen = codeOf(one['state']) == 'open';
    final draft = one['draft_version'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (asSaid(one['decided_by']) case final name?)
          PageNote(
            _t(context, 'decided', {
              'name': name,
              'at': isolated(moment(context, one['decided_at']) ?? notKnown(context)),
            }),
          ),
        if (one['decided_because'] case final String why when why.isNotEmpty) QuoteText(why),
        ShortList([for (final found in rowsOf(one['found'])) _found(context, found)]),
        if (isWithheld(one['withheld']))
          PageNote(sayMany(context, 'reviews.withheld', one['withheld'])),
        if (isOpen && draft is num)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(
              _t(context, 'toDraft', {'n': isolated('$draft')}),
              onPressed: () => onShow(draft.toInt(), tab: 'versions'),
            ),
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

    return EntryRow(
      name: words.asSaid(Strings.of(context), sentence(context, found['said']) ?? ''),
      about: sentence(context, found['effect']),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (was != null || now != null)
            ProseText(
              _t(context, was == null ? 'nowOnly' : (now == null ? 'wasOnly' : 'wasNow'), {
                'was': _shown(context, was),
                'now': _shown(context, now),
              }),
            ),
          if (ways.isNotEmpty) SaidLines(ways, title: _t(context, 'ways'), isQuiet: true),
        ],
      ),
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
    spacing: Space.four,
    children: [
      AsyncSection<Json>(
        load: () => desk.repository.links(_idOf(plan)),
        builder: (context, answer) {
          final items = rowsOf(answer['items']);

          return _Belonging(
            _t(context, 'title'),
            empty: _t(context, 'none'),
            foot: desk.mayPrepare ? _t(context, 'linkedOnTheWeb') : null,
            [for (final link in rowsOf(answer['links'])) _link(context, link, items)],
          );
        },
      ),
      AsyncSection<Json>(
        load: () => desk.repository.analyses({'plan': '${plan['id']}'}, 1),
        builder: (context, answer) {
          final rows = rowsOf(answer['data']);
          final total = shareOf(mapOf(answer['meta'])['total']) ?? rows.length;

          return _Belonging(
            _t(context, 'analyses'),
            empty: _t(context, 'noAnalyses'),
            foot: total > rows.length
                ? _t(context, 'analysesMore', {
                    'shown': countOf(context, rows.length),
                    'n': countOf(context, total),
                  })
                : null,
            [
              for (final one in rows)
                EntryRow(
                  name: asSaid(one['name']) ?? '',
                  // One that is in use says no more, as in the list of all of them.
                  about: beside(Strings.of(context), [
                    codeSaid(context, one['kind']),
                    if (codeOf(one['state']) == 'ended') codeSaid(context, one['state']),
                  ]),
                  goesOn: true,
                  onTap: desk.tap(context, '/strategy/analyses/${one['id']}'),
                ),
            ],
          );
        },
      ),
      AsyncSection<List<Json>>(
        load: () => desk.repository.tasks(_idOf(plan)),
        builder: (context, tasks) => _Belonging(
          _t(context, 'tasks'),
          empty: _t(context, 'noTasks'),
          [for (final one in tasks) _task(context, one)],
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

    final off = desk.mayPrepare
        ? askAct(
            _t(context, 'takeOff'),
            record: asSaid(record?['title']),
            body: _t(context, 'takeOffBody'),
            danger: true,
            asks: () async =>
                (_) => const <FormAsk>[],
            send: (_) => desk.repository.takeOff(_idOf(plan), link['id']),
            done: _t(context, 'takenOff'),
          )
        : null;

    return EntryRow(
      name: asSaid(record?['title']) ?? _t(context, 'withheld'),
      lead: PointLight(switch (codeOf(link['role'])) {
        'serves' => context.hues.teal,
        'threatens' => context.hues.amber,
        _ => context.hues.sky,
      }),
      about: beside(Strings.of(context), [
        codeSaid(context, link['role']),
        '${say(context, 'items.${link['item']}')}: '
            '${asSaid(item?['name']) ?? _t(context, 'goneItem')}',
      ]),
      goesOn: true,
      onTap: desk.tap(context, record?['link'] as String?),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (sentence(context, record?['about']) case final said?) PageNote(said),
          if (because is String && because.isNotEmpty) QuoteText(because),
          if (off != null) ActBar(firm: false, others: [off]),
        ],
      ),
    );
  }

  Widget _task(BuildContext context, Json task) {
    final whose = task['assigned_to'];
    final name = asSaid(whose is Map ? whose['name'] : whose);

    return EntryRow(
      name: asSaid(task['title']) ?? '',
      lead: PointLight(task['state'] == 'done' ? context.hues.teal : context.hues.sky),
      about: beside(Strings.of(context), [
        _t(context, 'taskStates.${task['state']}'),
        if (name == null) _t(context, 'taskForNobody') else _t(context, 'taskFor', {'name': name}),
        if (dayOf(context, task['target_on']) case final day?)
          _t(context, 'taskDue', {'day': isolated(day)}),
      ]),
    );
  }
}

/// What of one kind belongs to the plan, under its name. Where there is none it is one line.
class _Belonging extends StatelessWidget {
  const _Belonging(this.title, this.rows, {required this.empty, this.foot});

  final String title;
  final List<Widget> rows;
  final String empty;
  final String? foot;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Text(title, style: context.type.titleSmall),
      if (rows.isEmpty) PageNote(empty) else ShortList(rows),
      if (foot case final said?) PageNote(said),
    ],
  );
}
