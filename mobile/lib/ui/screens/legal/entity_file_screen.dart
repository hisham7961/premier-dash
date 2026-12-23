/// A company's records, a list of its duties, or the evidence that they were met, brought in from a
/// file.
///
/// The file is looked at first and nothing of it is kept: each row is shown as the record it would
/// become, beside everything that is wrong with it. Where a column goes by a name nobody here knows,
/// whoever has the file says what it holds. It is taken in whole or not at all.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/company_repository.dart';
import '../../../data/file_source.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/duties.dart' show periodName;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show Choice, chooseOne;
import 'company_pieces.dart';
import 'company_words.dart';
import 'legal_links.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedRows, bringIntoView;
import 'source_pieces.dart' show Pick;

/// What a file can hold, and what writing it takes besides filing the file itself.
const _held = <String, String>{
  'facts': 'legal.manage_entities',
  'evidence': 'legal.manage_obligations',
  'duties': 'legal.manage_obligations',
};

/// What the server reads.
const _formats = ['csv', 'xlsx'];

/// What is said of a column that has nothing to do with the records.
const _leftOut = 'left_out';

/// What is wrong with a column, and is put right by saying what it holds.
const _ofAColumn = {'no_such_heading', 'no_heading', 'twice'};

/// What a file has to say and, for records, the kinds their fields are named after.
typedef _Asked = ({Json needs, List<Json> kinds});

class EntityFileScreen extends StatefulWidget {
  const EntityFileScreen({super.key, required this.desk, this.holds});

  final Desk desk;

  /// What the file is about: `facts`, `evidence` or `duties`. The first of those this reader may
  /// bring in where it is none of them.
  final String? holds;

  /// What this reader may bring in. The file joins the company's papers, so that takes the permission
  /// to file them besides the one its rows take, and no engagement opens it.
  static List<String> kindsFor(AuthController auth) => [
    if (!auth.fromOutside && auth.may('legal.manage_documents'))
      for (final MapEntry(key: kind, value: permission) in _held.entries)
        if (auth.may(permission)) kind,
  ];

  @override
  State<EntityFileScreen> createState() => _EntityFileState();
}

class _EntityFileState extends State<EntityFileScreen> with Acts {
  late final _record = CompanyRepository(_desk.auth.api, _desk.entityId);
  late final _offered = EntityFileScreen.kindsFor(_desk.auth);
  late String? _holds = _offered.contains(widget.holds) ? widget.holds : _offered.firstOrNull;
  late final _needs = {for (final kind in _offered) kind: GlobalKey<AsyncSectionState<_Asked>>()};
  final _top = GlobalKey();
  final _answer = GlobalKey();

  ChosenFile? _file;

  /// What was read in it. Nothing of that is kept yet.
  Json? _looked;

  /// What this reader says of the columns whose heading does not tell, by the letter above each.
  Map<String, String> _told = const {};

  /// What became of it once it was taken in.
  Json? _taken;

  Desk get _desk => widget.desk;

  String _t(String key, [Map<String, String> put = const {}]) =>
      Strings.of(context)('legal.fromFile.$key', put);

  Future<_Asked> _ask() async {
    final holds = _holds!;
    final (needs, kinds) = (_record.fileNeeds(holds), holds == 'facts' ? _record.kinds() : null);
    await Future.wait([needs, ?kinds]);

    return (needs: await needs, kinds: rowsOf((await kinds)?['data']));
  }

  void _choose(ChosenFile? file, {String? holds}) => setState(() {
    _holds = holds ?? _holds;
    _file = file;
    _told = const {};
    _looked = _taken = null;
    refusals = const [];
  });

  /// What there is to do with the file as it stands. What was said of a column since it was looked at
  /// is not what was seen, so the file is read again before it is taken in.
  (String, Future<void> Function())? get _next => switch ((_file, _looked)) {
    (final file?, null) => (_t('look'), () => _look(file)),
    (final file?, final looked?)
        when rowsOf(looked['columns']).any((one) => _told[one['letter']] != one['read_as']) =>
      (_t('columns.again'), () => _look(file)),
    (final file?, final looked?) when looked['may_be_taken_in'] == true => (
      _t('take'),
      () => _take(file, '${looked['file_sha256']}'),
    ),
    _ => null,
  };

  Future<void> _look(ChosenFile file) async {
    final looked = await _record.lookAtFile(_holds!, file, _told);
    if (mounted) setState(() => _looked = looked);
  }

  Future<void> _take(ChosenFile file, String digest) async {
    final Json taken;
    try {
      taken = await _record.takeFile(_holds!, file, digest, _told);
    } on ApiException catch (cause) {
      // The file or the record is not what was looked at any more, so it is looked at once again.
      if (cause.problems.isNotEmpty && mounted) setState(() => _looked = null);
      rethrow;
    }
    if (!mounted) return;
    _choose(null);
    setState(() => _taken = taken);
    // A duty that came in is one the next file of evidence can name.
    await _needs[_holds]?.currentState?.refresh();
  }

  Future<void> _do(Future<void> Function() work) async {
    final done = await act(work);
    if (mounted) bringIntoView(done ? _answer : _top);
  }

  @override
  Widget build(BuildContext context) {
    final holds = _holds;

    return Scaffold(
      appBar: AppBar(title: ScreenTitle(_t('title'))),
      bottomNavigationBar: switch (_next) {
        (final words, final work) => ReachBar(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              if (busy) const LinearProgressIndicator(),
              FilledButton(
                onPressed: busy ? null : () => _do(work),
                child: Text(words, textAlign: TextAlign.center),
              ),
            ],
          ),
        ),
        null => null,
      },
      body: holds == null
          ? const StateBlock(state: LoadState.forbidden)
          : SectionedPage(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 14,
                children: [
                  RecordHead(
                    key: _top,
                    title: _desk.entityName(Strings.of(context)),
                    lines: [_t('subtitle')],
                  ),
                  if (_offered.length > 1)
                    Pick(
                      label: _t('title'),
                      value: holds,
                      choices: [for (final kind in _offered) (kind, _t('holds.$kind'))],
                      onChanged: (kind) => busy ? null : _choose(null, holds: kind),
                    ),
                  AsyncSection<_Asked>(
                    key: _needs[holds],
                    load: _ask,
                    rows: 6,
                    builder: (context, asked) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 14,
                      children: [
                        ?_done(holds),
                        _choosing(asked),
                        if (_looked case final looked?) ..._found(holds, looked, asked),
                        _whatItSays(holds, asked.needs),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }

  Widget _choosing(_Asked asked) => SectionCard(
    title: _t(_looked == null && _taken == null ? 'choose' : 'another'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        AbsorbPointer(
          absorbing: busy,
          child: FileField(
            label: _t('file'),
            value: _file,
            kinds: _formats,
            hint: _t('fileHint', {
              'n': formatsOf(context).count(countOf(asked.needs['most_rows'])),
            }),
            onChanged: _choose,
          ),
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    ),
  );

  // ─── Once it was taken in ───

  Widget? _done(String holds) {
    final taken = _taken;
    if (taken == null) return null;

    final (auth, filters) = (_desk.auth, _desk.filters);
    final paper = mapOrNull(taken['document'])?['id'];
    final entity = _desk.entityId;
    final ways = {
      if (paper != null) _t('openPaper'): '/legal/documents/$paper?entity=$entity',
      if (holds == 'facts')
        _t('openCompany'): '/legal/entities/$entity'
      else
        _t('openDuties'): '/legal/status?entity=$entity',
    };

    return Semantics(
      key: _answer,
      liveRegion: true,
      child: LeadFigure(
        label: _t('done'),
        verdict: Strings.of(context)
            .plural('legal.fromFile.taken', countOf(mapOf(taken['counts'])['new'])),
        answer: [
          ProseText(_t('takenBody.$holds'), style: Theme.of(context).textTheme.bodyMedium),
          for (final MapEntry(key: words, value: address) in ways.entries)
            if (legalLink(context, address, auth: auth, filters: filters) case final open?)
              LinkText(words, onTap: open),
        ],
      ),
    );
  }

  // ─── What the file says ───

  List<Widget> _found(String holds, Json looked, _Asked asked) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final counts = mapOf(looked['counts']);
    final read = rowsOf(looked['rows']);
    final wrong = [
      ...WrongLine.byLine(rowsOf(looked['problems'])),
      for (final row in read)
        if (rowsOf(row['problems']) case final all when all.isNotEmpty)
          {'line': row['line'], 'problems': all},
    ];
    final isAsking = wrong.any(
      (row) => rowsOf(row['problems']).any((problem) => _ofAColumn.contains(problem['code'])),
    );
    final (fresh, refused) = (countOf(counts['new']), countOf(counts['refused']));

    return [
      Semantics(
        key: _answer,
        liveRegion: true,
        child: LeadFigure(
          label: _t('found'),
          verdict: rowsOf(looked['problems']).isNotEmpty
              ? _t('notRead')
              : refused > 0
              ? strings.plural('legal.fromFile.refused', refused)
              : fresh > 0
              ? strings.plural('legal.fromFile.willAdd', fresh)
              : _t('nothingNew'),
          answer: [
            if (wrong.isNotEmpty || looked['may_be_taken_in'] == true)
              ProseText(
                _t(
                  isAsking
                      ? 'columns.body'
                      : wrong.isNotEmpty
                      ? 'whole'
                      : 'takeBody.$holds',
                ),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
          ],
          scope: [
            Fact(_t('file'), isolated('${looked['file_name']}')),
            for (final (words, count) in [
              (_t('rows'), countOf(counts['read'])),
              (_t('state.new'), fresh),
              (_t('state.already_here'), countOf(counts['already_here'])),
              (_t('wrong'), refused),
            ])
              if (count > 0) Fact(words, formats.count(count)),
          ],
        ),
      ),
      if (rowsOf(looked['columns']) case final columns when columns.isNotEmpty)
        _whichColumns(columns, asked.needs),
      if (wrong.isNotEmpty)
        FileRows(
          key: ObjectKey((looked, 'wrong')),
          title: _t('wrong'),
          rows: wrong,
          row: (row) => WrongLine(row, called: _t('row')),
        ),
      if (read.any((row) => row['shown'] != null))
        FileRows(
          key: ObjectKey((looked, 'records')),
          title: _t('records'),
          rows: [
            for (final row in read)
              if (row['shown'] != null) row,
          ],
          row: (row) => RecordFold(_asRecord(holds, row, asked.kinds)),
        ),
    ];
  }

  /// What each column holds that its heading does not tell. Only whoever has the file knows.
  Widget _whichColumns(List<Json> columns, Json needs) {
    final strings = Strings.of(context);
    // What every file can have, and what its kinds of record say. Two of those can share a name.
    final names = {
      for (final one in [
        ...rowsOf(needs['columns']),
        for (final kind in rowsOf(needs['kinds'])) ...[
          ...rowsOf(kind['needs']),
          ...rowsOf(kind['may_have']),
        ],
      ])
        ?nameOf(strings, one),
    };
    final choices = <Choice>[
      (_leftOut, _t('columns.leaveOut'), null),
      for (final name in names) (name, name, null),
    ];

    return SectionCard(
      title: _t('columns.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 16,
        children: [
          for (final {'letter': String letter, 'heading': String heading} in columns)
            _whichColumn(
              letter,
              _t(heading.isEmpty ? 'columns.unnamed' : 'columns.one', {
                'letter': letter,
                'heading': named(heading),
              }),
              choices,
            ),
        ],
      ),
    );
  }

  Widget _whichColumn(String letter, String called, List<Choice> choices) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        // A heading can be as long as somebody made it, so it is no label of the field.
        ProseText(called, style: Theme.of(context).textTheme.titleSmall),
        PressField(
          label: _t('columns.holds'),
          value: _told[letter] == _leftOut ? _t('columns.leaveOut') : _told[letter],
          onTap: busy
              ? null
              : () async {
                  final chosen = await chooseOne(
                    context,
                    title: called,
                    choices: choices,
                    chosen: _told[letter],
                  );
                  if (chosen == null || !mounted) return;
                  setState(() => _told = {..._told, letter: chosen.$1});
                },
        ),
      ],
    ),
  );

  RecordRow _asRecord(String holds, Json row, List<Json> kinds) {
    final strings = Strings.of(context);
    final shown = mapOf(row['shown']);
    final (:name, :aside, :about, :lines) = switch (holds) {
      'facts' => _fact(strings, shown, kinds),
      'evidence' => _proof(strings, shown),
      _ => _duty(strings, shown),
    };

    return RecordRow(
      record: {'id': row['line']},
      name: name,
      aside: aside,
      about: about,
      standing: (
        label: _t('state.${row['state']}'),
        mark: row['state'] == 'new' ? Mark.good : Mark.none,
      ),
      lines: lines,
    );
  }

  _Said _fact(Strings strings, Json shown, List<Json> kinds) {
    final kind = kinds.firstWhere((kind) => kind['key'] == shown['fact_key']);
    // Who wrote it down, when, and on which paper are not true of it yet.
    final fact = factRow(strings, {
      ...shown,
      'recorded_at': null,
      'verified_at': null,
      'evidence': null,
    }, kind);

    return (
      name: fact.name,
      aside: fact.aside,
      about: together(strings, [nameOf(strings, kind), fact.about]),
      lines: fact.lines,
    );
  }

  _Said _proof(Strings strings, Json shown) {
    final duty = mapOf(shown['duty']);
    final (due, reference) = (dayIn(strings, duty['due_on']), shown['reference'] as String?);

    return (
      name: nameOf(strings, duty) ?? '',
      aside: nameOf(strings, shown['proof']),
      about: together(strings, [
        if (due != null) _t('dueOn', {'on': due}),
        if (reference != null) named(reference),
      ]),
      lines: [
        (label: strings('legal.duty.evidence.shows'), value: nameOf(strings, shown['shows'])),
        (label: strings('legal.duty.evidence.reference'), value: reference),
        (label: strings('legal.duty.evidence.on'), value: dayIn(strings, shown['occurred_on'])),
        (label: strings('legal.duty.evidence.until'), value: dayIn(strings, shown['valid_until'])),
      ],
    );
  }

  /// One a rule here describes goes by that rule's name and period, whatever else the row said.
  _Said _duty(Strings strings, Json shown) {
    final byRule = shown['by_rule'] == true;

    return (
      name: nameOf(strings, shown) ?? '',
      aside: byRule ? _t('byRule') : null,
      about: together(strings, [
        nameOf(strings, shown['place']),
        if (byRule) periodName(strings, shown['period_key']),
      ]),
      lines: [
        (label: strings('legal.duty.subject'), value: nameOf(strings, shown['subject'])),
        (label: _t('due'), value: dayIn(strings, shown['due_on'])),
        (label: strings('legal.duty.add.basis'), value: shown['basis'] as String?),
      ],
    );
  }

  // ─── What a file has to say ───

  Widget _whatItSays(String holds, Json needs) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    String names(Object? rows) =>
        formats.list([for (final row in rowsOf(rows)) isolated(nameOf(strings, row) ?? '')]);
    Widget quiet(String words) => ProseText(words, style: theme.textTheme.bodyMedium);

    return FoldedParts([
      (
        title: _t('needs'),
        said: _t('needsBody'),
        children: [
          for (final column in rowsOf(needs['columns']))
            Fact(
              nameOf(strings, column) ?? '',
              _t(column['needed'] == true ? 'everyRow' : 'whereItApplies'),
              quiet: column['needed'] != true,
            ),
        ],
      ),
      ...switch (holds) {
        'facts' => [
          (
            title: _t('kinds'),
            said: _t('kindsBody'),
            children: [
              for (final kind in rowsOf(needs['kinds']))
                FoldedPart(
                  title: nameOf(strings, kind) ?? '',
                  said: names(kind['needs']),
                  inset: 0,
                  children: [
                    Fact(_t('needsThese'), names(kind['needs'])),
                    if (rowsOf(kind['may_have']).isNotEmpty)
                      Fact(_t('mayHave'), names(kind['may_have'])),
                    for (final field in [...rowsOf(kind['needs']), ...rowsOf(kind['may_have'])])
                      if (rowsOf(field['choices']).isNotEmpty)
                        Fact(
                          _t('oneOf', {'field': nameOf(strings, field) ?? ''}),
                          names(field['choices']),
                        ),
                  ],
                ),
            ],
          ),
        ],
        'evidence' => [
          (
            title: _t('proofs'),
            said: null,
            children: [
              Fact(
                _t('oneOf', {'field': strings('legal.duty.evidence.kind')}),
                names(needs['proofs']),
              ),
              Fact(
                _t('oneOf', {'field': strings('legal.duty.evidence.shows')}),
                names(needs['shows']),
              ),
            ],
          ),
          (
            title: _t('duties'),
            said: _t('dutiesBody'),
            children: [
              if (rowsOf(needs['duties']) case final duties when duties.isNotEmpty) ...[
                Fact(_t('duty'), _t('number'), quiet: true),
                for (final duty in duties)
                  Fact(
                    isolated(nameOf(strings, duty) ?? ''),
                    // As it is typed into the file, so with no marks between its digits.
                    isolated('${duty['number']}'),
                    note: switch (dayIn(strings, duty['due_on'])) {
                      null => null,
                      final on => _t('dueOn', {'on': on}),
                    },
                  ),
                if (countOf(needs['duties_in_all']) > duties.length)
                  quiet(
                    _t('first', {
                      'n': formats.count(duties.length),
                      'all': formats.count(countOf(needs['duties_in_all'])),
                    }),
                  ),
              ] else
                quiet(_t('noDuties')),
            ],
          ),
        ],
        _ => [
          (title: _t('subjects'), said: null, children: [quiet(names(needs['subjects']))]),
          (
            title: _t('ruled'),
            said: _t('ruledBody'),
            children: [
              if (rowsOf(needs['places']).every((place) => rowsOf(place['duties']).isEmpty))
                quiet(_t('noneRuled'))
              else
                Fact(_t('duty'), _t('asWritten'), quiet: true),
              for (final place in rowsOf(needs['places']))
                for (final duty in rowsOf(place['duties']))
                  Fact(
                    isolated(nameOf(strings, duty) ?? ''),
                    duty['period_key'] == null ? '' : isolated('${duty['period_key']}'),
                    note: nameOf(strings, place),
                  ),
            ],
          ),
        ],
      },
    ]);
  }
}

/// What the line of a record that is not one yet is drawn from.
typedef _Said = ({String name, String? aside, String? about, List<RecordLine> lines});

/// Rows that came in one answer, drawn a page at a time: a file can hold hundreds.
class FileRows extends StatefulWidget {
  const FileRows({super.key, required this.title, required this.rows, required this.row});

  final String title;
  final List<Json> rows;
  final Widget Function(Json row) row;

  @override
  State<FileRows> createState() => _FileRowsState();
}

class _FileRowsState extends State<FileRows> {
  static const _atOnce = 25;

  late final Json _first = _page(1);

  Json _page(int page) => {
    'data': widget.rows.skip((page - 1) * _atOnce).take(_atOnce).toList(),
    'meta': {'current_page': page, 'last_page': (widget.rows.length / _atOnce).ceil()},
  };

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
          child: Semantics(
            header: true,
            child: Text(widget.title, style: Theme.of(context).textTheme.titleMedium),
          ),
        ),
        PagedRows(first: _first, page: (page) async => _page(page), row: widget.row),
      ],
    ),
  );
}

/// A line of a file and everything that is wrong with it.
class WrongLine extends StatelessWidget {
  const WrongLine(this.row, {super.key, required this.called});

  /// `{line, problems}`. The line is null for what is wrong with the whole file.
  final Json row;

  /// What the page calls a line.
  final String called;

  /// Problems that each name their line, as one row for every line.
  static List<Json> byLine(List<Json> problems) => [
    for (final line in {for (final problem in problems) problem['line']})
      {
        'line': line,
        'problems': [
          for (final problem in problems)
            if (problem['line'] == line) problem,
        ],
      },
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        // As a spreadsheet numbers it, so with no marks between its digits.
        if (row['line'] case final line?)
          Text('$called ${isolated('$line')}', style: theme.textTheme.titleSmall),
        for (final problem in rowsOf(row['problems']))
          ProseText(
            [
              if (nameOf(strings, problem['column']) case final column?) named(column),
              textIn(strings, problem),
            ].join(': '),
            style: theme.textTheme.bodyMedium,
          ),
      ],
    );
  }
}
