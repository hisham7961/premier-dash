/// Everybody's work: who has each piece and by when, and what nobody has.
///
/// For whoever gives the work out. It is given to somebody else from here or from the page of what
/// it is about, and it is finished by whoever has it, on their own list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../data/work_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/records.dart';
import '../../../models/work.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show legalEntityName, showChoiceSheet;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';
import 'work_pieces.dart';
import 'work_rows.dart';

class EverybodysWorkScreen extends StatelessWidget {
  const EverybodysWorkScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.only = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrowed the list to: whose work, of which kind, and how it stands.
  final Map<String, String> only;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.inbox,
    page: 'legal.inbox.everybody',
    title: Strings.of(context)('legal.everybody.title'),
    auth: auth,
    filters: filters,
    hasSides: true,
    follows: const {ViewPart.place},
    regions: (context, subject) => [
      AsyncSection<(Json, Json)>(
        rows: 6,
        panel: true,
        load: () => bothOf(
          WorkRepository(auth.api).everybodys(subject.view),
          LegalRepository(auth.api).entities(),
        ),
        builder: (context, answers) => _Everybodys(
          auth: auth,
          filters: filters,
          view: subject.view,
          answer: answers.$1,
          entities: rowsOf(answers.$2['data']),
          only: only,
        ),
      ),
    ],
  );
}

class _Everybodys extends StatefulWidget {
  const _Everybodys({
    required this.auth,
    required this.filters,
    required this.view,
    required this.answer,
    required this.entities,
    required this.only,
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> view;
  final Map<String, String> only;

  /// All that is still to do there. How much of it there is stays on screen while the list under it
  /// is narrowed.
  final Json answer;
  final List<Json> entities;

  @override
  State<_Everybodys> createState() => _EverybodysState();
}

class _EverybodysState extends State<_Everybodys> {
  late Map<String, String> _filters = widget.only;

  Json get _meta => mapOf(widget.answer['meta']);

  /// Those chosen for the whole app. One of them alone is no choice.
  List<Company> get _companies => [
    for (final company in widget.filters.available)
      if (widget.filters.companyIds.contains(company.id)) company,
  ];

  Future<Json> _ask([int page = 1]) =>
      WorkRepository(widget.auth.api).everybodys({...widget.view, ...whoseWork(_filters)}, page);

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<void> _more(Strings strings) async {
    List<(String, String, String?)> choices(Object? rows) => [
      for (final row in rowsOf(rows)) ('${row['code']}', saidOf(strings, row) ?? '', null),
    ];

    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          if (widget.entities.length > 1)
            FormAsk.choice('entity', strings('legal.frame.entity'), [
              for (final entity in widget.entities)
                ('${entity['id']}', isolated(legalEntityName(strings, entity)), null),
            ]),
          FormAsk.choice('person', strings('legal.everybody.person'), [
            (nobodys, strings('legal.everybody.nobody'), null),
            ...peopleChoices(rowsOf(_meta['people'])),
          ]),
          FormAsk.choice('work', strings('legal.everybody.work'), choices(_meta['works'])),
          FormAsk.choice('due', strings('legal.inbox.due'), choices(_meta['due_states'])),
          FormAsk.choice('state', strings('legal.inbox.state'), choices(_meta['states'])),
          if (_companies.length > 1)
            FormAsk.choice('company', strings('legal.inbox.company'), [
              for (final company in _companies) ('${company.id}', isolated(company.name), null),
            ]),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
    }
  }

  /// What the list is narrowed by, in words.
  Map<String, String> _said(Strings strings) {
    String? among(Object? rows, String name) => [
      for (final row in rowsOf(rows))
        if (row['code'] == _filters[name]) saidOf(strings, row),
    ].firstOrNull;

    return {
      if (_filters['entity'] case final id?)
        'entity': isolated(
          legalEntityName(strings, widget.entities.firstWhere((one) => '${one['id']}' == id)),
        ),
      if (_filters['person'] case final who?)
        // Somebody whose last piece was just given away is on the list no longer.
        'person': who == nobodys
            ? strings('legal.everybody.nobody')
            : [
                    for (final person in rowsOf(_meta['people']))
                      if ('${person['id']}' == who) calledApart(person),
                  ].firstOrNull ??
                  strings('legal.everybody.person'),
      'work': ?among(_meta['works'], 'work'),
      'due': ?among(_meta['due_states'], 'due'),
      'state': ?among(_meta['states'], 'state'),
      if (_filters['company'] case final id?)
        'company': isolated(_companies.firstWhere((one) => '${one.id}' == id).name),
    };
  }

  int _count(String name) => (mapOf(_meta['counts'])[name] as num?)?.toInt() ?? 0;

  Future<void> Function()? _leads(Object? address) =>
      legalLink(context, address as String?, auth: widget.auth, filters: widget.filters);

  RecordAct? _gives(Strings strings, Json item) => handOn(
    strings,
    widget.auth,
    item['hand_on'],
    title: item['is_title_withheld'] == true ? null : saidOf(strings, item['title']),
  );

  /// The piece on the signal, which is not said a second time beneath.
  Object? _standing;

  /// What nobody has, of the rows that came with the page.
  late List<Json> _adrift = _nobodysOf(widget.answer);

  static List<Json> _nobodysOf(Json answer) => [
    for (final item in rowsOf(answer['data']))
      if (workIsAdrift(item)) item,
  ];

  @override
  void didUpdateWidget(_Everybodys old) {
    super.didUpdateWidget(old);
    if (identical(old.answer, widget.answer)) return;
    _adrift = _nobodysOf(widget.answer);
    if (!_adrift.any((item) => item['key'] == _standing)) _standing = null;
  }

  Object? get _told => _filters.isEmpty ? (_standing ?? _adrift.firstOrNull?['key']) : null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isNone = _count('total') == 0;

    return Sides([
      if (!isNone)
        ...gripped(
          context,
          above: (grip) => _lead(strings, grip),
          below: _filters.isEmpty && _count('unassigned') > 0 && _adrift.isNotEmpty
              ? (grip) => _nobodys(strings, grip)
              : null,
        ),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            // What is over can be asked for where nothing is left to do.
            _picks(strings),
            if (isNone && _filters.isEmpty)
              Tile(
                child: Blank(
                  title: strings('legal.everybody.none'),
                  body: strings(
                    widget.view.isEmpty ? 'legal.everybody.noneBody' : 'legal.view.nothing',
                  ),
                  sign: Signs.check,
                ),
              )
            else
              AsyncSection<Json>(
                key: ValueKey('$_filters'),
                initial: _filters.isEmpty ? widget.answer : null,
                rows: 4,
                load: _ask,
                builder: _list,
              ),
          ],
        ),
      ),
    ]);
  }

  /// How much is still to do and when it falls due.
  Widget _lead(Strings strings, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Headline(strings('legal.everybody.stillToDo'), beside: LeadCount(_count('total'))),
          DuePosts(
            [
              for (final one in rowsOf(_meta['due_states']))
                ('${one['code']}', saidOf(strings, one) ?? '', _count('${one['code']}')),
            ],
            chosen: _filters['due'],
            onChoose: (due) => _narrow({..._filters, 'due': _filters['due'] == due ? '' : due}),
          ),
          AboveGrip(
            grip,
            child: SmallWords([
              if (_count('blocked') > 0)
                strings.plural('legal.everybody.count.blocked', _count('blocked')),
              // Said on the signal where that stands beneath.
              if (_count('unassigned') > 0 && grip == null)
                strings.plural('legal.everybody.count.unassigned', _count('unassigned')),
            ]),
          ),
        ],
      ),
    ),
  );

  /// What nobody has, one after another, given to somebody where it stands. On the signal only for whoever may give it.
  Widget _nobodys(Strings strings, Cuts? grip) => WorkTurn(
    grip: grip,
    rank: _adrift.any((item) => _gives(strings, item) != null) ? Rank.signal : Rank.usual,
    keys: [for (final item in _adrift) '${item['key']}'],
    isCounted: _adrift.length == _count('unassigned'),
    onTurn: (at) => setState(() => _standing = _adrift[at]['key']),
    title: (_) => strings.plural('legal.everybody.count.unassigned', _count('unassigned')),
    builder: (context, at) => WorkInTurn(
      _adrift[at],
      whose: _whose,
      holder: _adrift[at]['holder'] != null,
      open: _leads(_adrift[at]['link']),
    ),
    act: (at) => [_gives(strings, _adrift[at])],
    foot: (context, at) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WorkCame(_adrift[at], link: _leads),
        if (_adrift.length < _count('unassigned'))
          LeadsOn(strings('legal.inbox.showAll'), () => _narrow({'person': nobodys})),
      ],
    ),
  );

  /// One entity needs no name beside every line of it.
  bool get _whose => _filters['entity'] == null && widget.entities.length > 1;

  /// Who has it and what kind of work it is are chosen in one press each; the rest is a sheet.
  Widget _picks(Strings strings) {
    final said = _said(strings);

    Future<void> choose(String name, String title, List<(String, String, String?)> choices) async {
      final chosen = await showChoiceSheet<String>(
        context,
        title: title,
        value: _filters[name],
        choices: choices,
      );
      if (chosen != null && mounted) _narrow({..._filters, name: chosen});
    }

    ScopePick pick(String name, String title, List<(String, String, String?)> choices) => ScopePick(
      label: title,
      value: said[name] ?? title,
      onTap: () => choose(name, title, choices),
      onClear: said[name] == null ? null : () => _narrow({..._filters, name: ''}),
    );

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        pick('person', strings('legal.everybody.person'), [
          (nobodys, strings('legal.everybody.nobody'), null),
          ...peopleChoices(rowsOf(_meta['people'])),
        ]),
        pick('work', strings('legal.everybody.work'), [
          for (final row in rowsOf(_meta['works']))
            ('${row['code']}', saidOf(strings, row) ?? '', null),
        ]),
        for (final MapEntry(key: name, value: words) in said.entries)
          if (!const {'person', 'work'}.contains(name))
            ScopePick(
              label: strings('filters.title'),
              value: words,
              onTap: () => _more(strings),
              onClear: () => _narrow({..._filters, name: ''}),
            ),
        RoundAct(Signs.tune, says: strings('filters.title'), onPressed: () => _more(strings)),
        if (_filters.isNotEmpty)
          WordLink(strings('legal.inbox.showAll'), onPressed: () => _narrow(const {})),
      ],
    );
  }

  Widget _list(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);

    return PagedRows(
      first: answer,
      page: _ask,
      line: (_) => const SizedBox.shrink(),
      row: (item) => _row(strings, item, null),
      together: (rows) => _groups(strings, rows),
      notes: (_) => [
        if (meta['is_cut'] == true)
          strings('legal.everybody.latestOnly', {
            'n': formatsOf(context).count(idOf(meta['limit'])),
          }),
      ],
      empty: Tile(
        child: Blank(title: strings('legal.inbox.noneMatch'), room: Room.row),
      ),
    );
  }

  Widget _row(Strings strings, Json item, Object? usual) => WorkRow(
    item,
    whose: _whose && mapOf(item['entity'])['id'] != usual,
    link: _leads,
    open: _leads(item['link']),
    // Narrowed to what nobody has or to one state, no row says that of itself again.
    holder: _filters['person'] != nobodys,
    saysState: _filters['state'] == null,
    acts: [_gives(strings, item)],
  );

  /// By when it falls due, as it is listed. What is over has no such day any more and stands under its state.
  Widget _groups(Strings strings, List<Json> rows) {
    final left = [
      for (final item in rows)
        if (item['key'] != _told) item,
    ];
    final groups = byDue([
      for (final item in left)
        if (!isSettled(item['state'])) item,
    ]);
    final over = [
      for (final item in left)
        if (isSettled(item['state'])) item,
    ];

    Widget panel(String title, List<Json> items, {int? all}) {
      final usual = _whose ? usualEntity(context, items) : null;

      return RowPanel(
        title: title,
        about: usual?.says,
        beside: all == null
            ? null
            : Text(formatsOf(context).count(all), style: context.type.titleSmall),
        children: [for (final item in items) _row(strings, item, usual?.id)],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final group in groups)
          panel(
            saidOf(strings, group.words) ?? '',
            group.items,
            all: _filters.isEmpty ? _count('${group.words['code']}') : null,
          ),
        if (over.isNotEmpty)
          panel(_said(strings)['state'] ?? saidOf(strings, over.first['state']) ?? '', over),
      ],
    );
  }
}
