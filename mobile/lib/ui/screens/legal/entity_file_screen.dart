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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'entity_file_pieces.dart';
import 'legal_links.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';
import 'searched_list.dart' show bringIntoView;

/// What a file can hold, and what writing it takes besides filing the file itself.
const _held = <String, String>{
  'facts': 'legal.manage_entities',
  'evidence': 'legal.manage_obligations',
  'duties': 'legal.manage_obligations',
};

/// What the server reads.
const _formats = ['csv', 'xlsx'];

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
  ({String words, String doing, Future<void> Function() work})? get _next =>
      switch ((_file, _looked)) {
        (final file?, null) => (words: _t('look'), doing: _t('reading'), work: () => _look(file)),
        (final file?, final looked?)
            when rowsOf(looked['columns']).any((one) => _told[one['letter']] != one['read_as']) =>
          (words: _t('columns.again'), doing: _t('reading'), work: () => _look(file)),
        (final file?, final looked?) when looked['may_be_taken_in'] == true => (
          words: _t('take'),
          doing: Strings.of(context)('legal.document.upload.saving'),
          work: () => _take(file, '${looked['file_sha256']}'),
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
      appBar: HeadBar(title: ScreenTitle(_t('title'))),
      bottomNavigationBar: switch (_next) {
        (:final words, :final doing, :final work) => ReachBar(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              if (busy) UnderWay(doing),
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
                spacing: Space.two,
                children: [
                  AsyncSection<_Asked>(
                    key: _needs[holds],
                    load: _ask,
                    rows: 6,
                    builder: (context, asked) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [
                        KeyedSubtree(
                          key: _top,
                          child: _leads(
                            holds,
                            asked,
                            beneath: [
                              if (_looked case final looked?) ..._rows(holds, looked, asked),
                              if (_looked != null || _taken != null)
                                Tile(title: _t('another'), child: _field(asked)),
                              FileNeeds(
                                holds: holds,
                                needs: asked.needs,
                                isOpen: _looked == null && _taken == null,
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }

  Widget _field(_Asked asked) => AbsorbPointer(
    absorbing: busy,
    child: FileField(
      label: _t('file'),
      value: _file,
      kinds: _formats,
      hint: _t('fileHint', {'n': formatsOf(context).count(countOf(asked.needs['most_rows']))}),
      onChanged: _choose,
    ),
  );

  /// Where the file is on its way of three steps, and what this one asks or answers. What a column holds that nobody here
  /// can tell is asked beside it. What is [beneath] stands under both on a phone, and beside the taller of the two where
  /// there is room for two columns.
  Widget _leads(String holds, _Asked asked, {required List<Widget> beneath}) {
    final (looked, taken) = (_looked, _taken);
    Widget lead([Cuts? grip]) => Semantics(
      key: _answer,
      liveRegion: looked != null || taken != null,
      child: Tile(
        rank: Rank.lead,
        grip: grip,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              NameText(
                _desk.entityName(Strings.of(context)),
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
              _way(context),
              if (_offered.length > 1)
                Segments<String>(
                  isWide: true,
                  choices: [for (final kind in _offered) (kind, _t('holds.$kind'))],
                  chosen: holds,
                  onChoose: (kind) => busy ? null : _choose(null, holds: kind),
                ),
              if (looked != null)
                ..._found(context, holds, looked, grip: grip)
              else if (taken != null)
                ..._done(context, holds, taken)
              else ...[
                Text(_t('subtitle'), style: _large(context)),
                _field(asked),
              ],
              if (refusals.isNotEmpty) RefusalNote(refusals),
            ],
          ),
        ),
      ),
    );

    final columns = rowsOf(looked?['columns']);
    if (columns.isEmpty && _looked == null && _taken == null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [lead(), ...beneath],
      );
    }
    Widget ask([Cuts? grip]) => FileColumns(
      columns: columns,
      needs: asked.needs,
      told: _told,
      grip: grip,
      onTold: busy ? null : (letter, holds) => setState(() => _told = {..._told, letter: holds}),
    );

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: columns.isEmpty ? null : ask, beneath: beneath)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(), if (columns.isNotEmpty) ask(), ...beneath],
          );
  }

  static TextStyle? _large(BuildContext context) =>
      context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.35);

  /// Chosen, looked at, taken in.
  Widget _way(BuildContext context) {
    final at = _taken != null
        ? 3
        // One that cannot be taken in as it is is still being looked at.
        : _looked?['may_be_taken_in'] == true
        ? 2
        : _file != null
        ? 1
        : 0;
    final steps = [_t('steps.choose'), _t('steps.look'), _t('steps.take')];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        InHue(
          (hues) => hues.sky,
          child: WayMarks([
            for (var n = 0; n < 3; n++)
              n < at
                  ? 'done'
                  : n == at
                  ? 'now'
                  : 'open',
          ]),
        ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (final (n, words) in steps.indexed)
              Expanded(
                child: Text(
                  words,
                  style: context.type.bodySmall?.copyWith(
                    color: n == at ? context.shades.text : context.shades.text3,
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }

  // ─── Once it was taken in ───

  List<Widget> _done(BuildContext context, String holds, Json taken) {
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

    return [
      Headline(_t('done')),
      Text(
        Strings.of(context).plural('legal.fromFile.taken', countOf(mapOf(taken['counts'])['new'])),
        style: _large(context),
      ),
      ProseText(_t('takenBody.$holds'), style: context.type.bodyMedium),
      for (final MapEntry(key: words, value: address) in ways.entries)
        if (legalLink(context, address, auth: auth, filters: filters) case final open?)
          EntryRow(name: words, goesOn: true, onTap: open),
    ];
  }

  // ─── What the file says ───

  List<Json> _wrongIn(Json looked) => [
    ...WrongLine.byLine(rowsOf(looked['problems'])),
    for (final row in rowsOf(looked['rows']))
      if (rowsOf(row['problems']) case final all when all.isNotEmpty)
        {'line': row['line'], 'problems': all},
  ];

  /// What will come of the file, a dot for each of its rows by what it is.
  List<Widget> _found(BuildContext context, String holds, Json looked, {Cuts? grip}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final counts = mapOf(looked['counts']);
    final wrong = _wrongIn(looked);
    final isAsking = wrong.any((row) => rowsOf(row['problems']).any(FileColumns.settles));
    final (fresh, refused) = (countOf(counts['new']), countOf(counts['refused']));
    final kinds = <(String, int, HueStep Function(Spectrum))>[
      for (final (words, n, hue) in <(String, int, HueStep Function(Spectrum))>[
        (_t('state.new'), fresh, (hues) => hues.teal),
        (_t('state.already_here'), countOf(counts['already_here']), (hues) => hues.mute),
        (_t('wrong'), refused, (hues) => hues.coral),
      ])
        if (n > 0) (words, n, hue),
    ];

    return [
      Headline(_t('found'), about: isolated('${looked['file_name']}')),
      Text(
        rowsOf(looked['problems']).isNotEmpty
            ? _t('notRead')
            : refused > 0
            ? strings.plural('legal.fromFile.refused', refused)
            : fresh > 0
            ? strings.plural('legal.fromFile.willAdd', fresh)
            : _t('nothingNew'),
        style: _large(context),
      ),
      if (wrong.isNotEmpty || looked['may_be_taken_in'] == true)
        AboveGrip(
          kinds.isEmpty ? grip : null,
          child: ProseText(
            _t(
              isAsking
                  ? 'columns.body'
                  : wrong.isNotEmpty
                  ? 'whole'
                  : 'takeBody.$holds',
            ),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
        ),
      if (kinds.isNotEmpty) ...[
        CountDots(
          kinds,
          says: formats.list([for (final (words, n, _) in kinds) '$words ${formats.count(n)}']),
        ),
        AboveGrip(
          grip,
          child: Wrap(
            spacing: Space.four,
            runSpacing: Space.one,
            children: [
              if (countOf(counts['read']) case final read when read > 0)
                Text('${_t('rows')} ${formats.count(read)}', style: context.type.bodySmall),
              for (final (words, n, hue) in kinds)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.one,
                  children: [
                    HueMark(hue),
                    Flexible(
                      child: Text('$words ${formats.count(n)}', style: context.type.bodySmall),
                    ),
                  ],
                ),
            ],
          ),
        ),
      ],
    ];
  }

  /// What is wrong with it, line by line, and the records it would become.
  List<Widget> _rows(String holds, Json looked, _Asked asked) {
    final read = rowsOf(looked['rows']);
    final wrong = _wrongIn(looked);

    return [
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
      about: together(strings, [nameOf(strings, kind), amidLine(fact.about)]),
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
}

/// What the line of a record that is not one yet is drawn from.
typedef _Said = ({String name, String? aside, String? about, List<RecordLine> lines});
