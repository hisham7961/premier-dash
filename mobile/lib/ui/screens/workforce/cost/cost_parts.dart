/// The parts the pages of the costs share: an amount drawn in its three parts, limits with what is left of
/// them, the work that waits for money, and what one thing cost on its own page.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show FactRow, RowTile, RowsCard;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/amounts.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'cost_words.dart';

/// The parts an amount consists of. They are never told as one.
const costParts = ['charged', 'estimated', 'held'];

/// How long an amount is against the greatest of its list: full what was charged, hatched what is estimated,
/// an outline what is held. The words beside it say all of it, so a screen reader passes it over.
class PartsBar extends StatelessWidget {
  const PartsBar(this.spent, {super.key, required this.most});

  final Json spent;
  final double most;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: 10,
      child: CustomPaint(
        size: Size.infinite,
        painter: _Parts(
          [for (final part in costParts) sizeOf(spent[part])],
          most: most,
          ink: PremierColors.of(context).brand,
          isReversed: Directionality.of(context) == TextDirection.rtl,
        ),
      ),
    ),
  );
}

class _Parts extends CustomPainter {
  _Parts(this.sizes, {required this.most, required this.ink, required this.isReversed});

  final List<double> sizes;
  final double most;
  final Color ink;
  final bool isReversed;

  @override
  void paint(Canvas canvas, Size size) {
    if (most <= 0) return;
    // The bar grows from where the line begins.
    if (isReversed) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    var at = 0.0;
    for (final (index, one) in sizes.indexed) {
      if (one <= 0) continue;
      final width = math.max(2.0, one / most * size.width - 2);
      final box = RRect.fromRectAndRadius(
        Rect.fromLTWH(at, 0, width, size.height),
        const Radius.circular(2),
      );
      paintPart(canvas, box, index, ink);
      at += width + 2;
    }
  }

  @override
  bool shouldRepaint(_Parts old) => old.sizes != sizes || old.most != most || old.ink != ink;
}

/// One part of an amount as it stands in the bar and in what explains it.
void paintPart(Canvas canvas, RRect box, int part, Color ink) {
  if (part == 0) {
    canvas.drawRRect(box, Paint()..color = ink);
    return;
  }
  final line = Paint()
    ..color = ink
    ..style = PaintingStyle.stroke
    ..strokeWidth = 1.4;
  if (part == 1) {
    canvas
      ..save()
      ..clipRRect(box);
    for (var x = box.left - box.height; x < box.right; x += 4) {
      canvas.drawLine(Offset(x, box.bottom), Offset(x + box.height, box.top), line);
    }
    canvas.restore();
  }
  canvas.drawRRect(box.deflate(0.7), line);
}

class _Key extends CustomPainter {
  const _Key(this.part, this.ink);

  final int part;
  final Color ink;

  @override
  void paint(Canvas canvas, Size size) => paintPart(
    canvas,
    RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(2)),
    part,
    ink,
  );

  @override
  bool shouldRepaint(_Key old) => old.ink != ink;
}

/// What the three kinds of a [PartsBar] are.
class PartsKey extends StatelessWidget {
  const PartsKey({super.key});

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.two,
    runSpacing: 6,
    children: [
      for (final (index, part) in costParts.indexed)
        Text.rich(
          TextSpan(
            children: [
              WidgetSpan(
                alignment: PlaceholderAlignment.middle,
                child: Padding(
                  padding: const EdgeInsetsDirectional.only(end: 6),
                  child: CustomPaint(
                    size: const Size(18, 10),
                    painter: _Key(index, PremierColors.of(context).brand),
                  ),
                ),
              ),
              TextSpan(text: costSay(Strings.of(context), 'parts.$part')),
            ],
          ),
          style: Theme.of(context).textTheme.bodySmall,
        ),
    ],
  );
}

/// What was taken beside money. What was not used is left out.
List<Widget> usedFacts(BuildContext context, Json used) => [
  for (final key in const ['calls', 'tokens', 'pages', 'searches', 'runs', 'seconds'])
    if (used[key] case final num many when many > 0)
      FactRow(costSay(Strings.of(context), 'used.$key'), value: unitSaid(context, key, many)),
];

/// Limits that hold now, with what is left of each and when it opens again. Whether one is near its end is
/// the server's word.
class LimitLines extends StatelessWidget {
  const LimitLines(this.limits, {super.key, this.isNamed = false});

  final List<Json> limits;

  /// Under the name of its budget already, where only the window tells one from another.
  final bool isNamed;

  static bool _isMoney(Json one) => (one['unit'] ?? 'money') == 'money';
  static int _digits(Json one) => digitsOfLimit(one['limit'], [one['taken'], one['left']]);

  String _label(Strings strings, Json one) => together(strings, [
    if (!isNamed) isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
    if (one['state'] != 'not_shown') costSay(strings, 'windowNames.${one['window']}'),
    if (!_isMoney(one)) costSay(strings, 'units.${one['unit']}'),
  ]);

  String _amount(BuildContext context, Json one, Object? value) => _isMoney(one)
      ? amountSaid(context, value, 'USD', digits: _digits(one))
      : unitSaid(context, one['unit'], value);

  String _says(BuildContext context, Json one) {
    String t(String key, [Map<String, Object?>? args]) =>
        costSay(Strings.of(context), 'limits.$key', args);
    if (one['state'] == 'for_each_run') return t('eachRun');
    final left = _amount(context, one, one['left']);
    if (one['begins_again'] == null) {
      return one['state'] == 'used_up' ? t('usedUp') : t('leftOver', {'amount': left});
    }
    final day = dayOf(context, one['begins_again']);

    return one['state'] == 'used_up'
        ? t('overBy', {'day': day})
        : t('left', {'amount': left, 'day': day});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final one in limits)
          switch (one['state']) {
            'not_shown' => LimitLine(
              _label(strings, one),
              used: null,
              limit: null,
              says: costSay(strings, 'limits.notShown'),
            ),
            'for_each_run' => LimitLine(
              _label(strings, one),
              used: null,
              limit: null,
              says: _amount(context, one, one['limit']),
              beneath: QuietLine(_says(context, one)),
            ),
            _ => LimitLine(
              _label(strings, one),
              used: one['taken'],
              limit: one['limit'],
              currency: _isMoney(one) ? 'USD' : null,
              decimals: _isMoney(one) ? _digits(one) : null,
              isEstimated: sizeOf(one['estimated']) > 0,
              beneath: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (one['state'] == 'near')
                    ProseText(
                      costSay(strings, 'limits.near'),
                      style: theme.bodySmall?.copyWith(
                        color: PremierColors.of(context).warning,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  QuietLine(_says(context, one)),
                ],
              ),
            ),
          },
      ],
    );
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

    return RowTile(
      title: order['title'] == null
          ? costSay(strings, 'numbered.order', {'n': isolated('${order['order']}')})
          : isolated('${order['title']}'),
      onTap: tap('/workforce/work/${order['order']}'),
      chips: [
        if (isStaged) StateMark(StateOf.order, order['stage']),
        if (order['priority'] case 'urgent' || 'high')
          Text(
            costSay(strings, 'load.priorities.${order['priority']}'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w500),
          ),
      ],
      lines: [
        who == null ? t('nobody') : isolated('$who'),
        said,
        together(strings, [
          if (!isStaged)
            '${t('since')}: ${order['since'] == null ? t('noTime') : momentOf(context, order['since'])}',
          due,
        ]),
      ],
    );
  }
}

String? mapText(Object? row, String key) => row is Map ? row[key] as String? : null;

/// Tasks that stopped because nobody allowed the money for them, or because a limit has no room left.
class WaitingForMoney extends StatelessWidget {
  const WaitingForMoney(this.now, {super.key, required this.tap});

  /// `waits_for_a_budget`, `waits_for_a_budget_in_all` and `may_be_more` of the server.
  final Json now;
  final VoidCallback? Function(String link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final orders = rowsOf(now['waits_for_a_budget']);
    final all = now['waits_for_a_budget_in_all'] as int? ?? orders.length;

    return RowsCard(
      title: costSay(strings, 'waits.title'),
      note: now['may_be_more'] == true ? costSay(strings, 'load.more') : null,
      empty: costSay(strings, 'waits.none'),
      most: 5,
      rows: [for (final one in orders) WaitingOrder(one, tap: tap)],
      foot: [
        if (all > orders.length)
          QuietLine(
            costSay(strings, 'waits.some', {
              'shown': countOf(context, orders.length),
              'all': countOf(context, all),
            }),
          ),
      ],
    );
  }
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
      title: t('title'),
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

        return SectionCard(
          title: t('title'),
          subtitle: nothing ? null : t('spent'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              if (nothing)
                ProseText(t('nothing'))
              else
                SpentParts(spent, decimals: digitsFor([for (final part in costParts) spent[part]])),
              if (spent['not_billed'] case final int many when many > 0)
                QuietLine(strings.plural('workforce.cost.lead.notBilled', many)),
              if (now['with_what_is_under_it'] == true)
                QuietLine(t(what == 'project' ? 'underProject' : 'under')),
              if (rowsOf(now['limits']) case final limits when limits.isNotEmpty)
                ..._limits(context, limits)
              else
                QuietLine(t('noLimit')),
              if (!nothing && open != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: TextButton(onPressed: open, child: Text(t('see'))),
                ),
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
      final LimitLines(:_label, :_amount) = LimitLines([one], isNamed: true);
      final limit = _amount(context, one, one['limit']);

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
