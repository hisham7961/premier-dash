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
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/audit_pieces.dart' show Following;
import '../legal/paper_pieces.dart' show RecordAct, shareDownload;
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
  Widget _facts() {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final companies = [
      for (final one in rowsOf(_report['companies']))
        if (one['counts'] == true || !isWorkedOut(_report)) one,
    ].length;
    final chosen = [for (final name in listOf(_report['chosen'])) named(name)];
    final policy = mapOrNull(mapOf(_report['rests_on'])['policy']);

    return Pairs([
      (
        _word('of'),
        together(strings, [
          asCell(strings, _report['reach']),
          if (companies > 0) strings.plural('consolidation.report.companies', companies),
          if (chosen.isNotEmpty) formats.list(chosen),
        ]),
      ),
      if (_report['currency'] case final currency?)
        (
          _word('currency'),
          together(strings, [
            isolated('$currency'),
            if (policy != null) _word('byPolicy', {'n': isolated('${policy['version']}')}),
          ]),
        ),
      (
        _word('asked'),
        _word('askedBy', {
          'name': named(_report['asked_by']),
          'on': isolated(formats.dateTime('${_report['finished_at'] ?? _report['asked_at']}')),
        }),
      ),
    ]);
  }

  /// Its parts and its totals do not agree, or something it needs could not be read. That it is so is
  /// said over the figures, and a press says of what and where each is settled.
  List<Widget> _doubts() {
    final strings = Strings.of(context);
    // A company that is not in the figures can be what they lack.
    final lacking = onceEach([
      for (final company in rowsOf(_report['companies'])) ...rowsOf(company['reasons']),
    ]);

    return [
      if (_report['is_reconciled'] != true)
        StateLine(
          [
            Caution(
              title: _word('unreconciledTitle'),
              body: _word('unreconciledBody'),
              news: News.critical,
              isGrave: true,
            ),
          ],
          act: _view == ReportView.agreement
              ? null
              : Act(
                  _word('seeDifferences'),
                  onPressed: () {
                    setState(() => _view = ReportView.agreement);
                    bringIntoView(_parts);
                  },
                ),
        ),
      if (_report['is_complete'] != true)
        if (lacking.isEmpty)
          StateLine([Caution(title: _word('incompleteTitle'), body: _word('incompleteBody'))])
        else
          Tile(
            padding: const EdgeInsets.symmetric(horizontal: 18, vertical: Space.one),
            child: FoldRow(
              lead: Icon(Signs.warning, size: 20, color: context.shades.watch),
              name: _word('incompleteTitle'),
              about: strings.plural('consolidation.report.lacks', lacking.length),
              within: (_) => Reasons(widget.desk, lacking),
            ),
          ),
    ];
  }

  /// The result, over what was earned and spent on the way to it.
  Widget _lead() {
    final strings = Strings.of(context);
    final period = mapOf(_report['period']);

    return GroupLead(
      name: said(strings, _report['kind']),
      about: [
        _word('result'),
        ?formatsOf(context).range('${period['from']}', '${period['to']}'),
        ?nameOf(strings, mapOf(_report['group'])),
      ].join('  ·  '),
      metric: totalled(_report, 'result'),
      reading: _word('is.${codeOf(_report['kind'])}'),
      under: [
        ?totalsAgainst(
          strings,
          _report,
          const ['income', 'gross_profit', 'expenses'],
          {'expenses': context.shades.critical},
        ),
        _Acts(widget.desk, _report),
      ],
    );
  }

  /// Whose the result is, where others own a part of what is in it.
  Widget? _owners() {
    final strings = Strings.of(context);
    final ours = mapOrNull(mapOf(_report['owners'])['result']);
    if (ours == null) return null;
    final (group, outside) = (Metric.from(ours['group']), Metric.from(ours['outside']));

    return Tile(
      block: (hues) => hues.violet,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Parts(
            [(_word('ours'), group.decimal, null), (_word('theirs'), outside.decimal, null)],
            says: _word('ours'),
            measure: Measure(currency: group.currency, decimals: group.displayDecimals),
          ),
          ...whyMissing(strings, _report, [group, outside]),
        ],
      ),
    );
  }

  /// Why there are no figures: it is still being worked out, it failed, or something it needs is
  /// not settled.
  List<Widget> _instead(BuildContext context) {
    final strings = Strings.of(context);
    Widget words(String said) => ProseText(said, style: context.type.bodyMedium);
    if (_report['is_over'] != true) return [words(_word('working'))];

    return switch (mapOrNull(_report['failure'])) {
      final failure? => [words(said(strings, failure))],
      null => [words(_word('withheld')), Reasons(widget.desk, rowsOf(_report['withheld']))],
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final period = mapOf(_report['period']);
    final currency = _report['currency'];

    if (!isWorkedOut(_report)) {
      return Sides([
        GroupLead(
          name: said(strings, _report['kind']),
          about: [
            ?formatsOf(context).range('${period['from']}', '${period['to']}'),
            ?nameOf(strings, mapOf(_report['group'])),
          ].join('  ·  '),
          state: NewsMark(
            said(strings, _report['state']),
            news: newsOf(signalOf(_report['state'])),
          ),
          under: [
            Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: _instead(context),
              ),
            ),
            _Acts(widget.desk, _report),
          ],
        ),
        Aside(Tile(child: _facts())),
      ]);
    }

    final owned = totalsAgainst(
      strings,
      _report,
      const ['assets', 'liabilities', 'net_worth'],
      {'liabilities': context.shades.critical},
    );
    final notes = [
      for (final note in rowsOf(mapOf(_report['coverage'])['notes'])) said(strings, note),
      if (currency != null) _word('rounded', {'currency': isolated('$currency')}),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ..._doubts(),
        Sides([
          _lead(),
          if (_owners() case final owners?) Aside(owners),
          if (owned != null)
            Aside(
              Tile(
                title: _word('owned'),
                about: _word('onDay', {'on': isolated(formatsOf(context).date('${period['to']}'))}),
                matter: (hues) => hues.azure,
                child: owned,
              ),
            ),
        ]),
        KeyedSubtree(
          key: _parts,
          child: Segments<ReportView>(
            isWide: true,
            choices: [for (final view in ReportView.values) (view, _word('views.${view.name}'))],
            chosen: _view,
            onChoose: (view) => setState(() => _view = view),
          ),
        ),
        ReportPart(widget.desk, _report, _view),
        Tile(child: _facts()),
        ExplainNotes(notes),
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
