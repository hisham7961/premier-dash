/// The registers of an area: one with its entries, what it can be narrowed by and a way to add
/// another, and all of them over every company the reader may open.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show Urgency;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_record_screen.dart';
import 'each_company.dart';
import 'law_pieces.dart' show IfAny;
import 'scenario_words.dart' show liesIn;
import 'searched_list.dart';

/// Writes down a new entry of [kind]. [registers] are its neighbours, among which is the one it
/// belongs under, where somebody still has to say to which entry of that.
Future<void> addEntry(
  BuildContext context,
  ComplianceDesk desk,
  Json kind, {
  List<Json> registers = const [],
  int? parent,
}) {
  final strings = Strings.of(context);
  final under = registers.where((one) => one['key'] == kind['parent']).firstOrNull;

  return desk.ask(
    context,
    title: said(strings, kind),
    note: said(strings, kind, 'about'),
    questions: entryQuestions(strings, kind, under: under),
    save: (sent) => desk.repository.addRecord({
      'kind': kind['key'],
      'parent_record_id': ?parent,
      ...entryPayload(sent),
    }),
  );
}

/// One register: its entries, the ones that need somebody first, and a way to add another. Over every
/// company at once each entry names its own and is opened under it.
///
/// What is wrong with an entry stands under its name in the sentence the server found, because a
/// colour on a word says that something is wrong and never what.
class RegisterCard extends StatefulWidget {
  const RegisterCard(
    this.desk,
    this.kind, {
    super.key,
    required this.area,
    required this.held,
    this.registers = const [],
    this.view = const {},
  });

  final ComplianceDesk desk;

  /// The register as the server declares it.
  final Json kind;
  final Json area;

  /// How many entries it has, whatever became of them, before anything narrows it.
  final int held;

  /// Its neighbours, one of which an entry of it may belong under.
  final List<Json> registers;

  /// The country, the activity and the legal form the page is narrowed to.
  final Map<String, String> view;

  @override
  State<RegisterCard> createState() => _RegisterCardState();
}

/// Only a register too long to read at a glance offers a search.
const _long = 10;

/// The state of an entry, among what a register is narrowed to by name. No field is called that.
const _state = 'status';

class _RegisterCardState extends State<RegisterCard> {
  final _section = GlobalKey<AsyncSectionState<Json>>();
  String _search = '';
  bool _ended = false;
  int _most = 25;
  Timer? _typing;

  /// What it is narrowed to besides words: the state of an entry, and what each of the register's
  /// closed lists was answered with, by the key of its field.
  Map<String, String> _chosen = const {};

  @override
  void dispose() {
    _typing?.cancel();
    super.dispose();
  }

  /// The closed lists of the register. One that describes a person is in no filter.
  List<Json> get _lists => [
    for (final field in rowsOf(widget.kind['fields']))
      if (field['type'] == 'choice' && field['personal'] != true) field,
  ];

  /// Asks for other entries. The ones on screen stay until those arrive, and so does the field
  /// somebody is typing in.
  void _ask(VoidCallback change) {
    setState(change);
    _section.currentState?.refresh();
  }

  void _find(String written) {
    _typing?.cancel();
    _typing = Timer(const Duration(milliseconds: 300), () {
      if (mounted) _ask(() => _search = written.trim());
    });
  }

  void _narrow(Map<String, Object?> chosen) => _ask(
    () => _chosen = {
      for (final MapEntry(key: name, :value) in chosen.entries)
        if ('${value ?? ''}'.isNotEmpty) name: '$value',
    },
  );

  Future<void> _more() async {
    final strings = Strings.of(context);
    FormAsk choice(String name, String label, Object? words) => FormAsk.choice(name, label, [
      for (final one in rowsOf(words)) ('${one['value']}', said(strings, one), null),
    ], hint: strings('legal.compliance.report.every'));

    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: said(strings, widget.kind, 'plural'),
        action: strings('filters.apply'),
        held: _chosen,
        send: (answers) async => answers,
        asks: (_) => [
          choice(_state, strings('legal.compliance.report.status'), widget.kind['statuses']),
          for (final field in _lists)
            choice('${field['key']}', said(strings, field), field['options']),
        ],
      ),
    );
    if (answers != null && mounted) _narrow(answers);
  }

  /// What it is narrowed to, in words.
  Map<String, String> _said(Strings strings) => {
    if (_chosen[_state] case final state?)
      _state: wordFor(strings, rowsOf(widget.kind['statuses']), state),
    for (final field in _lists)
      if (_chosen['${field['key']}'] case final value?)
        '${field['key']}': wordFor(strings, rowsOf(field['options']), value),
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final kind = widget.kind;

    return AsyncSection<Json>(
      key: _section,
      load: () async {
        Future<Json> read({required bool withEnded}) => desk.repository.records(
          '${kind['key']}',
          search: _search,
          withEnded: withEnded,
          status: _chosen[_state],
          chosen: {..._chosen}..remove(_state),
          most: _most,
          view: widget.view,
        );
        final answer = await read(withEnded: _ended);

        return _ended || _chosen.containsKey(_state)
            ? answer
            : withWhatIsHidden(answer, () => read(withEnded: true));
      },
      builder: (context, answer) {
        final meta = mapOf(answer['meta']);
        final rows = rowsOf(answer['data']);

        return RowsCard(
          title: said(strings, kind, 'plural'),
          action: desk.mayWrite
              ? (
                  strings('legal.compliance.addTo'),
                  () => addEntry(context, desk, kind, registers: widget.registers),
                )
              : null,
          head: [
            if (widget.held > _long)
              WordsField(label: strings('legal.compliance.search'), onChanged: _find),
            if (widget.held > 1)
              NarrowedBy(
                said: _said(strings),
                onMore: _more,
                onDrop: (name) => _narrow({..._chosen}..remove(name)),
              ),
            if (hiddenIn(answer) > 0)
              HiddenByOpening(
                hiddenIn(answer),
                opensWith: strings('legal.view.notEnded'),
                onAll: () => _ask(() => _ended = true),
              ),
          ],
          empty: hiddenIn(answer) > 0
              ? null
              : strings(
                  _search.isNotEmpty || _chosen.isNotEmpty
                      ? 'legal.compliance.noMatch'
                      : widget.view.isNotEmpty
                      ? 'legal.view.nothing'
                      : 'legal.compliance.noEntries',
                ),
          rows: _rows(context, strings, rows),
          foot: [
            ...restOf(
              context,
              shown: rows.length,
              total: countOf(meta['total']),
              onMore: () => _ask(() => _most += 50),
            ),
            // One state that was asked for is shown, whether or not it is one that has ended.
            if (_showEnded(context, meta) case final words?
                when !_chosen.containsKey(_state) && hiddenIn(answer) == 0)
              FootButton(
                _ended ? strings('legal.compliance.hideEnded') : words,
                () => _ask(() => _ended = !_ended),
              ),
            for (final note in namesNone(context, meta))
              ProseText(note, style: Theme.of(context).textTheme.bodySmall),
          ],
        );
      },
    );
  }

  /// What has ended is counted for one company. Over several it is only said that there is some.
  String? _showEnded(BuildContext context, Json meta) {
    final strings = Strings.of(context);
    if (widget.desk.every) {
      return anyHas(meta, 'ended') ? strings('legal.compliance.showEndedOfEvery') : null;
    }

    return switch (countOf(meta['ended'])) {
      0 => null,
      final n => strings('legal.compliance.showEnded', {'n': formatsOf(context).count(n)}),
    };
  }

  /// It stands as it should, or is over: nobody has to do anything about it. A day that has gone by still wants somebody.
  bool _isCalm(Strings strings, Json record) =>
      record['standing'] == 'ended' ||
      record['standing'] == 'current' &&
          wrongWith(strings, widget.kind, record).isEmpty &&
          !datesOf(strings, record, widget.kind).any((one) => one.left < 0);

  static String _keeper(Strings strings, Json record) => strings('legal.compliance.ownedBy', {
    'name': switch (mapOf(record['owner'])['name']) {
      null => strings('legal.compliance.nobody'),
      final name => isolated('$name'),
    },
  });

  /// Those that want somebody, one by one, and those that stand as they should as one line of names that opens on them. What
  /// is true of every one of them is said once, over them.
  List<Widget> _rows(BuildContext context, Strings strings, List<Json> rows) {
    final kind = widget.kind;
    final wanting = [
      for (final one in rows)
        if (!_isCalm(strings, one)) one,
    ];
    final calm = <String, List<Json>>{};
    for (final one in rows) {
      if (_isCalm(strings, one)) (calm[said(strings, one, 'standing_label')] ??= []).add(one);
    }
    final keepers = {for (final one in rows) _keeper(strings, one)};
    final shared = {
      if (wanting.length > 1)
        for (final line in wrongWith(strings, kind, wanting.first))
          if (wanting.every((one) => wrongWith(strings, kind, one).contains(line))) line,
      if (rows.length > 1 && keepers.length == 1) keepers.single,
    };

    return [
      for (final part in [
        if (shared.isNotEmpty) ProseText(shared.join('\n'), style: context.type.bodySmall),
        for (final one in wanting) _row(context, strings, one, shared),
        for (final MapEntry(key: word, value: group) in calm.entries)
          FoldRow(
            key: ValueKey(word),
            name: word,
            figureText: formatsOf(context).count(group.length),
            about: liesIn(strings, [for (final one in group) entryName(strings, kind, one)]),
            isOpen: group.first['standing'] == 'ended' || wanting.isEmpty && group.length <= 3,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in group) _row(context, strings, one, shared)],
            ),
          ),
      ])
        Padding(
          padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
          child: part,
        ),
    ];
  }

  Widget _row(BuildContext context, Strings strings, Json record, Set<String> shared) {
    final kind = widget.kind;
    final formats = formatsOf(context);
    final area = said(strings, widget.area);
    final isOver = record['standing'] == 'ended';
    final dates = datesOf(strings, record, kind);
    final first = dates.firstOrNull;
    final isLate = !isOver && first != null && first.left < 0;
    final keeper = _keeper(strings, record);

    return EntryRow(
      name: entryName(strings, kind, record),
      // The word of those that stand as they should is said by the line they lie under.
      state: _isCalm(strings, record)
          ? null
          : record['standing'] == 'current' && isLate
          ? NewsMark(first.name, news: News.critical)
          : NewsMark(said(strings, record, 'standing_label'), news: newsOf(record['standing'])),
      about: [
        for (final line in wrongWith(strings, kind, record))
          if (!shared.contains(line)) line,
        together(strings, [
          widget.desk.center.whose(strings, record),
          referenceOf(strings, kind, record),
          if (record['names_people'] != true) entrySummary(strings, kind, record),
          // What a register calls its own states, where that says more than that it is in use.
          if (!const ['active', 'retired', 'superseded'].contains(record['status']))
            said(strings, record, 'status_label'),
        ]),
        for (final (at, one) in dates.indexed)
          '${one.name} ${isolated(formats.date(one.on))}'
              '${at == 0 || isOver ? '' : '${strings.isArabic ? '،' : ','} ${farOff(strings, one.left)}'}',
        if (dates.isEmpty && record['known_at'] != null)
          '${strings('legal.compliance.date.known_at')} '
              '${isolated(formats.dateTime('${record['known_at']}'))}',
        if (!shared.contains(keeper)) keeper,
      ].where((line) => line.isNotEmpty).join('\n').ifAny,
      figureText: first == null || isOver ? null : farOff(strings, first.left),
      goesOn: true,
      onTap: () => widget.desk.openUnder(
        context,
        record,
        (desk) => ComplianceEntryScreen(desk: desk, id: idOf(record['id']), area: area),
        title: area,
      ),
    );
  }
}

/// The registers of an area over every company the reader may open: what each of them has there, the
/// entries, and what is asked, each line naming its company.
///
/// Whether the area applies, what falls due and the parts beside the registers are worked out for one
/// company at a time. They stay on the page of one, and this page says so.
class RegistersOfEvery extends StatelessWidget {
  const RegistersOfEvery(this.desk, this.answer, {super.key, required this.view});

  final ComplianceDesk desk;

  /// What came of asking for the area's registers over every company.
  final Json answer;
  final Map<String, String> view;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final area = mapOf(meta['module']);

    // A way to work keeps nothing of its own to list.
    if (isTool(area)) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(state: LoadState.empty, body: strings('legal.frame.chooseOne')),
      );
    }

    // How many entries a register has decides whether it is drawn and how it is searched. It is
    // written nowhere: what one company keeps is no part of what another does.
    final held = {
      for (final kind in rowsOf(meta['registers']))
        kind: [
          for (final company in rowsOf(meta['companies']))
            countOf(mapOf(mapOf(company['counts'])['on_file'])[kind['key']]),
        ].fold(0, (all, n) => all + n),
    };
    final unused = [
      for (final MapEntry(key: kind, value: n) in held.entries)
        if (n == 0) kind,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (held.isNotEmpty)
          EachCompany(
            meta,
            desk: desk.center,
            figures: [
              for (final (key, words, tone) in const [
                ('live', 'legal.compliance.entriesInUse', null),
                ('expired', 'legal.compliance.entriesExpired', Urgency.danger),
                ('ended', 'legal.compliance.entriesEnded', null),
              ])
                (label: strings(words), count: (counts) => counts[key], tone: tone),
            ],
          ),
        for (final MapEntry(key: kind, value: n) in held.entries)
          if (n > 0)
            RegisterCard(desk, kind, key: ValueKey(kind['key']), area: area, held: n, view: view),
        if (unused.isNotEmpty)
          RowsCard(
            title: strings(
              unused.length == held.length
                  ? 'legal.compliance.registers'
                  : 'legal.compliance.otherRegisters',
            ),
            rows: [for (final kind in unused) RowTile(title: said(strings, kind, 'plural'))],
          ),
        RequirementsOfEvery(desk, area: '${area['key']}', view: view),
        ProseText(
          strings('legal.compliance.oneByOne'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}
