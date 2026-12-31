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
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'choosing.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'common_asks.dart' show Asking;
import 'form_asks.dart' show amountAsk;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'work_pieces.dart';
import 'work_rows.dart';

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
    hasSides: true,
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

class _Outside extends StatefulWidget {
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

  @override
  State<_Outside> createState() => _OutsideState();
}

class _OutsideState extends State<_Outside> {
  Desk get desk => widget.desk;
  OfficerRepository get api => widget.api;
  Json get meta => widget.meta;

  /// The one on the signal, which is not said a second time beneath.
  Object? _standing;

  List<Json> get _operations => rowsOf(meta['operations']);
  bool get _isConnected => _operations.any((one) => one['connected'] == true);

  static Object? _code(Json row) => mapOf(row['state'])['code'];

  int _inState(String code) =>
      rowsOf(widget.lists['allowed']).where((row) => _code(row) == code).length;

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

  Future<void> _ask(BuildContext context, [Json? operation]) async {
    final said = await showSheet<Object>(context, _asking(context, operation));
    if (said != null && context.mounted) await _done(context, said);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.outside.$key');
    final (allowed, done, tried) = (
      rowsOf(widget.lists['allowed']),
      rowsOf(widget.lists['done']),
      rowsOf(widget.lists['tried']),
    );
    // Approved, and this reader is to do it or to write down that it was done.
    final open = [
      for (final row in allowed)
        if (_code(row) == 'allowed' && _acts(context, row).length > 1) row,
    ];
    final standing = open.any((row) => row['id'] == _standing)
        ? _standing
        : open.firstOrNull?['id'];
    final left = [
      for (final row in allowed)
        if (row['id'] != standing) row,
    ];
    final mayAsk = meta['may_ask'] == true;

    return Sides([
      ...gripped(
        context,
        above: (grip) => _lead(context, grip, asks: mayAsk && open.isNotEmpty),
        below: open.isNotEmpty
            ? (grip) => WorkTurn(
                grip: grip,
                keys: [for (final row in open) idOf(row['id'])],
                title: (at) => saidOf(strings, open[at]['operation']) ?? '',
                onTurn: (at) => setState(() => _standing = open[at]['id']),
                done: (words) => _done(context, words),
                builder: (context, at) => _named(context, open[at]),
                act: (at) => _acts(context, open[at]),
              )
            : mayAsk
            ? (grip) => _asks(context, grip)
            : null,
      ),
      if (left.isNotEmpty || (allowed.isNotEmpty && _leftOut(context, 'allowed').isNotEmpty))
        Aside(
          _Led(
            title: said('open'),
            rows: left,
            foot: _leftOut(context, 'allowed'),
            row: (row) => _allowed(context, row),
          ),
        ),
      if (done.isNotEmpty || _leftOut(context, 'done').isNotEmpty)
        Aside(
          _Led(
            title: said('done'),
            rows: done,
            followed: widget.outcome,
            foot: _leftOut(context, 'done'),
            row: (row) => _deed(context, row),
          ),
        ),
      if (tried.isNotEmpty || _leftOut(context, 'tried').isNotEmpty)
        Aside(
          _Led(
            title: said('tried'),
            about: said('triedBody'),
            rows: tried,
            followed: widget.attempt,
            foot: _leftOut(context, 'tried'),
            row: (row) => _attempt(context, row),
          ),
        ),
      Aside(
        RowPanel(
          children: [
            FoldRow(
              name: said('acts'),
              about: _isConnected ? null : said('notConnected'),
              within: (_) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in _operations) _operation(context, one, mayAsk: mayAsk)],
              ),
            ),
          ],
        ),
      ),
    ]);
  }

  /// Where the acts stand on their way: asked for, approved, done. It leads with what is to be done, and where nothing is,
  /// with what waits for a word.
  Widget _lead(BuildContext context, Cuts? grip, {required bool asks}) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.outside.$key');
    final (waits, open, expired) = (_inState('waiting'), _inState('allowed'), _inState('expired'));
    final done = rowsOf(widget.lists['done']).length;
    final isNone = waits + open + expired + done == 0;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (isNone) ...[
              LeadWord(said('openNone')),
              SmallWords([said('openNoneBody')]),
            ] else ...[
              Headline(said(open > 0 ? 'lead' : 'open')),
              StagesOnWay([
                (said('stage.waiting'), waits),
                (said('stage.open'), open),
                // Where only the newest of them are here, how many there are is not known.
                (said('done'), mapOf(meta['more'])['done'] == true ? null : done),
              ], chief: open == 0 && waits > 0 ? 0 : 1),
            ],
            if (asks) Act(said('ask'), sign: Signs.add, onPressed: () => _ask(context)),
            AboveGrip(
              grip,
              child: SmallWords([
                if (expired > 0) strings.plural('legal.outside.expired', expired),
                if (rowsOf(widget.lists['allowed']).isEmpty) ..._leftOut(context, 'allowed'),
                if (!_isConnected) said('nothingLeaves'),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// What can be asked for, each kind of act one press away from its own questions.
  Widget _asks(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.outside.ask'))),
            for (final one in _operations)
              if (one['asked_for_here'] == true)
                Act(
                  inLanguage(strings, one['label'], one['label_ar']) ?? '',
                  isWide: true,
                  onPressed: () => _ask(context, one),
                ),
          ],
        ),
      ),
    );
  }

  // ─── The lines ───

  /// One kind of act: what it is, and where it is asked for.
  Widget _operation(BuildContext context, Json one, {required bool mayAsk}) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.outside.$key');
    final isAsked = mayAsk && one['asked_for_here'] == true;

    return EntryRow(
      name: inLanguage(strings, one['label'], one['label_ar']) ?? '',
      about: [
        ?inLanguage(strings, one['about'], one['about_ar']),
        ...switch (one['key']) {
          'send_a_letter' => [said('onLetter')],
          'submit_a_filing' => [said('onFiling')],
          _ => const <String>[],
        },
        if (one['never_done_here'] == true) said('never'),
      ].join('\n'),
      state: one['never_done_here'] != true && one['connected'] == true
          ? NewsMark(said('connected'), news: News.good)
          : null,
      goesOn: isAsked,
      onTap: isAsked ? () => _ask(context, one) : null,
    );
  }

  /// A way to another page, where this phone has one the reader may open.
  RecordAct? _opens(BuildContext context, String label, Object? to) {
    final open = legalLink(context, to as String?, auth: desk.auth, filters: desk.filters);

    // What was decided there may have changed what stands here.
    return open == null ? null : RecordAct(label, () => open().then((_) => true), quiet: true);
  }

  /// A row whose one way leads on opens it at once; one with more to it, or something to be done, opens where it stands.
  Widget _line(
    BuildContext context,
    Json row, {
    required List<String?> about,
    List<String?> within = const [],
    NewsMark? state,
    Json? work,
    List<RecordAct?> acts = const [],
    bool isOpen = false,
  }) {
    final (name, lines) = (outsideName(Strings.of(context), row), about.nonNulls.join('\n'));
    final open = legalLink(
      context,
      (row['to'] ?? mapOf(row['approval'])['to']) as String?,
      auth: desk.auth,
      filters: desk.filters,
    );
    final ways = acts.nonNulls.toList();

    if (work == null &&
        within.nonNulls.isEmpty &&
        (ways.isEmpty || (ways.length == 1 && open != null))) {
      return EntryRow(
        name: name,
        about: lines,
        state: state,
        goesOn: open != null,
        onTap: open == null
            ? null
            : () async {
                await open();
                if (context.mounted) await _done(context, true);
              },
      );
    }

    return FoldRow(
      name: name,
      about: lines,
      state: state,
      isOpen: isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          SmallWords(within),
          if (work != null) WorkHeld(work, auth: desk.auth),
          ActRow(ways, done: (words) => _done(context, words)),
        ],
      ),
    );
  }

  /// Who asked for it, who approved it and how long that holds.
  List<String?> _story(BuildContext context, Json row) {
    final (strings, formats) = (Strings.of(context), formatsOf(context));
    String said(String key, [Json? values]) => strings('legal.outside.$key', values);
    String day(Object? at) => isolated(formats.date(at as String?));

    return [
      if (mapOf(row['asked_by'])['name'] case final name?)
        said('askedBy', {'name': named(name), 'date': day(row['asked_at'])}),
      if (mapOf(row['decided_by'])['name'] case final name?)
        said('approvedBy', {'name': named(name), 'date': day(row['decided_at'])}),
      if (_code(row) == 'allowed' && row['expires_at'] != null)
        said('goodUntil', {'date': day(row['expires_at'])}),
      if (_code(row) == 'expired') said('ranOut', {'date': day(row['expires_at'])}),
    ];
  }

  List<RecordAct> _acts(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final operation = mapOf(row['operation'])['code'];
    final isConnected = _operations.any(
      (one) => one['key'] == operation && one['connected'] == true,
    );

    return [
      if (row['may_record'] == true)
        RecordAct.asking(strings('legal.outside.record'), () => _recording(context, row)),
      // Only what somebody connected can be carried out from here. As shipped nothing is.
      if (_code(row) == 'allowed' && meta['may_try'] == true && isConnected)
        RecordAct.asking(
          strings('legal.outside.doIt'),
          () => _carryingOut(strings, row, '$operation'),
        ),
      ?_opens(context, strings('legal.outside.openRequest'), row['to']),
    ];
  }

  Widget _named(BuildContext context, Json row) {
    final (strings, about) = (Strings.of(context), mapOrNull(row['about']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (inLanguage(strings, about?['title'], about?['title_ar']) ??
                saidOf(strings, about?['kind'])
            case final name?)
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: NameText(name, style: context.type.titleLarge),
          ),
        SmallWords(_story(context, row)),
      ],
    );
  }

  Widget _allowed(BuildContext context, Json row) => _line(
    context,
    row,
    about: _story(context, row),
    state: NewsMark(
      saidOf(Strings.of(context), row['state']) ?? '',
      news: switch (_code(row)) {
        'allowed' => News.good,
        'expired' => News.watch,
        _ => News.calm,
      },
    ),
    acts: _acts(context, row),
  );

  Widget _deed(BuildContext context, Json row) {
    final strings = Strings.of(context);
    String said(String key, [Json? values]) => strings('legal.outside.$key', values);
    final paper = mapOrNull(row['evidence']);
    final name = inLanguage(strings, paper?['title'], paper?['title_ar']);

    return _line(
      context,
      row,
      isOpen: row['id'] == widget.outcome,
      about: [
        said('doneOn', {'date': isolated(formatsOf(context).date(row['done_on'] as String?))}),
        if (paper == null) said('paperWithheld'),
      ],
      within: [
        if (mapOf(row['recorded_by'])['name'] case final who?)
          said('recordedBy', {'name': named(who)}),
        if (row['reference'] case final String number)
          said('number', {'n': named(number)})
        else if (row['reference_withheld'] == true)
          said('numberWithheld'),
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
      isOpen: row['id'] == widget.attempt,
      about: [
        '${saidOf(strings, row['state']) ?? ''}.',
        said('triedBy', {
          'name': by == null ? saidOf(strings, row['made_by']) ?? '' : named(by),
          'when': isolated(formatsOf(context).dateTime(row['at'] as String?)),
        }),
      ],
      within: [for (final reason in rowsOf(row['reasons'])) saidOf(strings, reason)],
      work: mapOrNull(row['work']),
      acts: [_opens(context, said('openRequest'), mapOf(row['approval'])['to'])],
    );
  }
}

/// The forms: to ask for an act, to record that it was done, and to carry it out from here.
extension _Forms on _OutsideState {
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
  Widget _asking(BuildContext context, [Json? chosen]) {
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
      held: {
        if (chosen != null)
          'operation': (
            '${chosen['key']}',
            inLanguage(strings, chosen['label'], chosen['label_ar']) ?? '',
            null,
          ),
      },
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

/// Rows of one list under its name, or the one a link named until all of them are asked for.
class _Led extends StatefulWidget {
  const _Led({
    required this.title,
    required this.rows,
    required this.row,
    this.about,
    this.foot = const [],
    this.followed,
  });

  final String title;
  final String? about;
  final List<Json> rows;
  final Widget Function(Json row) row;

  /// What the list leaves out, a line for each.
  final List<String> foot;
  final int? followed;

  @override
  State<_Led> createState() => _LedState();
}

class _LedState extends State<_Led> {
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final one = _all || widget.followed == null
        ? null
        : widget.rows.where((row) => row['id'] == widget.followed).firstOrNull;

    return RowPanel(
      title: widget.title,
      about: widget.about,
      beside: one == null
          ? null
          : WordLink(
              Strings.of(context)('legal.inbox.showAll'),
              onPressed: () => setState(() => _all = true),
            ),
      foot: widget.foot.isEmpty ? null : SmallWords(widget.foot),
      children: one == null
          ? [
              ShortList([for (final row in widget.rows) widget.row(row)], first: 8),
            ]
          : [widget.row(one)],
    );
  }
}
