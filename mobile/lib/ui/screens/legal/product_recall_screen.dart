/// One recall: what is taken back, which lots, how far it is and what comes next; then who has what to do, the texts and
/// the decisions. Nothing here leaves the platform. A text for the outside is a draft until somebody approves its words,
/// and an approved one is one a person may use.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadsOn, PartLead, gripped;
import 'choosing.dart';
import 'common_asks.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_case_lead.dart';
import 'product_case_parts.dart';
import 'product_report_screen.dart';

const _audiences = ['authority', 'customers', 'distributors', 'public'];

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
      about: _numbered(strings, recall),
      action: said('move'),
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
      hasSides: true,
      regions: (context, recall, _) {
        final to = [for (final state in listOf(recall['may_move_to'])) said('state.$state')];
        final last = rowsOf(recall['history']).lastOrNull;
        final ended = recall['is_settled'] == true ? said('state.${recall['state']}') : null;

        return [
          Sides([
            ...gripped(
              context,
              above: (grip) => _WhichLots(recall, grip: grip),
              below: !CaseNext.isFor(recall, to, ended)
                  ? null
                  : (grip) => CaseNext(
                      recall,
                      to: to,
                      move: mayWrite(recall) && to.isNotEmpty
                          ? RecordAct.asking(said('move'), () => move(recall), primary: true)
                          : null,
                      ended: ended,
                      why: ended == null || last?['note'] == null ? null : named(last?['note']),
                      grip: grip,
                    ),
            ),
            Aside(
              _Case(
                recall,
                auth: auth,
                filters: filters,
                mayWrite: mayWrite(recall),
                asking: asking,
              ),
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
            Aside(
              CaseFollows(
                recall,
                auth: auth,
                filters: filters,
                prepare: auth.may('legal.manage_documents')
                    ? (body) => api.addToRecall(id, 'letters', body)
                    : null,
              ),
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
          ]),
        ];
      },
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
        about: _numbered(strings, recall),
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
    final markets = rowsOf(recall['markets']);
    final batches = rowsOf(recall['batches']);
    final from = mapOrNull(recall['adverse_event']);
    String said(String key) => strings('legal.products.recalls.$key');

    return Tile(
      title: said('reason'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(named(recall['reason']), style: context.type.bodyMedium),
          if (markets.isEmpty || batches.isEmpty)
            Pairs([
              (
                strings('legal.shared.notRecorded'),
                together(strings, [
                  if (markets.isEmpty) said('markets'),
                  if (batches.isEmpty) said('batches'),
                ]),
              ),
            ]),
          if (from != null)
            LeadsOn(
              '${said('fromReport')} ${named(from['reference'])}',
              () => openPage<void>(
                context,
                ProductReportScreen(auth: auth, filters: filters, id: idOf(from['id'])),
              ),
            ),
          ActRow([if (mayWrite) RecordAct.asking(said('widen'), () => _widen(context))]),
        ],
      ),
    );
  }
}

/// What the lead says of a recall: its name, the lots as large as they are read out, the product and its markets, and
/// how far it is.
class _WhichLots extends StatelessWidget {
  const _WhichLots(this.recall, {this.grip});

  final Json recall;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final batches = rowsOf(recall['batches']);
    String said(String key) => strings('legal.products.recalls.$key');

    return PartLead(
      title: strings('legal.products.recalls.numbered', {'reference': named(recall['reference'])}),
      grip: grip,
      answer: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            NameText(isolated('${recall['title']}'), style: context.type.titleLarge),
            for (final batch in batches)
              Text(isolated('${batch['batch']}'), style: FigureSize.high.style(context)),
            ProseText(
              together(strings, [
                said('kind.${recall['kind']}'),
                named(recall['product']),
                for (final market in rowsOf(recall['markets'])) ?nameOf(strings, market),
              ]),
              style: context.type.bodyMedium,
            ),
            // A batch the books hold nothing of by that name is worth a phone call in a recall.
            for (final batch in batches)
              if (batch['in_the_books'] != true)
                NewsMark(
                  strings('legal.products.recalls.batchNotInBooks', {
                    'batch': named(batch['batch']),
                  }),
                  news: News.watch,
                ),
          ],
        ),
      ),
      beneath: [
        Builder(
          builder: (context) => CaseWay(
            wayOfRecall(strings, recall),
            at: stepOfRecall(recall['state']),
            isOver: recall['is_settled'] == true,
          ),
        ),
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
    final texts = rowsOf(recall['texts']);
    final note = inLanguage(strings, recall['transmission_note'], recall['transmission_note_ar']);
    String said(String key) => strings('legal.products.recalls.$key');
    String shared(String key) => strings('legal.shared.$key');

    RecordAct withdraw(Json text) => RecordAct.asking(
      said('withdrawText'),
      () => AskSheet(
        title: said('withdrawText'),
        about: _called(strings, text),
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
          about: _called(strings, text),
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
          about: _called(strings, text),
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

    final add = mayWrite ? ActRow([RecordAct.asking(said('addText'), () => _add(context))]) : null;
    // That none is ever sent from here holds before the first of them as well.
    if (texts.isEmpty) {
      return NoneYet(said('texts'), [said('textsNone'), ?note].join('\n'), act: add);
    }

    return RowPanel(
      title: said('texts'),
      about: note,
      foot: add,
      children: [
        for (final text in texts)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              EntryRow(
                name: _called(strings, text),
                state: NewsMark(
                  said('textState.${text['state']}'),
                  news: text['state'] == 'approved' ? News.good : News.calm,
                ),
              ),
              QuoteText('${text['body']}'),
              if (text['approved_at'] != null)
                ProseText(
                  strings('legal.products.recalls.approvedBy', {
                    'who': named(text['approved_by']),
                    'on': formatsOf(context).dateTime('${text['approved_at']}'),
                  }),
                  style: context.type.bodySmall,
                ),
              if (text['state'] == 'draft')
                step(text)
              else if (text['state'] == 'approved')
                ActRow([if (mayWrite) withdraw(text)]),
            ],
          ),
      ],
    );
  }
}

/// A recall by its number, and one of its texts by whom it is for and its language: the names a window about them carries.
String _numbered(Strings strings, Json recall) =>
    strings('legal.products.recalls.numbered', {'reference': named(recall['reference'])});

String _called(Strings strings, Json text) =>
    '${strings('legal.products.recalls.audience.${text['audience']}')} '
    '(${languageName(strings, text['language']) ?? ''})';

/// Every decision on it, the last one first.
class _Decisions extends StatelessWidget {
  const _Decisions(this.recall);

  final Json recall;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final history = rowsOf(recall['history']).reversed.toList();
    String state(Object? code) => code == null ? '' : strings('legal.products.recalls.state.$code');

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
      child: FoldRow(
        name: strings('legal.products.recalls.history'),
        about: together(strings, {for (final step in history) named(step['by'])}.toList()),
        figureText: formatsOf(context).count(history.length),
        within: (context) => TimeLine([
          for (final step in history)
            Happening(
              together(strings, [named(step['by']), formatsOf(context).dateTime('${step['at']}')]),
              strings('legal.products.recalls.action.${step['action']}', {
                'from': state(step['from_state']),
                'to': state(step['to_state']),
              }),
              about: step['note'] == null ? null : named(step['note']),
            ),
        ]),
      ),
    );
  }
}
