/// How much may pass without anybody deciding: a gate for each kind of difference, what waits for a second person, and up to
/// where one person decides alone.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/lights.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'gates.dart';
import 'money_parts.dart';

class TolerancesScreen extends StatelessWidget {
  const TolerancesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.tolerances',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final money = MoneyRepository(subject.desk);
      final acts = MoneyActs(strings, money);
      final entity = subject.companies.single['id'];
      VoidCallback? opens(Object? id) => enterpriseLink(
        context,
        '/enterprise/cases/$id?entity=$entity',
        auth: auth,
        filters: filters,
      );

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          panel: true,
          called: moneySay(strings, 'mayPass'),
          load: money.tolerances,
          builder: (context, told) => _MayPass(told, acts: acts, opens: opens),
        ),
      ];
    },
  );
}

class _MayPass extends StatefulWidget {
  const _MayPass(this.told, {required this.acts, required this.opens});

  final Json told;
  final MoneyActs acts;
  final VoidCallback? Function(Object? id) opens;

  @override
  State<_MayPass> createState() => _MayPassState();
}

class _MayPassState extends State<_MayPass> {
  String? _picked;

  static double _sum(Json amount) => double.tryParse('${amount['value']}') ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rules = rowsOf(widget.told['rules']);
    final alone = rules.where((one) => one['key'] == 'by_hand').firstOrNull;
    final kinds = [
      for (final one in rules)
        if (one['key'] != 'by_hand') one,
    ];
    // What this reader can answer comes before what waits for somebody else.
    final requests = [
      for (final may in [true, false])
        for (final one in rowsOf(widget.told['requests']))
          if ((one['may_answer'] == true) == may) one,
    ];
    final asked = requests.firstOrNull;
    Widget answers(Json one, {Cuts? grip}) =>
        _Waiting(one, acts: widget.acts, opens: widget.opens, isForemost: one == asked, grip: grip);

    final beside = asked != null
        ? (Cuts? grip) => answers(asked, grip: grip)
        : alone != null
        ? (Cuts? grip) => _Alone(alone, acts: widget.acts, grip: grip)
        : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (kinds.isEmpty)
          ?beside?.call(null)
        else if (beside == null)
          _lead(context, kinds)
        else if (Gripping.isFor(context))
          Gripping(above: (grip) => _lead(context, kinds, grip), below: beside)
        else ...[
          _lead(context, kinds),
          beside(null),
        ],
        for (final one in requests.skip(1)) answers(one),
        if (kinds.isNotEmpty)
          RowPanel(
            title: moneySay(strings, 'kind'),
            about: kinds.any((one) => one['proposed'] == null)
                ? moneySay(strings, 'pressToPropose')
                : null,
            children: [for (final one in kinds) _Kind(one, acts: widget.acts)],
          ),
        if (asked != null && alone != null) _Alone(alone, acts: widget.acts),
      ],
    );
  }

  Widget _lead(BuildContext context, List<Json> kinds, [Cuts? grip]) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    Json? amountOf(Json one, String when) => mapOrNull(mapOrNull(one[when])?['amount']);

    // The gates of one currency share the largest amount anybody approved or asked for in it.
    final most = <String, double>{};
    for (final one in kinds) {
      for (final amount in [?amountOf(one, 'now'), ?amountOf(one, 'proposed')]) {
        most.update(
          '${amount['currency']}',
          (known) => math.max(known, _sum(amount)),
          ifAbsent: () => _sum(amount),
        );
      }
    }
    double? share(Json? amount) {
      final whole = most['${amount?['currency']}'] ?? 0;

      return amount == null || whole == 0 ? null : _sum(amount) / whole;
    }

    final set = [
      for (final one in kinds)
        if (one['now'] != null) one,
    ];
    final many = isolated('${kinds.length}');
    final chosen =
        kinds.where((one) => one['key'] == _picked).firstOrNull ?? set.firstOrNull ?? kinds.first;
    final passes = amountOf(chosen, 'now');

    return Tile(
      title: t('mayPass'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (set.isEmpty)
              LargeSentence(t('smallestCoin'), style: context.type.headlineMedium)
            else
              Row(
                spacing: Space.three,
                children: [
                  Digits(Decimal.tryParse(set.length), style: FigureSize.lead.style(context)),
                  Expanded(child: ProseText(t('ofKinds', {'n': many}))),
                ],
              ),
            const SizedBox(height: Space.one),
            quietly(context, [
              t(set.isEmpty ? 'noneSet' : 'inItsCurrency', {'n': many}),
            ]),
            const SizedBox(height: Space.four),
            Gates(
              [
                for (final one in kinds)
                  (open: share(amountOf(one, 'now')), asked: share(amountOf(one, 'proposed'))),
              ],
              chosen: kinds.indexOf(chosen),
              onChoose: (at) => setState(() => _picked = '${kinds[at]['key']}'),
            ),
            const SizedBox(height: Space.two),
            // Under each other at the beginning of the line: what grips in takes the end of it.
            FractionallySizedBox(
              alignment: AlignmentDirectional.centerStart,
              widthFactor: grip == null ? 1 : 0.5,
              // As high as what grips in, or a name alone would let the gates run into its edge.
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    NameText(titleIn(strings, chosen), style: context.type.titleSmall),
                    if (passes != null)
                      MetricText(Metric.from(passes), style: context.type.titleMedium)
                    else if (set.isNotEmpty)
                      ProseText(t('smallestCoin'), style: context.type.bodySmall),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A kind of difference and what may pass of it. Pressed, it takes another amount, unless one waits for an answer.
class _Kind extends StatelessWidget {
  const _Kind(this.rule, {required this.acts});

  final Json rule;
  final MoneyActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final now = mapOrNull(rule['now']);
    final proposed = mapOrNull(rule['proposed']);

    return EntryRow(
      name: titleIn(strings, rule),
      figure: now == null ? null : MetricText(Metric.from(now['amount'])),
      about: now == null ? null : _approved(context, now),
      state: proposed == null
          ? null
          : NewsMark(moneySay(strings, 'waitsForOther'), news: News.watch),
      beneath: proposed == null && now?['why'] == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (now?['why'] != null) QuoteText('${now!['why']}'),
                if (proposed?['amount'] != null)
                  FactRow(
                    moneySay(strings, 'upTo'),
                    child: MetricText(Metric.from(proposed!['amount'])),
                  ),
              ],
            ),
      goesOn: proposed == null,
      onTap: proposed == null ? () => acts.propose(rule).form!(context) : null,
    );
  }
}

/// The share that may pass as well, and who approved it when.
String _approved(BuildContext context, Json now) {
  final strings = Strings.of(context);

  return together(strings, [
    if (now['percent'] != null)
      moneySay(strings, 'orPercent', {'percent': isolated('${now['percent']}')}),
    '${moneySay(strings, 'approvedBy')}: ${isolated('${now['approved_by']}')}',
    isolated(formatsOf(context).date('${now['since']}')),
  ]);
}

class _Waiting extends StatelessWidget {
  const _Waiting(
    this.request, {
    required this.acts,
    required this.opens,
    required this.isForemost,
    this.grip,
  });

  final Json request;
  final MoneyActs acts;
  final VoidCallback? Function(Object? id) opens;
  final bool isForemost;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => WaitingCard(
    request,
    acts: acts,
    isForemost: isForemost,
    grip: grip,
    children: [
      if (request['amount'] != null)
        Builder(
          builder: (context) => MetricText(
            Metric.from(request['amount']),
            signed: request['case'] != null,
            style: context.type.headlineSmall,
          ),
        ),
      if (request['case'] != null)
        if (opens(request['case']) case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: open,
              child: Text(moneySay(Strings.of(context), 'openCase')),
            ),
          ),
    ],
  );
}

/// What one person decides alone: up to an amount, or nothing.
class _Alone extends StatelessWidget {
  const _Alone(this.rule, {required this.acts, this.grip});

  final Json rule;
  final MoneyActs acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final now = mapOrNull(rule['now']);
    final proposed = mapOrNull(rule['proposed']);
    String t(String key) => moneySay(strings, key);

    return InHue(
      (hues) => hues.orchid,
      child: Tile(
        grip: grip,
        padding: Tile.room.copyWith(top: grip == null ? null : 0),
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(titleIn(strings, rule))),
              Row(
                spacing: Space.four,
                children: [
                  Expanded(
                    child: now == null
                        ? ProseText(t('nobodyAlone'), style: context.type.titleLarge)
                        : MetricText(Metric.from(now['amount']), style: context.type.headlineSmall),
                  ),
                  OneOrTwo(isBeyond: now != null),
                ],
              ),
              quietly(context, [
                t(now == null ? 'aloneNever' : 'aloneUpTo'),
                if (now != null) _approved(context, now),
              ]),
              if (now?['why'] != null) QuoteText('${now!['why']}'),
              if (proposed == null)
                ActBar(others: [acts.propose(rule)])
              else
                FactRow(t('waitsForOther'), child: MetricText(Metric.from(proposed['amount']))),
            ],
          ),
        ),
      ),
    );
  }
}
