/// What companies would use capital for: of several beside one another and in an order somebody weighed, of
/// one company by itself, and one use of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/strategy/group_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show PagedRows;
import '../parts/figures.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/statement.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'laid_options.dart';
import '../parts/project.dart' show ProjectFigures;

/// One use of capital in a list. Every amount there is what somebody says it takes, which stands once
/// under the list.
class _OptionTile extends StatelessWidget {
  const _OptionTile(this.one, {this.company, this.onTap});

  final Json one;
  final String? company;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final formats = formatsOf(context);
    final (need, worst) = (Metric.from(one['need']), Metric.from(one['need_at_worst']));

    return SupposedFigures(
      child: RowTile(
        title: isolated('${one['title']}'),
        company: company,
        figure: MetricText(need, strong: true),
        chips: [StandsChip(told(context, 'states.${one['state']}'), one['state'])],
        lines: [
          formats.facts([
            told(context, 'acts.${one['act']}'),
            told(context, 'subjects.${one['subject']}'),
            countryName(Strings.of(context), one['country']),
          ]),
          if (!need.isAvailable) metricTold(context, one['need']),
          '${told(context, 'options.atWorst')}: '
              '${worst.isAvailable ? metricTold(context, one['need_at_worst']) : told(context, 'options.notSaid')}',
          '${told(context, 'options.begins')}: '
              '${monthTold(context, one['begins_in']) ?? told(context, 'options.notSaid')}',
        ],
        onTap: onTap,
      ),
    );
  }
}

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

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioCapital',
    auth: widget.auth,
    filters: widget.filters,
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
              rows: 8,
              panel: true,
              builder: (context, answer) => switch (answer['refused']) {
                // Weighing it differently is offered under it, where the uses of capital are.
                final ApiException cause => NotWorkedOut(
                  told(context, 'capital.laid'),
                  cause,
                  act: _putAway(context),
                ),
                _ => _laid(context, desk, by, answer),
              },
            ),
          AsyncSection<Json>(
            load: desk.heard(() => desk.repository.capital(1)),
            rows: 6,
            panel: true,
            builder: (context, answer) => _asked(context, desk, answer),
          ),
        ],
      ),
    ],
  );

  Widget _putAway(BuildContext context) => TextButton(
    onPressed: () => setState(() => _by = null),
    child: Text(told(context, 'capital.close')),
  );

  Widget _laid(BuildContext context, GroupDesk desk, Json by, Json answer) {
    final worked = mapOf(answer['data']);
    final rows = rowsOf(worked['rows']);

    return GroupPart(
      title: told(context, 'capital.laid'),
      acts: Wrap(
        spacing: 8,
        children: [
          if (desk.writes && rows.isNotEmpty)
            ActBar(
              firm: false,
              first: keepOrder(context, desk, by, [
                for (final row in rows) mapOf(row['option'])['id'],
              ]),
            ),
          _putAway(context),
        ],
      ),
      children: [
        if (rows.isEmpty)
          NothingYet(told(context, 'capital.nothingToLay'))
        else
          LaidOptions(desk, worked, scope: answer.scope),
      ],
    );
  }

  Widget _asked(BuildContext context, GroupDesk desk, Json answer) {
    final called = calledIn(context, answer.scope['companies']);
    final options = rowsOf(answer['data']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        if (options.isNotEmpty)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: FilledButton(
              onPressed: () => _order(options, mapOf(answer['weights'])),
              child: Text(told(context, _by == null ? 'capital.order' : 'capital.orderAgain')),
            ),
          ),
        GroupPart(
          title: told(context, 'capital.asked'),
          children: [
            PagedRows(
              first: answer,
              page: desk.repository.capital,
              row: (one) => _OptionTile(
                one,
                company: called(one['company_id']),
                onTap: desk.tap(context, optionLink(one['id'], one['company_id'])),
              ),
              notes: (rows) => [if (rows.isNotEmpty) told(context, 'options.supposed')],
              empty: NothingYet(told(context, 'capital.none')),
            ),
          ],
        ),
      ],
    );
  }

  Future<void> _order(List<Json> options, Json weights) async {
    final by = await askForOrder(
      context,
      held: _by ?? {'currency': _likely(options)},
      weights: weights,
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
  static const _states = [
    'open',
    'draft',
    'asked',
    'withdrawn',
    'went_ahead',
    'turned_down',
    'all',
  ];

  static String _named(BuildContext context, String one) =>
      one == 'all' ? Strings.of(context)('app.all') : told(context, 'states.$one');

  /// It opens on those still open, and says so: the others stand one tab further.
  late String _state = _states.contains(widget.at['state']) ? widget.at['state']! : 'open';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.capitalOptions',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final options = CapitalOptionsRepository(subject.desk);
      final group = centerTap(
        context,
        '/strategy/portfolio/capital',
        auth: widget.auth,
        filters: widget.filters,
      );

      return [
        ProseText(told(context, 'options.subtitle')),
        CenterTabs(
          tabs: [for (final one in _states) (one, _named(context, one))],
          value: _state,
          onChanged: (one) => setState(() => _state = one),
        ),
        CenterList(
          key: ValueKey(_state),
          title: _named(context, _state),
          isNarrowed: _state != 'open',
          ask: (_, page) => options.all(_state, page),
          opening: _state == 'open'
              ? Opening.beside(
                  said: _named(context, 'open'),
                  whole: (_) => options.all('all', 1),
                  lead: () => setState(() => _state = 'all'),
                )
              : null,
          row: (one) => _OptionTile(
            one,
            onTap: centerTap(
              context,
              optionLink(one['id'], one['company_id']),
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
          none: (_, {required isNarrowed}) =>
              told(context, isNarrowed ? 'options.noneFound' : 'phone.noneOpen'),
          notes: (answer) => [
            if (rowsOf(answer['data']).isNotEmpty) told(context, 'options.supposed'),
          ],
        ),
        if (group != null) LinkLine(told(context, 'options.toGroup'), group),
        if (widget.auth.user?.can('strategy.prepare') ?? false)
          ProseText(
            told(context, 'phone.optionsOnTheWeb'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ];
    },
  );
}

/// One use of capital: what it takes and at worst, why, what the plan makes of it, and what it rests on. A
/// step here notes what was decided. It pays, reserves and moves nothing.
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
    regions: (context, subject) {
      final options = CapitalOptionsRepository(subject.desk);

      return [
        RecordSection(
          load: () => options.one(id),
          builder: (context, one) => _drawn(context, options, one),
        ),
      ];
    },
  );

  Widget _drawn(BuildContext context, CapitalOptionsRepository options, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (need, worst) = (Metric.from(one['need']), Metric.from(one['need_at_worst']));
    final (stated, worked) = (mapOrNull(one['stated']), mapOrNull(one['worked_out']));
    final writes = auth.user?.can('strategy.prepare') ?? false;
    final steps = [
      if (writes)
        for (final to in listOf(one['next'])) optionStep(context, options, one, '$to'),
    ];
    String t(String key, [Map<String, Object?>? args]) => told(context, 'option.$key', args);
    Widget? fact(String key, String? value) => value == null ? null : FactRow(t(key), value: value);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Semantics(
                header: true,
                child: Text(
                  isolated('${one['title']}'),
                  style: Theme.of(context).textTheme.titleLarge,
                ),
              ),
              ProseText(
                formats.facts([
                  told(context, 'acts.${one['act']}'),
                  told(context, 'subjects.${one['subject']}'),
                ]),
              ),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: StandsChip(told(context, 'states.${one['state']}'), one['state']),
              ),
              if (one['state_because'] case final String why when why.isNotEmpty)
                ProseText(isolated(why)),
              if (steps.isNotEmpty) ActBar(first: steps.first, others: steps.sublist(1)),
              if (writes && one['may_be_written'] == true)
                ProseText(
                  told(context, 'phone.optionsOnTheWeb'),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
            ],
          ),
        ),
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              CenterFigure(label: t('need'), figure: {'kind': 'money', 'metric': one['need']}),
              if (worst.isAvailable && '${worst.raw}' != '${need.raw}')
                CenterFigure(
                  label: t('needAtWorst'),
                  figure: {'kind': 'money', 'metric': one['need_at_worst']},
                ),
            ],
          ),
        ),
        SectionCard(
          title: t('because'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(isolated('${one['because'] ?? ''}')),
              ?fact('country', countryName(strings, one['country'])),
              ?fact('activity', nameOf(strings, one['activity_named'])),
              ?fact('begins', monthTold(context, one['begins_in'])),
              if (stated != null) ...[
                for (final key in const ['low', 'high'])
                  if (stated[key] != null)
                    ?fact(key, amountTold(context, stated[key], stated['currency'])),
                ?fact('basis', told(context, 'project.bases.${stated['basis']}')),
                if (stated['source'] case final String from when from.isNotEmpty)
                  ?fact('source', isolated(from)),
              ],
              ?fact(
                'written',
                t('by', {
                  'by': isolated('${one['written_by'] ?? notKnown(context)}'),
                  'day': formats.date(one['written_at'] as String?),
                }),
              ),
              if (one['asked_at'] case final String at) ?fact('asked', formats.dateTime(at)),
            ],
          ),
        ),
        if (worked != null)
          GroupPart(title: t('worked'), children: [ProjectFigures(worked)])
        else
          SectionCard(
            title: t('worked'),
            child: NothingYet(t(stated == null ? 'notSaid' : 'onlyAmount')),
          ),
        SectionCard(title: t('evidence'), child: EvidenceList(mapOrNull(one['evidence']))),
      ],
    );
  }
}
