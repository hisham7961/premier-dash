/// What bears a duty out: each piece on record, and the sheets it is recorded and decided with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'duty_part.dart';

class DutyEvidence extends DutyPart {
  DutyEvidence(super.page) : super.of();

  Widget panel() {
    final pieces = rowsOf(duty['evidence']);

    return Panel(
      title: w('evidence.title'),
      note: pieces.isEmpty ? w('evidence.none') : null,
      rows: [for (final piece in pieces) _piece(piece)],
      // While there is none, the foot of the page asks for one.
      foot: mayWork && (pieces.isNotEmpty || settled)
          ? ActRow([RecordAct.asking(w('evidence.add'), () => sheet())])
          : null,
    );
  }

  Widget _piece(Json piece) {
    final on = piece['occurred_on'];
    final freshness = mapOf(piece['freshness']);
    final stands = mapOf(piece['standing'])['code'] == 'stands';

    return PanelRow(
      children: [
        Text(isolated('${piece['reference'] ?? ''}'), style: textTheme.titleMedium),
        quiet(together(strings, [w('evidenceKind.${piece['kind']}'), if (on != null) dayOf(on)])),
        if (piece['description'] case final String says)
          Text(isolated(says), style: textTheme.bodyMedium),
        Fact(w('evidence.shows'), w('evidenceShows.${piece['shows']}')),
        Fact(w('evidence.source'), w('provenance.${piece['provenance']}')),
        ProseText(
          saidOf(strings, piece['standing']) ?? '',
          style: textTheme.bodyMedium?.copyWith(color: colors.text),
        ),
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
            Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
      ],
    );
  }

  /// What can still be done with a piece, by what became of it.
  List<RecordAct> _actsOn(Json piece) {
    RecordAct decide(String act, {bool primary = false, bool quiet = false}) => RecordAct.asking(
      w('evidence.$act'),
      () => askWhy(
        title: w('evidence.$act'),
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

    return FormSheet(
      title: w(replaces == null ? 'evidence.add' : 'evidence.replace'),
      body: replaces == null ? null : w('evidence.replaceBody'),
      action: w('evidence.save'),
      held: replaces ?? const <String, dynamic>{'shows': 'fulfilment', 'provenance': 'observed'},
      asks: (_) => [
        FormAsk.choice(
          'kind',
          w('evidence.kind'),
          choices('evidence_kinds', (code) => w('evidenceKind.$code')),
          required: true,
        ),
        FormAsk.words(
          'reference',
          w('evidence.reference'),
          hint: w('evidence.referenceHint'),
          required: true,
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
        if (replaces != null) 'replaces_id': replaces['id'],
      }),
    );
  }
}
