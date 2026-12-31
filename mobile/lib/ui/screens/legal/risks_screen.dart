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
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'each_company.dart';
import 'paper_pieces.dart' show Desk;
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'risk_acts.dart';
import 'risk_forecast.dart';
import 'risk_form.dart';
import 'risk_lead.dart';
import 'risk_rows.dart';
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
      hasSides: true,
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
              forecast:
                  can('legal.view_financial_exposure') &&
                      !desk.every &&
                      desk.opensWhole('risk_picture')
                  ? RiskForecast(risksOf(desk))
                  : null,
            ),
          ),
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
    required this.forecast,
  });

  final Desk desk;
  final Map<String, String> view;
  final Map<String, String> only;

  /// The open risks found at any time, and what they come to. Null where they are of several
  /// companies, whose amounts are not added up.
  final Json first;
  final _Cost? cost;

  /// What penalties would come to, for whoever may see amounts, of one company.
  final Widget? forecast;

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

  List<(String, String, String?)> _stretches(Strings strings) => [
    for (final stretch in const [_any, 'months12', 'year', 'quarter'])
      (stretch, strings('legal.risk.foundWhen.$stretch'), null),
  ];

  Future<void> _pickFound() async {
    final strings = Strings.of(context);
    final stretch = await showChoiceSheet<String>(
      context,
      title: strings('legal.risk.found'),
      value: _found,
      choices: _stretches(strings),
    );
    if (stretch != null && mounted) setState(() => _found = stretch);
  }

  /// When the risks were found: it holds for the figure and the grid as well as for the rows.
  Widget _foundPick() {
    final strings = Strings.of(context);

    return ScopePick(
      label: strings('legal.risk.found'),
      value: strings('legal.risk.foundWhen.$_found'),
      sign: Signs.calendar,
      isBare: _found == _any && widget.cost != null,
      onTap: _pickFound,
      onClear: _found == _any ? null : () => setState(() => _found = _any),
    );
  }

  /// Nothing was ever recorded for this one company: the piece that leads says so, and there is neither a register to
  /// narrow nor an amount to explain.
  bool get _isBare =>
      widget.cost != null &&
      _found == _any &&
      _filters.isEmpty &&
      widget.view.isEmpty &&
      rowsOf(widget.first['data']).isEmpty &&
      hiddenIn(widget.first) == 0;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final meta = mapOf(widget.first['meta']);
      final (here, elsewhere) = (rowsOf(meta['always_shown']), rowsOf(meta['critical_elsewhere']));
      final confirmed = here.isEmpty && elsewhere.isEmpty
          ? null
          : (Cuts? grip) => ConfirmedRisks(
              here,
              desk: widget.desk,
              elsewhere: elsewhere,
              grip: grip,
              onOpen: _open,
              onEntity: widget.desk.filters.legal.chooseEntity,
            );
      final hasLead = widget.cost != null || widget.desk.every;
      final isWide = room.maxWidth >= Sides.from;

      // An adviser who was not given all of them together reads the ones that were assigned.
      final top = !hasLead
          ? [if (confirmed != null) confirmed(null)]
          : isWide
          ? [_lead(null)]
          : gripped(context, above: _lead, below: confirmed);
      final behind = [
        if (widget.cost case final cost? when !_isBare)
          if (_found == _any)
            BehindTheCost(cost.$1, cost.$2, onOpen: _open, onCell: _showCell)
          else
            AsyncSection<_Cost>(
              key: ValueKey(_found),
              load: () => _costOf(widget.desk, _found, widget.view),
              panel: true,
              rows: 3,
              builder: (context, read) =>
                  BehindTheCost(read.$1, read.$2, onOpen: _open, onCell: _showCell),
            ),
        ?widget.forecast,
        _Notes([
          if (widget.desk.every) Strings.of(context)('legal.risk.oneByOne'),
          inLanguage(Strings.of(context), meta['note'], meta['note_ar']),
          Strings.of(context)('legal.risk.independentJudgements'),
        ]),
      ];

      if (!isWide) {
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [...top, if (!_isBare) _file(), ...behind],
        );
      }

      return Sides([
        ...top,
        if (hasLead && confirmed != null) Aside(confirmed(null)),
        if (!_isBare) _file(),
        for (final piece in behind) Aside(piece),
      ]);
    },
  );

  /// What they may cost over the grid of one company, or what each of several has.
  Widget _lead(Cuts? grip) {
    if (widget.cost case final cost?) {
      if (_found == _any) return _cost(cost, grip);

      return AsyncSection<_Cost>(
        key: ValueKey(_found),
        load: () => _costOf(widget.desk, _found, widget.view),
        panel: true,
        builder: (context, read) => _cost(read, grip),
      );
    }
    if (_found == _any) return _each(widget.first, grip);

    return AsyncSection<Json>(
      key: ValueKey(_found),
      load: () => _risks.list({...widget.view, ..._asked(const {}, _found), 'per_page': '1'}),
      panel: true,
      builder: (context, read) => _each(read, grip),
    );
  }

  /// The register, with what narrows it at its head.
  Widget _file() {
    final strings = Strings.of(context);
    final said = _said(strings);

    return Tile(
      key: _list,
      title: strings('legal.risk.register'),
      beside: RoundAct(Signs.tune, says: strings('filters.title'), onPressed: _more),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (said.isNotEmpty || widget.cost == null)
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                if (widget.cost == null) _foundPick(),
                for (final MapEntry(key: name, value: words) in said.entries)
                  ScopePick(
                    label: words,
                    value: words,
                    onTap: _more,
                    onClear: () => _narrow({..._filters, name: ''}),
                  ),
              ],
            ),
          if (_found == _any && _filters.isEmpty)
            _rows(widget.first, narrowed: widget.view.isNotEmpty)
          else
            AsyncSection<Json>(
              key: ValueKey('$_found $_filters'),
              load: _chosen,
              rows: 5,
              builder: (context, read) => _rows(read, narrowed: true),
            ),
          if (_filters.length > 1)
            LeadsOn.more(strings('legal.frame.clearFilters'), () => _narrow(const {})),
        ],
      ),
    );
  }

  Widget _rows(Json answer, {required bool narrowed}) => RiskRows(
    answer,
    desk: widget.desk,
    narrowed: narrowed,
    page: _ask,
    onOpen: _open,
    onAll: () => _narrow({..._filters, 'show': 'all'}),
  );

  /// What is open at each company, whatever the register below is narrowed to.
  Widget _each(Json read, Cuts? grip) {
    final strings = Strings.of(context);

    return EachCompany(
      mapOf(read['meta']),
      desk: widget.desk,
      below: grip,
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

  Widget _cost(_Cost read, Cuts? grip) => WhatTheyMayCost(
    read.$1,
    read.$2,
    grip: grip,
    nothing: _isBare ? Strings.of(context)('legal.risk.noneRecorded') : null,
    found: _foundPick(),
    onLate: () => _show(const {'passed': '1'}),
    onCell: _showCell,
  );

  void _showCell(Json cell) =>
      _show({'severity': '${cell['severity']}', 'likelihood': '${cell['likelihood']}'});
}

/// How the records are read, for whoever asks.
class _Notes extends StatelessWidget {
  const _Notes(this.notes);

  final List<String?> notes;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.quiet,
    padding: const EdgeInsets.symmetric(horizontal: 18),
    child: SmallWords(notes),
  );
}
