/// What has gone wrong at one legal entity or may: what it could cost, where it is worst, and every
/// risk on the register. The register can be read over every company at once; what it could cost and
/// where it is worst are of one company, and are not added up.
///
/// What an authority has imposed and what a rule might yet charge are two figures and never one:
/// the first is owed and the second may never be.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'each_company.dart';
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'paper_pieces.dart';
import 'risk_acts.dart';
import 'risk_forecast.dart';
import 'risk_form.dart';
import 'risk_grid.dart';
import 'risk_screen.dart';
import 'risk_words.dart';
import 'searched_list.dart';

class RisksScreen extends StatefulWidget {
  const RisksScreen({super.key, required this.auth, required this.filters, this.only = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// The part of the register a link was about.
  final Map<String, String> only;

  @override
  State<RisksScreen> createState() => _RisksScreenState();
}

class _RisksScreenState extends State<RisksScreen> {
  final _register = GlobalKey<_RegisterState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final can = widget.auth.user?.can ?? (_) => false;

    return LegalPage(
      module: LegalModule.risks,
      title: strings('legal.risk.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      several: true,
      follows: const {ViewPart.place, ViewPart.form},
      floatingAction: can('legal.manage_obligations')
          ? MainButton(strings('legal.risk.record'), () => _register.currentState?.record)
          : null,
      regions: (context, subject) {
        final desk = deskOf(subject, widget.auth, widget.filters);

        return [
          AsyncSection<(Json, _Cost?)>(
            load: () => bothOf(
              risksOf(desk)
                  .list({...subject.view, ..._asked(const {}, _any)})
                  .then(
                    (answer) => withWhatIsHidden(
                      answer,
                      () => risksOf(desk).list({
                        ...subject.view,
                        ..._asked(const {'show': 'all'}, _any),
                      }),
                    ),
                  ),
              desk.every || !desk.opensWhole('risk_picture')
                  ? Future.value()
                  : _costOf(desk, _any, subject.view),
            ),
            panel: true,
            rows: 4,
            builder: (context, read) => _Register(
              key: _register,
              desk: desk,
              view: subject.view,
              first: read.$1,
              cost: read.$2,
              only: widget.only,
            ),
          ),
          if (can('legal.view_financial_exposure') &&
              !desk.every &&
              desk.opensWhole('risk_picture'))
            RiskForecast(risksOf(desk)),
        ];
      },
    );
  }
}

const _any = 'any';

/// What the open risks come to, and how many there are of each severity and likelihood.
typedef _Cost = (Json exposure, Json grid);

Future<_Cost> _costOf(Desk desk, String found, Map<String, String> view) {
  final (from, to) = (foundFrom(found, today()), today());

  return bothOf(risksOf(desk).exposure(from, to, view), risksOf(desk).grid(from, to, view));
}

/// The register as the server is asked for it. Open ones only, until somebody asks for others.
Map<String, String> _asked(Map<String, String> filters, String found) => {
  for (final MapEntry(key: name, :value) in filters.entries)
    if (name != 'show' && name != 'passed') name: value,
  if (filters['show'] != 'all') 'open': filters['show'] == 'closed' ? '0' : '1',
  if (filters['passed'] != null) 'overdue': '1',
  if (found != _any) ...{'detected_from': foundFrom(found, today()), 'detected_to': today()},
};

class _Register extends StatefulWidget {
  const _Register({
    super.key,
    required this.desk,
    required this.view,
    required this.first,
    required this.cost,
    required this.only,
  });

  final Desk desk;
  final Map<String, String> view;
  final Map<String, String> only;

  /// The open risks found at any time, and what they come to. Null where they are of several
  /// companies, whose amounts are not added up.
  final Json first;
  final _Cost? cost;

  @override
  State<_Register> createState() => _RegisterState();
}

class _RegisterState extends State<_Register> with Acts {
  final _list = GlobalKey();

  String _found = _any;
  late Map<String, String> _filters = widget.only;

  RisksRepository get _risks => risksOf(widget.desk);

  Future<void> _open(Json risk) async {
    await widget.desk.openUnder(
      context,
      risk,
      (desk) => RiskScreen(desk: desk, id: idOf(risk['id'])),
      title: Strings.of(context)('legal.risk.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<Json> _ask(int page) => _listed(_filters, page);

  Future<Json> _listed(Map<String, String> filters, int page) =>
      _risks.list({...widget.view, ..._asked(filters, _found), if (page > 1) 'page': '$page'});

  /// The first page of what is chosen, and what the opening on open ones hides of it.
  Future<Json> _chosen() async {
    final answer = await _ask(1);

    return _filters.containsKey('show')
        ? answer
        : withWhatIsHidden(answer, () => _listed({..._filters, 'show': 'all'}, 1));
  }

  /// The people and the places on the form are asked for when somebody opens it.
  Future<void> record() async {
    var (places, people) = (const <Json>[], const <Json>[]);
    final ready = await act(() async {
      (places, people) = await bothOf(
        placesOnFile(widget.desk.auth.api),
        widget.desk.holders('risk_corrective_action'),
      );
    });
    if (!mounted) return;
    if (!ready) return sayDone(context, refusals.first);

    final risk = await showSheet<Json>(
      context,
      RiskForm(context, widget.desk, places: places, people: people).toRecord(),
    );
    if (risk != null && mounted) await _open(risk);
  }

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  void _show(Map<String, String> filters) {
    _narrow(filters);
    bringIntoView(_list);
  }

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice(
            'show',
            strings('legal.risk.show.label'),
            worded(const ['closed', 'all'], (one) => strings('legal.risk.show.$one')),
            hint: strings('legal.risk.show.open'),
          ),
          FormAsk.choice(
            'severity',
            strings('legal.risk.severityLabel'),
            worded(severities, (one) => strings('legal.risk.severity.$one')),
            hint: strings('legal.risk.anySeverity'),
          ),
          FormAsk.choice(
            'likelihood',
            strings('legal.risk.likelihoodLabel'),
            worded(likelihoods, (one) => strings('legal.risk.likelihood.$one')),
            hint: strings('legal.risk.anyLikelihood'),
          ),
          FormAsk.choice(
            'determination',
            strings('legal.risk.standing'),
            worded(standings, (one) => strings('legal.risk.determination.$one')),
            hint: strings('legal.risk.anyStanding'),
          ),
          FormAsk.choice(
            'passed',
            strings('legal.risk.deadline'),
            worded(const ['1'], (_) => strings('legal.risk.onlyPassed')),
            hint: strings('legal.risk.anyDeadline'),
          ),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
    }
  }

  Map<String, String> _said(Strings strings) => {
    for (final MapEntry(key: name, :value) in _filters.entries)
      name: switch (name) {
        'show' => strings('legal.risk.show.$value'),
        'severity' => strings('legal.risk.severity.$value'),
        'likelihood' => strings('legal.risk.likelihood.$value'),
        'determination' => strings('legal.risk.determination.$value'),
        _ => strings('legal.risk.onlyPassed'),
      },
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(widget.first['meta']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if ((rowsOf(meta['always_shown']), rowsOf(meta['critical_elsewhere']))
            case (final here, final elsewhere) when here.isNotEmpty || elsewhere.isNotEmpty)
          _Critical(
            here,
            desk: widget.desk,
            elsewhere: elsewhere,
            onOpen: _open,
            onEntity: widget.desk.filters.legal.chooseEntity,
          ),
        // Its name stands on its own edge, clear of the card above.
        Padding(
          padding: const EdgeInsets.only(top: 4),
          child: ChoiceMenu<String>(
            label: strings('legal.risk.found'),
            value: _found,
            choices: [
              for (final stretch in const [_any, 'months12', 'year', 'quarter'])
                (stretch, strings('legal.risk.foundWhen.$stretch')),
            ],
            onChanged: (stretch) => setState(() => _found = stretch ?? _any),
          ),
        ),
        // Both are in hand already for the question the page opens on.
        if (widget.cost case final cost?)
          if (_found == _any)
            _cost(cost)
          else
            AsyncSection<_Cost>(
              key: ValueKey(_found),
              load: () => _costOf(widget.desk, _found, widget.view),
              panel: true,
              builder: (context, read) => _cost(read),
            )
        // An adviser who was not given all of them together reads the ones that were assigned.
        else if (widget.desk.every) ...[
          if (_found == _any)
            _each(widget.first)
          else
            AsyncSection<Json>(
              key: ValueKey(_found),
              load: () =>
                  _risks.list({...widget.view, ..._asked(const {}, _found), 'per_page': '1'}),
              panel: true,
              builder: (context, read) => _each(read),
            ),
          ProseText(strings('legal.risk.oneByOne'), style: Theme.of(context).textTheme.bodySmall),
        ],
        FoundList(
          key: _list,
          title: strings('legal.risk.register'),
          onAll: _filters.isEmpty ? null : () => _narrow(const {}),
          all: strings('legal.frame.clearFilters'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                child: NarrowedBy(
                  said: _said(strings),
                  onMore: _more,
                  onDrop: (name) => _narrow({..._filters, name: ''}),
                ),
              ),
              if (_found == _any && _filters.isEmpty)
                _rows(widget.first, narrowed: widget.view.isNotEmpty)
              else
                AsyncSection<Json>(
                  key: ValueKey('$_found $_filters'),
                  load: _chosen,
                  builder: (context, read) => _rows(read, narrowed: true),
                ),
            ],
          ),
        ),
        ExplainNotes([
          inLanguage(strings, meta['note'], meta['note_ar']),
          inLanguage(strings, widget.cost?.$1['caveat'], widget.cost?.$1['caveat_ar']),
          strings('legal.risk.independentJudgements'),
        ]),
      ],
    );
  }

  Widget _rows(Json answer, {required bool narrowed}) => _Rows(
    answer,
    desk: widget.desk,
    narrowed: narrowed,
    page: _ask,
    onOpen: _open,
    onAll: () => _narrow({..._filters, 'show': 'all'}),
  );

  /// What is open at each company, whatever the register below is narrowed to.
  Widget _each(Json read) {
    final strings = Strings.of(context);

    return EachCompany(
      mapOf(read['meta']),
      desk: widget.desk,
      figures: [
        for (final (name, count, tone) in const [
          ('openRisks', 'open', null),
          ('criticalTitle', 'critical', Urgency.danger),
          ('proposals', 'proposals', null),
        ])
          (label: strings('legal.risk.$name'), count: (counts) => counts[count], tone: tone),
      ],
    );
  }

  Widget _cost(_Cost read) => _WhatItCosts(
    read.$1,
    read.$2,
    onOpen: _open,
    onLate: () => _show(const {'passed': '1'}),
    onCell: (cell) =>
        _show({'severity': '${cell['severity']}', 'likelihood': '${cell['likelihood']}'}),
  );
}

/// The critical breaches somebody or an authority has confirmed and that are still open.
///
/// Above every filter, because a filter that hid one would look exactly like the breach being over.
class _Critical extends StatelessWidget {
  const _Critical(
    this.risks, {
    required this.desk,
    required this.elsewhere,
    required this.onOpen,
    required this.onEntity,
  });

  final List<Json> risks;
  final Desk desk;

  /// `[{legal_entity_id, legal_entity, legal_entity_ar, count}]`: the reader's other entities.
  final List<Json> elsewhere;
  final ValueChanged<Json> onOpen;
  final ValueChanged<int> onEntity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final danger = toneColor(context, Urgency.danger);
    final shape = theme.cardTheme.shape;

    return Card(
      clipBehavior: Clip.antiAlias,
      shape: shape is RoundedRectangleBorder && danger != null
          ? shape.copyWith(side: BorderSide(color: danger))
          : shape,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    strings('legal.risk.criticalTitle'),
                    style: theme.textTheme.titleMedium?.copyWith(color: danger),
                  ),
                ),
                Text(strings('legal.risk.criticalNote'), style: theme.textTheme.bodySmall),
              ],
            ),
          ),
          for (final risk in risks) ...[
            const Divider(),
            PanelRow(
              onTap: () => onOpen(risk),
              children: [
                _RiskName(risk),
                if (desk.whose(strings, risk) case final whose?) WhoseLine(whose),
                if (risk['statutory_deadline'] == null)
                  Text(
                    strings('legal.risk.determinationNote.${risk['determination']}'),
                    style: theme.textTheme.bodySmall,
                  )
                else
                  LegalDeadline(risk),
                // That the amounts are withheld is said once, beside the figure they would lead to.
                if (risk['exposure_withheld'] != true) PenaltyAmount(risk),
              ],
            ),
          ],
          for (final one in elsewhere) ...[
            const Divider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  ProseText(
                    strings.plural('legal.risk.criticalElsewhere', (one['count'] as num).toInt(), {
                      'entity': _entity(strings, one),
                    }),
                    style: theme.textTheme.bodyMedium,
                  ),
                  LinkText(
                    strings('legal.risk.openThere', {'entity': _entity(strings, one)}),
                    onTap: () => onEntity(idOf(one['legal_entity_id'])),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  static String _entity(Strings strings, Json one) =>
      named(inLanguage(strings, one['legal_entity'], one['legal_entity_ar']));
}

/// What the open risks may cost, what has been imposed already, and where they are worst.
class _WhatItCosts extends StatelessWidget {
  const _WhatItCosts(
    this.money,
    this.grid, {
    required this.onOpen,
    required this.onLate,
    required this.onCell,
  });

  /// `GET /legal/entities/{entity}/penalty-exposure` and its grid of the same days.
  final Json money;
  final Json grid;
  final ValueChanged<Json> onOpen;
  final VoidCallback onLate;
  final ValueChanged<Json> onCell;

  bool get _seesMoney => money['may_read_financial_exposure'] != false;

  /// How much of the register the figure stands on, and what it leaves out.
  List<String> _scope(Strings strings) {
    final out = mapOf(money['excluded']);
    final unpriced = mapOf(out['no_amount']);
    int number(Object? of) => (of as num?)?.toInt() ?? 0;

    final noRule = number(unpriced['no_rate_rule_in_force']);
    final unrecorded = [
      for (final MapEntry(key: reason, :value) in unpriced.entries)
        if (reason != 'no_rate_rule_in_force') number(value),
    ].fold(0, (sum, one) => sum + one);

    return [
      if (money['counted'] != null) strings.plural('legal.risk.lookedAt', number(money['counted'])),
      if (noRule > 0) strings.plural('legal.risk.noAmountRule', noRule),
      if (unrecorded > 0) strings.plural('legal.risk.noAmountRecorded', unrecorded),
      if (number(out['unverified']) case final left when left > 0)
        strings.plural('legal.risk.leftOutProposed', left),
      if (number(out['closed']) case final left when left > 0)
        strings.plural('legal.risk.leftOutClosed', left),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final danger = toneColor(context, Urgency.danger);
    final late = counted(grid['overdue']);
    final places = rowsOf(money['by_jurisdiction']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (_seesMoney)
          LeadFigure(
            label: strings('legal.risk.potential'),
            metric: Metric.from(money['potential']),
            scope: [for (final line in _scope(strings)) ProseText(line, style: small)],
          )
        else
          LeadFigure(
            label: strings('legal.risk.openRisks'),
            metric: counted(grid['counted']),
            kind: MetricKind.count,
            scope: [Text(strings('legal.risk.moneyWithheld'), style: small)],
          ),
        FigureStrip(
          figures: [
            if (_seesMoney) ...[
              Figure(strings('legal.risk.imposed'), Metric.from(money['imposed']), tone: danger),
              Figure(
                strings('legal.risk.openRisks'),
                counted(grid['counted']),
                kind: MetricKind.count,
              ),
            ],
            Figure(
              strings('legal.risk.pastDeadline'),
              late,
              kind: MetricKind.count,
              tone: danger,
              onTap: late.decimal?.isZero ?? true ? null : onLate,
            ),
            Figure(
              strings('legal.risk.proposals'),
              counted(grid['proposed']),
              kind: MetricKind.count,
            ),
          ],
        ),
        // Both of these are about how the amounts come together, and say nothing to a reader who may
        // not see one.
        for (final group
            in _seesMoney ? rowsOf(mapOf(money['excluded'])['mutually_exclusive']) : const <Json>[])
          Panel(
            title: strings('legal.risk.onlyOne'),
            note: strings(
              group['because'] == 'undecided' ? 'legal.risk.undecided' : 'legal.risk.governed',
            ),
            rows: [
              for (final reading in rowsOf(group['alternatives']))
                PanelRow(
                  onTap: () => onOpen({'id': reading['risk_id']}),
                  children: [
                    _RiskName(reading),
                    MetricText(Metric.from(reading['penalty']), strong: true),
                  ],
                ),
            ],
          ),
        if (_seesMoney && places.length > 1)
          Panel(
            title: strings('legal.risk.byPlace'),
            rows: [
              for (final place in places)
                PanelRow(
                  children: [
                    Text(
                      inLanguage(strings, place['jurisdiction'], place['jurisdiction_ar']) ??
                          strings('legal.risk.placeUnknown'),
                      style: Theme.of(context).textTheme.labelLarge,
                    ),
                    for (final (name, label) in const [
                      ('potential', 'legal.risk.potential'),
                      ('imposed', 'legal.risk.imposed'),
                    ])
                      FigureRow(
                        start: Text(strings(label), style: small),
                        end: MetricText(Metric.from(place[name])),
                      ),
                  ],
                ),
            ],
          ),
        RiskGrid(grid, onOpen: onCell),
      ],
    );
  }
}

/// A risk by its title, or that its title names somebody this reader may not see.
class _RiskName extends StatelessWidget {
  const _RiskName(this.risk);

  final Json risk;

  @override
  Widget build(BuildContext context) => Text(switch (titleOf(Strings.of(context), risk)) {
    null => Strings.of(context)('legal.risk.titleWithheld'),
    final title => written(title),
  }, style: Theme.of(context).textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600));
}

/// The risks a question found, the gravest first. The first few, and all of them on request; those of
/// several companies come a page at a time.
class _Rows extends StatefulWidget {
  const _Rows(
    this.answer, {
    required this.desk,
    required this.narrowed,
    required this.page,
    required this.onOpen,
    required this.onAll,
  });

  final Json answer;
  final Desk desk;
  final bool narrowed;
  final Future<Json> Function(int page) page;

  /// Leads to those the list hides as it opens.
  final VoidCallback onAll;
  final ValueChanged<Json> onOpen;

  @override
  State<_Rows> createState() => _RowsState();
}

class _RowsState extends State<_Rows> {
  static const _few = 8;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final rows = rowsOf(widget.answer['data']);

    if (hiddenIn(widget.answer) > 0) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(16, 20, 16, 28),
        child: HiddenByOpening(
          hiddenIn(widget.answer),
          opensWith: strings('legal.risk.show.open'),
          onAll: widget.onAll,
        ),
      );
    }

    if (rows.isEmpty) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(16, 20, 16, 28),
        child: StateBlock(
          state: LoadState.empty,
          body: strings(
            widget.narrowed
                ? 'legal.risk.noneMatch'
                : widget.desk.fromOutside
                ? 'legal.portal.assigned.none'
                : 'legal.risk.noneRecorded',
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (mapOf(widget.answer['meta'])['may_read_parties'] == false)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: Text(strings('legal.risk.partiesWithheld'), style: theme.textTheme.bodySmall),
          ),
        if (widget.desk.every)
          PagedRows(first: widget.answer, page: widget.page, row: (risk) => _row(context, risk))
        else
          for (final risk in _all ? rows : rows.take(_few)) ...[
            const Divider(),
            _row(context, risk),
          ],
        if (!widget.desk.every && !_all && rows.length > _few) ...[
          const Divider(),
          TextButton(
            style: TextButton.styleFrom(minimumSize: const Size.fromHeight(48)),
            onPressed: () => setState(() => _all = true),
            child: Text(
              strings('legal.risk.showAll', {'n': formatsOf(context).count(rows.length)}),
            ),
          ),
        ],
      ],
    );
  }

  Widget _row(BuildContext context, Json risk) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    return PanelRow(
      onTap: () => widget.onOpen(risk),
      children: [
        _RiskName(risk),
        if (widget.desk.whose(strings, risk) case final whose?) WhoseLine(whose),
        RiskMarks(risk),
        Text(whereAndWhen(strings, risk), style: small),
        if (risk['exposure_withheld'] != true) PenaltyAmount(risk, labelled: true),
        if (risk['statutory_deadline'] != null) LegalDeadline(risk),
        Text(
          together(strings, [
            strings('legal.risk.remediation.${risk['remediation_state']}'),
            risk['responsible'] == null
                ? strings('legal.risk.nobodyHasIt')
                : named(risk['responsible']),
          ]),
          style: small,
        ),
      ],
    );
  }
}
