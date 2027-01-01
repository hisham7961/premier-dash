/// What bears a duty out: each piece on record, and the sheets it is recorded and decided with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/duties_repository.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show RecordLink;
import 'choosing.dart';
import 'common_asks.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'duty_part.dart';

class DutyEvidence extends DutyPart {
  DutyEvidence(super.page) : super.of();

  /// The first that waits for somebody who may decide on it: it stands where the page asks for that, and not here again.
  Json? get waits => desk.mayOblige
      ? rowsOf(duty['evidence']).where((piece) => piece['review_state'] == 'awaiting').firstOrNull
      : null;

  RecordAct get adds => RecordAct.asking(w('evidence.add'), () => sheet());

  /// Each piece by its name, with what became of it, and the rest of it under the row. [isAsked]: the page asks
  /// for one already. Null where all there is stands there.
  Widget? panel({required bool isAsked}) {
    final pieces = [
      for (final piece in rowsOf(duty['evidence']))
        if (piece['id'] != waits?['id']) piece,
    ];

    if (pieces.isEmpty && (waits != null || isAsked)) return null;
    final foot = mayWork && !isAsked ? ActRow([adds]) : null;
    if (pieces.isEmpty && foot == null) {
      return Tile(title: w('evidence.title'), child: quiet(w('evidence.none')));
    }

    return RowPanel(
      title: w('evidence.title'),
      about: pieces.isEmpty ? w('evidence.none') : null,
      foot: foot,
      children: [
        for (final piece in pieces)
          FoldRow(
            key: ValueKey(piece['id']),
            name: nameOfPiece(piece),
            about: [
              _kindOf(piece),
              // What stands against the duty says so before it is opened: that it still proves says not what.
              if (piece['shows'] == 'failure')
                '${w('evidence.shows')}: ${w('evidenceShows.failure')}',
              ?saidOf(strings, piece['standing']),
            ].join('\n'),
            isOpen: _isPressing(piece),
            within: (context) => told(piece),
          ),
      ],
    );
  }

  /// Something about it wants to be seen without a press: it runs out, it is held, or what it names is gone.
  bool _isPressing(Json piece) =>
      piece['legal_hold'] == true ||
      mapOf(piece['freshness'])['running_out'] == true ||
      const {'gone', 'set_aside'}.contains(mapOf(piece['transaction'])['standing']);

  String nameOfPiece(Json piece) {
    final paper = mapOrNull(piece['document']);
    final entry = mapOrNull(piece['transaction']);
    // Nobody typed a reference, so what the piece names is named itself.
    if (piece['reference_is_a_number'] == true) {
      if (entry != null && entry['withheld'] != true) return isolated(_entryName(entry));
      if (paper != null && paper['withheld'] != true) return isolated(_paperName(paper));

      return w('evidenceKind.${piece['kind']}');
    }

    return isolated('${piece['reference'] ?? ''}');
  }

  /// Which piece a sheet is about, and of which duty: both lie under it.
  String _itIs(Json piece) => together(strings, [nameOfPiece(piece), itself]);

  String _kindOf(Json piece) => together(strings, [
    w('evidenceKind.${piece['kind']}'),
    if (piece['occurred_on'] case final on?) dayOf(on),
  ]);

  /// What is known of one piece, and what can be done with it. Where the page asks for a decision on it ([isAsked]) it says what
  /// it is as well, which a row of the panel has said already.
  Widget told(Json piece, {bool isAsked = false}) {
    final freshness = mapOf(piece['freshness']);
    final stands = mapOf(piece['standing'])['code'] == 'stands';
    final paper = mapOrNull(piece['document']);
    final entry = mapOrNull(piece['transaction']);

    return lines([
      // What names itself is named by the way to it.
      if (isAsked && piece['reference_is_a_number'] != true)
        Text(nameOfPiece(piece), style: textTheme.titleMedium),
      if (isAsked) quiet(_kindOf(piece)),
      ?_paper(paper),
      // Whoever decides on it is told that nobody signed it, or that it is not the one in use.
      if (paper?['state'] case final state? when state != 'active')
        SaidText((text: strings('legal.document.state.$state'), tone: Urgency.warning)),
      ?_entry(entry),
      ..._aboutEntry(entry),
      if (piece['description'] case final String says)
        Text(isolated(says), style: textTheme.bodyMedium),
      Fact(w('evidence.shows'), w('evidenceShows.${piece['shows']}')),
      Fact(w('evidence.source'), w('provenance.${piece['provenance']}')),
      if (stands && freshness['running_out'] == true)
        SaidText((text: lastsFor(strings, freshness) ?? '', tone: Urgency.warning)),
      quiet(
        piece['reviewed_by'] != null
            ? together(strings, [
                w('evidence.decidedBy', {
                  'name': named(piece['reviewed_by']),
                  'date': dayOf(piece['reviewed_at']),
                }),
                if (piece['accepted_by_its_recorder'] == true) w('evidence.sameHand'),
              ])
            : w('evidence.recordedBy', {
                'name': named(piece['recorded_by']),
                'date': dayOf(piece['recorded_at']),
              }),
      ),
      if (piece['legal_hold'] == true)
        quiet(w('evidence.held', {'reason': quoted(piece['legal_hold_reason'])})),
      if (desk.mayOblige)
        if (_actsOn(piece) case final acts when acts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: ActRow(acts),
          ),
    ]);
  }

  String _paperName(Json paper) =>
      titleOf(strings, paper) ?? w('evidence.paperNumber', {'n': '${paper['id']}'});

  String _entryName(Json entry) =>
      entry['number'] as String? ?? w('evidence.entryKind.${entry['what']}');

  /// The way to the paper a piece names, or why there is none for this reader.
  Widget? _paper(Json? paper) => switch (paper) {
    null => null,
    {'withheld': true} => quiet(inLanguage(strings, paper['reason'], paper['reason_ar']) ?? ''),
    _ => LinkText(
      _paperName(paper),
      onTap: legalLink(
        context,
        '/legal/documents/${paper['id']}?entity=${duty['legal_entity_id']}',
        auth: desk.auth,
        filters: desk.filters,
      ),
    ),
  };

  Widget? _entry(Json? entry) => switch (entry) {
    null => null,
    {'withheld': true} => quiet(w('evidence.entryWithheld')),
    _ => Align(
      alignment: AlignmentDirectional.centerStart,
      child: RecordLink(
        auth: desk.auth,
        filters: desk.filters,
        reference: _entryName(entry),
        link: entry['standing'] == 'gone' ? null : {'type': entry['what'], 'id': entry['id']},
        companyId: idOf(entry['company_id']),
      ),
    ),
  };

  /// Whose it is, its day and its amount, and whether the books still count it.
  List<Widget> _aboutEntry(Json? entry) => entry == null || entry['withheld'] == true
      ? const []
      : [
          quiet(_entryLine(entry)),
          if (const {'gone': 'entryGone', 'set_aside': 'entrySetAside'}[entry['standing']]
              case final words?)
            SaidText((text: w('evidence.$words'), tone: Urgency.warning)),
        ];

  String _entryLine(Json entry) {
    final amount = mapOf(entry['amount']);
    final figure = Decimal.tryParse(amount['amount']);

    return together(strings, [
      named(entry['party']),
      if (entry['on'] != null) dayOf(entry['on']),
      if (figure != null) named('${const MoneyFormat().format(figure)} ${amount['currency']}'),
    ]);
  }

  /// What can still be done with a piece, by what became of it.
  List<RecordAct> _actsOn(Json piece) {
    RecordAct decide(String act, {bool primary = false, bool quiet = false}) => RecordAct.asking(
      w('evidence.$act'),
      () => askWhy(
        title: w('evidence.$act'),
        about: _itIs(piece),
        body: const {'accept', 'withdraw', 'hold'}.contains(act) ? w('evidence.${act}Body') : null,
        send: (body) => onDuty('evidence/${piece['id']}/$act', body),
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
        RecordAct.asking(w('evidence.replace'), () => sheet(piece)),
        decide('withdraw'),
        decide('hold', quiet: true),
      ],
      _ => const [],
    };
  }

  /// A piece on record is never edited. Correcting it records a new version, and the old one stays.
  FormSheet sheet([Json? replaces]) {
    List<(String, String, String?)> choices(String list, String Function(Object? code) word) => [
      for (final code in listOf(meta[list]))
        // An official text is quoted from the source's own page, and only the assistant can say
        // that the assistant read something.
        if (!const {'source_version', 'ai_extracted'}.contains(code)) ('$code', word(code), null),
    ];

    final asking = Asking(context, desk.auth);
    final entity = idOf(duty['legal_entity_id']);
    final paper = mapOrNull(replaces?['document']);
    final entry = mapOrNull(replaces?['transaction']);
    final loses = [paper, entry].any((one) => one?['withheld'] == true);
    String? leftOut;

    Future<List<Choice>> find(String words) async {
      final found = await DutiesRepository(desk.auth.api).transactions(id, words);
      leftOut = saidOf(strings, mapOf(found['meta'])['left_out']);

      return [
        for (final one in rowsOf(found['data']))
          ('${one['what']}:${one['id']}', _entryName(one), _entryLine(one)),
      ];
    }

    bool isTransaction(Json answers) => answers['kind'] == 'transaction';
    // What was chosen gives the piece its name, so that nobody has to type one.
    bool namesItself(Json answers) =>
        answers['legal_document_id'] != null ||
        isTransaction(answers) && answers['transaction'] != null;

    return FormSheet(
      title: w(replaces == null ? 'evidence.add' : 'evidence.replace'),
      about: replaces == null ? itself : _itIs(replaces),
      mayWait: const {'occurred_on', 'valid_until', 'description'},
      body: replaces == null
          ? null
          // A correction cannot carry over what this reader may not open.
          : [w('evidence.replaceBody'), if (loses) w('evidence.replaceLoses')].join(' '),
      action: w('evidence.save'),
      held: replaces == null
          ? const {'shows': 'fulfilment', 'provenance': 'observed'}
          : {
              ...replaces,
              // Another paper would keep the number of the first one as its name.
              if (replaces['reference_is_a_number'] == true) 'reference': null,
              'legal_document_id': paper == null || paper['withheld'] == true
                  ? null
                  : ('${paper['id']}', _paperName(paper), null),
              'transaction': entry == null || entry['withheld'] == true
                  ? null
                  : ('${entry['what']}:${entry['id']}', _entryName(entry), null),
            },
      asks: (answers) => [
        FormAsk.choice(
          'kind',
          w('evidence.kind'),
          choices('evidence_kinds', (code) => w('evidenceKind.$code')),
          required: true,
        ),
        if (isTransaction(answers))
          pickAsk(
            'transaction',
            w('evidence.entry'),
            hint: w('evidence.entryHint'),
            search: find,
            leftOut: () => leftOut,
          ),
        asking.paper(entity, label: w('evidence.paper'), hint: w('evidence.paperHint')),
        FormAsk.words(
          'reference',
          w('evidence.reference'),
          hint: w(namesItself(answers) ? 'evidence.referenceLeft' : 'evidence.referenceHint'),
          required: !namesItself(answers),
        ),
        FormAsk.choice(
          'shows',
          w('evidence.shows'),
          choices('evidence_shows', (code) => w('evidenceShows.$code')),
          required: true,
        ),
        FormAsk.choice(
          'provenance',
          w('evidence.source'),
          choices('evidence_provenances', (code) => w('provenance.$code')),
          required: true,
        ),
        FormAsk.day('occurred_on', w('evidence.on')),
        FormAsk.day('valid_until', w('evidence.until')),
        FormAsk.words('description', w('evidence.says'), lines: 3),
      ],
      send: (answers) => onDuty('evidence', {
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
        if (answers['legal_document_id'] case (final String paper, _, _))
          'legal_document_id': int.parse(paper),
        if (isTransaction(answers))
          if (answers['transaction'] case (final String chosen, _, _))
            'transaction': {
              'what': chosen.split(':').first,
              'id': int.parse(chosen.split(':').last),
            },
        if (replaces != null) 'replaces_id': replaces['id'],
      }),
    );
  }
}
