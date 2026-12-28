/// What went wrong with a product: the cases of taking one back, and the reports that one hurt
/// somebody, each with what follows from it.
///
/// Nothing here leaves the platform. A text for the outside is a draft until somebody approves its
/// words, and an approved one is one a person may use. What identifies a person is drawn only for a
/// reader the server gave it to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'compliance_pieces.dart' show StateChip;
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_case_parts.dart';
import 'record_trail.dart';
import 'searched_list.dart' show bothOf;

const _sources = ['consumer', 'healthcare_professional', 'distributor', 'authority', 'other'];
const _severities = ['not_known', 'not_serious', 'serious', 'life_threatening', 'fatal'];
const _kinds = ['recall', 'field_corrective_action'];
const _audiences = ['authority', 'customers', 'distributors', 'public'];

/// A product somebody already has in front of them: its number and its name.
typedef Known = (int, String);

String _productWord(AuthController auth, Strings strings) =>
    auth.terminology.term('product', strings('legal.products.product'), arabic: strings.isArabic);

// ─── Recording one ───

FormAsk _productAsk(Strings strings, ProductFilesRepository api) => pickAsk(
  'product_id',
  strings('legal.products.about'),
  required: true,
  search: (words) async => [
    for (final row in rowsOf(
      (await api.products({if (words.isNotEmpty) 'search': words, 'per_page': 20}))['data'],
    ))
      ('${row['id']}', '${row['name']}', row['reference'] as String?),
  ],
);

Json _held(Known? product, List<Choice> holders) => {
  ...Asking.onlyHolder(holders),
  if (product != null) 'product_id': ('${product.$1}', product.$2, null),
};

/// Records that a product hurt somebody, and answers with the report.
Widget reportSheet(BuildContext context, AuthController auth, {Known? product}) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);
  final api = ProductFilesRepository(auth.api);
  String said(String key) => strings('legal.products.reports.$key');

  return ReadySheet<(List<Choice>, List<Choice>)>(
    load: () => bothOf(asking.holders(), asking.places()),
    builder: (context, known) => AskSheet(
      title: said('add'),
      body: said('addIntro'),
      action: strings('app.save'),
      held: {..._held(product, known.$1), 'reported_on': today},
      asks: (_) => [
        asking.holder(known.$1),
        _productAsk(strings, api),
        pickAsk(
          'jurisdiction_id',
          strings('legal.products.market'),
          choices: known.$2,
          required: true,
        ),
        pickAsk(
          'severity',
          said('severity'),
          choices: asking.named(_severities, 'legal.products.reports.howSerious'),
          required: true,
        ),
        FormAsk.day('reported_on', said('reported'), required: true),
        FormAsk.day('occurred_on', said('occurred')),
        pickAsk(
          'source',
          said('source'),
          choices: asking.named(_sources, 'legal.products.reports.kindOfSource'),
          required: true,
        ),
        FormAsk.words('batch', strings('legal.products.one.batch')),
        FormAsk.words('narrative', said('narrative'), lines: 3, required: true),
        FormAsk.words('patient_description', said('patient'), lines: 2),
        FormAsk.words('reporter_name', said('reporterName')),
        FormAsk.words('reporter_contact', said('reporterContact')),
      ],
      send: (body) => api.recordReport(heldBy(body)),
    ),
  );
}

/// Opens a case, from nothing, from a product or from a [report], and answers with it.
Widget recallSheet(BuildContext context, AuthController auth, {Known? product, Json? report}) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);
  final api = ProductFilesRepository(auth.api);
  String said(String key) => strings('legal.products.recalls.$key');

  return ReadySheet<(List<Choice>, List<Choice>)>(
    load: () => bothOf(asking.holders(), asking.places()),
    builder: (context, known) => AskSheet(
      title: said('add'),
      body: said('addIntro'),
      action: said('addDo'),
      held: {
        ..._held(product, known.$1),
        if (report?['batch'] case final String batch) 'batches': [batch],
      },
      asks: (_) => [
        asking.holder(known.$1),
        _productAsk(strings, api),
        pickAsk(
          'kind',
          strings('legal.shared.kind'),
          choices: asking.named(_kinds, 'legal.products.recalls.kind'),
          required: true,
        ),
        FormAsk.words('title', said('title'), required: true),
        FormAsk.words('reason', said('reason'), lines: 3, required: true),
        severalAsk('jurisdiction_ids', said('markets'), known.$2),
        wordsAsk('batches', said('batches')),
      ],
      send: (body) => api.openRecall({
        ...heldBy(body),
        if (report != null) 'product_adverse_event_id': idOf(report['id']),
      }),
    ),
  );
}

/// The page of what one of the two sheets answered with. Only a report says how serious it was.
Widget caseScreen(Json made, {required AuthController auth, required FiltersController filters}) {
  final id = idOf(made['id']);

  return made.containsKey('severity')
      ? ProductReportScreen(auth: auth, filters: filters, id: id)
      : ProductRecallScreen(auth: auth, filters: filters, id: id);
}

// ─── The two registers ───

(String, List<(String, String)>) _segments(Strings strings) =>
    ('open', [('1', strings('legal.products.onlyOpen')), ('', strings('app.all'))]);

class ProductRecallsScreen extends StatelessWidget {
  const ProductRecallsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.recalls.$key');

    return PlainPage(
      title: strings('legal.products.tabs.recalls'),
      adding: !auth.may('legal.manage_obligations')
          ? null
          : (
              label: said('add'),
              sheet: () => recallSheet(context, auth),
              then: (made) =>
                  openPage<void>(context, caseScreen(made as Json, auth: auth, filters: filters)),
            ),
      regions: (context) => [
        FindList(
          note: said('subtitle'),
          segments: _segments(strings),
          start: const {'open': '1'},
          ask: ProductFilesRepository(auth.api).recalls,
          none: (narrowed) => narrowed.isEmpty ? said('none') : strings('legal.products.noneOpen'),
          row: (row, _) => RecordRow(
            title: isolated('${row['title']}'),
            end: StateChip(said('state.${row['state']}'), recallSignal(row['state'])),
            lines: [
              inTurn([named(row['reference']), said('kind.${row['kind']}')]),
              named(row['product']),
              formatsOf(
                context,
              ).list([for (final market in rowsOf(row['markets'])) nameOf(strings, market) ?? '']),
            ],
            onTap: () => openAndReturn(
              context,
              ProductRecallScreen(auth: auth, filters: filters, id: idOf(row['id'])),
            ),
          ),
        ),
      ],
    );
  }
}

/// The register says that a report exists, how serious it was and where it stands, and nothing
/// about the person.
class ProductReportsScreen extends StatelessWidget {
  const ProductReportsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.reports.$key');

    return PlainPage(
      title: strings('legal.products.tabs.reports'),
      adding: !auth.may('legal.manage_obligations')
          ? null
          : (
              label: said('add'),
              sheet: () => reportSheet(context, auth),
              then: (made) =>
                  openPage<void>(context, caseScreen(made as Json, auth: auth, filters: filters)),
            ),
      regions: (context) => [
        FindList(
          note: said('subtitle'),
          segments: _segments(strings),
          start: const {'open': '1'},
          ask: ProductFilesRepository(auth.api).reports,
          none: (narrowed) => narrowed.isEmpty ? said('none') : strings('legal.products.noneOpen'),
          row: (row, _) => RecordRow(
            title: isolated('${row['product']}'),
            lines: [
              together(strings, [
                named(row['reference']),
                inLanguage(strings, row['market'], row['market_ar']),
                formatsOf(context).date('${row['reported_on']}'),
              ]),
            ],
            chips: [
              StateChip(said('howSerious.${row['severity']}'), severitySignal(row['severity'])),
              StateChip(said('state.${row['state']}'), reportSignal(row['state'])),
            ],
            onTap: () => openAndReturn(
              context,
              ProductReportScreen(auth: auth, filters: filters, id: idOf(row['id'])),
            ),
          ),
        ),
      ],
    );
  }
}

// ─── One case ───

class ProductRecallScreen extends StatelessWidget {
  const ProductRecallScreen({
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
    String said(String key) => strings('legal.products.recalls.$key');

    bool mayWrite(Json recall) =>
        auth.may('legal.manage_obligations') && recall['is_settled'] != true;

    Widget move(Json recall) => AskSheet(
      title: said('move'),
      action: strings('app.save'),
      asks: (_) => [
        pickAsk(
          'state',
          said('moveTo'),
          choices: asking.named([
            for (final state in listOf(recall['may_move_to'])) '$state',
          ], 'legal.products.recalls.state'),
          required: true,
        ),
        FormAsk.words('note', strings('legal.shared.why'), lines: 2, required: true),
      ],
      send: (body) => api.changeRecall(id, body),
    );

    return RecordPage<bool>(
      title: strings('legal.products.tabs.recalls'),
      load: () => api.recall(id),
      words: () async => true,
      notFound: (title: said('missing'), body: said('missingWhy')),
      open: (id) => ProductRecallScreen(auth: auth, filters: filters, id: id),
      next: (context, recall, _) => mayWrite(recall) && listOf(recall['may_move_to']).isNotEmpty
          ? RecordAct.asking(said('move'), () => move(recall), primary: true)
          : null,
      regions: (context, recall, _) => [
        RecordHead(
          title: '${recall['title']}',
          lines: [
            inTurn([
              strings('legal.products.recalls.numbered', {'reference': named(recall['reference'])}),
              said('kind.${recall['kind']}'),
            ]),
          ],
        ),
        _Case(recall, auth: auth, filters: filters, mayWrite: mayWrite(recall), asking: asking),
        CaseFollows(
          recall,
          auth: auth,
          filters: filters,
          prepare: auth.may('legal.manage_documents')
              ? (body) => api.addToRecall(id, 'letters', body)
              : null,
        ),
        CaseWork(
          said('work'),
          rowsOf(recall['tasks']),
          auth: auth,
          add: mayWrite(recall)
              ? () => workSheet(
                  context,
                  auth,
                  kind: 'recall_action',
                  record: recall,
                  send: (body) => api.addToRecall(id, 'tasks', body),
                )
              : null,
        ),
        _Texts(
          recall,
          auth: auth,
          filters: filters,
          asking: asking,
          mayWrite: mayWrite(recall),
          mayApprove: auth.may('legal.approve_actions') && recall['is_settled'] != true,
        ),
        _Decisions(recall),
      ],
    );
  }
}

class _Case extends StatelessWidget {
  const _Case(
    this.recall, {
    required this.auth,
    required this.filters,
    required this.mayWrite,
    required this.asking,
  });

  final Json recall;
  final AuthController auth;
  final FiltersController filters;
  final bool mayWrite;
  final Asking asking;

  Widget _widen(BuildContext context) {
    final strings = Strings.of(context);
    final already = {for (final market in rowsOf(recall['markets'])) '${market['id']}'};
    String said(String key) => strings('legal.products.recalls.$key');

    return ReadySheet<List<Choice>>(
      load: asking.places,
      builder: (context, places) => AskSheet(
        title: said('widen'),
        body: said('widenIntro'),
        action: strings('app.save'),
        asks: (_) => [
          severalAsk('jurisdiction_ids', said('markets'), [
            for (final place in places)
              if (!already.contains(place.$1)) place,
          ]),
          wordsAsk('batches', said('batches')),
          FormAsk.words('note', strings('legal.shared.why'), lines: 2, required: true),
        ],
        send: (body) => ProductFilesRepository(auth.api).changeRecall(idOf(recall['id']), body),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final markets = rowsOf(recall['markets']);
    final batches = rowsOf(recall['batches']);
    final from = mapOrNull(recall['adverse_event']);
    String said(String key) => strings('legal.products.recalls.$key');

    return StandingLead(
      label: strings('legal.shared.status'),
      standing: said('state.${recall['state']}'),
      signal: recallSignal(recall['state']),
      why: named(recall['reason']),
      answer: [
        if (from != null)
          LinkText(
            '${said('fromReport')} ${named(from['reference'])}',
            onTap: () => openPage<void>(
              context,
              ProductReportScreen(auth: auth, filters: filters, id: idOf(from['id'])),
            ),
          ),
      ],
      // A batch the books hold nothing of by that name is worth a phone call in a recall.
      notes: [
        for (final batch in batches)
          if (batch['in_the_books'] != true)
            strings('legal.products.recalls.batchNotInBooks', {'batch': named(batch['batch'])}),
      ],
      facts: [
        Fact(_productWord(auth, strings), isolated('${recall['product']}')),
        Fact(
          said('markets'),
          markets.isEmpty
              ? strings('legal.shared.notRecorded')
              : formats.list([for (final market in markets) nameOf(strings, market) ?? '']),
          quiet: markets.isEmpty,
        ),
        Fact(
          said('batches'),
          batches.isEmpty
              ? strings('legal.shared.notRecorded')
              : formats.list([for (final batch in batches) isolated('${batch['batch']}')]),
          quiet: batches.isEmpty,
        ),
        Fact(said('opened'), formats.date('${recall['opened_at']}')),
        ActRow([if (mayWrite) RecordAct.asking(said('widen'), () => _widen(context))]),
      ],
    );
  }
}

/// Words drafted for people outside. None is ever sent from here, and the page says so.
class _Texts extends StatelessWidget {
  const _Texts(
    this.recall, {
    required this.auth,
    required this.filters,
    required this.asking,
    required this.mayWrite,
    required this.mayApprove,
  });

  final Json recall;
  final AuthController auth;
  final FiltersController filters;
  final Asking asking;
  final bool mayWrite;
  final bool mayApprove;

  int get _id => idOf(recall['id']);
  ProductFilesRepository get _api => ProductFilesRepository(auth.api);

  Widget _add(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.products.recalls.$key');

    return AskSheet(
      title: said('addText'),
      body: said('addTextIntro'),
      action: strings('app.save'),
      held: {'language': asking.languageHeld(strings.isArabic ? 'ar' : 'en')},
      asks: (_) => [
        pickAsk(
          'audience',
          said('audienceLabel'),
          choices: asking.named(_audiences, 'legal.products.recalls.audience'),
          required: true,
        ),
        asking.language('language', strings('legal.products.file.language')),
        FormAsk.words('body', said('body'), lines: 5, required: true),
      ],
      send: (body) => _api.addToRecall(_id, 'texts', body),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final texts = rowsOf(recall['texts']);
    final note = inLanguage(strings, recall['transmission_note'], recall['transmission_note_ar']);
    String said(String key) => strings('legal.products.recalls.$key');
    String shared(String key) => strings('legal.shared.$key');

    RecordAct withdraw(Json text) => RecordAct.asking(
      said('withdrawText'),
      () => AskSheet(
        title: said('withdrawText'),
        body: said('withdrawIntro'),
        action: said('withdrawText'),
        danger: true,
        send: (_) => _api.recallText(_id, idOf(text['id']), 'withdraw'),
      ),
      quiet: true,
    );

    Widget step(Json text) => ApprovalStep(
      auth: auth,
      filters: filters,
      approval: mapOrNull(text['approval']),
      may: mayApprove,
      ask: RecordAct.asking(
        shared('askApproval'),
        () => AskSheet(
          title: shared('askApproval'),
          body: shared('askIntro'),
          action: shared('ask'),
          // It answers with the request and not with the case, which is read again.
          send: (_) async {
            await _api.recallText(_id, idOf(text['id']), 'approval-request');

            return true;
          },
        ),
      ),
      carryOut: RecordAct.asking(
        said('useApproval'),
        () => AskSheet(
          title: said('useApproval'),
          body: note,
          action: said('useApproval'),
          send: (_) => _api.recallText(_id, idOf(text['id']), 'approve', {
            'approval_id': mapOf(text['approval'])['id'],
          }),
        ),
        primary: true,
      ),
      others: [if (mayWrite) withdraw(text)],
    );

    return Panel(
      title: said('texts'),
      note: note,
      rows: [
        if (texts.isEmpty) NothingYet(said('textsNone')),
        for (final text in texts)
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  '${said('audience.${text['audience']}')} '
                  '(${languageName(strings, text['language']) ?? ''})',
                  style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
                ),
                end: StateChip(
                  said('textState.${text['state']}'),
                  text['state'] == 'approved' ? Signal.positive : Signal.none,
                ),
              ),
              QuoteText('${text['body']}'),
              if (text['approved_at'] != null)
                ProseText(
                  strings('legal.products.recalls.approvedBy', {
                    'who': named(text['approved_by']),
                    'on': formatsOf(context).dateTime('${text['approved_at']}'),
                  }),
                  style: theme.textTheme.bodySmall,
                ),
              if (text['state'] == 'draft')
                step(text)
              else if (text['state'] == 'approved')
                ActRow([if (mayWrite) withdraw(text)]),
            ],
          ),
      ],
      foot: mayWrite ? ActRow([RecordAct.asking(said('addText'), () => _add(context))]) : null,
    );
  }
}

/// Every decision on it, the last one first.
class _Decisions extends StatelessWidget {
  const _Decisions(this.recall);

  final Json recall;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final history = rowsOf(recall['history']).reversed.toList();
    String state(Object? code) => code == null ? '' : strings('legal.products.recalls.state.$code');

    return FoldedParts([
      (
        title: strings('legal.products.recalls.history'),
        said: recorded(strings, history.length),
        children: [
          for (final (index, step) in history.indexed) ...[
            if (index > 0) const Divider(),
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 9),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  ProseText(
                    strings('legal.products.recalls.action.${step['action']}', {
                      'from': state(step['from_state']),
                      'to': state(step['to_state']),
                    }),
                    style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
                  ),
                  if (step['note'] != null)
                    ProseText(named(step['note']), style: theme.textTheme.bodyMedium),
                  ProseText(
                    together(strings, [
                      named(step['by']),
                      formatsOf(context).dateTime('${step['at']}'),
                    ]),
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    ]);
  }
}

// ─── One report ───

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
      action: strings('app.save'),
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
        final severities = asking.named(_severities, 'legal.products.reports.howSerious');
        final sources = asking.named(_sources, 'legal.products.reports.kindOfSource');
        Choice? held(List<Choice> choices, String name) =>
            choices.where((one) => one.$1 == '${report[name]}').firstOrNull;

        return AskSheet(
          title: said('correct'),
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
      next: (context, report, _) => mayOpen && mayRead && listOf(report['may_move_to']).isNotEmpty
          ? RecordAct.asking(said('move'), () => move(report), primary: true)
          : null,
      regions: (context, report, _) => [
        RecordHead(
          title: strings('legal.products.reports.one', {'reference': named(report['reference'])}),
        ),
        _Report(report, auth: auth, correct: mayWork(report) ? () => correct(report) : null),
        _Person(report),
        CaseFollows(
          report,
          auth: auth,
          filters: filters,
          prepare: mayRead && auth.may('legal.manage_documents')
              ? (body) => api.addToReport(id, 'letters', body)
              : null,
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
        if (mayOpen || rowsOf(report['recalls']).isNotEmpty)
          _RecallsFrom(report, auth: auth, filters: filters, mayOpen: mayOpen),
      ],
    );
  }
}

class _Report extends StatelessWidget {
  const _Report(this.report, {required this.auth, required this.correct});

  final Json report;
  final AuthController auth;

  /// The sheet that puts a particular right. Null where this reader changes nothing.
  final Widget Function()? correct;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.products.reports.$key');
    String? day(String name) => report[name] == null ? null : formats.date('${report[name]}');

    return StandingLead(
      label: strings('legal.shared.status'),
      standing: said('state.${report['state']}'),
      signal: reportSignal(report['state']),
      answer: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StateChip(
            said('howSerious.${report['severity']}'),
            severitySignal(report['severity']),
          ),
        ),
      ],
      facts:
          onRecord(strings, [
            (_productWord(auth, strings), isolated('${report['product']}')),
            (
              strings('legal.products.market'),
              inLanguage(strings, report['market'], report['market_ar']),
            ),
            (
              strings('legal.products.one.batch'),
              report['batch'] == null ? null : isolated('${report['batch']}'),
            ),
            (said('source'), said('kindOfSource.${report['source']}')),
            (said('reported'), day('reported_on')),
            (said('occurred'), day('occurred_on')),
          ]).followedBy([
            if (correct case final sheet?)
              ActRow([RecordAct.asking(strings('legal.shared.correct'), sheet, quiet: true)]),
          ]).toList(),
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

    return Panel(
      title: said('corrected'),
      rows: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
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
        ),
      ],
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
    final theme = Theme.of(context);
    final personal = mapOf(report['personal']);
    String said(String key) => strings('legal.products.reports.$key');

    return Panel(
      title: said('person'),
      rows: [
        if (report['personal_withheld'] == true)
          NothingYet(said('personWithheld'))
        else ...[
          for (final MapEntry(key: name, value: label) in _asked.entries)
            if (personal[name] case final String words)
              PanelRow(
                children: [
                  Text(said(label), style: theme.textTheme.bodySmall),
                  ProseText(isolated(words), style: theme.textTheme.bodyLarge),
                ],
              ),
          if (_asked.keys.any((name) => personal[name] == null))
            PanelRow(
              children: onRecord(strings, [
                for (final MapEntry(key: name, value: label) in _asked.entries)
                  if (personal[name] == null) (said(label), null),
              ]),
            ),
        ],
      ],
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

    return Panel(
      title: strings('legal.products.reports.recallsFrom'),
      rows: [
        if (recalls.isEmpty) NothingYet(strings('legal.products.recalls.none')),
        for (final recall in recalls)
          RecordRow(
            title: isolated('${recall['reference']}'),
            end: StateChip(
              strings('legal.products.recalls.state.${recall['state']}'),
              recallSignal(recall['state']),
            ),
            onTap: () => openAndReturn(
              context,
              ProductRecallScreen(auth: auth, filters: filters, id: idOf(recall['id'])),
            ),
          ),
      ],
      foot: !mayOpen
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
              done: (made) =>
                  openAndReturn(context, caseScreen(made as Json, auth: auth, filters: filters)),
            ),
    );
  }
}
