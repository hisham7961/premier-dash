/// One paper: how long it has left, what it says and in which words, and what became of its file.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'case_screen.dart';
import 'document_acts.dart';
import 'document_rows.dart';
import 'letter_screen.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

class DocumentScreen extends StatelessWidget {
  const DocumentScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<PaperWords>(
      title: strings('legal.document.title'),
      load: () => desk.papers.document(id),
      words: () => PaperWords.of(desk),
      open: (id) => DocumentScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.document.notFoundTitle'),
        body: strings('legal.document.notFoundBody'),
      ),
      regions: (context, paper, words) => _Paper(context, desk, paper, words).parts,
    );
  }
}

/// The parts of the page, in the order somebody reads them: what stands in the way first, what the
/// paper says next, and what is seldom looked for folded away at the end.
class _Paper {
  _Paper(this.context, this.desk, this.paper, this.words) : strings = Strings.of(context);

  final BuildContext context;
  final Desk desk;
  final Json paper;
  final PaperWords words;
  final Strings strings;

  int get id => idOf(paper['id']);
  bool get active => paper['state'] == 'active';
  Json? get file => mapOrNull(paper['file']);

  /// Its time ended and the file was removed. The record of it stays.
  bool get _gone => paper['bytes_discarded_at'] != null;
  TextTheme get _text => Theme.of(context).textTheme;

  String _day(Object? value) => formatsOf(context).date(value as String?);
  String _w(String key, [Map<String, Object?>? args]) => strings('legal.document.$key', args);
  Widget _line(String words) => ProseText(words, style: _text.bodyMedium);

  Future<Json> _act(String name, [Json body = const {}]) => desk.papers.onDocument(id, name, body);

  String _decided(Object? who, Object? when) =>
      _w('decided', {'who': named(who), 'when': _day(when)});

  List<Widget> get parts {
    final values = rowsOf(paper['values']);
    final clauses = rowsOf(paper['clauses']);

    return [
      _head(),
      ActRow([
        if (paper['may_download'] == true)
          RecordAct(
            _w('download'),
            () => shareFile(
              context,
              desk,
              desk.papers.documentFile(id),
              '${paper['original_name'] ?? 'document-$id'}',
            ),
          ),
        if (desk.mayFile && active)
          RecordAct.asking(
            _w('upload.newer'),
            () => addPaperSheet(strings, desk, words, replaces: paper),
          ),
      ]),
      ..._notes(),
      if (words.mayEnd(paper)) _standing(),
      if (values.isNotEmpty) _values(values),
      if (clauses.isNotEmpty) _clauses(clauses),
      _details(),
      _links(),
      FoldedParts([
        if (listOf(paper['version_chain']).length > 1) _versions(),
        _keeping(),
        _file(),
        if (listOf(paper['access_history']).isNotEmpty) _history(),
      ]),
    ];
  }

  Widget _head() {
    final title = titleOf(strings, paper);
    final kind = words.kind(strings, paper['classification']);

    return RecordHead(
      title: title ?? _w('nameWithheld'),
      quiet: title == null,
      lines: [
        paper['masked'] == true ? _w('namesWithheldWhy') : kind,
        named(desk.entityName(strings)),
      ],
    );
  }

  /// What changes how everything beneath is read.
  List<Widget> _notes() {
    final newest = rowsOf(paper['version_chain']).lastOrNull;
    final state = file?['state'];

    return [
      if (paper['state'] == 'superseded' && newest != null)
        NoteBox(
          tone: Urgency.info,
          title: _w('supersededNote'),
          action: LinkText(
            _w('openVersion', {'n': newest['version']}),
            onTap: () =>
                openPage<void>(context, DocumentScreen(desk: desk, id: idOf(newest['id']))),
          ),
        ),
      if (paper['state'] == 'retired')
        NoteBox(
          tone: Urgency.info,
          title: _w('retiredNote'),
          lines: [
            if (mapOrNull(paper['retirement']) case final told?)
              _told(told['reason_withheld'] == true ? 'retiredByOnly' : 'retiredBy', told),
          ],
        ),
      // Only ever answered to somebody who may read it.
      if (mapOrNull(paper['privilege']) case final told?)
        NoteBox(
          tone: Urgency.info,
          title: _w('privileged.title'),
          lines: [
            _w('privileged.by', {
              'who': named(told['by']),
              'date': _day(told['at']),
              'reason': named(told['reason']),
            }),
          ],
          action: told['legal_case_id'] == null
              ? null
              : LinkText(
                  _w('privileged.openCase'),
                  onTap: () => openPage<void>(
                    context,
                    CaseScreen(desk: desk, id: idOf(told['legal_case_id'])),
                  ),
                ),
        ),
      if (file != null && file!['readable'] != true)
        NoteBox(
          tone: fileTone('$state'),
          title: _w('file.$state'),
          lines: [if (file!['sentence'] != null) '${file!['sentence']}'],
        ),
      for (final warning in listOf(file?['warnings']))
        NoteBox(tone: Urgency.warning, title: _w('file.instructions'), lines: ['$warning']),
    ];
  }

  /// How long it has left, or what stands in the way of saying so.
  ///
  /// Days are counted to a day somebody vouched for. One read off the paper is shown as the day it
  /// reads, with the button that settles it, because a count beside it would already have been
  /// believed.
  Widget _standing() {
    final expiry = mapOf(paper['expiry']);
    final days = daysTo(expiry['days_remaining']);
    final on = expiry['expires_on'];
    final position = '${expiry['position']}';
    final renewal = mapOrNull(paper['renewal']);
    final tone = switch (position) {
      'lapsed' => PremierColors.of(context).negative,
      'lapsing' => PremierColors.of(context).warning,
      _ => null,
    };

    final (label, statement) = switch (days) {
      null => (_w('field.ends'), on == null ? _w('ends.none') : _day(on)),
      0 => (_w('ends.left'), _w('ends.today')),
      > 0 => (_w('ends.left'), null),
      _ => (_w('ends.past'), null),
    };

    return LeadFigure(
      label: label,
      metric: counted(days?.abs()),
      kind: MetricKind.count,
      statement: statement,
      answer: [
        if (days != null) ...[
          if (active && tone != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(_w('view.$position', {'n': expiry['window_days']}), tone: tone),
            ),
          _line('${_day(on)}. ${_w('provenance.${expiry['provenance']}')}.'),
        ] else
          _line(_w(on == null ? 'ends.why.none' : 'ends.why.unconfirmed')),
        if (renewal != null) _line(_w('renewal.done', {'date': _day(renewal['due_on'])})),
        if (active)
          ActRow([
            if (expiry['proposed'] == true && desk.mayFile)
              RecordAct(
                _w('confirmDate'),
                () => _act('expiry-verification', {'expires_on': on}),
                primary: true,
              )
            else if (days != null && renewal == null && desk.mayOblige)
              RecordAct.asking(
                _w('renewal.record'),
                () => daySheet(
                  strings,
                  title: _w('renewal.record'),
                  body: _w('renewal.body'),
                  label: _w('dueOn'),
                  send: (day) => _act('renewal-obligation', {'due_on': day}),
                ),
              ),
          ]),
      ],
    );
  }

  static const _tones = {'proposed': Urgency.warning};

  Widget _chip(String label, Object? state) => StatusChip(
    label,
    tone: state == 'confirmed'
        ? PremierColors.of(context).positive
        : toneColor(context, _tones[state]),
  );

  /// What was read off it, each beside the words it was read from, for a person to settle one at a
  /// time and with its own hash: what is confirmed is what was on screen when the button was pressed.
  Widget _values(List<Json> values) {
    // Which reading a value came from and how sure it was. What is the same for every row is said
    // once above them, and a row says only what sets it apart.
    final about = <String? Function(Json)>[
      (row) => row['extraction_version'] == null
          ? null
          : _w('values.reading', {'n': row['extraction_version']}),
      (row) => switch (num.tryParse('${row['confidence']}')) {
        final sure? => _w('values.certainty', {'percent': '${(sure * 100).round()}%'}),
        null => null,
      },
    ];
    final shared = [
      for (final say in about)
        if (values.map(say).toSet().length == 1) say,
    ];

    return Panel(
      title: _w('values.title'),
      note: [
        _w('values.subtitle'),
        for (final say in shared) ?say(values.first),
        if (values.any((row) => row['quote_withheld'] == true)) _w('quoteWithheld'),
      ].join(' '),
      rows: [
        for (final row in values)
          () {
            // Nobody settles a value they were not shown, and one withheld came without its hash.
            final open = row['state'] == 'proposed' && desk.mayFile && row['value_sha256'] != null;
            final said = valueText(strings, mapOrNull(row['value']));
            final path = 'values/${row['id']}';

            return ReadRow(
              name: _w('valueKind.${row['kind']}'),
              passage: row,
              value: said ?? _w('values.withheld'),
              quiet: said == null,
              marks: [if (!open) _chip(_w('values.state.${row['state']}'), row['state'])],
              lines: [
                for (final say in about)
                  if (!shared.contains(say)) ?say(row),
                if (row['rejection_reason'] != null && row['quote_withheld'] != true)
                  named(row['rejection_reason']),
                if (row['decided_at'] != null) _decided(row['decided_by'], row['decided_at']),
              ],
              acts: [
                if (open) ...[
                  RecordAct(
                    _w('values.confirm'),
                    () => _act('$path/confirmation', {'value_sha256': row['value_sha256']}),
                  ),
                  RecordAct.asking(
                    _w('values.correct'),
                    () => correctSheet(strings, desk, paper, row),
                    quiet: true,
                  ),
                  RecordAct.asking(
                    _w('values.reject'),
                    () => reasonSheet(
                      strings,
                      title: _w('values.rejectTitle'),
                      body: _w('values.rejectBody'),
                      action: _w('values.reject'),
                      label: _w('values.rejectReason'),
                      required: false,
                      send: (reason) => _act('$path/rejection', {
                        'value_sha256': row['value_sha256'],
                        'reason': reason.isEmpty ? null : reason,
                      }),
                    ),
                    quiet: true,
                  ),
                ],
              ],
            );
          }(),
      ],
    );
  }

  /// The passages of a contract worth reading, for somebody to agree with. What was looked for and
  /// not found is said in one line: an absent clause is a gap in a search and not a finding about
  /// the contract, so it asks nothing of anybody.
  Widget _clauses(List<Json> clauses) {
    final found = clauses.where((clause) => clause['found'] == true).toList();
    final absent = [
      for (final clause in clauses)
        if (clause['found'] != true) words.clause(strings, clause['clause']),
    ];

    return Panel(
      title: _w('clauses.title'),
      note: found.isEmpty || _gone
          ? null
          : [
              _w('clauses.subtitle'),
              if (found.any((clause) => clause['quote_withheld'] == true)) _w('quoteWithheld'),
            ].join(' '),
      rows: [
        for (final clause in found) _clause(clause),
        if (absent.isNotEmpty)
          PanelRow(
            children: [
              ProseText(
                _w('clauses.absent', {'list': formatsOf(context).list(absent)}),
                style: _text.bodySmall,
              ),
            ],
          ),
      ],
    );
  }

  Widget _clause(Json clause) {
    final state = clause['review_state'];
    final days = (clause['stated_days'] as num?)?.toInt();
    final path = 'clauses/${clause['id']}';
    final note = clause['review_note'];
    // Nobody settles a passage that went with its file.
    final mayReview = desk.mayFile && !_gone;

    return ReadRow(
      name: words.clause(strings, clause['clause']),
      passage: clause,
      marks: [
        if (clause['risky'] == true)
          StatusChip(_w('clauses.risky'), tone: PremierColors.of(context).warning),
        if (state != 'proposed' || !desk.mayFile) _chip(_w('clauses.$state'), state),
      ],
      lines: [
        if (clause['stated_on'] != null)
          _w('clauses.statedOn', {'date': _day(clause['stated_on'])}),
        if (days != null) strings.plural('legal.document.clauses.statedDays', days),
        if (note != null && clause['quote_withheld'] != true) '$note',
        if (clause['reviewed_at'] != null) _decided(clause['reviewed_by'], clause['reviewed_at']),
        if (clause['legal_obligation_id'] != null)
          _w('clauses.dutyDone', {'date': _day(clause['obligation_due_on'])}),
      ],
      acts: [
        if (clause['legal_obligation_id'] == null) ...[
          if (mayReview && state != 'confirmed')
            RecordAct(_w('clauses.agree'), () => _act('$path/review', {'confirmed': true})),
          if (desk.mayOblige && state == 'confirmed')
            RecordAct.asking(
              _w('clauses.duty'),
              () => daySheet(
                strings,
                title: _w('clauses.duty'),
                body: _w('clauses.dutyBody'),
                label: _w('dueOn'),
                day: clause['stated_on'],
                send: (day) => _act('$path/obligation', {'due_on': day}),
              ),
            ),
          if (mayReview && state != 'rejected')
            RecordAct(
              _w('clauses.disagree'),
              () => _act('$path/review', {'confirmed': false}),
              quiet: true,
            ),
        ],
      ],
    );
  }

  Widget _details() {
    final suggested = paper['classification_is_suggested'] == true;
    final reference = paper['reference'];
    final none = _w('field.notRecorded');

    Fact day(String label, Object? value, {String? note}) =>
        Fact(label, value == null ? none : _day(value), quiet: value == null, note: note);
    Fact name(String label, Object? thing, String absent) {
      final said = nameOf(strings, thing);

      return Fact(label, said == null ? absent : isolated(said), quiet: said == null);
    }

    return Panel(
      title: _w('details'),
      rows: [
        PanelRow(
          children: [
            Fact(_w('kind'), words.kindOf(strings, paper)),
            Fact(_w('field.reference'), switch (reference) {
              null => none,
              _ when paper['masked'] == true => _w('file.withheld'),
              _ => isolated('$reference'),
            }, quiet: reference == null || paper['masked'] == true),
            day(_w('field.issued'), paper['issued_on']),
            if (paper['expires_on'] != null)
              day(
                _w('field.ends'),
                paper['expires_on'],
                note: _w('provenance.${paper['expiry_provenance']}'),
              ),
            name(_w('field.country'), paper['jurisdiction'], none),
            name(_w('authority'), paper['authority'], _w('noAuthority')),
          ],
        ),
      ],
      foot: !desk.mayFile
          ? null
          : ActRow([
              // Nobody is asked to confirm a guess about a file that is gone.
              if (suggested && !_gone)
                RecordAct(
                  _w('confirmKind'),
                  () => desk.papers.amendDocument(id, {'classification': paper['classification']}),
                ),
              if (paper['masked'] != true)
                RecordAct.asking(_w('edit'), () => detailsSheet(strings, desk, words, paper)),
            ]),
    );
  }

  Widget _links() {
    final links = rowsOf(paper['links']);

    return Panel(
      title: _w('links.title'),
      rows: [
        if (links.isEmpty) PanelRow(children: [_line(_w('links.none'))]),
        for (final link in links)
          PanelRow(
            children: [
              Text(_w('linkKind.${link['kind']}'), style: _text.labelLarge),
              // Only a letter has a page of its own to open.
              if (link['kind'] == 'correspondence')
                LinkText(
                  _named(link),
                  onTap: () => openPage<void>(
                    context,
                    LetterScreen(desk: desk, id: idOf(link['record_id'])),
                  ),
                )
              else
                Text(_named(link), style: _text.bodyLarge),
              for (final more in [link['detail'], link['note']].nonNulls)
                Text(isolated('$more'), style: _text.bodySmall),
              if (desk.mayFile)
                ActRow([
                  RecordAct(
                    _w('links.remove'),
                    () => desk.papers.unlink(id, idOf(link['id'])),
                    quiet: true,
                  ),
                ]),
            ],
          ),
      ],
      foot: desk.mayFile
          ? ActRow([
              RecordAct.asking(
                _w('links.add'),
                () => LinkSheet(desk: desk, words: words, paper: paper),
              ),
            ])
          : null,
    );
  }

  String _named(Json record) => switch (titleOf(strings, record)) {
    final name? => isolated(name),
    null => _w('links.withheld'),
  };

  ({String title, String? said, List<Widget> children}) _versions() {
    final versions = rowsOf(paper['version_chain']).reversed.toList();
    String name(Json version) => _w('versions.name', {'n': version['version']});

    return (
      title: _w('versions.title'),
      said: name(paper),
      children: [
        for (final version in versions)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 7),
            child: FigureRow(
              start: version['id'] == paper['id']
                  ? Text('${name(version)}. ${_w('versions.open')}.', style: _text.titleMedium)
                  : LinkText(
                      name(version),
                      onTap: () => openPage<void>(
                        context,
                        DocumentScreen(desk: desk, id: idOf(version['id'])),
                      ),
                    ),
              end: ProseText(
                _w('versions.added', {'date': _day(version['recorded_at'])}),
                style: _text.bodySmall,
              ),
            ),
          ),
      ],
    );
  }

  /// Who decided something about keeping it, when and why, in the sentence [words] names.
  String _told(String words, Json decision) => _w('keep.$words', {
    'who': named(decision['by']),
    'date': _day(decision['at']),
    'reason': named(decision['reason']),
  });

  /// What each hold that has ended was for, and what ended it. That a reason is withheld is said
  /// once.
  List<Widget> _pastHolds() {
    final past = rowsOf(paper['past_holds']);

    return [
      if (past.isNotEmpty) ...[
        const SizedBox(height: 14),
        Text(_w('keep.pastHolds'), style: _text.titleSmall?.copyWith(fontWeight: FontWeight.w600)),
      ],
      for (final hold in past) ...[
        const SizedBox(height: 8),
        Text(
          _w('keep.heldFrom', {
            'from': _day(mapOf(hold['placed'])['at']),
            'to': _day(hold['ended_at']),
          }),
          style: _text.bodyMedium?.copyWith(color: _text.bodyLarge?.color),
        ),
        if (mapOf(hold['placed']) case final placed)
          _line(
            _told(switch (placed) {
              {'reason_withheld': true} => 'heldByOnly',
              {'reason': String _} => 'heldBy',
              _ => 'placedOnly',
            }, placed),
          ),
        _line(switch (mapOrNull(hold['lifted'])) {
          null => _w('keep.replaced'),
          final lifted => _told(lifted['reason'] == null ? 'liftedOnly' : 'liftedBy', lifted),
        }),
      ],
    ];
  }

  /// How long the file is kept, and the hold that stops anything from removing it. Both cost an
  /// authority of their own; a reader without it is told where things stand.
  ({String title, String? said, List<Widget> children}) _keeping() {
    final held = paper['legal_hold'] == true;
    final until = paper['retain_until'];
    final waits = paper['removal_waits_for'];
    final kept = _gone
        ? _w('keep.removed', {'date': _day(paper['bytes_discarded_at'])})
        : until != null
        ? _w(waits != null ? 'keep.waits.$waits' : 'keep.until', {'date': _day(until)})
        : _w('keep.none');

    FormSheet why(String act, {String? body, required Json Function(String reason) payload}) =>
        reasonSheet(
          strings,
          title: _w('keep.$act'),
          body: body,
          send: (reason) => _act(act == 'retire' ? 'retirement' : 'hold', payload(reason)),
        );

    return (
      title: _w('keep.title'),
      said: held ? _w('keep.held', {'date': _day(paper['legal_hold_at'])}) : kept,
      children: [
        if (held) ...[
          _line(
            _w(paper['legal_hold_reason_withheld'] == true ? 'keep.heldByOnly' : 'keep.heldBy', {
              'who': named(paper['legal_hold_by']),
              'reason': named(paper['legal_hold_reason']),
            }),
          ),
          const SizedBox(height: 6),
          _line(kept),
        ],
        ..._pastHolds(),
        const SizedBox(height: 10),
        ActRow([
          if (desk.mayKeep) ...[
            if (held || !_gone)
              RecordAct.asking(
                _w(held ? 'keep.lift' : 'keep.hold'),
                () => why(
                  held ? 'lift' : 'hold',
                  // Lifting it can cost the file the same night, which has to be said before.
                  body: waits == 'hold' ? _w('keep.liftBody', {'date': _day(until)}) : null,
                  payload: (reason) => {'legal_hold': !held, 'reason': reason},
                ),
              ),
            if (!_gone) ...[
              RecordAct.asking(
                _w('keep.set'),
                () => daySheet(
                  strings,
                  title: _w('keep.title'),
                  label: _w('keep.date'),
                  day: until,
                  ahead: true,
                  send: (day) => _act('retention', {'retain_until': day}),
                ),
              ),
              if (until != null)
                RecordAct(
                  _w('keep.clear'),
                  () => _act('retention', {'retain_until': null}),
                  quiet: true,
                ),
            ],
          ],
          if (desk.mayFile && active)
            RecordAct.asking(
              _w('keep.retire'),
              () => why(
                'retire',
                body: _w('keep.retireBody'),
                payload: (reason) => {'reason': reason},
              ),
              quiet: true,
            ),
        ]),
      ],
    );
  }

  /// The file itself: what became of it, whether it was scanned, and how a reader can tell that the
  /// copy they were handed is the one that was filed.
  ({String title, String? said, List<Widget> children}) _file() {
    final reading = rowsOf(paper['readings']).firstOrNull;
    final reader = reading?['recogniser'] ?? reading?['reader'];
    final same = rowsOf(paper['same_file_as']);
    final quarantined = paper['scan_state'] == 'quarantined';
    final sentences = file == null
        ? [_w('about.none')]
        : [
            if (file!['readable'] == true) '${file!['sentence']}',
            if (file!['readable'] == true && listOf(paper['values']).isEmpty) _w('values.none'),
            if (!quarantined) ?mapOrNull(file!['scan'])?['sentence'] as String?,
            if (reading?['truncated'] == true) _w('about.cut'),
          ];

    return (
      title: _w('about.title'),
      said: _w('file.${fileKey(paper)}'),
      children: [
        for (final sentence in sentences)
          Padding(padding: const EdgeInsets.only(bottom: 6), child: _line(sentence)),
        if (paperChips(context, paper) case final chips when chips.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 6),
            child: Wrap(spacing: 6, runSpacing: 6, children: chips),
          ),
        if (file != null) ...[
          Fact(
            _w('about.name'),
            paper['masked'] == true ? _w('file.withheld') : isolated('${paper['original_name']}'),
            quiet: paper['masked'] == true,
          ),
          if (paper['bytes'] case final num bytes)
            Fact(_w('about.size'), isolated(formatsOf(context).fileSize(bytes.toInt()))),
          if (reading?['pages'] case final num pages)
            Fact(_w('about.pages'), formatsOf(context).count(pages)),
          if (reader != null)
            Fact(
              _w('about.readBy'),
              _w('about.reader', {
                'name': named(reader),
                'version': reading?['recogniser_version'] ?? reading?['reader_version'] ?? '',
              }),
            ),
          if (reading != null) Fact(_w('about.readAt'), _day(reading['read_at'])),
          // A file that was removed is not stored in any way.
          if (paper['encrypted_at_rest'] case final bool sealed)
            Fact(_w('about.storage'), _w(sealed ? 'about.sealed' : 'about.unsealed')),
          if (paper['sha256'] case final String sum) _Fingerprint(strings, sum),
        ],
        if (same.isNotEmpty) ...[
          const SizedBox(height: 6),
          _line(_w('about.same')),
          for (final other in same)
            LinkText(
              titleOf(strings, other) ?? _w('nameWithheld'),
              onTap: () =>
                  openPage<void>(context, DocumentScreen(desk: desk, id: idOf(other['id']))),
            ),
        ],
        if (desk.mayFile && paper['bytes_available'] == true && !quarantined) ...[
          const SizedBox(height: 10),
          ActRow([RecordAct(_w('about.again'), () => _act('readings'))]),
        ],
      ],
    );
  }

  ({String title, String? said, List<Widget> children}) _history() {
    String did(Json row) => strings.or(
      'legal.document.history.${'${row['action']}'.split('.').last}',
      _w('history.other'),
    );

    return (
      title: _w('history.title'),
      said: null,
      children: [
        for (final row in rowsOf(paper['access_history']))
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(did(row), style: _text.bodyMedium?.copyWith(color: _text.bodyLarge?.color)),
                FigureRow(
                  start: Text(isolated('${row['actor'] ?? ''}'), style: _text.bodySmall),
                  end: Text(
                    isolated(formatsOf(context).dateTime('${row['at']}')),
                    style: _text.bodySmall,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// The sum that says a copy is the file that was filed, to compare or to take away.
class _Fingerprint extends StatelessWidget {
  const _Fingerprint(this.strings, this.sum);

  final Strings strings;
  final String sum;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Text(
            strings('legal.document.about.fingerprint', {'name': isolated('SHA-256')}),
            style: theme.textTheme.bodyMedium,
          ),
          SelectableText(
            sum,
            textDirection: TextDirection.ltr,
            style: theme.textTheme.bodySmall?.copyWith(
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}
