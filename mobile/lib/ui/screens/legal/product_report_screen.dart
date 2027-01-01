/// One report that a product hurt somebody: how serious, how far it is and what comes next. What identifies a person is
/// drawn only for a reader the server gave it to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show PartLead, gripped;
import 'choosing.dart';
import 'common_asks.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_case_lead.dart';
import 'product_case_parts.dart';
import 'product_case_sheets.dart';
import 'product_recall_screen.dart';
import 'record_trail.dart';

class ProductReportScreen extends StatelessWidget {
  const ProductReportScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asking = Asking(context, auth);
    final api = ProductFilesRepository(auth.api);
    final mayOpen = auth.may('legal.manage_obligations');
    // Whoever may read about the person, because nobody else can judge a report or what is said of it.
    final mayRead = auth.may('legal.view_adverse_events');
    String said(String key) => strings('legal.products.reports.$key');
    bool mayWork(Json report) => mayOpen && mayRead && report['is_closed'] != true;

    Widget move(Json report) => AskSheet(
      title: said('move'),
      about: strings('legal.products.reports.one', {'reference': named(report['reference'])}),
      action: said('move'),
      held: {'assessment': mapOf(report['personal'])['assessment']},
      asks: (answers) => [
        pickAsk(
          'state',
          said('moveTo'),
          choices: asking.named([
            for (final state in listOf(report['may_move_to'])) '$state',
          ], 'legal.products.reports.state'),
          required: true,
        ),
        if (const {'assessed', 'closed'}.contains((answers['state'] as Choice?)?.$1))
          FormAsk.words('assessment', said('assessment'), hint: said('assessmentHint'), lines: 3),
      ],
      send: (body) => api.moveReport(id, body),
    );

    // What was written about the person is not among these, and is not changed here.
    Widget correct(Json report) => ReadySheet<List<Choice>>(
      load: asking.places,
      builder: (context, places) {
        final severities = asking.named(severitiesOfReport, 'legal.products.reports.howSerious');
        final sources = asking.named(sourcesOfReport, 'legal.products.reports.kindOfSource');
        Choice? held(List<Choice> choices, String name) =>
            choices.where((one) => one.$1 == '${report[name]}').firstOrNull;

        return AskSheet(
          title: said('correct'),
          about: strings('legal.products.reports.one', {'reference': named(report['reference'])}),
          body: said('correctIntro'),
          action: strings('app.save'),
          held: {
            'severity': held(severities, 'severity'),
            'jurisdiction_id': held(places, 'jurisdiction_id'),
            'reported_on': report['reported_on'],
            'occurred_on': report['occurred_on'],
            'source': held(sources, 'source'),
            'batch': report['batch'],
          },
          asks: (_) => [
            pickAsk('severity', said('severity'), choices: severities, required: true),
            pickAsk('jurisdiction_id', strings('legal.products.market'), choices: places),
            FormAsk.day('reported_on', said('reported'), required: true),
            FormAsk.day('occurred_on', said('occurred')),
            pickAsk('source', said('source'), choices: sources, required: true),
            FormAsk.words('batch', strings('legal.products.one.batch')),
            FormAsk.words('reason', strings('legal.shared.why'), lines: 2, required: true),
          ],
          send: (body) => api.addToReport(id, 'corrections', body),
        );
      },
    );

    return RecordPage<bool>(
      title: strings('legal.products.tabs.reports'),
      load: () => api.report(id),
      words: () async => true,
      notFound: (title: said('missing'), body: said('missingWhy')),
      open: (id) => ProductReportScreen(auth: auth, filters: filters, id: id),
      hasSides: true,
      regions: (context, report, _) {
        final to = [for (final state in listOf(report['may_move_to'])) said('state.$state')];
        final ended = report['is_closed'] == true ? said('state.${report['state']}') : null;

        return [
          Sides([
            ...gripped(
              context,
              above: (grip) => _Harm(report, auth: auth, filters: filters, grip: grip),
              below: !CaseNext.isFor(report, to, ended)
                  ? null
                  : (grip) => CaseNext(
                      report,
                      to: to,
                      move: mayOpen && mayRead && to.isNotEmpty
                          ? RecordAct.asking(said('move'), () => move(report), primary: true)
                          : null,
                      ended: ended,
                      why: ended == null ? null : _written(mapOf(report['personal'])['assessment']),
                      grip: grip,
                    ),
            ),
            if (rowsOf(report['recalls']).isNotEmpty)
              Aside(_RecallsFrom(report, auth: auth, filters: filters, mayOpen: mayOpen)),
            _Person(report),
            Aside(_Known(report, correct: mayWork(report) ? () => correct(report) : null)),
            Aside(
              CaseFollows(
                report,
                auth: auth,
                filters: filters,
                prepare: mayRead && auth.may('legal.manage_documents')
                    ? (body) => api.addToReport(id, 'letters', body)
                    : null,
              ),
            ),
            CaseWork(
              said('work'),
              rowsOf(report['tasks']),
              auth: auth,
              add: mayWork(report)
                  ? () => workSheet(
                      context,
                      auth,
                      kind: 'report_action',
                      record: report,
                      send: (body) => api.addToReport(id, 'tasks', body),
                    )
                  : null,
            ),
            if (rowsOf(report['corrections']) case final corrected when corrected.isNotEmpty)
              _Corrected(corrected),
            if (mayOpen && rowsOf(report['recalls']).isEmpty)
              _RecallsFrom(report, auth: auth, filters: filters, mayOpen: mayOpen),
          ]),
        ];
      },
    );
  }
}

/// Null for what nobody wrote and for what is withheld.
String? _written(Object? words) => words is String && words.isNotEmpty ? isolated(words) : null;

/// How serious it is, of which product, and how far the report is on its way.
class _Harm extends StatelessWidget {
  const _Harm(this.report, {required this.auth, required this.filters, this.grip});

  final Json report;
  final AuthController auth;
  final FiltersController filters;
  final Cuts? grip;

  static const _way = ['recorded', 'under_assessment', 'assessed', 'closed'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.reports.$key');

    return PartLead(
      title: strings('legal.products.reports.one', {'reference': named(report['reference'])}),
      grip: grip,
      answer: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            Text(said('howSerious.${report['severity']}'), style: FigureSize.high.words(context)),
            NameText(isolated('${report['product']}'), style: context.type.titleSmall),
            // The day it was told of, which a duty to report it is counted from, and not the day somebody wrote it down.
            if (report['reported_on'] case final on?)
              ProseText(
                '${said('reported')}: ${formatsOf(context).date('$on')}',
                style: context.type.bodySmall,
              ),
          ],
        ),
      ),
      beneath: [
        Builder(
          builder: (context) => CaseWay(
            [
              for (final state in _way)
                (
                  name: said('state.$state'),
                  on: switch (state) {
                    'assessed' => report['assessed_at'],
                    _ => null,
                  },
                ),
            ],
            at: _way.indexOf('${report['state']}').clamp(0, 3),
            isOver: report['is_closed'] == true,
          ),
        ),
      ],
    );
  }
}

/// Where and when it happened and who told it.
class _Known extends StatelessWidget {
  const _Known(this.report, {required this.correct});

  final Json report;

  /// The sheet that puts a particular right. Null where this reader changes nothing.
  final Widget Function()? correct;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.reports.$key');
    final known = [
      (
        strings('legal.products.market'),
        inLanguage(strings, report['market'], report['market_ar']),
      ),
      (strings('legal.products.one.batch'), _written(report['batch'])),
      (said('source'), said('kindOfSource.${report['source']}')),
      (
        said('occurred'),
        report['occurred_on'] == null ? null : formatsOf(context).date('${report['occurred_on']}'),
      ),
    ];
    final lacks = [
      for (final (name, value) in known)
        if (value == null) name,
    ];

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            for (final (name, value) in known)
              if (value != null) (name, value),
            if (lacks.isNotEmpty) (strings('legal.shared.notRecorded'), together(strings, lacks)),
          ]),
          if (correct case final sheet?)
            ActRow([RecordAct.asking(strings('legal.shared.correct'), sheet)]),
        ],
      ),
    );
  }
}

/// What was put right about it since it was recorded: what it says now, what it said, who changed it
/// and why. The reason can speak of the person, so only those who may read about them are given it.
class _Corrected extends StatelessWidget {
  const _Corrected(this.rows);

  final List<Json> rows;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.reports.$key');
    String particular(Object? value) => switch (mapOrNull(value)) {
      null => strings('legal.shared.notRecorded'),
      final on when on['kind'] == 'day' => formatsOf(context).date('${on['on']}'),
      final words => isolated(saidOf(strings, words['text']) ?? ''),
    };

    return Tile(
      title: said('corrected'),
      child: RecordTrail([
        for (final row in rows)
          {
            'action': 'legal.product_adverse_event_corrected',
            'actor_name': row['by'],
            'at': row['at'],
            'why': row['why_withheld'] == true ? said('whyWithheld') : row['why'],
            'about': [
              for (final one in rowsOf(row['said']))
                '${saidOf(strings, one['label']) ?? ''}: '
                    '${strings('legal.frame.was', {'now': particular(one['now']), 'before': particular(one['was'])})}',
            ],
          },
      ]),
    );
  }
}

/// What identifies the person and what happened to them, for those the server gave it to. Everybody
/// else is told that it exists and what it takes to read it.
class _Person extends StatelessWidget {
  const _Person(this.report);

  final Json report;

  static const _asked = {
    'narrative': 'narrative',
    'patient_description': 'patient',
    'reporter_name': 'reporterName',
    'reporter_contact': 'reporterContact',
    'assessment': 'assessment',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final personal = mapOf(report['personal']);
    String said(String key) => strings('legal.products.reports.$key');

    // Whoever closed it reads the conclusion where it says how it ended.
    final asked = {..._asked}
      ..removeWhere(
        (name, _) => name == 'assessment' && report['is_closed'] == true && personal[name] != null,
      );
    final lacks = [
      for (final MapEntry(key: name, value: label) in asked.entries)
        if (personal[name] == null) said(label),
    ];

    return Tile(
      title: said('person'),
      child: report['personal_withheld'] == true
          ? ProseText(said('personWithheld'), style: context.type.bodyMedium)
          : Pairs([
              for (final MapEntry(key: name, value: label) in asked.entries)
                if (_written(personal[name]) case final words?) (said(label), words),
              if (lacks.isNotEmpty) (strings('legal.shared.notRecorded'), together(strings, lacks)),
            ]),
    );
  }
}

class _RecallsFrom extends StatelessWidget {
  const _RecallsFrom(
    this.report, {
    required this.auth,
    required this.filters,
    required this.mayOpen,
  });

  final Json report;
  final AuthController auth;
  final FiltersController filters;
  final bool mayOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final recalls = rowsOf(report['recalls']);

    final open = !mayOpen
        ? null
        : ActRow(
            [
              RecordAct.asking(
                strings('legal.products.recalls.add'),
                () => recallSheet(
                  context,
                  auth,
                  product: (idOf(report['product_id']), '${report['product']}'),
                  report: report,
                ),
              ),
            ],
            done: (made) => openAndReturn(
              context,
              ProductRecallScreen(auth: auth, filters: filters, id: idOf((made as Json)['id'])),
            ),
          );
    final title = strings('legal.products.reports.recallsFrom');
    if (recalls.isEmpty) {
      return NoneYet(title, strings('legal.products.recalls.none'), act: open);
    }

    return Tile(
      title: title,
      block: (hues) => hues.coral,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final recall in recalls)
              EntryRow(
                name: isolated('${recall['reference']}'),
                about: strings('legal.products.recalls.state.${recall['state']}'),
                goesOn: true,
                onTap: () => openAndReturn(
                  context,
                  ProductRecallScreen(auth: auth, filters: filters, id: idOf(recall['id'])),
                ),
              ),
            ?open,
          ],
        ),
      ),
    );
  }
}
