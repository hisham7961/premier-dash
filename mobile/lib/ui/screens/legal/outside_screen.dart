/// What has to be done outside for one entity: what somebody approved and nobody has done yet, what
/// was done and the paper that shows it, and what was tried from here and stopped.
///
/// Nothing leaves from this page. A person pays, signs or goes to the office, and writes down that
/// they did against the approval they had for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/officer_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'compliance_pieces.dart' show StateChip;
import 'form_asks.dart' show amountAsk;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'officer_pieces.dart';
import 'paper_pieces.dart';
import 'work_pieces.dart';

/// Today where the business is, as a calendar counts it.
DateTime get _today {
  final now = Formats.toBusiness(DateTime.now());

  return DateTime.utc(now.year, now.month, now.day);
}

class OutsideScreen extends StatelessWidget {
  const OutsideScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.attempt,
    this.outcome,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The line a link was about: something tried from here, or something done outside.
  final int? attempt;
  final int? outcome;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.approvals,
    page: 'legal.outside',
    title: Strings.of(context)('legal.outside.title'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) {
      final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
      final api = OfficerRepository(auth.api, subject.entityId);

      return [
        AsyncSection<Json>(
          rows: 6,
          panel: true,
          load: api.outside,
          builder: (context, answer) => _Outside(
            desk: desk,
            api: api,
            lists: mapOf(answer['data']),
            meta: mapOf(answer['meta']),
            attempt: attempt,
            outcome: outcome,
          ),
        ),
      ];
    },
  );
}

class _Outside extends StatelessWidget {
  const _Outside({
    required this.desk,
    required this.api,
    required this.lists,
    required this.meta,
    this.attempt,
    this.outcome,
  });

  final Desk desk;
  final OfficerRepository api;
  final Json lists;
  final Json meta;
  final int? attempt;
  final int? outcome;

  List<Json> get _operations => rowsOf(meta['operations']);
  bool get _isConnected => _operations.any((one) => one['connected'] == true);

  int _inState(String code) =>
      rowsOf(lists['allowed']).where((row) => mapOf(row['state'])['code'] == code).length;

  /// What a list leaves out, in a line each.
  List<String> _leftOut(BuildContext context, String list) {
    final strings = Strings.of(context);
    final hidden = idOf(mapOf(meta['not_named'])[list] ?? 0);

    return [
      if (mapOf(meta['more'])[list] == true)
        strings('legal.outside.newest', {'n': formatsOf(context).count(idOf(meta['shown'] ?? 0))}),
      if (hidden > 0) strings.plural('legal.outside.withheld', hidden),
    ];
  }

  Future<void> _done(BuildContext context, Object said) async {
    if (said case final String words) sayDone(context, words);
    await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.outside.$key');
    final (allowed, done, tried) = (
      rowsOf(lists['allowed']),
      rowsOf(lists['done']),
      rowsOf(lists['tried']),
    );
    final small = Theme.of(context).textTheme.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: counted(_inState('allowed')),
          kind: MetricKind.count,
          answer: [
            if (meta['may_ask'] == true)
              ActRow([
                RecordAct.asking(said('ask'), () => _asking(context), primary: true),
              ], done: (words) => _done(context, words)),
          ],
          scope: [
            for (final line in [
              if (_inState('waiting') case final n when n > 0)
                strings.plural('legal.outside.waiting', n),
              if (_inState('expired') case final n when n > 0)
                strings.plural('legal.outside.expired', n),
              if (done.isNotEmpty && mapOf(meta['more'])['done'] != true)
                strings.plural('legal.outside.doneCount', done.length),
              // The figure counts what this reader may open, so what it leaves out is said beside it.
              ..._leftOut(context, 'allowed'),
              if (!_isConnected) said('nothingLeaves'),
            ])
              ProseText(line, style: small),
          ],
        ),
        if (allowed.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 20),
            child: StateBlock(
              state: LoadState.empty,
              title: said('openNone'),
              body: said('openNoneBody'),
            ),
          )
        else
          LedList(title: said('open'), rows: allowed, row: (row) => _allowed(context, row)),
        if (done.isNotEmpty || _leftOut(context, 'done').isNotEmpty)
          LedList(
            title: said('done'),
            rows: done,
            followed: outcome,
            foot: _leftOut(context, 'done'),
            row: (row) => _deed(context, row),
          ),
        if (tried.isNotEmpty || _leftOut(context, 'tried').isNotEmpty)
          LedList(
            title: said('tried'),
            note: said('triedBody'),
            rows: tried,
            followed: attempt,
            foot: _leftOut(context, 'tried'),
            row: (row) => _attempt(context, row),
          ),
        FoldedParts([
          (
            title: said('acts'),
            said: _isConnected ? null : said('notConnected'),
            children: [
              for (final one in _operations)
                OperationLine(
                  one,
                  note: switch (one['key']) {
                    'send_a_letter' => said('onLetter'),
                    'submit_a_filing' => said('onFiling'),
                    _ => null,
                  },
                  state: one['never_done_here'] == true
                      ? said('never')
                      : one['connected'] == true
                      ? said('connected')
                      : null,
                  signal: one['connected'] == true ? Signal.info : Signal.none,
                ),
            ],
          ),
        ]),
      ],
    );
  }

  // ─── The lines ───

  /// A way to another page, where this phone has one the reader may open.
  RecordAct? _opens(BuildContext context, String label, Object? to) {
    final open = legalLink(context, to as String?, auth: desk.auth, filters: desk.filters);

    // What was decided there may have changed what stands here.
    return open == null ? null : RecordAct(label, () => open().then((_) => true), quiet: true);
  }

  Widget _line(
    BuildContext context,
    Json row, {
    required List<String?> about,
    Widget? chip,
    Json? work,
    List<RecordAct?> acts = const [],
  }) {
    final text = Theme.of(context).textTheme;

    return PanelRow(
      children: [
        FigureRow(
          start: ProseText(outsideName(Strings.of(context), row), style: text.titleMedium),
          end: chip ?? const SizedBox.shrink(),
        ),
        for (final line in about.nonNulls) ProseText(line, style: text.bodyMedium),
        if (work != null) WorkHeld(work, auth: desk.auth),
        ActRow(acts, done: (words) => _done(context, words)),
      ],
    );
  }

  Widget _allowed(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final state = mapOf(row['state'])['code'];
    String said(String key, [Json? values]) => strings('legal.outside.$key', values);
    String day(Object? at) => isolated(formats.date(at as String?));
    final operation = mapOf(row['operation'])['code'];
    final isConnected = _operations.any(
      (one) => one['key'] == operation && one['connected'] == true,
    );

    return _line(
      context,
      row,
      chip: StateChip(saidOf(strings, row['state']) ?? '', allowedSignal(state)),
      about: [
        if (mapOf(row['asked_by'])['name'] case final name?)
          said('askedBy', {'name': named(name), 'date': day(row['asked_at'])}),
        if (mapOf(row['decided_by'])['name'] case final name?)
          said('approvedBy', {'name': named(name), 'date': day(row['decided_at'])}),
        if (state == 'allowed' && row['expires_at'] != null)
          said('goodUntil', {'date': day(row['expires_at'])}),
        if (state == 'expired') said('ranOut', {'date': day(row['expires_at'])}),
      ],
      acts: [
        if (row['may_record'] == true)
          RecordAct.asking(said('record'), () => _recording(context, row)),
        // Only what somebody connected can be carried out from here. As shipped nothing is.
        if (state == 'allowed' && meta['may_try'] == true && isConnected)
          RecordAct.asking(said('doIt'), () => _carryingOut(strings, row, '$operation')),
        _opens(context, said('openRequest'), row['to']),
      ],
    );
  }

  Widget _deed(BuildContext context, Json row) {
    final strings = Strings.of(context);
    String said(String key, [Json? values]) => strings('legal.outside.$key', values);
    final paper = mapOrNull(row['evidence']);
    final name = inLanguage(strings, paper?['title'], paper?['title_ar']);

    return _line(
      context,
      row,
      about: [
        said('doneOn', {'date': isolated(formatsOf(context).date(row['done_on'] as String?))}),
        if (mapOf(row['recorded_by'])['name'] case final who?)
          said('recordedBy', {'name': named(who)}),
        if (row['reference'] case final String number)
          said('number', {'n': named(number)})
        else if (row['reference_withheld'] == true)
          said('numberWithheld'),
        if (paper == null) said('paperWithheld'),
      ],
      acts: [
        if (name != null) _opens(context, said('shownBy', {'paper': named(name)}), paper?['to']),
        _opens(context, said('openRequest'), mapOf(row['approval'])['to']),
      ],
    );
  }

  Widget _attempt(BuildContext context, Json row) {
    final strings = Strings.of(context);
    String said(String key, [Json? values]) => strings('legal.outside.$key', values);
    final by = mapOf(row['by'])['name'];

    return _line(
      context,
      row,
      about: [
        '${saidOf(strings, row['state']) ?? ''}.',
        said('triedBy', {
          'name': by == null ? saidOf(strings, row['made_by']) ?? '' : named(by),
          'when': isolated(formatsOf(context).dateTime(row['at'] as String?)),
        }),
        for (final reason in rowsOf(row['reasons'])) saidOf(strings, reason),
      ],
      work: mapOrNull(row['work']),
      acts: [_opens(context, said('openRequest'), mapOf(row['approval'])['to'])],
    );
  }

  // ─── The forms ───

  Widget _carryingOut(Strings strings, Json row, String operation) => AskSheet(
    title: strings('legal.outside.doItTitle'),
    body: strings('legal.outside.doItBody'),
    action: strings('legal.outside.doIt'),
    send: (_) =>
        api.attempt(operation, idOf(row['id'])).then((_) => strings('legal.outside.handedOver')),
  );

  /// It counts as done once the paper that shows it is on file.
  Widget _recording(BuildContext context, Json row) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.outside.$key');

    return AskSheet(
      title: outsideName(strings, row),
      body: said('recordBody'),
      action: said('record'),
      asks: (_) => [
        Asking(context, desk.auth).paper(
          desk.entityId,
          name: 'evidence_document_id',
          label: said('paper'),
          hint: said('paperHint'),
          required: true,
        ),
        FormAsk.day('done_on', said('on'), required: true, to: _today),
        FormAsk.words('reference', said('reference')),
      ],
      send: (body) => api.record(idOf(row['id']), body).then((_) => said('recorded')),
    );
  }

  /// Which act, which record, and what that act has to say about itself.
  Widget _asking(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.outside.field.$key');
    final here = _operations.where((one) => one['asked_for_here'] == true).toList();

    List<FormAsk> asks(Json answers) {
      final act = (answers['operation'] as Choice?)?.$1;
      final kinds = kindsFor(here, act);
      final about = kinds.length == 1
          ? kinds.single['code']
          : (answers['subject_kind'] as Choice?)?.$1;

      return [
        pickAsk(
          'operation',
          said('what'),
          required: true,
          choices: [
            for (final one in here)
              ('${one['key']}', inLanguage(strings, one['label'], one['label_ar']) ?? '', null),
          ],
        ),
        if (kinds.length > 1)
          pickAsk(
            'subject_kind',
            said('about'),
            required: true,
            choices: [
              for (final kind in kinds) ('${kind['code']}', saidOf(strings, kind) ?? '', null),
            ],
          ),
        for (final kind in outsideRecords)
          if (about == kind && kinds.any((one) => one['code'] == kind))
            pickAsk(
              '${kind}_id',
              said('record'),
              hint: said('recordHint'),
              required: true,
              search: (words) async => [
                for (final row in await api.records(kind, words))
                  ('${row['id']}', inLanguage(strings, row['title'], row['title_ar']) ?? '', null),
              ],
            ),
        ...switch (act) {
          'pay' => [
            amountAsk(
              strings,
              'amount',
              said('amount'),
              currency: '${desk.entity['functional_currency'] ?? ''}',
              required: true,
            ),
            FormAsk.words('pay_to', said('payTo'), required: true),
            FormAsk.words('reference', said('reference')),
            FormAsk.day('due_on', said('payBy')),
          ],
          'share_a_document' => [
            FormAsk.words('recipient', said('recipient'), required: true),
            FormAsk.day('until', said('until'), required: true, from: _today),
            FormAsk.words('purpose', said('purpose'), required: true, lines: 3),
            yesNoAsk(strings, 'as_privileged', said('privileged'), hint: said('privilegedHint')),
          ],
          'act_for_the_company' => [
            FormAsk.words('what', said('act'), hint: said('actHint'), required: true, lines: 3),
            FormAsk.words('with_whom', said('withWhom'), required: true),
            FormAsk.day('by', said('by')),
          ],
          _ => const <FormAsk>[],
        },
        if (act != null) FormAsk.words('note', said('note'), lines: 3),
      ];
    }

    return AskSheet(
      title: strings('legal.outside.ask'),
      body: strings('legal.outside.askBody'),
      action: strings('legal.outside.ask'),
      asks: asks,
      // Another act is about another kind of record, so what was chosen for the last one goes.
      settle: (name, answers) {
        if (name == 'operation') answers.remove('subject_kind');
        if (name == 'operation' || name == 'subject_kind') {
          for (final kind in outsideRecords) {
            answers.remove('${kind}_id');
          }
        }
      },
      send: (body) => api.ask(outsideBody(body)).then((_) => strings('legal.outside.asked')),
    );
  }
}
