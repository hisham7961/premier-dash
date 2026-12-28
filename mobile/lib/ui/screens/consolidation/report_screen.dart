/// One report on a group, as it was worked out and kept. A change made afterwards to what it rests
/// on leaves it as it is, and the same question can be asked again.
///
/// What is wrong with it stands over its figures: a figure read first and doubted later has done
/// its harm by then.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/audit_pieces.dart' show Following;
import '../legal/market_pieces.dart' show StandingLead;
import '../legal/paper_pieces.dart' show Fact, LinkText, RecordAct, RecordHead, shareDownload;
import '../legal/searched_list.dart' show bringIntoView;
import 'group_pieces.dart';
import 'report_asking.dart';
import 'report_views.dart';

class GroupReportScreen extends StatelessWidget {
  const GroupReportScreen({super.key, required this.desk, required this.report});

  final GroupDesk desk;
  final int report;

  @override
  Widget build(BuildContext context) => GroupPage(
    desk: desk,
    title: Strings.of(context)('consolidation.tabs.${GroupPart.reports.name}'),
    figures: true,
    regions: (context, desk) => [
      GroupRecord(
        load: () => desk.repository.report(report),
        rows: 8,
        regions: (context, report) => [
          // While it is worked out the page asks again by itself.
          Following(
            going: report['is_over'] != true,
            again: (context) async =>
                context.findAncestorStateOfType<AsyncSectionState<Found>>()?.refresh(),
            child: _Report(desk, report),
          ),
        ],
      ),
    ],
  );
}

class _Report extends StatefulWidget {
  const _Report(this.desk, this.report);

  final GroupDesk desk;
  final Json report;

  @override
  State<_Report> createState() => _ReportState();
}

class _ReportState extends State<_Report> {
  final _parts = GlobalKey();
  ReportView _view = ReportView.statement;

  Json get _report => widget.report;

  String _word(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('consolidation.report.$key', args);

  /// What it covers. Without figures no company counted, and what matters is how many were asked
  /// about.
  List<Widget> _facts() {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final companies = [
      for (final one in rowsOf(_report['companies']))
        if (one['counts'] == true || !isWorkedOut(_report)) one,
    ].length;
    final chosen = [for (final name in listOf(_report['chosen'])) named(name)];
    final policy = mapOrNull(mapOf(_report['rests_on'])['policy']);

    return [
      Fact(
        _word('of'),
        together(strings, [
          asCell(strings, _report['reach']),
          if (companies > 0) strings.plural('consolidation.report.companies', companies),
        ]),
        note: chosen.isEmpty ? null : formats.list(chosen),
      ),
      if (_report['currency'] case final currency?)
        Fact(
          _word('currency'),
          isolated('$currency'),
          note: policy == null ? null : _word('byPolicy', {'n': isolated('${policy['version']}')}),
        ),
      Fact(
        _word('asked'),
        _word('askedBy', {
          'name': named(_report['asked_by']),
          'on': isolated(formats.dateTime('${_report['finished_at'] ?? _report['asked_at']}')),
        }),
      ),
    ];
  }

  /// Its parts and its totals do not agree, or something it needs could not be read.
  List<Widget> _doubts() {
    // A company that is not in the figures can be what they lack.
    final lacking = [
      for (final company in rowsOf(_report['companies'])) ...rowsOf(company['reasons']),
    ];

    return [
      if (_report['is_reconciled'] != true)
        NoteBox(
          tone: Urgency.danger,
          title: _word('unreconciledTitle'),
          lines: [_word('unreconciledBody')],
          action: _view == ReportView.agreement
              ? null
              : LinkText(
                  _word('seeDifferences'),
                  onTap: () {
                    setState(() => _view = ReportView.agreement);
                    bringIntoView(_parts);
                  },
                ),
        ),
      if (_report['is_complete'] != true)
        NoteBox(
          tone: Urgency.warning,
          title: _word('incompleteTitle'),
          lines: [if (lacking.isEmpty) _word('incompleteBody')],
          action: lacking.isEmpty ? null : Reasons(widget.desk, lacking),
        ),
    ];
  }

  List<Widget> _figures(Strings strings) {
    StripFigure? total(String what) => switch (totalOf(_report, what)) {
      final found? => StripFigure(asCell(strings, found['what']), Metric.from(found['all'])),
      null => null,
    };
    final ours = mapOrNull(mapOf(_report['owners'])['result']);
    final totals = [
      for (final what in const [
        'income',
        'gross_profit',
        'expenses',
        'assets',
        'liabilities',
        'net_worth',
      ])
        ?total(what),
    ];

    return [
      if (totals.isNotEmpty) FigureStrip(figures: totals),
      if (ours != null)
        FigureStrip(
          figures: [
            StripFigure(_word('ours'), Metric.from(ours['group'])),
            StripFigure(_word('theirs'), Metric.from(ours['outside'])),
          ],
        ),
    ];
  }

  /// Why there are no figures: it is still being worked out, it failed, or something it needs is
  /// not settled.
  List<Widget> _instead(Strings strings, TextStyle? words) {
    if (_report['is_over'] != true) return [ProseText(_word('working'), style: words)];

    return switch (mapOrNull(_report['failure'])) {
      final failure? => [ProseText(said(strings, failure), style: words)],
      null => [
        ProseText(_word('withheld'), style: words),
        Reasons(widget.desk, rowsOf(_report['withheld'])),
      ],
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final period = mapOf(_report['period']);
    final words = Theme.of(context).textTheme.bodyMedium;
    final currency = _report['currency'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RecordHead(
          title: said(strings, _report['kind']),
          lines: [
            nameOf(strings, mapOf(_report['group'])),
            formatsOf(context).range('${period['from']}', '${period['to']}'),
          ],
        ),
        if (isWorkedOut(_report)) ...[
          ..._doubts(),
          LeadFigure(
            label: _word('result'),
            metric: totalled(_report, 'result'),
            answer: [ProseText(_word('is.${codeOf(_report['kind'])}'), style: words)],
            scope: _facts(),
          ),
          _Acts(widget.desk, _report),
          ..._figures(strings),
          ChoiceMenu<ReportView>(
            key: _parts,
            label: _word('view'),
            value: _view,
            choices: [for (final view in ReportView.values) (view, _word('views.${view.name}'))],
            onChanged: (view) => setState(() => _view = view ?? _view),
          ),
          ReportPart(widget.desk, _report, _view),
          ExplainNotes([
            for (final note in rowsOf(mapOf(_report['coverage'])['notes'])) said(strings, note),
            if (currency != null) _word('rounded', {'currency': isolated('$currency')}),
          ]),
        ] else ...[
          StandingLead(
            label: _word('standing'),
            standing: said(strings, _report['state']),
            signal: signalOf(_report['state']),
            answer: _instead(strings, words),
            facts: _facts(),
          ),
          _Acts(widget.desk, _report),
        ],
      ],
    );
  }
}

class _Acts extends StatelessWidget {
  const _Acts(this.desk, this.report);

  final GroupDesk desk;
  final Json report;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.report.$key');
    final (id, chosen) = (idOf(report['id']), listOf(report['chosen_ids']));

    return GroupActs(
      [
        if (isWorkedOut(report) && desk.may['export'] == true)
          RecordAct.asking(
            word('save'),
            () => FormSheet(
              title: word('save'),
              body: word('saveBody'),
              action: word('saveAction'),
              held: const {'format': 'xlsx'},
              asks: (_) => [
                FormAsk.choice('format', word('format'), [
                  for (final format in const ['xlsx', 'csv', 'pdf'])
                    (format, word('formats.$format'), null),
                ], required: true),
              ],
              send: (answers) async {
                final format = '${answers['format']}';
                final path = await desk.repository.file(id, format);
                if (context.mounted) {
                  await shareDownload(context, desk.auth, path, 'consolidation-$id.$format');
                }

                return true;
              },
            ),
          ),
        if (report['is_over'] == true && AskForReport.isOffered(desk))
          RecordAct(
            word('again'),
            () => desk.repository.askFor({
              'kind': codeOf(report['kind']),
              'reach': codeOf(report['reach']),
              if (chosen.isNotEmpty) 'ids': chosen,
              ...mapOf(report['period']),
            }),
          ),
      ],
      done: (answer) async {
        // The phone's own sheet has taken the file, and whether it was kept is not known here.
        if (answer case final Json report) await showAsked(context, desk, report);
      },
    );
  }
}
