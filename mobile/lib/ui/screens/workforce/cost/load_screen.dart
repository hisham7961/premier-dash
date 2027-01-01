/// What waits in an office and who has room for it: the next tasks, every AI employee at work, and where the
/// open tasks stand.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../kit/kit.dart' hide openPage;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../people/team_now.dart' show Portrait;
import '../parts/amounts.dart' show CountedDisc;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'cost_parts.dart';
import 'cost_words.dart';

class LoadScreen extends StatelessWidget {
  const LoadScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.costs.load',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, office) => [
      AsyncSection<Json>(
        rows: 7,
        panel: true,
        load: CostRepository(office.desk).load,
        builder: (context, now) => _load(context, office, now),
      ),
      FurtherPages(
        const ['workforce.costs', 'workforce.costs.budgets', 'workforce.costs.lines'],
        office: office,
        auth: auth,
        filters: filters,
      ),
    ],
  );

  Widget _load(BuildContext context, OfficeSubject office, Json now) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'load.$key', args);
    VoidCallback? tap(String link) =>
        workforceLink(context, '$link?office=${office.desk.office}', auth: auth, filters: filters);
    final next = rowsOf(now['next']);
    final overdue = now['overdue'] as int? ?? 0;
    final employees = rowsOf(now['employees']);
    // Those that are late stand by name with their number, and not once more among what comes next.
    final late = [
      for (final one in next)
        if (overdue > 0 && one['is_overdue'] == true) one,
    ];
    final others = [
      for (final one in next)
        if (!late.contains(one)) one,
    ];
    final money = now['waits_for_a_budget_in_all'] as int? ?? 0;
    Widget lead(Cuts? grip) => _Open(now, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (overdue > 0)
          LedPair(
            isBeside: true,
            above: lead,
            below: (grip) => _Late(
              late,
              all: overdue,
              isEveryOne: next.length == now['waiting'],
              tap: tap,
              grip: grip,
            ),
          )
        else
          lead(null),
        if (money > 0)
          Tile(
            block: (hues) => hues.amber,
            child: Builder(
              builder: (context) => Row(
                spacing: Space.four,
                children: [
                  Expanded(child: Headline(t('forMoney'))),
                  Digits(Decimal.tryParse('$money'), style: FigureSize.high.style(context)),
                ],
              ),
            ),
          ),
        Sides([
          // Where all that comes next is late it stands above, and nobody is told that nothing waits.
          if (others.isNotEmpty || late.isEmpty)
            RowPanel(
              title: t('next'),
              about: others.length > 1 ? t('order') : null,
              children: [
                if (others.isEmpty)
                  Blank(title: t('noNext'), room: Room.row)
                else
                  ShortList([
                    for (final one in others) WaitingOrder(one, tap: tap, isStaged: true),
                  ]),
              ],
            ),
          Aside(
            employees.isEmpty
                ? Tile(
                    title: t('employees'),
                    child: Blank(title: t('noEmployees'), room: Room.row),
                  )
                : _RoomOfEach(employees, tap: tap),
          ),
        ]),
      ],
    );
  }
}

/// The tasks that are open, a disc for each under the stage it stands in, the fullest stage first.
class _Open extends StatelessWidget {
  const _Open(this.now, {this.grip});

  final Json now;
  final Cuts? grip;

  static const _shown = 4;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'load.$key', args);
        final open = now['open'] as int? ?? 0;
        final waiting = now['waiting'] as int? ?? 0;
        final stages = mapOf(now['by_stage']).entries.toList()
          ..sort((one, other) => sizeOf(other.value).compareTo(sizeOf(one.value)));
        final most = stages.isEmpty ? 0.0 : sizeOf(stages.first.value);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(t('open')),
            Text(
              open == 0 ? t('nothingOpen') : countOf(context, open),
              style: open == 0 ? FigureSize.high.words(context) : FigureSize.hero.style(context),
            ),
            if (stages.isNotEmpty)
              ShortList([
                for (final MapEntry(key: stage, value: orders) in stages)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: Space.one),
                    child: _Stage(
                      stateWord(strings, StateOf.order, stage),
                      orders as int? ?? 0,
                      most: most,
                    ),
                  ),
              ], first: _shown),
            InFoot(
              grip,
              child: ProseText(
                [
                  if (waiting > 0) '${strings.plural('workforce.cost.load.nWaiting', waiting)}.',
                  if (now['waiting_since'] case final at?)
                    t('since', {'when': momentInRow(context, at)}),
                  if (now['may_be_more'] == true) t('more'),
                ].join(' '),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ),
          ],
        );
      },
    ),
  );
}

/// One stage: its word, its number, and a disc for each task, or a bar where they are too many to be counted.
class _Stage extends StatelessWidget {
  const _Stage(this.name, this.many, {required this.most});

  final String name;
  final int many;
  final double most;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Row(
          spacing: Space.three,
          children: [
            Expanded(child: Text(name, style: context.type.bodyMedium)),
            Text(countOf(context, many), style: context.type.titleSmall),
          ],
        ),
        ExcludeSemantics(
          child: most > 40
              ? Bullet(value: many.toDouble(), of: most, color: context.hues.sky.hue)
              : Wrap(
                  spacing: Space.one,
                  runSpacing: Space.one,
                  children: [
                    for (var n = 0; n < many; n++) CountedDisc(context.hues.sky.hue, size: 13),
                  ],
                ),
        ),
      ],
    ),
  );
}

/// The tasks whose day is over: how many, and by name those that have not begun.
class _Late extends StatelessWidget {
  const _Late(
    this.late, {
    required this.all,
    required this.isEveryOne,
    required this.tap,
    this.grip,
  });

  final List<Json> late;
  final int all;

  /// All that wait to begin were told. Only then it is known that the other late ones have begun.
  final bool isEveryOne;
  final VoidCallback? Function(String link) tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.coral,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(costSay(strings, 'load.overdue'))),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Digits(Decimal.tryParse('$all'), style: FigureSize.high.style(context)),
            ),
            if (late.isNotEmpty)
              ShortList([
                for (final one in late) WaitingOrder(one, tap: tap, isStaged: true),
              ], first: 2),
            if (isEveryOne && late.isNotEmpty && all > late.length)
              Text(
                strings.plural('workforce.cost.load.lateBegun', all - late.length),
                style: context.type.bodyMedium,
              ),
          ],
        );
      },
    ),
  );
}

/// Every AI employee at work under how many tasks more each of them takes, whoever has most room first. A face that is
/// pressed says what lies on that table and what they can do, with the way to their page.
class _RoomOfEach extends StatefulWidget {
  const _RoomOfEach(this.employees, {required this.tap});

  final List<Json> employees;
  final VoidCallback? Function(String link) tap;

  @override
  State<_RoomOfEach> createState() => _RoomOfEachState();
}

class _RoomOfEachState extends State<_RoomOfEach> {
  Object? _chosen;

  static int _free(Json one) => math.max(0, one['free'] as int? ?? 0);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'load.$key');
    final frees = {for (final one in widget.employees) _free(one)}.toList()
      ..sort((one, other) => other - one);

    return Tile(
      title: t('employees'),
      child: LayoutBuilder(
        builder: (context, room) {
          final letters = MediaQuery.textScalerOf(context).scale(1);
          final across = (room.maxWidth / (62 * letters)).floor().clamp(3, 12);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.five,
            children: [
              for (final free in frees)
                if ([
                      for (final one in widget.employees)
                        if (_free(one) == free) one,
                    ]
                    case final its)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      Text(
                        free > 0 ? '${t('free')}: ${isolated(countOf(context, free))}' : t('full'),
                        style: context.type.titleMedium?.copyWith(
                          color: free > 0 ? null : context.hues.amber.ink,
                        ),
                      ),
                      Wrap(
                        runSpacing: Space.three,
                        children: [
                          for (final one in its)
                            SizedBox(
                              width: room.maxWidth / across,
                              child: Semantics(
                                expanded: _chosen == one['deployment'],
                                child: Portrait(
                                  {
                                    'id': 'd${one['deployment']}',
                                    'being': 'ai',
                                    // What they are stands with what they can do.
                                    for (final key in const ['name', 'name_ar'])
                                      key: '${one[key] ?? ''}'.split(RegExp('[،,]')).first,
                                  },
                                  press: () => setState(
                                    () => _chosen = _chosen == one['deployment']
                                        ? null
                                        : one['deployment'],
                                  ),
                                ),
                              ),
                            ),
                        ],
                      ),
                      for (final one in its)
                        if (_chosen == one['deployment']) _told(context, one),
                    ],
                  ),
            ],
          );
        },
      ),
    );
  }

  Widget _told(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'load.$key');
    String fact(String label, Object? value) => '${t(label)}: ${isolated(countOf(context, value))}';
    final skills = [
      for (final skill in rowsOf(one['skills']))
        inLanguage(strings, skill['name'], skill['name_ar']) ?? costSay(strings, 'unnamed'),
    ];
    final open = widget.tap('/workforce/employees/${one['deployment']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        NameText(
          isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
          style: context.type.titleMedium,
        ),
        if (one['state'] != 'active') StateMark(StateOf.deployment, one['state']),
        ProseText(
          together(strings, [fact('running', one['running']), fact('queue', one['waiting'])]),
          style: context.type.bodyMedium,
        ),
        ProseText(
          skills.isEmpty ? t('noSkills') : formatsOf(context).list(skills),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
        ),
        if (open != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(t('toEmployee'), onPressed: open),
          ),
      ],
    );
  }
}
