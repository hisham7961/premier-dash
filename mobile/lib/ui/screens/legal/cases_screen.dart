/// The case file of one legal entity, or of every one the reader may open: which matter has to be
/// answered first, and every one there is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'case_acts.dart';
import 'case_lead.dart';
import 'case_rows.dart';
import 'case_screen.dart';
import 'each_company.dart';
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'paper_pieces.dart' show Desk;
import 'report_line.dart';
import 'searched_list.dart';

class CasesScreen extends StatefulWidget {
  const CasesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CasesScreen> createState() => _CasesScreenState();
}

class _CasesScreenState extends State<CasesScreen> {
  final _file = GlobalKey<_FileState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.cases,
      title: strings('legal.case.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      several: true,
      hasSides: true,
      follows: const {ViewPart.place, ViewPart.form},
      mainAct: widget.auth.user?.can('legal.manage_obligations') ?? false
          ? MainButton(strings('legal.case.open'), () => _file.currentState?.open)
          : null,
      regions: (context, subject) {
        final desk = deskOf(subject, widget.auth, widget.filters);

        return [
          AsyncSection<Json>(
            load: () async => withWhatIsHidden(
              await casesOf(desk).list({...subject.view, ..._asked(const {})}),
              () => casesOf(desk).list({
                ...subject.view,
                ..._asked(const {'show': 'all'}),
              }),
            ),
            panel: true,
            rows: 4,
            builder: (context, read) =>
                _File(key: _file, desk: desk, view: subject.view, first: read),
          ),
        ];
      },
    );
  }
}

/// The file as the server is asked for it. Open cases only, until somebody asks for others.
Map<String, String> _asked(Map<String, String> filters) => {
  for (final MapEntry(key: name, :value) in filters.entries)
    if (name != 'show' && name != 'passed') name: value,
  if (filters['show'] != 'all') 'open': filters['show'] == 'closed' ? '0' : '1',
  if (filters['passed'] != null) 'overdue': '1',
};

class _File extends StatefulWidget {
  const _File({super.key, required this.desk, required this.view, required this.first});

  final Desk desk;
  final Map<String, String> view;

  /// The open cases, by the day each has to be answered.
  final Json first;

  @override
  State<_File> createState() => _FileState();
}

class _FileState extends State<_File> with Acts {
  final _list = GlobalKey();
  Map<String, String> _filters = const {};

  Future<void> _read(Json one) async {
    await widget.desk.openUnder(
      context,
      one,
      (desk) => CaseScreen(desk: desk, id: idOf(one['id'])),
      title: Strings.of(context)('legal.case.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<Json> _ask(int page) => _listed(_filters, page);

  Future<Json> _listed(Map<String, String> filters, int page) =>
      casesOf(widget.desk)
          .list({...widget.view, ..._asked(filters), if (page > 1) 'page': '$page'});

  /// The first page of what is chosen, and what the opening on open ones hides of it.
  Future<Json> _chosen() async {
    final answer = await _ask(1);

    return _filters.containsKey('show')
        ? answer
        : withWhatIsHidden(answer, () => _listed({..._filters, 'show': 'all'}, 1));
  }

  Future<void> open() async {
    Object? made;
    final asked = await act(() async {
      made = await sheetOf(
        context,
        () => caseChoices(widget.desk),
        (choices) => caseSheet(Strings.of(context), widget.desk, choices),
      );
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read({'id': id});
  }

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        mayWait: const {'posture', 'forum'},
        waitsUnder: strings('legal.frame.moreFilters'),
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice(
            'show',
            strings('legal.risk.show.label'),
            worded(const ['closed', 'all'], (one) => strings('legal.risk.show.$one')),
            hint: strings('legal.risk.show.open'),
          ),
          FormAsk.choice(
            'type',
            strings('legal.case.kind'),
            worded(caseTypes, (one) => strings('legal.risk.caseType.$one')),
            hint: strings('legal.case.anyKind'),
          ),
          FormAsk.choice(
            'stage',
            strings('legal.case.stage'),
            worded(caseStages, (one) => strings('legal.risk.caseStage.$one')),
            hint: strings('legal.case.anyStage'),
          ),
          FormAsk.choice(
            'posture',
            strings('legal.case.side'),
            worded(sides, (one) => strings('legal.risk.casePosture.$one')),
            hint: strings('legal.case.anySide'),
          ),
          FormAsk.choice(
            'forum',
            strings('legal.case.heardBy'),
            worded(forums, (one) => strings('legal.risk.caseForumKind.$one')),
            hint: strings('legal.case.anyForum'),
          ),
          FormAsk.choice(
            'passed',
            strings('legal.case.nextDate'),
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
        'type' => strings('legal.risk.caseType.$value'),
        'stage' => strings('legal.risk.caseStage.$value'),
        'posture' => strings('legal.risk.casePosture.$value'),
        'forum' => strings('legal.risk.caseForumKind.$value'),
        _ => strings('legal.risk.onlyPassed'),
      },
  };

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final strings = Strings.of(context);
      final isWide = room.maxWidth >= Sides.from;
      final desk = widget.desk;
      final meta = mapOf(widget.first['meta']);
      final open = rowsOf(widget.first['data']);
      final late = [
        for (final one in open)
          if (one['is_overdue'] == true) one,
      ];
      final count = desk.every ? null : countIn(meta['overdue']);
      final isAnyLate = late.isNotEmpty || (count ?? 0) > 0;
      final hasNothing = desk.every ? !anyHas(meta, 'open') : meta['open'] == 0;
      // Where nothing was ever recorded there is no register to narrow, and the piece that leads says so.
      final isBare =
          hasNothing &&
          open.isEmpty &&
          hiddenIn(widget.first) == 0 &&
          _filters.isEmpty &&
          widget.view.isEmpty;

      Widget leads(Cuts? grip) => NextDayOfCases(
        open,
        desk: desk,
        onOpen: _read,
        hasNothing: hasNothing,
        nothing: isBare
            ? strings(desk.fromOutside ? 'legal.portal.assigned.none' : 'legal.case.noneRecorded')
            : null,
        counts: desk.every ? const {} : meta,
        grip: grip,
      );
      Widget passed(Cuts? grip) => LateCases(
        late,
        count: count,
        desk: desk,
        onOpen: _read,
        onAll: () {
          _narrow(const {'passed': '1'});
          bringIntoView(_list);
        },
        grip: grip,
      );
      final report = reportLine(
        context,
        'legal_cases',
        auth: desk.auth,
        filters: desk.filters,
        of: desk.entity,
        every: desk.every,
        isFoot: true,
      );
      final behind = [
        if (desk.every) _each(meta),
        // It stands at the foot of the register, and by itself only where there is none.
        if (isBare && report != null) RowPanel(children: [report]),
      ];
      final file = isBare
          ? null
          : _register(
              above: {for (final one in late.take(LateCases.most)) one['id']},
              report: report,
            );

      if (!isWide) {
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ...gripped(context, above: leads, below: isAnyLate ? passed : null),
            ?file,
            ...behind,
          ],
        );
      }

      return Sides([
        leads(null),
        if (isAnyLate) Aside(passed(null)),
        ?file,
        for (final piece in behind) Aside(piece),
      ]);
    },
  );

  /// The register, with what narrows it at its head.
  Widget _register({required Set<Object?> above, Widget? report}) {
    final strings = Strings.of(context);
    final said = _said(strings);

    return Tile(
      key: _list,
      title: strings('legal.case.list'),
      beside: RoundAct(Signs.tune, says: strings('filters.title'), onPressed: _more),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (said.isNotEmpty)
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final MapEntry(key: name, value: words) in said.entries)
                  ScopePick(
                    label: words,
                    value: words,
                    onTap: _more,
                    onClear: () => _narrow({..._filters, name: ''}),
                  ),
              ],
            ),
          if (_filters.isEmpty)
            _rows(widget.first, narrowed: widget.view.isNotEmpty, above: above)
          else
            AsyncSection<Json>(
              key: ValueKey('$_filters'),
              load: _chosen,
              rows: 5,
              builder: (context, read) => _rows(read, narrowed: true),
            ),
          if (_filters.length > 1)
            LeadsOn.more(strings('legal.frame.clearFilters'), () => _narrow(const {})),
          ?report,
        ],
      ),
    );
  }

  Widget _rows(Json answer, {required bool narrowed, Set<Object?> above = const {}}) => CaseRows(
    answer,
    desk: widget.desk,
    narrowed: narrowed,
    page: _ask,
    onOpen: _read,
    onAll: () => _narrow({..._filters, 'show': 'all'}),
    above: above,
  );

  /// What each company has, a line a company.
  Widget _each(Json meta) {
    final strings = Strings.of(context);

    return EachCompany(
      meta,
      desk: widget.desk,
      rank: Rank.usual,
      figures: [
        for (final (name, count, tone) in const [
          ('openCases', 'open', null),
          ('late', 'overdue', Urgency.danger),
          ('withoutDeadline', 'no_deadline', null),
          ('proposals', 'proposals', null),
        ])
          (label: strings('legal.case.$name'), count: (counts) => counts[count], tone: tone),
      ],
    );
  }
}
