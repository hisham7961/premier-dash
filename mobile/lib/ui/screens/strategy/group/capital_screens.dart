/// What companies would use capital for: of several beside one another and in an order somebody weighed, of
/// one company by itself, and one use of it.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/money.dart';
import '../../../../data/strategy/group_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../legal/searched_list.dart' show PagedRows;
import '../know/brands_drawn.dart' show leading;
import '../parts/listing.dart';
import '../parts/project.dart' show ProjectCash, ProjectFigures, placesOfCurrency;
import '../parts/record.dart';
import '../parts/said.dart' show shareOf;
import '../parts/statement.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'capital_drawn.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'laid_options.dart';

/// What several companies ask capital for, and the same laid in an order. The order is written down nowhere
/// until it is kept as a comparison.
class CapitalScreen extends StatefulWidget {
  const CapitalScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<CapitalScreen> createState() => _CapitalScreenState();
}

class _CapitalScreenState extends State<CapitalScreen> {
  late Json? _by = _laidIn(widget.at);

  /// The order an address asks for: `laid`, `available` and `weights`, as the web writes them.
  static Json? _laidIn(Map<String, String> at) {
    if (!RegExp(r'^[A-Z]{3}$').hasMatch(at['laid'] ?? '')) return null;
    final weighed = (at['weights'] ?? '').split(',');
    final isWeighed =
        weighed.length == criteria.length &&
        weighed.every(RegExp(r'^\d{1,3}(\.\d{1,2})?$').hasMatch);

    return {
      'currency': at['laid'],
      if (RegExp(r'^\d{1,15}(\.\d{1,6})?$').hasMatch(at['available'] ?? ''))
        'available': at['available'],
      if (isWeighed) 'weights': {for (final (index, one) in criteria.indexed) one: weighed[index]},
    };
  }

  /// What they ask for, kept so that the order can be weighed differently from where it stands.
  Json? _asks;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioCapital',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) => [
      GroupBody(
        auth: widget.auth,
        filters: widget.filters,
        subject: subject,
        current: 'portfolioCapital',
        parts: (context, desk) => [
          if (_by case final by?)
            AsyncSection<Json>(
              key: ValueKey('laid $by'),
              load: desk.heard(orRefused(() => desk.repository.laid(by))),
              called: told(context, 'capital.laid'),
              rows: 8,
              panel: true,
              builder: (context, answer) => switch (answer['refused']) {
                final ApiException cause => NotWorkedOut(
                  told(context, 'capital.laid'),
                  cause,
                  act: _otherwise(context, desk),
                ),
                _ => _laid(context, desk, by, answer),
              },
            ),
          AsyncSection<Json>(
            load: desk.heard(() async => _asks = await desk.repository.capital(1)),
            called: told(context, 'capital.asked'),
            rows: 6,
            panel: true,
            builder: (context, answer) => _asked(context, desk, answer),
          ),
        ],
      ),
    ],
  );

  /// Out of an order: weighed by something else, or put away.
  Widget _otherwise(BuildContext context, GroupDesk desk, {PageAct? keep}) {
    final again = PageAct.asking(
      told(context, 'capital.orderAgain'),
      (_) async => _order(desk, _asks ?? await desk.repository.capital(1)),
    );
    final close = PageAct.asking(
      told(context, 'capital.close'),
      (_) async => setState(() => _by = null),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (keep != null) ActBar(first: keep),
        ActBar(firm: false, first: again, others: [close]),
      ],
    );
  }

  Widget _laid(BuildContext context, GroupDesk desk, Json by, Json answer) {
    final worked = mapOf(answer['data']);
    final rows = rowsOf(worked['rows']);
    if (rows.isEmpty) {
      return Tile(
        rank: Rank.lead,
        title: told(context, 'capital.laid'),
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ProseText(told(context, 'capital.nothingToLay'), style: context.type.titleLarge),
              _otherwise(context, desk),
            ],
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        leading(
          context,
          (grip) => Tile(
            rank: Rank.lead,
            grip: grip,
            title: told(context, 'capital.laid'),
            child: LaidOrder(desk, worked, scope: answer.scope, grip: grip),
          ),
          (grip) => Tile(
            rank: desk.writes ? Rank.signal : Rank.usual,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  BesideGrip(grip, child: Headline(told(context, 'capital.weighed'))),
                  _Weights(mapOrNull(by['weights']) ?? mapOf(_asks?['weights'])),
                  _otherwise(
                    context,
                    desk,
                    keep: desk.writes
                        ? keepOrder(context, desk, by, [
                            for (final row in rows) mapOf(row['option'])['id'],
                          ])
                        : null,
                  ),
                ],
              ),
            ),
          ),
        ),
        LaidOptions(desk, worked, scope: answer.scope, isOrderAbove: true),
      ],
    );
  }

  Widget _asked(BuildContext context, GroupDesk desk, Json answer) {
    final called = calledIn(context, answer.scope['companies']);
    final isLaid = _by != null;

    Widget all(List<Json> rows, Cuts? grip) => Tile(
      // Where an order is laid that order leads, and this is what it was laid of.
      rank: isLaid ? Rank.usual : Rank.lead,
      grip: grip,
      // Where all of them stand alike the head says how, for no row does.
      title: switch ({for (final one in rows) one['state']}) {
        final states when states.length == 1 => told(context, 'states.${states.single}'),
        _ => told(context, 'capital.asked'),
      },
      child: AskedFor(
        rows,
        grip: grip,
        called: called,
        open: (one) => desk.tap(context, optionLink(one['id'], one['company_id'])),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (rowsOf(answer['data']).isEmpty)
          LeadWords(
            told(context, 'capital.none'),
            name: told(context, 'capital.asked'),
            // Where one company writes down what it would use capital for.
            act: switch (desk.tap(context, '/strategy/capital-options')) {
              final open? => WordLink.on(told(context, 'pages.capitalOptions'), onPressed: open),
              null => null,
            },
          )
        else
          PagedRows(
            first: answer,
            page: desk.repository.capital,
            row: (_) => const SizedBox.shrink(),
            together: (rows) => isLaid
                ? all(rows, null)
                : leading(
                    context,
                    (grip) => all(rows, grip),
                    (grip) => _WhichFirst(
                      grip: grip,
                      onOrder: () => unawaited(_order(desk, {...answer, 'data': rows})),
                    ),
                  ),
          ),
        InViewLine(desk),
      ],
    );
  }

  Future<void> _order(GroupDesk desk, Json asks) async {
    final by = await askForOrder(
      context,
      desk,
      held: _by ?? {'currency': _likely(rowsOf(asks['data']))},
      weights: mapOf(asks['weights']),
    );
    if (by != null && mounted) setState(() => _by = by);
  }

  /// The currency most of them are in is what somebody would weigh them in.
  static String? _likely(List<Json> options) {
    final counts = <String, int>{};
    for (final one in options) {
      if (Metric.from(one['need']).currency case final currency?) {
        counts.update(currency, (count) => count + 1, ifAbsent: () => 1);
      }
    }

    return counts.isEmpty ? null : counts.entries.reduce((a, b) => b.value > a.value ? b : a).key;
  }
}

/// The question the page is for, and the way to its answer. It asks for a sum and lays an order, and writes nothing.
class _WhichFirst extends StatelessWidget {
  const _WhichFirst({required this.onOrder, this.grip});

  final VoidCallback onOrder;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Semantics(
              header: true,
              child: Text(told(context, 'capital.first'), style: context.type.titleLarge),
            ),
          ),
          ProseText(told(context, 'write.orderBody'), style: context.type.bodyMedium),
          Act(told(context, 'capital.order'), kind: ActKind.main, isWide: true, onPressed: onOrder),
        ],
      ),
    ),
  );
}

/// What each criterion counts, heavier ones longer.
class _Weights extends StatelessWidget {
  const _Weights(this.weights);

  final Json weights;

  @override
  Widget build(BuildContext context) {
    final most = [for (final one in criteria) double.tryParse('${weights[one]}') ?? 0]
        .fold(0.0, (a, b) => b > a ? b : a);
    if (most <= 0) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final one in criteria)
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Row(
                  spacing: Space.two,
                  children: [
                    Expanded(
                      child: Text(told(context, 'weights.$one'), style: context.type.bodySmall),
                    ),
                    Text(isolated('${weights[one] ?? 0}'), style: context.type.bodySmall),
                  ],
                ),
                Bullet(
                  value: double.tryParse('${weights[one]}') ?? 0,
                  of: most,
                  high: 6,
                  color: context.shades.text,
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// What one company would use capital for. A new one, with its amount or its plan by months, is written on
/// the web.
class CapitalOptionsScreen extends StatefulWidget {
  const CapitalOptionsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<CapitalOptionsScreen> createState() => _CapitalOptionsScreenState();
}

class _CapitalOptionsScreenState extends State<CapitalOptionsScreen> {
  static const _states = ['open', 'draft', 'asked', 'withdrawn', 'went_ahead', 'turned_down'];

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.capitalOptions',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final options = CapitalOptionsRepository(subject.desk);
      final writes = widget.auth.user?.can('strategy.prepare') ?? false;
      final group = centerTap(
        context,
        '/strategy/portfolio/capital',
        auth: widget.auth,
        filters: widget.filters,
      );
      VoidCallback? open(Json one) => centerTap(
        context,
        optionLink(one['id'], one['company_id']),
        auth: widget.auth,
        filters: widget.filters,
      );
      final asked = widget.at['state'];

      return [
        CenterList(
          title: '',
          called: told(context, 'pages.capitalOptions'),
          filters: [
            FormAsk.choice('state', told(context, 'options.state'), [
              for (final one in _states) (one, told(context, 'states.$one'), null),
            ]),
          ],
          // It opens on those still open, and says so. An address can ask for another state, or for all.
          start: {if (asked != 'all') 'state': _states.contains(asked) ? asked! : 'open'},
          opening: Opening('state', value: 'open', said: told(context, 'states.open')),
          ask: (filters, page) => options.all(filters['state'] ?? 'all', page),
          row: (_) => const SizedBox.shrink(),
          leads: (context, rows, about) {
            final isOpen = rows.any((one) => one['state'] == 'asked' || one['state'] == 'draft');
            final states = {for (final one in rows) one['state']};
            // Of the first page, so that it does not change under a reader who reads on.
            final page = (shareOf(about.meta['per_page']) ?? rows.length).toInt();

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                about.line(isCounted: false),
                leading(
                  context,
                  (grip) => Tile(
                    rank: Rank.lead,
                    grip: grip,
                    title: switch (about.filters['state']) {
                      _ when states.length == 1 => told(context, 'states.${states.single}'),
                      'open' => told(context, 'capital.asked'),
                      _ => told(context, 'pages.capitalOptions'),
                    },
                    child: AskedFor(rows, open: open, grip: grip),
                  ),
                  isOpen
                      ? (grip) => WaitsToDecide(
                          rows.take(page).toList(),
                          open: open,
                          isYours: writes,
                          grip: grip,
                        )
                      : null,
                ),
              ],
            );
          },
          none: (_, {required isNarrowed}) =>
              told(context, isNarrowed ? 'options.noneFound' : 'options.none'),
          // Where it is written stands at the foot of the page, and there once.
          firstStep: (_) => null,
        ),
        if (group != null)
          RowPanel(
            foot: writes
                ? ProseText(told(context, 'phone.optionsOnTheWeb'), style: context.type.bodySmall)
                : null,
            children: [
              EntryRow(
                lead: const SignMark(Signs.building),
                name: told(context, 'options.toGroup'),
                goesOn: true,
                onTap: group,
              ),
            ],
          )
        else if (writes)
          Tile(
            rank: Rank.quiet,
            child: ProseText(told(context, 'phone.optionsOnTheWeb'), style: context.type.bodySmall),
          ),
      ];
    },
  );
}

/// One use of capital: what it takes, and what is left of it in the end, on the head; what was decided, or is to be,
/// grips into that. What the plan makes of it and what it rests on follow. A step here notes what was decided. It pays,
/// reserves and moves nothing.
class CapitalOptionScreen extends StatelessWidget {
  const CapitalOptionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.capitalOption',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final options = CapitalOptionsRepository(subject.desk);

      return [
        RecordSection(
          load: () => options.one(id),
          builder: (context, one) =>
              _Option(one, options, writes: auth.user?.can('strategy.prepare') ?? false),
        ),
      ];
    },
  );
}

class _Option extends StatelessWidget {
  const _Option(this.one, this.options, {required this.writes});

  final Json one;
  final CapitalOptionsRepository options;
  final bool writes;

  /// What goes on with it comes before what ends it.
  static const _order = ['asked', 'went_ahead', 'turned_down', 'withdrawn'];

  Json? get stated => mapOrNull(one['stated']);
  Json? get worked => mapOrNull(one['worked_out']);

  @override
  Widget build(BuildContext context) => Sides([
    leading(context, (grip) => _takes(context, grip), (grip) => _stands(context, grip)),
    if (worked case final worked?) Aside(ProjectFigures(worked, title: _t(context, 'worked'))),
    Aside(_known(context)),
    Aside(Tile(title: _t(context, 'evidence'), child: EvidenceList(mapOrNull(one['evidence'])))),
  ]);

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      told(context, 'option.$key', args);

  Widget _takes(BuildContext context, Cuts? grip) {
    final (need, worst) = (Metric.from(one['need']), Metric.from(one['need_at_worst']));
    final left = worked == null ? null : leftOf(one);
    final notes = [
      for (final note in figureNotes(
        [(_t(context, 'need'), need)],
        Strings.of(context),
        basis: true,
      ))
        note.text,
    ];
    Decimal? sum(String key) => stated?[key] == null ? null : Decimal.tryParse('${stated![key]}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated('${one['title']}'),
      about: formatsOf(context).facts([
        told(context, 'acts.${one['act']}'),
        amidLine(told(context, 'subjects.${one['subject']}')),
      ]),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(_t(context, 'need'), style: context.type.bodySmall),
                if (need.isAvailable)
                  Figure(need, size: FigureSize.lead)
                else
                  Text(told(context, 'options.noNeed'), style: FigureSize.high.words(context)),
                // Why there is none stands under it, and never behind the drawing.
                if (!need.isAvailable)
                  for (final note in notes) ProseText(note, style: context.type.bodySmall),
                if (worst.isAvailable && '${worst.raw}' != '${need.raw}')
                  Text(
                    '${_t(context, 'needAtWorst')}: ${metricTold(context, one['need_at_worst'])}',
                    style: context.type.bodySmall,
                  ),
              ],
            ),
            if (worked case final worked?)
              ProjectCash(worked, isWithin: true, how: need.isAvailable ? notes : const [])
            else if ((sum('low'), sum('high')) case (final low?, final high?)
                when double.parse('$low') < double.parse('$high'))
              InHue(
                (hues) => hues.azure,
                child: Reach(
                  low: low,
                  high: high,
                  likely: need.decimal,
                  tellsLikely: false,
                  says: _t(context, 'need'),
                  measure: Measure(
                    currency: '${stated!['currency'] ?? ''}',
                    decimals: placesOfCurrency(stated!['currency']),
                  ),
                ),
              ),
            if (worked == null && need.isAvailable)
              for (final note in notes) ProseText(note, style: context.type.bodySmall),
            AboveGrip(
              grip,
              child: left != null
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(told(context, 'options.left'), style: context.type.bodySmall),
                        Figure(left, size: FigureSize.high, marked: false),
                      ],
                    )
                  : ProseText(
                      worked != null
                          ? metricTold(context, _leftRaw)
                          : _t(context, stated == null ? 'notSaid' : 'onlyAmount'),
                      style: context.type.bodySmall,
                    ),
            ),
          ],
        ),
      ),
    );
  }

  Object? get _leftRaw => mapOf(mapOf(one['figures'])['base'])['net_cash'];

  /// How far it came and why it is asked for, with what may be noted. On the signal only where it waits for this reader.
  Widget _stands(BuildContext context, Cuts? grip) {
    final next = [for (final to in listOf(one['next'])) '$to']
      ..sort((a, b) => _order.indexOf(a).compareTo(_order.indexOf(b)));
    final steps = [
      if (writes)
        for (final to in next) optionStep(context, options, one, to),
    ];
    final goesOn = writes && (next.contains('asked') || next.contains('went_ahead'));

    return Tile(
      rank: goesOn ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(_t(context, 'stands'))),
            Text(told(context, 'states.${one['state']}'), style: FigureSize.high.words(context)),
            if (typed(one['state_because']) case final why?) QuoteText(why),
            if (one['state'] case final state && ('asked' || 'draft'))
              ProseText(_t(context, 'next.$state'), style: context.type.bodyMedium),
            if (typed(one['because']) case final why?)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(_t(context, 'because'), style: context.type.bodySmall),
                  ProseText(isolated(why), style: context.type.bodyLarge),
                ],
              ),
            if (steps.isNotEmpty)
              ActBar(firm: goesOn, first: steps.first, others: steps.sublist(1)),
            if (writes && one['may_be_written'] == true)
              ProseText(told(context, 'phone.optionsOnTheWeb'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  Widget _known(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final stated = this.stated;

    return Tile(
      title: _t(context, 'known'),
      child: Pairs([
        for (final (key, value) in <(String, String?)>[
          ('country', countryName(strings, one['country'])),
          ('activity', nameOf(strings, one['activity_named'])),
          ('begins', monthTold(context, one['begins_in'])),
          if (stated != null) ...[
            for (final key in const ['low', 'high'])
              if (stated[key] != null) (key, amountTold(context, stated[key], stated['currency'])),
            ('basis', told(context, 'project.bases.${stated['basis']}')),
            ('source', typed(stated['source'])),
          ],
          (
            'written',
            _t(context, 'by', {
              'by': isolated('${one['written_by'] ?? notKnown(context)}'),
              'day': formats.date(one['written_at'] as String?),
            }),
          ),
          if (one['asked_at'] case final String at) ('asked', formats.dateTime(at)),
        ])
          if (value != null) (_t(context, key), isolated(value)),
      ]),
    );
  }
}
