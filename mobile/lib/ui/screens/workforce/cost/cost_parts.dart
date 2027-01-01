/// The parts the pages of the costs share: an amount drawn in its three parts, limits with what is left of
/// them, the work that waits for money, and what one thing cost on its own page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../../../kit/kit.dart' hide openPage;
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../parts/amounts.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'cost_drawings.dart';
import 'cost_words.dart';

export 'cost_drawings.dart';

/// What was taken beside money, in one line. What was not used is left out.
String usedSaid(BuildContext context, Json used) => together(Strings.of(context), [
  for (final key in const ['calls', 'tokens', 'pages', 'searches', 'runs', 'seconds'])
    if (used[key] case final num many when many > 0)
      '${costSay(Strings.of(context), 'used.$key')} ${unitSaid(context, key, many)}',
]);

/// Limits that hold now: those of the month on bars that share one line of today, with what is left of each, and under
/// them in words what has no month to be measured by (one run, a day, one that is not shown). Whether one is near its
/// end is the server's word. When they open again is said once, where all of them do on the same day.
class LimitLines extends StatelessWidget {
  const LimitLines(this.limits, {super.key, this.isNamed = false});

  final List<Json> limits;

  /// Under the name of its budget already, where only the window tells one from another.
  final bool isNamed;

  static bool _isMoney(Json one) => (one['unit'] ?? 'money') == 'money';
  static bool _isDrawn(Json one) => isOfTheMonth(one) && one['taken'] != null;

  String _label(Strings strings, Json one, {bool saysWindow = true}) => together(strings, [
    if (!isNamed) isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
    if (saysWindow && one['state'] != 'not_shown') costSay(strings, 'windowNames.${one['window']}'),
    if (!_isMoney(one)) costSay(strings, 'units.${one['unit']}'),
  ]);

  String _says(BuildContext context, Json one, {required bool isDaySaid}) {
    String t(String key, [Map<String, Object?>? args]) =>
        costSay(Strings.of(context), 'limits.$key', args);
    if (one['state'] == 'used_up') {
      return one['begins_again'] == null || isDaySaid
          ? t('overWord')
          : t('overBy', {'day': dayOf(context, one['begins_again'])});
    }
    final left = limitSaid(context, one, one['left']);

    return one['begins_again'] == null || isDaySaid
        ? t('leftWord', {'amount': left})
        : t('left', {'amount': left, 'day': dayOf(context, one['begins_again'])});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'limits.$key', args);
    final drawn = [
      for (final one in limits)
        if (_isDrawn(one)) one,
    ];
    final days = {for (final one in drawn) one['begins_again']};
    final isDaySaid = days.length == 1 && drawn.length > 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (isDaySaid)
          Text(
            together(strings, [
              costSay(strings, 'windowNames.month'),
              amidLine(t('opensAgain', {'day': dayOf(context, days.first)})),
            ]),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        for (final (index, one) in drawn.indexed)
          LimitLine(
            _label(strings, one, saysWindow: !isDaySaid),
            used: one['taken'],
            limit: one['limit'],
            currency: _isMoney(one) ? 'USD' : null,
            decimals: _isMoney(one)
                ? digitsOfLimit(one['limit'], [one['taken'], one['left']])
                : null,
            estimated: one['estimated'],
            state: one['state'],
            today: monthGone(one['begins_again']),
            isTodayNamed: index == 0,
            left: _says(context, one, isDaySaid: isDaySaid),
          ),
        for (final one in limits)
          if (!_isDrawn(one)) _inWords(context, one),
        if (drawn.any((one) => sizeOf(one['estimated']) > 0)) const EstimatedKey(),
      ],
    );
  }

  Widget _inWords(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final (figure, about) = switch (one['state']) {
      'not_shown' => (null, costSay(strings, 'limits.notShown')),
      'for_each_run' => (limitSaid(context, one, one['limit']), costSay(strings, 'limits.eachRun')),
      _ => (
        '${limitSaid(context, one, one['taken'], isBare: true)} '
            '${costSay(strings, 'limits.ofAll', {'limit': limitSaid(context, one, one['limit'])})}',
        [
          _says(context, one, isDaySaid: false),
          if (one['state'] == 'near') costSay(strings, 'limits.near'),
        ].join(' '),
      ),
    };

    return EntryRow(name: _label(strings, one), about: about, figureText: figure);
  }
}

/// A task that waits, for money or for its turn: whose it is, where it stands and why, and until when.
class WaitingOrder extends StatelessWidget {
  const WaitingOrder(this.order, {super.key, required this.tap, this.isStaged = false});

  /// `{order, title, employee, employee_ar, person, stage, said, priority, since, due_on, is_overdue}`. One that no
  /// AI employee has is in the hands of a `person`, or of nobody.
  final Json order;
  final VoidCallback? Function(String link) tap;

  /// Its stage is told as well: it stands among others that wait for something else.
  final bool isStaged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'waits.$key');
    final who = inLanguage(strings, order['employee'], order['employee_ar']) ?? order['person'];
    final due = order['due_on'] == null
        ? '${t('due')}: ${t('noDue')}'
        : strings('workforce.parts.order.${order['is_overdue'] == true ? 'late' : 'due'}', {
            'day': dayOf(context, order['due_on']),
          });
    final said = inLanguage(
      strings,
      mapText(order['said'], 'text'),
      mapText(order['said'], 'text_ar'),
    );

    final isPressing = order['priority'] == 'urgent' || order['priority'] == 'high';

    return EntryRow(
      name: order['title'] == null
          ? costSay(strings, 'numbered.order', {'n': isolated('${order['order']}')})
          : isolated('${order['title']}'),
      onTap: tap('/workforce/work/${order['order']}'),
      about: [
        together(strings, [
          if (isStaged) stateWord(strings, StateOf.order, order['stage']),
          who == null ? t('nobody') : isolated('$who'),
          if (isPressing) amidLine(costSay(strings, 'load.priorities.${order['priority']}')),
        ]),
        ?said,
        together(strings, [
          if (!isStaged)
            '${t('since')}: ${order['since'] == null ? t('noTime') : momentOf(context, order['since'])}',
          due,
        ]),
      ].join('\n'),
    );
  }
}

String? mapText(Object? row, String key) => row is Map ? row[key] as String? : null;

/// Tasks that stopped because nobody allowed the money for them, or because a limit has no room left: how many, a disc
/// for each of them, the first by name, and the step to a budget. On the signal where this reader can take that step.
class WaitingForMoney extends StatelessWidget {
  const WaitingForMoney(this.now, {super.key, required this.tap, this.onBudget, this.grip});

  /// `waits_for_a_budget`, `waits_for_a_budget_in_all` and `may_be_more` of the server.
  final Json now;
  final VoidCallback? Function(String link) tap;
  final VoidCallback? onBudget;
  final Cuts? grip;

  static const _dots = 40;

  @override
  Widget build(BuildContext context) => Tile(
    rank: onBudget == null ? Rank.usual : Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final orders = rowsOf(now['waits_for_a_budget']);
        final all = now['waits_for_a_budget_in_all'] as int? ?? orders.length;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(costSay(strings, 'waits.title'))),
            Digits(Decimal.tryParse('$all'), style: FigureSize.high.style(context)),
            if (all <= _dots)
              ExcludeSemantics(
                child: Wrap(
                  spacing: Space.one,
                  runSpacing: Space.one,
                  children: [
                    for (var n = 0; n < all; n++) CountedDisc(context.shades.text, size: 14),
                  ],
                ),
              ),
            ShortList([for (final one in orders) WaitingOrder(one, tap: tap)], first: 3),
            if (all > orders.length)
              QuietLine(
                costSay(strings, 'waits.some', {
                  'shown': countOf(context, orders.length),
                  'all': countOf(context, all),
                }),
              ),
            if (now['may_be_more'] == true) QuietLine(costSay(strings, 'load.more')),
            if (onBudget case final open?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(costSay(strings, 'off.set'), kind: ActKind.main, onPressed: open),
              ),
          ],
        );
      },
    ),
  );
}

/// What one thing cost, on the page it has: an order, an employee, a department or a project. Whoever may not
/// see costs sees nothing of it, and nothing is asked for them.
class CostOf extends StatelessWidget {
  const CostOf(
    this.what,
    this.id, {
    super.key,
    required this.office,
    required this.auth,
    required this.filters,
  });

  /// `order`, `deployment`, `department`, `project` or `run`.
  final String what;
  final int id;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    if (auth.user?.can('workforce.view_costs') != true) return const SizedBox.shrink();
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'of.$key');

    return AsyncSection<Json>(
      called: t('title'),
      load: () => CostRepository(office.desk).of(what, id),
      builder: (context, now) {
        final spent = mapOf(now['spent']);
        final open = workforceLink(
          context,
          '/workforce/costs/lines?office=${office.desk.office}&of_$what=$id',
          auth: auth,
          filters: filters,
        );
        final nothing = sizeOf(spent['total']) == 0;
        final digits = digitsFor([for (final part in costParts) spent[part]]);
        final parts = [
          for (final part in costParts)
            if (sizeOf(spent[part]) > 0) part,
        ];

        return SectionCard(
          title: t('title'),
          subtitle: nothing ? null : t('spent'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              if (nothing)
                ProseText(t('nothing'))
              else ...[
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Digits(
                    Decimal.tryParse(spent['total']),
                    currency: 'USD',
                    decimals: digits,
                    style: FigureSize.high.style(context),
                  ),
                ),
                // One part alone is all of it: its name says more than a bar full of one colour.
                if (parts.length == 1)
                  QuietLine(costSay(strings, 'parts.${parts.single}'))
                else
                  SpentParts(spent, decimals: digits),
              ],
              if (spent['not_billed'] case final int many when many > 0)
                QuietLine(strings.plural('workforce.cost.lead.notBilled', many)),
              if (now['with_what_is_under_it'] == true)
                QuietLine(t(what == 'project' ? 'underProject' : 'under')),
              if (rowsOf(now['limits']) case final limits when limits.isNotEmpty)
                ..._limits(context, limits)
              else
                QuietLine(t('noLimit')),
              if (!nothing && open != null) LinkLine(t('see'), open),
            ],
          ),
        );
      },
    );
  }

  /// Under whose name each stands. A piece of work and the one it is a part of have limits of their own that read alike,
  /// and one of which nothing was used yet is told in words: a bar with nothing in it says no more.
  List<Widget> _limits(BuildContext context, List<Json> limits) {
    final strings = Strings.of(context);
    final byName = <String, List<Json>>{};
    for (final one in limits) {
      (byName[inLanguage(strings, one['name'], one['name_ar']) ?? ''] ??= []).add(one);
    }
    bool isUntouched(Json one) =>
        one['state'] == 'for_each_run' || one['state'] == 'room' && sizeOf(one['taken']) == 0;
    String of(Json one) {
      final LimitLines(:_label) = LimitLines([one], isNamed: true);
      final limit = limitSaid(context, one, one['limit']);

      return '${_label(strings, one)}: '
          '${one['state'] == 'for_each_run' ? limit : '${isolated('0')} ${strings('workforce.parts.limit.of')} $limit'}';
    }

    return [
      for (final MapEntry(key: name, value: all) in byName.entries)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (name.isNotEmpty) ProseText(name, style: Theme.of(context).textTheme.titleSmall),
            for (final one in all)
              if (isUntouched(one)) QuietLine(of(one)),
            if ([
                  for (final one in all)
                    if (!isUntouched(one)) one,
                ]
                case final used when used.isNotEmpty)
              LimitLines(used, isNamed: true),
          ],
        ),
    ];
  }
}
