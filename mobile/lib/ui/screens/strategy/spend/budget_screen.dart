/// What research may still cost this month, as one room that is as full as money is left, over the days it was spent on.
/// Of several companies, each beside the others.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/budget_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../office/brief_points.dart' show LargeSentence;
import '../parts/said.dart' show placesOf, shareOf;
import '../parts/words.dart' show beside;
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'budget_use.dart';
import 'budgets_part.dart';
import 'every_company.dart';
import 'pauses_part.dart';
import '../../../../models/papers.dart' hide valueText;
import 'spend_words.dart';

class BudgetScreen extends StatelessWidget {
  const BudgetScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.budget',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final repository = BudgetRepository(subject.desk);

      return [
        if (subject.isOfAGroup)
          AsyncSection<List<Json>>(load: repository.beside, panel: true, builder: _beside)
        else
          AsyncSection<Json>(
            shape: const LeadShape(),
            load: repository.budget,
            builder: (context, now) => _ofOne(context, now, repository),
          ),
        AsyncSection<Json>(
          load: repository.everyCompany,
          panel: true,
          builder: (context, now) => EveryCompany(now, repository: repository),
        ),
        if (auth.user?.can('ai.manage') == true)
          AsyncSection<List<Json>>(
            load: repository.advice,
            panel: true,
            builder: (context, rows) => ModelAdvice(rows, repository: repository),
          ),
      ];
    },
  );

  Widget _ofOne(BuildContext context, Json now, BudgetRepository repository) {
    final mayManage = mapOf(now['may'])['manage'] == true;
    final pauses = mapOf(now['pauses']);
    final waiting = rowsOf(mapOf(now['budgets'])['waiting']);
    // What stands still comes before what is asked for: nothing is read until it goes on.
    final Widget Function(Cuts? grip)? foremost = PausesPart.isAny(pauses)
        ? (grip) => PausesPart(pauses, repository: repository, mayManage: mayManage, grip: grip)
        : waiting.isNotEmpty
        ? (grip) => WaitingBudget(waiting.first, now: now, repository: repository, grip: grip)
        : null;

    return Sides([
      if (foremost == null)
        _Room(now)
      else if (Gripping.isFor(context))
        Gripping(
          above: (grip) => _Room(now, grip: grip),
          below: foremost,
          share: 0.57,
        )
      else ...[
        _Room(now),
        foremost(null),
      ],
      LimitsPanel(now),
      BudgetsPart(now, repository: repository, isFirstSaid: !PausesPart.isAny(pauses)),
      Aside(WorkPanel(now)),
      Aside(SourcesPanel(now, auth: auth, filters: filters)),
    ]);
  }

  Widget _beside(BuildContext context, List<Json> rows) => RowPanel(
    title: told(context, 'beside.title'),
    about: told(context, 'beside.note'),
    children: [
      for (final one in rows)
        EntryRow(
          name: isolated(nameHere(context, one['company'])),
          state: switch (one) {
            {'is_paused': true} => NewsMark(told(context, 'beside.paused'), news: News.watch),
            _ when (shareOf(one['waiting']) ?? 0) > 0 => NewsMark(
              told(context, 'beside.waiting'),
              news: News.signal,
            ),
            _ => null,
          },
          about: beside(Strings.of(context), [
            if (one['is_paused'] != true && (shareOf(one['waiting']) ?? 0) == 0)
              told(context, one['is_allowed'] == true ? 'beside.works' : 'beside.freeOnly'),
            if (one['left'] != null)
              told(context, 'budgets.left', {'amount': amountOf(context, mapOf(one['left']))}),
            '${told(context, 'beside.pages')}: ${takenOf(context, 'pages', one['pages'])}',
          ]),
          figure: Figure(Metric.from(one['spent'])),
          under: told(context, 'beside.spent'),
          goesOn: true,
          onTap: centerTap(
            context,
            '/strategy/budget?entity=${mapOf(one['company'])['id']}',
            auth: auth,
            filters: filters,
          ),
        ),
    ],
  );
}

/// The money of the month as a room that is full where it is left. Where nothing may be paid, the pages that were read
/// for nothing stand over their days instead.
class _Room extends StatelessWidget {
  const _Room(this.now, {this.grip});

  final Json now;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final money = mapOf(now['money']);
    final isPaid = money['is_allowed'] == true;
    final left = money['left'];
    final wasSpent = (shareOf(mapOf(money['spent'])['value']) ?? 0) > 0;
    final own = money['left_here'] ?? money['spent_here'];
    final here = mapOf(own);
    final gone = shareOf(money['fraction'])?.toDouble();

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: told(context, !isPaid ? 'lead.paid' : (left == null ? 'lead.noLimit' : 'lead.left')),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (!isPaid) ...[
              LargeSentence(told(context, 'lead.nothing'), style: context.type.headlineSmall),
              ProseText(told(context, 'lead.nothingNote')),
            ] else ...[
              Figure(Metric.from(left ?? money['spent']), size: FigureSize.lead),
              if (left != null && gone != null) RoomLeft(1 - gone),
              Text(
                [
                  if (left != null && money['limit'] != null)
                    told(context, 'lead.leftNote', {
                      'limit': amountOf(context, mapOf(money['limit'])),
                      'days': countOf(context, now['days_left']),
                    }),
                  if (own != null)
                    here['state'] == 'ok'
                        ? told(context, 'lead.here', {'amount': amountOf(context, here)})
                        : told(context, 'lead.noRateHere', {
                            'currency': isolated(
                              '${listOf(mapOf(now['choices'])['currencies']).lastOrNull}',
                            ),
                          }),
                ].join(' '),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ],
            _days(context, isOfMoney: wasSpent),
            if (isPaid || wasSpent)
              Padding(
                padding: EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0),
                child: FoldRow(
                  name: told(context, 'figures.spent'),
                  figure: left == null ? null : Figure(Metric.from(money['spent']), marked: false),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final key in const ['reported', 'estimated', 'held', 'expected'])
                        EntryRow(
                          name: told(context, 'figures.$key'),
                          figure: Figure(Metric.from(money[key])),
                        ),
                      if (wasSpent) ?_most(context),
                      Basis([
                        for (final key in const ['spent', 'expected'])
                          (told(context, 'figures.$key'), Metric.from(money[key])),
                      ]),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// Since when it was spent, and on which day the most.
  Widget? _most(BuildContext context) {
    final days = rowsOf(now['by_day']);
    if (days.isEmpty) return null;
    final spent = mapOf(mapOf(now['money'])['spent']);
    final most = days.reduce(
      (one, other) => (shareOf(other['cost']) ?? 0) > (shareOf(one['cost']) ?? 0) ? other : one,
    );
    final formats = formatsOf(context);

    return ProseText(
      told(context, 'phone.days', {
        'amount': amountOf(context, spent),
        'from': formats.date('${days.first['day']}'),
        'most': amount(context, most['cost'], spent['currency'], places: spent['decimals'] as int?),
        'day': formats.date('${most['day']}'),
      }),
    );
  }

  /// What each day of the month cost, or how many pages were read on it.
  Widget _days(BuildContext context, {required bool isOfMoney}) {
    final days = rowsOf(now['by_day']);
    final spent = mapOf(mapOf(now['money'])['spent']);
    if (days.isEmpty || (!isOfMoney && days.every((one) => (shareOf(one['pages']) ?? 0) == 0))) {
      return const SizedBox.shrink();
    }
    final formats = formatsOf(context);

    return InHue(
      (hues) => isOfMoney ? hues.coral : hues.teal,
      child: Columns(
        [
          for (final (index, day) in days.indexed)
            Plot(
              formats.dateShort('${day['day']}'),
              Decimal.tryParse('${day[isOfMoney ? 'cost' : 'pages']}'),
              whole: formats.date('${day['day']}'),
              isPartial: index == days.length - 1,
            ),
        ],
        says: isOfMoney ? told(context, 'days.label') : told(context, 'units.pages'),
        measure: isOfMoney
            ? Measure(currency: '${spent['currency']}', decimals: spent['decimals'] as int?)
            : Measure(decimals: placesOf(days.first['pages'])),
        high: 84,
      ),
    );
  }
}

/// How much of the month is left, as a room filled from the floor. A little that was taken is still seen.
class RoomLeft extends StatelessWidget {
  const RoomLeft(this.left, {super.key});

  /// Of one.
  final double left;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Bullet(value: left.clamp(0, 1), of: 1, high: 34, color: context.hues.azure.hue),
  );
}
