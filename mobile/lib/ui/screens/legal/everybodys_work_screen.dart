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
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';
import 'work_pieces.dart';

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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final counts = mapOf(_meta['counts']);
    int count(String name) => (counts[name] as num?)?.toInt() ?? 0;
    final small = Theme.of(context).textTheme.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (count('total') > 0)
          LeadFigure(
            label: strings('legal.everybody.stillToDo'),
            metric: counted(counts['total']),
            kind: MetricKind.count,
            scope: [
              for (final (name, words) in const [
                ('unassigned', 'legal.everybody.count.unassigned'),
                ('overdue', 'legal.inbox.count.overdue'),
                ('blocked', 'legal.everybody.count.blocked'),
                ('next_7_days', 'legal.inbox.count.next_7_days'),
              ])
                if (count(name) > 0) ProseText(strings.plural(words, count(name)), style: small),
            ],
          ),
        // What is over can be asked for where nothing is left to do.
        NarrowedBy(
          said: _said(strings),
          onMore: () => _more(strings),
          onDrop: (name) => _narrow({..._filters, name: ''}),
        ),
        if (count('total') == 0 && _filters.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: strings('legal.everybody.none'),
              body: strings(
                widget.view.isEmpty ? 'legal.everybody.noneBody' : 'legal.view.nothing',
              ),
            ),
          )
        else
          FoundList(
            title: _said(strings)['state'] ?? strings('legal.everybody.stillToDo'),
            all: strings('legal.inbox.showAll'),
            onAll: _filters.isEmpty ? null : () => _narrow(const {}),
            child: AsyncSection<Json>(
              key: ValueKey('$_filters'),
              initial: _filters.isEmpty ? widget.answer : null,
              rows: 4,
              load: _ask,
              builder: _list,
            ),
          ),
      ],
    );
  }

  Widget _list(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    // One entity needs no name beside every line of it.
    final whose = _filters['entity'] == null && widget.entities.length > 1;

    Future<void> Function()? leads(Object? address) =>
        legalLink(context, address as String?, auth: widget.auth, filters: widget.filters);

    return PagedRows(
      first: answer,
      page: _ask,
      row: (item) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          WorkWords(item, whose: whose, link: leads, open: leads(item['link']), everybodys: true),
          if (item['hand_on'] != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
              child: ActRow([
                handOn(
                  strings,
                  widget.auth,
                  item['hand_on'],
                  title: item['is_title_withheld'] == true ? null : saidOf(strings, item['title']),
                ),
              ], done: (said) => workDone(context, said)),
            ),
        ],
      ),
      notes: (_) => [
        if (meta['is_cut'] == true)
          strings('legal.everybody.latestOnly', {
            'n': formatsOf(context).count(idOf(meta['limit'])),
          }),
      ],
      empty: StateBlock(state: LoadState.empty, title: strings('legal.inbox.noneMatch')),
    );
  }
}
