/// The work of a plan in the order it can be done: who does it and by when, what it waits for and costs, how
/// far somebody said it is, and what the engine made of its calculation.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/adviser_acts.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/listing.dart' show CenterTabs;
import '../../../kit/kit.dart';
import '../office/brief_points.dart' show PointLight;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'calculation.dart';
import 'goals_part.dart' show NoPlans, PlanHead;
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'work.$key', args);

String _form(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'form.$key', args);

/// Done is teal, under way sky, held up amber and late coral. An outline has not begun, or was dropped.
HueStep? hueOfWork(Json one, Spectrum hues) => one['is_late'] == true
    ? hues.coral
    : switch (codeOf(mapOf(one['step'])['state'])) {
        'done' => hues.teal,
        'underway' => hues.sky,
        'held_up' => hues.amber,
        _ => null,
      };

/// The days of one piece of work on the time all of them share, with its milestones on it and today across it: whole up to
/// today, hatched beyond it. From left to right in both languages.
class WorkSpan extends StatelessWidget {
  const WorkSpan(this.line, {super.key, required this.from, required this.to, required this.today});

  final Json line;
  final DateTime from;
  final DateTime to;
  final DateTime today;

  static const double _high = 14;

  @override
  Widget build(BuildContext context) {
    final begins = DateTime.tryParse('${line['starts_on']}');
    final ends = DateTime.tryParse('${line['due_on']}');
    final whole = to.difference(from).inDays;
    if (whole <= 0 || (begins ?? ends) == null) return const SizedBox.shrink();
    double at(DateTime day) => (day.difference(from).inDays / whole).clamp(0, 1);
    final (first, last, now) = (at(begins ?? ends!), at(ends ?? begins!), at(today));
    final state = codeOf(mapOf(line['step'])['state']);
    final color = hueOfWork(line, context.hues)?.hue ?? context.shades.text3;
    // What is done is whole, also where it was done before its last day, and what never began is hatched for all its days.
    final solid = switch (state) {
      'done' => last,
      'underway' || 'held_up' => now.clamp(first, last),
      _ => first,
    };

    return ExcludeSemantics(
      child: SizedBox(
        height: _high + Space.two,
        child: LayoutBuilder(
          builder: (context, room) {
            final wide = room.maxWidth;
            Widget piece(double left, double right, Widget child) => Positioned(
              left: left * wide,
              width: ((right - left) * wide).clamp(Space.one, wide),
              top: Space.one,
              height: _high,
              child: child,
            );

            return Stack(
              children: [
                Positioned(
                  left: 0,
                  right: 0,
                  top: (_high + Space.two) / 2 - 1,
                  height: 2,
                  child: ColoredBox(color: context.shades.line),
                ),
                if (last > solid || last == first)
                  piece(
                    solid,
                    last,
                    ClipRRect(
                      borderRadius: BorderRadius.circular(Space.one),
                      child: ColoredBox(
                        color: Ground.raised(context),
                        child: Hatched(color: color, step: 5),
                      ),
                    ),
                  ),
                if (solid > first)
                  piece(
                    first,
                    solid,
                    DecoratedBox(
                      decoration: BoxDecoration(
                        color: color,
                        borderRadius: BorderRadius.circular(Space.one),
                      ),
                    ),
                  ),
                for (final stone in rowsOf(line['milestones']))
                  if (DateTime.tryParse('${stone['on']}') case final day?)
                    Positioned(
                      left: (at(day) * wide - Space.one).clamp(0, wide - Space.two),
                      top: _high / 2,
                      child: Container(
                        width: Space.two,
                        height: Space.two,
                        padding: const EdgeInsets.all(1.5),
                        decoration: bead(context, context.shades.text),
                        child: DecoratedBox(decoration: bead(context, Ground.raised(context))),
                      ),
                    ),
                if (!today.isBefore(from) && !today.isAfter(to))
                  Positioned(
                    left: (now * wide).clamp(0, wide - 3),
                    width: 3,
                    top: 0,
                    bottom: 0,
                    child: ColoredBox(color: context.shades.text),
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class WorkRows extends StatelessWidget {
  const WorkRows(
    this.lines, {
    super.key,
    required this.title,
    required this.plan,
    required this.desk,
    required this.empty,
    this.note,
    this.themes = const [],
    this.objectives = const [],
    this.all,
    this.isWithheld = false,
    this.notes = false,
    this.today,
  });

  /// The lines of the roadmap, in their order.
  final List<Json> lines;
  final String title;
  final int plan;
  final PlansDesk desk;
  final String empty;
  final String? note;
  final List<Json> themes;
  final List<Json> objectives;

  /// Every line there is, where [lines] are only some: what one waits for can be among the others.
  final List<Json>? all;
  final bool isWithheld;

  /// Whether how far it is can be noted, and a task given for it.
  final bool notes;

  /// The day it is where the company is, as the server names it. It can be another than the one in Kuwait.
  final Object? today;

  @override
  Widget build(BuildContext context) {
    final days = [
      for (final line in all ?? lines)
        for (final key in const ['starts_on', 'due_on']) ?DateTime.tryParse('${line[key]}'),
    ]..sort();

    return RowPanel(
      title: title,
      about: note,
      foot: isWithheld && lines.isNotEmpty
          ? PageNote(withheldNote(context))
          : lines.isEmpty
          ? PageNote(isWithheld ? withheldNote(context) : empty)
          : null,
      children: [
        for (final line in lines)
          FoldRow(
            key: ValueKey('$plan/${line['key']}'),
            name: asSaid(line['name']) ?? '',
            lead: PointLight(hueOfWork(line, context.hues)),
            state: line['is_late'] == true
                ? NewsMark(_t(context, 'isLate'), news: News.critical)
                : null,
            about: beside(Strings.of(context), [
              codeSaid(context, mapOf(line['step'])['state']),
              personOf(line['person']) ?? _t(context, 'noPerson'),
              if (dayOf(context, line['due_on']) case final day?)
                say(context, 'goals.by', {'day': isolated(day)})
              else
                _t(context, 'noDays'),
            ]),
            beneath: days.length < 2
                ? null
                : WorkSpan(
                    line,
                    from: days.first,
                    to: days.last,
                    today: DateTime.tryParse('$today') ?? Formats.toBusiness(DateTime.now()),
                  ),
            within: (context) => _within(context, line),
          ),
      ],
    );
  }

  String? _names(BuildContext context, Object? keys, List<Json> among) => listed(context, [
    for (final key in listOf(keys))
      asSaid(among.where((one) => one['key'] == key).firstOrNull?['name']),
  ]);

  /// What is known of one piece of work: what is in its way and what was noted last, then what it is and needs.
  Widget _within(BuildContext context, Json line) {
    final step = mapOf(line['step']);
    final theme = themes.where((it) => it['key'] == line['theme_key']).firstOrNull;
    final serves = _names(context, line['objective_keys'], objectives);
    final waits = _names(context, line['waits_for'], all ?? lines);
    final means = listed(context, [for (final one in listOf(line['means'])) asSaid(one)]);
    final stones = rowsOf(line['milestones']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (sentencesOf(Strings.of(context), line['conflicts']).isNotEmpty)
          SaidLines(line['conflicts'], isInTheWay: true),
        if (line['is_late'] == true)
          ProseText(
            _t(context, 'late', {
              'day': isolated(dayOf(context, line['due_on']) ?? notKnown(context)),
            }),
          ),
        if (step['note'] case final String said when said.isNotEmpty) QuoteText(said),
        if (asSaid(line['what']) case final what?) ProseText(what),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            for (final said in [
              ?lasts(context, line['starts_on'], line['due_on']),
              if (waits != null) _t(context, 'waits', {'names': waits}),
              _cost(context, line),
              if (serves != null) _t(context, 'serves', {'names': serves}),
              if (theme != null) _t(context, 'theme', {'name': asSaid(theme['name'])}),
              if (line['country'] != null) placeCalled(context, line['country']),
              if (means != null) _t(context, 'means', {'names': means}),
              if (dayOf(context, step['on']) case final day?)
                beside(Strings.of(context), [
                  _t(context, 'noted', {'day': isolated(day)}),
                  if (asSaid(step['by']) case final name?) _t(context, 'by', {'name': name}),
                ]),
            ])
              PageNote(said),
          ],
        ),
        if (notes) ActBar(firm: false, first: _step(context, line), others: [_task(context, line)]),
        if (stones.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(_t(context, 'milestones'), style: context.type.titleSmall),
              for (final stone in stones) _stone(context, line, stone),
            ],
          ),
        if (mapOrNull(line['figures']) case final figures?)
          FoldRow(name: _t(context, 'calculation'), within: (_) => Calculation(figures)),
      ],
    );
  }

  String _cost(BuildContext context, Json line) {
    if (line['money_is_withheld'] == true) return _t(context, 'moneyWithheld');
    final budget = mapOrNull(line['budget']);
    final amount = amountOf(budget?['amount'], budget ?? const {});
    if (budget == null || amount == null) return _t(context, 'noCost');
    final source = asSaid(budget['source']);

    return _t(context, source == null ? 'cost' : 'costFrom', {
      'amount': amount,
      'basis': codeSaid(context, budget['basis']),
      'source': source,
    });
  }

  Widget _stone(BuildContext context, Json line, Json stone) {
    final step = mapOf(stone['step']);
    final way = mapOrNull(stone['even_way']);
    final even = way == null ? null : figureOf(way['value'], mapOf(way['value']));
    final note = notes ? _step(context, line, stone) : null;

    return EntryRow(
      name: asSaid(stone['name']) ?? '',
      lead: PointLight(hueOfWork(stone, context.hues)),
      state: stone['is_late'] == true ? NewsMark(_t(context, 'isLate'), news: News.critical) : null,
      about: beside(Strings.of(context), [
        isolated(dayOf(context, stone['on']) ?? _t(context, 'noDays')),
        if (step.isNotEmpty && codeOf(step['state']) != 'not_begun')
          codeSaid(context, step['state']),
      ]),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (even != null)
            PageNote(_t(context, 'evenWay', {'amount': even, 'name': asSaid(way!['of'])})),
          if (asSaid(step['note']) case final said?) PageNote(said),
          if (note != null) ActBar(firm: false, others: [note]),
        ],
      ),
    );
  }

  /// How far the work, or one milestone of it, is.
  PageAct _step(BuildContext context, Json line, [Json? stone]) {
    final state = codeOf(mapOf((stone ?? line)['step'])['state']);
    String form(String key, [Map<String, Object?>? args]) => _form(context, key, args);

    return askAct(
      _t(context, 'noteStep'),
      title: form('stepTitle', {'name': asSaid((stone ?? line)['name'])}),
      action: form('noteIt'),
      held: {'state': state == null || state == 'not_begun' ? 'underway' : state},
      asks: () async =>
          (answers) => [
            FormAsk.choice('state', form('state'), [
              for (final one in workStates) (one, say(context, 'workStates.$one'), null),
            ], required: true),
            FormAsk.day(
              'on',
              form('on'),
              required: true,
              to: dayIn(today) ?? Formats.toBusiness(DateTime.now()),
            ),
            noteAsk(
              'note',
              form('whatHappened'),
              hint: form('whatHappenedHint'),
              required: const {'held_up', 'dropped'}.contains(answers['state']),
            ),
          ],
      send: (answers) => desk.repository.noteStep(plan, {
        'initiative': line['key'],
        'milestone': ?stone?['key'],
        'state': answers['state'],
        'on': answers['on'],
        'note': ?typedIn(answers['note']),
      }),
      done: form('noted'),
    );
  }

  PageAct _task(BuildContext context, Json line) {
    String form(String key, [Map<String, Object?>? args]) => _form(context, key, args);

    return askAct(
      _t(context, 'giveTask'),
      title: form('taskTitle', {'name': asSaid(line['name'])}),
      action: form('give'),
      asks: () async {
        final people = rowsOf((await desk.repository.material())['people']);

        return (_) => [
          noteAsk('detail', form('taskDetail'), required: false),
          FormAsk.day(
            'target_on',
            form('dueOn'),
            hint: line['due_on'] == null ? null : form('taskDue'),
          ),
          FormAsk.choice('for', form('for'), peopleChoices(people)),
        ];
      },
      send: (answers) => desk.repository.giveTask(plan, {
        'initiative': line['key'],
        'detail': ?typedIn(answers['detail']),
        'target_on': ?answers['target_on'],
        'for': ?int.tryParse('${answers['for']}'),
      }),
      done: form('given'),
    );
  }
}

bool _isLate(Json line) =>
    line['is_late'] == true || rowsOf(line['milestones']).any((stone) => stone['is_late'] == true);

String? _stateOf(Json line) => codeOf(mapOf(line['step'])['state']);

final _which = <String, bool Function(Json line)>{
  'all': (_) => true,
  'open': (line) => !const {'done', 'dropped'}.contains(_stateOf(line)),
  'late': _isLate,
  'held': (line) => _stateOf(line) == 'held_up' || listOf(line['conflicts']).isNotEmpty,
};

/// All the work of the plans in force, one plan after the other: what is late, what is held up, and what
/// waits for what.
class InitiativesScreen extends StatefulWidget {
  const InitiativesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `{'which': 'late'}` opens it on what is late.
  final Map<String, String> at;

  @override
  State<InitiativesScreen> createState() => _InitiativesScreenState();
}

class _InitiativesScreenState extends State<InitiativesScreen> {
  late String _chosen = _which.containsKey(widget.at['which']) ? widget.at['which']! : 'all';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.initiatives',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);

      return [
        PageNote(_t(context, 'pageSubtitle')),
        AsyncSection<List<Json>>(
          rows: 6,
          panel: true,
          load: desk.repository.initiatives,
          builder: (context, plans) => plans.isEmpty
              ? NoPlans(_t(context, 'noPlans'), desk: desk)
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    CenterTabs(
                      tabs: [for (final key in _which.keys) (key, _t(context, 'which.$key'))],
                      value: _chosen,
                      onChanged: (value) => setState(() => _chosen = value),
                    ),
                    for (final one in plans) ..._plan(context, one, desk),
                  ],
                ),
        ),
      ];
    },
  );

  List<Widget> _plan(BuildContext context, Json one, PlansDesk desk) {
    final plan = mapOf(one['plan']);
    final roadmap = mapOf(one['roadmap']);
    final all = rowsOf(roadmap['lines']);

    return [
      PlanHead(plan, tab: 'work', desk: desk),
      WorkRows(
        [...all.where(_which[_chosen]!)],
        all: all,
        title: _t(context, 'which.$_chosen'),
        plan: (plan['id'] as num).toInt(),
        desk: desk,
        themes: rowsOf(one['themes']),
        empty: _t(context, _chosen == 'all' ? 'none' : 'noneOfThese'),
        isWithheld: isWithheld(roadmap['withheld']),
        today: roadmap['today'],
      ),
    ];
  }
}
