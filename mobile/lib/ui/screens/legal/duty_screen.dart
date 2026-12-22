/// One duty: how it stands and why, by when, on what evidence, under which rule, and who has it.
///
/// The status is worked out from the record and is never typed here. What a person can do is record
/// evidence, decide on it, ask for another reading of it, and say how far the work has come.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'law_pieces.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

class DutyScreen extends StatelessWidget {
  const DutyScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.duty.duty'),
      load: () => DutiesRepository(desk.auth.api).duty(id),
      words: () async => true,
      open: (id) => DutyScreen(desk: desk, id: id),
      notFound: (title: strings('legal.duty.notHere'), body: strings('legal.duty.notHereBody')),
      regions: (context, answer, _) => _Duty(context, desk, answer).parts,
      next: (context, answer, _) => _Duty(context, desk, answer).next,
    );
  }
}

/// The parts of the page, in the order somebody asks about a duty.
class _Duty {
  _Duty(this.context, this.desk, this.answer)
    : strings = Strings.of(context),
      duty = mapOf(answer['data']),
      meta = mapOf(answer['meta']);

  final BuildContext context;
  final Desk desk;

  /// The whole answer: a new one after every act.
  final Json answer;
  final Json duty;
  final Json meta;
  final Strings strings;

  int get id => idOf(duty['id']);
  Json get status => mapOf(duty['status']);
  bool get closed => duty['lifecycle_state'] == 'closed';
  bool get settled => const {'compliant', 'not_applicable'}.contains(status['status']);

  /// Said of the reader and of the duty: nothing more is recorded on one that was closed.
  bool get mayWork => desk.mayOblige && !closed;
  bool get mayApprove => desk.auth.user?.can('legal.approve_actions') ?? false;

  TextTheme get _text => Theme.of(context).textTheme;
  PremierColors get _colors => PremierColors.of(context);

  String _w(String key, [Map<String, Object?>? args]) => strings('legal.duty.$key', args);
  String _day(Object? value) => isolated(formatsOf(context).date(value as String?));
  Widget _quiet(String words) => ProseText(words, style: _text.bodySmall);

  Future<bool> _act(String act, [Json body = const {}]) =>
      DutiesRepository(desk.auth.api).act(id, act, body);

  List<Widget> get parts => [
    RecordHead(
      title: saidOf(strings, duty['title']) ?? '',
      lines: [
        placeAndPeriod(
          strings,
          inLanguage(strings, duty['jurisdiction_name'], duty['jurisdiction_name_ar']),
          duty['period_key'],
        ),
        named(inLanguage(strings, duty['legal_entity'], duty['legal_entity_ar'])),
      ],
    ),
    _stands(),
    _due(),
    if (rowsOf(duty['missing']) case final missing when missing.isNotEmpty)
      MissingPieces(missing, title: _w('needed'), link: linkerOf(context, desk)),
    _evidence(),
    _rules(),
    _work(),
    _judgement(),
    FoldedParts([
      (
        title: _w('history.title'),
        said: null,
        children: [_History(key: ObjectKey(answer), desk: desk, id: id)],
      ),
    ]),
    ExplainNotes([
      saidOf(strings, meta['boundary']),
      if (duty['due_on'] != null) _w('noShift'),
    ], title: _w('workedOut')),
  ];

  /// Without accepted evidence a duty is never shown as met, so that is what one waits for.
  RecordAct? get next => mayWork && !settled && rowsOf(duty['evidence']).isEmpty
      ? RecordAct.asking(_w('evidence.add'), () => _evidenceSheet(), primary: true)
      : null;

  // ─── How it stands, and by when ───

  Widget _stands() {
    final override = mapOf(status['override']);
    final judged = override['state'] == 'in_force';

    return Panel(
      title: _w('statusLabel'),
      rows: [
        PanelRow(
          children: [
            Text(
              strings('legal.status.${status['status']}'),
              style: _text.headlineSmall?.copyWith(
                color: statusTone(context, status['status']) ?? _colors.text,
              ),
            ),
            ProseText(
              judged
                  ? [
                      _w('judgedInstead', {
                        'name': named(override['requested_by']),
                        'date': _day(override['decided_at']),
                        'reason': quoted(override['reason']),
                      }),
                      _w('wouldBe', {
                        'status': strings('legal.status.${status['worked_out_status']}'),
                      }),
                      if (override['until'] != null)
                        _w('judgedUntil', {'date': _day(override['until'])}),
                    ].join(' ')
                  : saidOf(strings, status['because']) ?? '',
              style: _text.bodyLarge,
            ),
            if (status['since'] != null) _quiet(_w('since', {'date': _day(status['since'])})),
          ],
        ),
      ],
    );
  }

  Widget _due() {
    final due = duty['due_on'];
    final from = mapOrNull(duty['due_from']);
    final by = mapOf(duty['due_by_rule']);
    final version = mapOf(duty['due_by_version'])['version_label'];
    final dayOff = mapOf(duty['due_day']);
    final away = due is String && !settled
        ? howFar(strings, daysBetween('${meta['today']}', due))
        : null;
    // Why there is no date: the first piece that stops one, in the words of that piece.
    final undated = rowsOf(duty['missing'])
        .where((piece) => piece['stops'] == 'date')
        .map((piece) => saidOf(strings, piece['why']))
        .firstOrNull;
    final next = [
      for (final one in rowsOf(duty['next_dates']))
        if (one['due_on'] != null)
          one['moved_from'] == null
              ? _day(one['due_on'])
              : _w('nextMoved', {'date': _day(one['due_on']), 'from': _day(one['moved_from'])}),
    ];

    return Panel(
      title: _w('due'),
      rows: [
        PanelRow(
          children: [
            Text(
              due is String ? formatsOf(context).date(due) : _w('noDate'),
              style: _text.headlineSmall?.copyWith(color: due == null ? _colors.muted : null),
            ),
            if (away != null)
              SaidText((text: away, tone: duty['is_overdue'] == true ? Urgency.danger : null))
            else if (due == null && undated != null)
              ProseText(undated, style: _text.bodyMedium),
            if (saidOf(strings, dayOff['says']) case final said?) _quiet(said),
          ],
        ),
        PanelRow(
          children: [
            if (from != null)
              Fact(
                _w('countedFrom'),
                together(strings, [
                  saidOf(strings, from['anchor']),
                  if (from['on'] != null) _day(from['on']),
                ]),
              ),
            if (inLanguage(strings, by['title'], by['title_ar']) case final rule?)
              Fact(
                _w('datedBy'),
                version == null
                    ? isolated(rule)
                    : _w('datedByVersion', {
                        'rule': isolated(rule),
                        'version': isolated('$version'),
                      }),
              ),
            if (mapOrNull(dayOff['moved_from']) case final moved?)
              Fact(_w('movedFrom'), together(strings, [?_dayOffOf(moved), _day(moved['on'])])),
            // When it comes back, as far as an approved rule reaches.
            if (next.isNotEmpty) Fact(_w('next'), together(strings, next)),
            Fact(_w('stage'), _w('stages.${duty['lifecycle_state']}')),
          ],
        ),
      ],
    );
  }

  /// The day off a date was moved from, by the name of the holiday where it has one.
  String? _dayOffOf(Json moved) {
    final day = mapOf(moved['day']);

    return switch (day['code']) {
      'holiday' => named(nameOf(strings, day['holiday'])),
      'weekend' => saidOf(strings, day),
      _ => null,
    };
  }

  // ─── What it rests on ───

  Widget _evidence() {
    final pieces = rowsOf(duty['evidence']);

    return Panel(
      title: _w('evidence.title'),
      note: pieces.isEmpty ? _w('evidence.none') : null,
      rows: [for (final piece in pieces) _piece(piece)],
      // While there is none, the foot of the page asks for one.
      foot: mayWork && (pieces.isNotEmpty || settled)
          ? ActRow([RecordAct.asking(_w('evidence.add'), () => _evidenceSheet())])
          : null,
    );
  }

  Widget _piece(Json piece) {
    final on = piece['occurred_on'];
    final freshness = mapOf(piece['freshness']);
    final stands = mapOf(piece['standing'])['code'] == 'stands';

    return PanelRow(
      children: [
        Text(isolated('${piece['reference'] ?? ''}'), style: _text.titleMedium),
        _quiet(together(strings, [_w('evidenceKind.${piece['kind']}'), if (on != null) _day(on)])),
        if (piece['description'] case final String says)
          Text(isolated(says), style: _text.bodyMedium),
        Fact(_w('evidence.shows'), _w('evidenceShows.${piece['shows']}')),
        Fact(_w('evidence.source'), _w('provenance.${piece['provenance']}')),
        ProseText(
          saidOf(strings, piece['standing']) ?? '',
          style: _text.bodyMedium?.copyWith(color: _colors.text),
        ),
        if (stands && freshness['running_out'] == true)
          SaidText((text: lastsFor(strings, freshness) ?? '', tone: Urgency.warning)),
        _quiet(
          piece['reviewed_by'] != null
              ? together(strings, [
                  _w('evidence.decidedBy', {
                    'name': named(piece['reviewed_by']),
                    'date': _day(piece['reviewed_at']),
                  }),
                  if (piece['accepted_by_its_recorder'] == true) _w('evidence.sameHand'),
                ])
              : _w('evidence.recordedBy', {
                  'name': named(piece['recorded_by']),
                  'date': _day(piece['recorded_at']),
                }),
        ),
        if (piece['legal_hold'] == true)
          _quiet(_w('evidence.held', {'reason': quoted(piece['legal_hold_reason'])})),
        if (desk.mayOblige)
          if (_actsOn(piece) case final acts when acts.isNotEmpty)
            Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
      ],
    );
  }

  /// What can still be done with a piece, by what became of it.
  List<RecordAct> _actsOn(Json piece) {
    RecordAct decide(String act, {bool primary = false, bool quiet = false}) => RecordAct.asking(
      _w('evidence.$act'),
      () => _reasonSheet(
        title: _w('evidence.$act'),
        body: const {'accept', 'withdraw', 'hold'}.contains(act) ? _w('evidence.${act}Body') : null,
        send: (body) => _act('evidence/${piece['id']}/$act', body),
        // Agreeing may be left unexplained, and refusing may not.
        needed: act != 'accept',
        danger: act == 'withdraw',
      ),
      primary: primary,
      quiet: quiet,
    );

    return switch (piece['review_state']) {
      'awaiting' => [decide('accept', primary: true), decide('reject')],
      'accepted' when piece['legal_hold'] == true => [decide('release')],
      'accepted' => [
        RecordAct.asking(_w('evidence.replace'), () => _evidenceSheet(piece)),
        decide('withdraw'),
        decide('hold', quiet: true),
      ],
      _ => const [],
    };
  }

  /// A piece on record is never edited. Correcting it records a new version, and the old one stays.
  FormSheet _evidenceSheet([Json? replaces]) {
    List<(String, String, String?)> choices(String list, String Function(Object? code) word) => [
      for (final code in listOf(meta[list]))
        // An official text is quoted from the source's own page, and only the assistant can say
        // that the assistant read something.
        if (!const {'source_version', 'ai_extracted'}.contains(code)) ('$code', word(code), null),
    ];

    return FormSheet(
      title: _w(replaces == null ? 'evidence.add' : 'evidence.replace'),
      body: replaces == null ? null : _w('evidence.replaceBody'),
      action: _w('evidence.save'),
      held: replaces ?? const <String, dynamic>{'shows': 'fulfilment', 'provenance': 'observed'},
      asks: (_) => [
        FormAsk.choice(
          'kind',
          _w('evidence.kind'),
          choices('evidence_kinds', (code) => _w('evidenceKind.$code')),
          required: true,
        ),
        FormAsk.words(
          'reference',
          _w('evidence.reference'),
          hint: _w('evidence.referenceHint'),
          required: true,
        ),
        FormAsk.choice(
          'shows',
          _w('evidence.shows'),
          choices('evidence_shows', (code) => _w('evidenceShows.$code')),
          required: true,
        ),
        FormAsk.choice(
          'provenance',
          _w('evidence.source'),
          choices('evidence_provenances', (code) => _w('provenance.$code')),
          required: true,
        ),
        FormAsk.day('occurred_on', _w('evidence.on')),
        FormAsk.day('valid_until', _w('evidence.until')),
        FormAsk.words('description', _w('evidence.says'), lines: 3),
      ],
      send: (answers) => _act('evidence', {
        for (final key in const [
          'kind',
          'reference',
          'shows',
          'provenance',
          'occurred_on',
          'valid_until',
          'description',
        ])
          if ('${answers[key] ?? ''}'.trim().isNotEmpty) key: answers[key],
        if (replaces != null) 'replaces_id': replaces['id'],
      }),
    );
  }

  FormSheet _reasonSheet({
    required String title,
    required Future<Object?> Function(Json body) send,
    String? body,
    String? action,
    bool needed = true,
    bool danger = false,
    List<FormAsk> before = const [],
  }) => FormSheet(
    title: title,
    body: body,
    action: action ?? title,
    danger: danger,
    asks: (_) => [
      ...before,
      FormAsk.words(
        needed ? 'reason' : 'note',
        _w(needed ? 'evidence.reason' : 'evidence.note'),
        required: needed,
        lines: 3,
      ),
    ],
    send: (answers) => send({
      for (final MapEntry(:key, :value) in answers.entries)
        if ('${value ?? ''}'.trim().isNotEmpty) key: value,
    }),
  );

  // ─── Whether it applies, and which rules and texts say so ───

  /// Several rules can ask for one filing. Each is shown with what it answered on its own and the
  /// texts it quotes, so a filing two laws agree on is told from one that rests on a single text.
  Widget _rules() {
    final lines = rowsOf(duty['contributions']);
    final trust = mapOf(meta['rule_trust']);
    // The paper or the licence behind a duty no rule produced, or what set the rule off.
    final from = saidOf(strings, duty['came_from']);

    String rule(Object? one) {
      final read = mapOf(one);

      return inLanguage(strings, read['title'], read['title_ar']) ?? '${read['key'] ?? ''}';
    }

    return Panel(
      title: _w('applies'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(
                _w('applicability.${duty['applicability']}'),
                tone: duty['applicability'] == 'exempt' ? _colors.positive : null,
              ),
            ),
            if (saidOf(strings, duty['applies_because']) case final why?)
              ProseText(why, style: _text.bodyMedium),
            if (duty['origin'] == 'manual' || from != null) ...[
              // Nobody recorded a duty that was read off the company's own record.
              if ([
                    if (duty['recorded_by'] != null)
                      _w('byHand', {'name': named(duty['recorded_by'])}),
                    if (from == null && duty['manual_provenance'] != null)
                      quoted(duty['manual_provenance']),
                  ]
                  case final said when said.isNotEmpty)
                _quiet(said.join(' ')),
              if (from != null)
                switch (legalLink(
                  context,
                  mapOf(duty['came_from'])['link'] as String?,
                  auth: desk.auth,
                  filters: desk.filters,
                )) {
                  final open? => LinkText(from, onTap: open),
                  null => _quiet(from),
                },
            ],
          ],
        ),
        for (final line in lines)
          PanelRow(
            children: [
              if (mapOrNull(line['rule_version']) case final version?)
                LinkText(
                  isolated(rule(line['rule'])),
                  onTap: () => openRule(context, desk, version['id']),
                )
              else
                Text(isolated(rule(line['rule'])), style: _text.labelLarge),
              if (lines.length > 1)
                if (saidOf(strings, line['applies_because']) case final why?) _quiet(why),
              _quiet(
                [
                  _w('version', {'version': mapOf(line['rule_version'])['version_label'] ?? ''}),
                  if (_textsOf(line) case final texts when texts.isNotEmpty)
                    _w('readFrom', {'texts': formatsOf(context).list(texts)}),
                ].join('. '),
              ),
              if (mapOrNull(line['trace_in_words']) case final trace?)
                FoldedPart(title: _w('howAnswered'), inset: 0, children: [ConditionTree(trace)]),
            ],
          ),
        for (final one in rowsOf(duty['exceptions']))
          PanelRow(
            children: [
              Text(isolated(rule(one['rule'])), style: _text.labelLarge),
              _quiet(
                [
                  _w(one['is_full'] == true ? 'exemptionFull' : 'exemptionPart'),
                  if (one['effective_from'] != null)
                    _w('from', {'date': _day(one['effective_from'])}),
                ].join('. '),
              ),
            ],
          ),
        if ([
              ?saidOf(strings, status['rule_approval_state']),
              ?saidOf(strings, trust['verification']),
              if (trust['is_stale'] == true) _w('trustStale'),
              if (trust['has_undecided_change'] == true) _w('trustChange'),
            ]
            case final standing when standing.isNotEmpty)
          PanelRow(children: [_quiet(standing.join(' '))]),
      ],
    );
  }

  List<String> _textsOf(Json line) => {
    for (final source in rowsOf(line['sources']))
      ?switch ((
        source['article_note'],
        nameOf(strings, mapOf(source['source_version'])['source']),
      )) {
        (final Object article, final String text) => _w('textAt', {
          'article': named(article),
          'text': named(text),
        }),
        (_, final String text) => named(text),
        (final Object article, _) => named(article),
        _ => null,
      },
  }.toList();

  // ─── Who has it in hand ───

  /// None of this changes the status. A person saying that a return was handed in is not the
  /// receipt.
  Widget _work() {
    final calls = rowsOf(duty['escalations']);
    final steps = [
      for (final step in listOf(duty['next_steps']))
        // Giving it to somebody is an act of its own.
        if (step != 'assigned') '$step',
    ];

    return Panel(
      title: _w('work.title'),
      rows: [
        PanelRow(
          children: [
            Fact(
              _w('heldBy'),
              duty['owner'] == null ? _w('nobody') : isolated('${duty['owner']}'),
              quiet: duty['owner'] == null,
            ),
            for (final task in rowsOf(duty['assignees']))
              Fact(
                isolated('${task['title']}'),
                isolated('${task['name']}'),
                note: task['target_on'] == null ? null : _day(task['target_on']),
              ),
            if (duty['closure_reason'] != null)
              Fact(_w('stages.closed'), isolated('${duty['closure_reason']}')),
          ],
        ),
        for (final call in calls) _call(call),
      ],
      foot: mayWork
          ? ActRow([
              RecordAct.asking(
                _w('work.give'),
                () => _toSomebody('owner_id', _w('work.give'), 'assign', needed: false),
              ),
              if (steps.isNotEmpty)
                RecordAct.asking(
                  _w('work.move'),
                  () => _reasonSheet(
                    title: _w('work.move'),
                    body: _w('work.moveBody'),
                    action: strings('app.save'),
                    needed: false,
                    before: [
                      FormAsk.choice('lifecycle_state', _w('work.stage'), [
                        for (final step in steps) (step, _w('stages.$step'), null),
                      ], required: true),
                    ],
                    send: (body) => _act('progress', body),
                  ),
                ),
              RecordAct.asking(
                _w('work.stepIn'),
                () => _toSomebody(
                  'raised_to',
                  _w('work.stepIn'),
                  'escalate',
                  body: _w('work.stepInBody'),
                  action: _w('work.ask'),
                ),
              ),
              RecordAct.asking(
                _w('work.close'),
                () => _reasonSheet(
                  title: _w('work.close'),
                  body: _w('work.closeBody'),
                  danger: true,
                  send: (body) => _act('close', body),
                ),
                quiet: true,
              ),
            ])
          : null,
    );
  }

  Widget _call(Json call) {
    final date = _day(call['raised_at']);
    final mine = call['answered_at'] == null && call['raised_to_id'] == desk.auth.user?.id;

    return PanelRow(
      children: [
        ProseText(
          call['raised_by'] == null
              ? _w('work.askedByItself', {'to': named(call['raised_to']), 'date': date})
              : _w('work.asked', {
                  'from': named(call['raised_by']),
                  'to': named(call['raised_to']),
                  'date': date,
                }),
          style: _text.bodyMedium?.copyWith(color: _colors.text),
        ),
        if (call['reason'] != null) Text(isolated('${call['reason']}'), style: _text.bodySmall),
        if (call['answered_at'] != null)
          _quiet(
            _w('work.answered', {
              'name': named(call['answered_by']),
              'date': _day(call['answered_at']),
            }),
          ),
        if (mine)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ActRow([
              RecordAct.asking(
                _w('work.answer'),
                () => _reasonSheet(
                  title: _w('work.answer'),
                  body: _w('work.answerBody'),
                  needed: false,
                  send: (body) => _act('escalations/${call['id']}/answer', body),
                ),
                primary: true,
              ),
            ]),
          ),
      ],
    );
  }

  /// The people it can go to are only those who may open it, so the server is asked first.
  Widget _toSomebody(
    String name,
    String title,
    String act, {
    String? body,
    String? action,
    bool needed = true,
  }) => LoadedSheet<List<Json>>(
    load: () => DutiesRepository(desk.auth.api).people(id),
    builder: (_, people) => _reasonSheet(
      title: title,
      body: body,
      action: action,
      needed: needed,
      before: [
        FormAsk.choice(name, _w('work.to'), [
          for (final person in people) ('${person['id']}', isolated('${person['name']}'), null),
        ], required: true),
      ],
      send: (answers) => _act(act, {...answers, name: int.parse('${answers[name]}')}),
    ),
  );

  // ─── A status a person asked for ───

  /// It needs a reason and somebody's approval, it can never say that a duty was met, and it falls
  /// away by itself when the worked-out status changes.
  Widget _judgement() {
    final rows = rowsOf(duty['overrides']);
    final live = rows.any((row) => const {'awaiting', 'in_force'}.contains(row['state']));

    return Panel(
      title: _w('judgement.title'),
      note: rows.isEmpty ? _w('judgement.none') : null,
      rows: [for (final row in rows) _judged(row)],
      foot: mayWork && !live && duty['applicability'] != 'no'
          ? ActRow([
              RecordAct.asking(
                _w('judgement.ask'),
                () => FormSheet(
                  title: _w('judgement.ask'),
                  body: _w('judgement.askBody'),
                  action: _w('judgement.send'),
                  asks: (_) => [
                    FormAsk.choice('judged_as', _w('judgement.shouldRead'), [
                      for (final code in listOf(meta['override_may_say']))
                        if (code != status['status'])
                          ('$code', strings('legal.status.$code'), null),
                    ], required: true),
                    FormAsk.words(
                      'override_reason',
                      _w('judgement.why'),
                      hint: _w('judgement.whyHint'),
                      required: true,
                      lines: 3,
                    ),
                    FormAsk.day('until', _w('judgement.until'), hint: _w('judgement.untilHint')),
                  ],
                  send: (answers) => _act('overrides', {
                    for (final MapEntry(:key, :value) in answers.entries) key: ?value,
                  }),
                ),
              ),
            ])
          : null,
    );
  }

  Widget _judged(Json row) {
    String word(Object? code) => strings('legal.status.$code');

    RecordAct decide(String act, {bool primary = false}) => RecordAct.asking(
      _w('judgement.$act'),
      () => _reasonSheet(
        title: _w('judgement.$act'),
        body: act == 'approve'
            ? _w('judgement.approveBody', {'status': word(row['status'])})
            : null,
        needed: act != 'approve',
        send: (body) => _act('overrides/${row['id']}/$act', body),
      ),
      primary: primary,
    );

    final acts = switch (row['state']) {
      'awaiting' => [
        if (mayApprove) decide('approve', primary: true),
        if (desk.mayOblige) decide('reject'),
      ],
      'in_force' => [if (desk.mayOblige) decide('end')],
      _ => const <RecordAct>[],
    };

    return PanelRow(
      children: [
        FigureRow(
          start: ProseText(
            _w('judgement.instead', {
              'status': word(row['status']),
              'before': word(row['overridden_from']),
            }),
            style: _text.titleMedium,
          ),
          end: StatusChip(
            _w('judgement.state.${row['state']}'),
            tone: switch (row['state']) {
              'awaiting' => _colors.info,
              'in_force' => _colors.warning,
              _ => null,
            },
          ),
        ),
        Text(isolated('${row['reason'] ?? ''}'), style: _text.bodyMedium),
        _quiet(
          together(strings, [
            _w('judgement.askedBy', {
              'name': named(row['requested_by']),
              'date': _day(row['requested_at']),
            }),
            if (row['decided_by'] != null)
              _w('evidence.decidedBy', {
                'name': named(row['decided_by']),
                'date': _day(row['decided_at']),
              }),
          ]),
        ),
        if (row['until'] != null && acts.isNotEmpty)
          _quiet(_w('judgedUntil', {'date': _day(row['until'])})),
        if (row['ended_because'] != null) _quiet(_w('judgement.ended.${row['ended_because']}')),
        if (acts.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
      ],
    );
  }
}

/// Every answer this duty has had, latest first, asked for when somebody opens it.
///
/// What an answer was worked out from is kept with it. Working it out again runs that same rule on
/// those same readings and says whether it still gives the answer on record.
class _History extends StatefulWidget {
  const _History({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  State<_History> createState() => _HistoryState();
}

class _HistoryState extends State<_History> with Acts {
  /// What came of working one out again, by its number.
  final _found = <int, String>{};

  DutiesRepository get _duties => DutiesRepository(widget.desk.auth.api);

  Future<void> _again(int evaluation) => act(() async {
    final answer = await _duties.again(widget.id, evaluation);
    if (!mounted) return;
    final said = saidOf(Strings.of(context), answer['said']);
    if (said != null) setState(() => _found[evaluation] = said);
  });

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    rows: 2,
    load: () => _duties.history(widget.id),
    builder: (context, rows) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, row) in rows.indexed) ...[
          if (index > 0) const Divider(height: 20),
          ..._one(row),
        ],
        if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
      ],
    ),
  );

  List<Widget> _one(Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context).textTheme;
    final id = idOf(row['id']);

    return [
      ProseText(
        strings('legal.duty.history.on', {
          'status': strings('legal.status.${row['status']}'),
          'date': isolated(formats.date('${row['judged_on']}')),
        }),
        style: theme.labelLarge,
      ),
      if (saidOf(strings, row['because']) case final why?) ProseText(why, style: theme.bodySmall),
      ProseText(
        together(strings, [
          strings('legal.duty.history.cause.${row['cause']}'),
          if (row['caused_by'] != null) named(row['caused_by']),
          isolated(formats.dateTime('${row['evaluated_at']}')),
        ]),
        style: theme.bodySmall,
      ),
      if (_found[id] case final said?)
        Semantics(
          liveRegion: true,
          child: Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ProseText(said, style: theme.bodyMedium),
          ),
        )
      else
        LinkText(strings('legal.duty.history.again'), onTap: () => _again(id)),
    ];
  }
}
