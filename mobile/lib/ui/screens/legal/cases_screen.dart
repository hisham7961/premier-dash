/// The case file of one legal entity, or of every one the reader may open: which matter has to be
/// answered first, and every one there is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/panes.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'case_acts.dart';
import 'case_screen.dart';
import 'each_company.dart';
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'paper_pieces.dart';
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
      follows: const {ViewPart.place, ViewPart.form},
      floatingAction: widget.auth.user?.can('legal.manage_obligations') ?? false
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
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(widget.first['meta']);
    final danger = toneColor(context, Urgency.danger);
    final late = counted(meta['overdue']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _lead(context, strings),
        if (widget.desk.every)
          EachCompany(
            meta,
            desk: widget.desk,
            figures: [
              for (final (name, count, tone) in const [
                ('openCases', 'open', null),
                ('late', 'overdue', Urgency.danger),
                ('withoutDeadline', 'no_deadline', null),
                ('proposals', 'proposals', null),
              ])
                (label: strings('legal.case.$name'), count: (counts) => counts[count], tone: tone),
            ],
          )
        else
          FigureStrip(
            figures: [
              StripFigure(
                strings('legal.case.openCases'),
                counted(meta['open']),
                kind: MetricKind.count,
              ),
              StripFigure(
                strings('legal.case.late'),
                late,
                kind: MetricKind.count,
                tone: danger,
                onTap: late.decimal?.isZero ?? true
                    ? null
                    : () {
                        _narrow(const {'passed': '1'});
                        bringIntoView(_list);
                      },
              ),
              StripFigure(
                strings('legal.case.withoutDeadline'),
                counted(meta['no_deadline']),
                kind: MetricKind.count,
              ),
              StripFigure(
                strings('legal.case.proposals'),
                counted(meta['proposals']),
                kind: MetricKind.count,
              ),
            ],
          ),
        FoundList(
          key: _list,
          title: strings('legal.case.list'),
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
              if (_filters.isEmpty)
                _rows(widget.first, narrowed: widget.view.isNotEmpty)
              else
                AsyncSection<Json>(
                  key: ValueKey('$_filters'),
                  load: _chosen,
                  builder: (context, read) => _rows(read, narrowed: true),
                ),
            ],
          ),
        ),
        ?reportLine(
          context,
          'legal_cases',
          auth: widget.desk.auth,
          filters: widget.desk.filters,
          of: widget.desk.entity,
          every: widget.desk.every,
        ),
      ],
    );
  }

  Widget _rows(Json answer, {required bool narrowed}) => _Rows(
    answer,
    desk: widget.desk,
    narrowed: narrowed,
    page: _ask,
    onOpen: _read,
    onAll: () => _narrow({..._filters, 'show': 'all'}),
  );

  /// What has to be answered first, whatever is chosen below.
  Widget _lead(BuildContext context, Strings strings) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final first = rowsOf(widget.first['data'])
        .where((one) => one['action_deadline'] != null)
        .firstOrNull;

    if (first == null) {
      final meta = mapOf(widget.first['meta']);
      final open = widget.desk.every ? anyHas(meta, 'open') : meta['open'] != 0;

      return LeadFigure(
        label: strings('legal.case.nextDeadline'),
        statement: strings(open ? 'legal.case.noDeadlines' : 'legal.case.nothingOpen'),
        answer: [ProseText(strings('legal.case.nothingOpenNote'), style: small)],
      );
    }

    return LeadFigure(
      label: strings(
        first['is_overdue'] == true ? 'legal.case.passedDeadline' : 'legal.case.nextDeadline',
      ),
      day: isolated(formatsOf(context).date('${first['action_deadline']}')),
      answer: [
        Text('${caseKind(strings, first)}: ${strings('legal.risk.caseStage.${first['stage']}')}'),
        Text(heardBy(strings, first), style: small),
        if (widget.desk.whose(strings, first) case final whose?) WhoseLine(whose),
        LinkText(caseName(strings, first), onTap: () => _read(first)),
      ],
    );
  }
}

/// The cases a question found, by the day each has to be answered.
class _Rows extends StatelessWidget {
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

  /// A further page of them, where they are of several companies. One company's come all at once.
  final Future<Json> Function(int page) page;

  /// Leads to those the list hides as it opens.
  final VoidCallback onAll;
  final ValueChanged<Json> onOpen;

  /// When it has to be answered, or how long ago it was over.
  Said? _next(BuildContext context, Strings strings, Json one) {
    String on(String key, Object? day) =>
        strings(key, {'date': isolated(formatsOf(context).date('$day'))});

    if (one['is_closed'] == true) {
      return one['decision_on'] == null
          ? null
          : (text: on('legal.case.decidedOn', one['decision_on']), tone: null);
    }
    if (one['action_deadline'] == null) {
      return (text: strings('legal.case.noDeadline'), tone: null);
    }

    return (
      text: together(strings, [
        on('legal.case.answerBy', one['action_deadline']),
        if (one['is_overdue'] == true) strings('legal.risk.passed'),
      ]),
      tone: one['is_overdue'] == true ? Urgency.danger : null,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    if (hiddenIn(answer) > 0) {
      return Padding(
        padding: pageRoom(context),
        child: HiddenByOpening(
          hiddenIn(answer),
          opensWith: strings('legal.risk.show.open'),
          onAll: onAll,
        ),
      );
    }

    if (rowsOf(answer['data']).isEmpty) {
      return Padding(
        padding: pageRoom(context),
        child: StateBlock(
          state: LoadState.empty,
          body: strings(
            narrowed
                ? 'legal.case.noneMatch'
                : desk.fromOutside
                ? 'legal.portal.assigned.none'
                : 'legal.case.noneRecorded',
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (mapOf(answer['meta'])['may_read_parties'] == false)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: Text(strings('legal.risk.partiesWithheld'), style: small),
          ),
        PagedRows(
          first: answer,
          page: page,
          row: (one) => PanelRow(
            onTap: () => onOpen(one),
            children: [
              Text(
                caseName(strings, one),
                style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
              ),
              if (desk.whose(strings, one) case final whose?) WhoseLine(whose),
              Wrap(
                spacing: 8,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(caseKind(strings, one), style: theme.textTheme.bodyMedium),
                  if (one['is_proposal'] == true)
                    StatusChip(
                      strings('legal.risk.proposed'),
                      tone: PremierColors.of(context).brand,
                    )
                  else
                    StageChip(one),
                ],
              ),
              Text(sideOf(strings, one), style: small),
              if (_next(context, strings, one) case final next?) SaidText(next),
              if (one['is_closed'] != true && one['hearing_on'] != null)
                Text(
                  strings('legal.case.hearingOn', {
                    'date': isolated(formatsOf(context).date('${one['hearing_on']}')),
                  }),
                  style: small,
                ),
              Text(
                together(strings, [
                  heardBy(strings, one),
                  one['responsible'] == null
                      ? strings('legal.risk.nobodyHasIt')
                      : named(one['responsible']),
                ]),
                style: small,
              ),
            ],
          ),
        ),
      ],
    );
  }
}
