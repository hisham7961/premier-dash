/// What was read off a paper, for a person to agree with: its values and the passages worth reading. The first of what waits
/// stands on the signal beside the head of the page, and the next one steps up once it is settled.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'document_acts.dart';
import 'document_part.dart';
import 'paper_pieces.dart';

/// One thing of a paper that a person has still to settle.
typedef Unsettled = ({
  /// The value or the clause it is about. Null for the day the paper ends and for its kind.
  Json? row,

  /// It is that value or clause itself, which then is in no list beneath.
  bool isWhole,
  String name,
  String? said,

  /// Said under it, once.
  List<String> lines,
  List<RecordAct?> acts,
});

class PaperReadings extends PaperPart {
  PaperReadings(super.page) : super.of();

  late final List<Json> _values = rowsOf(paper['values']);

  /// Nobody settles a passage that went with its file.
  bool get _mayReview => desk.mayFile && !gone;

  /// Nobody settles a value they were not shown, and one withheld came without its hash.
  bool _isOpen(Json value) =>
      value['state'] == 'proposed' && desk.mayFile && value['value_sha256'] != null;

  bool _isUnread(Json clause) =>
      clause['found'] == true &&
      clause['review_state'] == 'proposed' &&
      clause['legal_obligation_id'] == null &&
      _mayReview;

  /// Everything that waits for this reader, in the order it matters: the day it ends, what it is, what it says.
  late final List<Unsettled> waiting = [
    if (mapOf(paper['expiry']) case final expiry
        when expiry['proposed'] == true && active && desk.mayFile && words.mayEnd(paper))
      (
        row: _values
            .where(
              (row) => row['quote'] != null && mapOf(row['value'])['date'] == expiry['expires_on'],
            )
            .firstOrNull,
        isWhole: false,
        name: w('field.ends'),
        // The day itself stands beside this, large. Here are the words it was read from.
        said: null,
        lines: [w('ends.why.unconfirmed')],
        acts: [
          RecordAct(
            w('confirmDate'),
            () => onPaper('expiry-verification', {'expires_on': expiry['expires_on']}),
            primary: true,
          ),
        ],
      ),
    // Nobody is asked to confirm a guess about a file that is gone.
    if (paper['classification_is_suggested'] == true && !gone && desk.mayFile)
      (
        row: null,
        isWhole: false,
        name: w('kind'),
        said: words.kindOf(strings, paper),
        lines: const [],
        acts: [
          RecordAct(
            w('confirmKind'),
            () => desk.papers.amendDocument(id, {'classification': paper['classification']}),
            primary: true,
          ),
        ],
      ),
    for (final row in _values)
      if (_isOpen(row))
        (
          row: row,
          isWhole: true,
          name: w('valueKind.${row['kind']}'),
          said: valueText(strings, mapOrNull(row['value'])),
          lines: _linesOf(row, but: const []),
          acts: _valueActs(row, leads: true),
        ),
    for (final clause in rowsOf(paper['clauses']))
      if (_isUnread(clause))
        (
          row: clause,
          isWhole: true,
          name: words.clause(strings, clause['clause']),
          said: null,
          lines: [if (clause['risky'] == true) '${w('clauses.risky')}.', ..._clauseLines(clause)],
          acts: _clauseActs(clause, leads: true),
        ),
  ];

  /// How each thing somebody can settle stands: whole where it is settled, a ring where it waits.
  List<Asked> get _marks {
    final settled =
        _values.where((row) => row['state'] != 'proposed').length +
        rowsOf(paper['clauses'])
            .where((one) => one['found'] == true && one['review_state'] != 'proposed')
            .length;

    return [
      for (var n = 0; n < settled; n++) Asked.held,
      for (var n = 0; n < waiting.length; n++) Asked.unchecked,
    ];
  }

  /// The first of what waits, whole: its name, what it says, the strip of the paper it was read from, and the answers.
  Widget first(Unsettled one, Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Headline(strings('legal.folder.toSettle')),
                // How many wait, where the one below is not all of it.
                if (_marks.length > 1)
                  Align(alignment: AlignmentDirectional.centerStart, child: AskedMarks(_marks)),
              ],
            ),
          ),
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  one.name,
                  style: one.said == null
                      ? context.type.titleLarge
                      : context.type.bodyMedium?.copyWith(color: context.shades.text2),
                ),
                if (one.said case final said?) _Said(said),
              ],
            ),
          ),
          if (one.row case final row?)
            if (row['quote'] case final String quote)
              PaperSlip(quote, place: _after(aboutQuote(strings, quote, row), one.lines))
            else
              ProseText(_after(placeOf(strings, row), one.lines), style: context.type.bodySmall)
          else
            for (final line in one.lines) ProseText(line, style: context.type.bodyMedium),
          ActRow(one.acts),
        ],
      ),
    ),
  );

  /// The place on the paper, and after it what is known of the reading, as sentences.
  static String _after(String? place, List<String> lines) =>
      [if (place != null) lines.isEmpty ? place : '$place.', ...lines].join(' ');

  // Which reading a value came from and how sure it was. What is the same for every row is said once above them, and a row
  // says only what sets it apart.
  List<String? Function(Json)> get _about => [
    (row) => row['extraction_version'] == null
        ? null
        : w('values.reading', {'n': row['extraction_version']}),
    (row) => switch (num.tryParse('${row['confidence']}')) {
      final sure? => w('values.certainty', {'percent': '${(sure * 100).round()}%'}),
      null => null,
    },
  ];

  /// What stands whole on the signal is in no row besides.
  static bool _isIt(Json row, Unsettled? first) =>
      first != null &&
      first.isWhole &&
      first.row?['id'] == row['id'] &&
      first.row?['value_sha256'] == row['value_sha256'];

  List<String> _linesOf(Json row, {required List<String> but}) => [
    for (final say in _about)
      if (say(row) case final said? when !but.contains(said)) said,
    if (row['rejection_reason'] != null && row['quote_withheld'] != true)
      named(row['rejection_reason']),
    if (row['decided_at'] != null) decided(row['decided_by'], row['decided_at']),
  ];

  /// What was read off it, a line each: what it is and what it says. It opens on the words it was read from, for a person to
  /// settle one at a time and with its own hash: what is confirmed is what was on screen when the button was pressed.
  Widget? values(List<Json> values, {Unsettled? but}) {
    final rows = [
      for (final row in values)
        if (!_isIt(row, but)) row,
    ];
    if (rows.isEmpty) return null;
    final shared = [
      for (final say in _about)
        if (rows.map(say).toSet() case final one when one.length == 1) ?one.single,
    ];

    return RowPanel(
      title: w('values.title'),
      about: [
        w('values.subtitle'),
        ...shared,
        if (rows.any((row) => row['quote_withheld'] == true)) w('quoteWithheld'),
      ].join(' '),
      children: [for (final row in rows) _value(row, shared)],
    );
  }

  Widget _value(Json row, List<String> shared) {
    final said = valueText(strings, mapOrNull(row['value']));
    // A number, a day or an amount stands at the end of its line. A name has the line under it.
    final isShort = said != null && asTyped(said).length <= 20;

    return FoldRow(
      name: w('valueKind.${row['kind']}'),
      about: isShort
          ? null
          : said ??
                saidOf(strings, row['withheld_because']) ??
                (row['quote_withheld'] == true ? null : w('values.withheld')),
      figure: isShort
          ? Text(
              isolated(asTyped(said)),
              textAlign: TextAlign.end,
              style: EntryRow.figureStyle(context),
            )
          : null,
      state: _settled(w('values.state.${row['state']}'), row['state']),
      within: (_) => _whole(
        row,
        lines: _linesOf(row, but: shared),
        acts: _isOpen(row) ? _valueActs(row) : const [],
      ),
    );
  }

  /// How somebody settled it. What waits is the usual state of the list and has no mark.
  NewsMark? _settled(String said, Object? state) => switch (state) {
    'confirmed' => NewsMark(said, news: News.good, isQuiet: true),
    'proposed' when desk.mayFile => null,
    _ => NewsMark(said),
  };

  /// What a line opens on: the strip of the paper, what is known of the reading, and what can be done about it.
  Widget _whole(Json row, {required List<String> lines, required List<RecordAct?> acts}) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      if (row['quote'] case final String quote)
        PaperSlip(quote, place: aboutQuote(strings, quote, row))
      else if (placeOf(strings, row) case final place?)
        ProseText(place, style: textTheme.bodySmall),
      for (final line in lines) ProseText(line, style: textTheme.bodySmall),
      if (acts.nonNulls.isNotEmpty) ActRow(acts),
    ],
  );

  List<RecordAct?> _valueActs(Json row, {bool leads = false}) {
    final path = 'values/${row['id']}';

    return [
      RecordAct(
        w('values.confirm'),
        () => onPaper('$path/confirmation', {'value_sha256': row['value_sha256']}),
        primary: leads,
      ),
      RecordAct.asking(
        w('values.correct'),
        () => correctSheet(strings, desk, paper, row),
        quiet: true,
      ),
      RecordAct.asking(
        w('values.reject'),
        () => reasonSheet(
          strings,
          title: w('values.rejectTitle'),
          body: w('values.rejectBody'),
          action: w('values.reject'),
          label: w('values.rejectReason'),
          required: false,
          send: (reason) => onPaper('$path/rejection', {
            'value_sha256': row['value_sha256'],
            'reason': reason.isEmpty ? null : reason,
          }),
        ),
        quiet: true,
      ),
    ];
  }

  /// The passages of a contract worth reading, for somebody to agree with. What was looked for and
  /// not found is said in one line: an absent clause is a gap in a search and not a finding about
  /// the contract, so it asks nothing of anybody.
  Widget clauses(List<Json> clauses, {Unsettled? but}) {
    final found = clauses.where((clause) => clause['found'] == true).toList();
    final absent = [
      for (final clause in clauses)
        if (clause['found'] != true) words.clause(strings, clause['clause']),
    ];
    final rows = [
      for (final clause in found)
        if (!_isIt(clause, but)) clause,
    ];

    return RowPanel(
      title: w('clauses.title'),
      about: found.isEmpty || gone
          ? null
          : [
              w('clauses.subtitle'),
              if (found.any((clause) => clause['quote_withheld'] == true)) w('quoteWithheld'),
            ].join(' '),
      children: [
        for (final clause in rows) _clause(clause),
        if (absent.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ProseText(
              w('clauses.absent', {'list': formatsOf(context).list(absent)}),
              style: textTheme.bodySmall,
            ),
          ),
      ],
    );
  }

  Widget _clause(Json clause) {
    final state = clause['review_state'];
    final days = (clause['stated_days'] as num?)?.toInt();
    final settled = _settled(w('clauses.$state'), state);
    final risk = clause['risky'] == true ? NewsMark(w('clauses.risky'), news: News.watch) : null;

    return FoldRow(
      name: words.clause(strings, clause['clause']),
      about: [
        if (clause['stated_on'] != null) dayOf(clause['stated_on']),
        if (days != null) strings.plural('legal.document.period.calendar', days),
      ].join(strings.isArabic ? '، ' : ', '),
      state: settled ?? risk,
      beneath: settled == null ? null : risk,
      within: (_) => _whole(clause, lines: _clauseLines(clause), acts: _clauseActs(clause)),
    );
  }

  List<String> _clauseLines(Json clause) {
    final days = (clause['stated_days'] as num?)?.toInt();
    final note = clause['review_note'];

    return [
      if (clause['stated_on'] != null) w('clauses.statedOn', {'date': dayOf(clause['stated_on'])}),
      if (days != null) strings.plural('legal.document.clauses.statedDays', days),
      if (note != null && clause['quote_withheld'] != true) '$note',
      if (clause['reviewed_at'] != null) decided(clause['reviewed_by'], clause['reviewed_at']),
      if (clause['legal_obligation_id'] != null)
        w('clauses.dutyDone', {'date': dayOf(clause['obligation_due_on'])}),
    ];
  }

  List<RecordAct?> _clauseActs(Json clause, {bool leads = false}) {
    final state = clause['review_state'];
    final path = 'clauses/${clause['id']}';
    if (clause['legal_obligation_id'] != null) return const [];

    return [
      if (_mayReview && state != 'confirmed')
        RecordAct(
          w('clauses.agree'),
          () => onPaper('$path/review', {'confirmed': true}),
          primary: leads,
        ),
      if (desk.mayOblige && state == 'confirmed')
        RecordAct.asking(
          w('clauses.duty'),
          () => daySheet(
            strings,
            title: w('clauses.duty'),
            body: w('clauses.dutyBody'),
            label: w('dueOn'),
            day: clause['stated_on'],
            send: (day) => onPaper('$path/obligation', {'due_on': day}),
          ),
        ),
      if (_mayReview && state != 'rejected')
        RecordAct(
          w('clauses.disagree'),
          () => onPaper('$path/review', {'confirmed': false}),
          quiet: true,
        ),
    ];
  }
}

/// What is to be settled, as large as its length allows.
class _Said extends StatelessWidget {
  const _Said(this.said);

  final String said;

  @override
  Widget build(BuildContext context) {
    final plain = asTyped(said);

    return plain.length > (plain.contains(' ') ? 18 : 11)
        ? NameText(isolated(plain), style: context.type.headlineSmall)
        : LeadWord(isolated(plain));
  }
}
