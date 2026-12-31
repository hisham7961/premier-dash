/// What waits for one person: the work given to them, the decisions they may take and the duties
/// they were asked to step in on.
///
/// It keeps nothing of its own. A decision is taken where the request can be read and a duty is
/// answered on its own page; only a piece of work is started, stopped and finished from here. What
/// they were told about the center and have not read stands beneath it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/legal_choices.dart';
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
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../notice_pieces.dart';
import '../notifications_screen.dart';
import '../workforce/parts/behind_it.dart' show BehindIt;
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'duty_pieces.dart' show LoadedSheet;
import 'everybodys_work_screen.dart';
import 'finish_work.dart';
import 'hand_over.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';
import 'work_pieces.dart';
import 'work_rows.dart';

class InboxScreen extends StatelessWidget {
  const InboxScreen({super.key, required this.auth, required this.filters, this.task});

  final AuthController auth;
  final FiltersController filters;

  /// The piece of work a link was about.
  final int? task;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.inbox,
      title: strings('legal.inbox.title'),
      auth: auth,
      filters: filters,
      hasSides: true,
      follows: const {ViewPart.place},
      regions: (context, subject) => [
        AsyncSection<(Json, Json)>(
          rows: 5,
          panel: true,
          load: () => bothOf(_read(subject.view), LegalRepository(auth.api).entities()),
          builder: (context, answers) => _Inbox(
            auth: auth,
            filters: filters,
            view: subject.view,
            answer: answers.$1,
            entities: rowsOf(answers.$2['data']),
            task: task,
          ),
        ),
        RowPanel(
          children: [
            // Who has everything else is for whoever works here.
            if (!auth.fromOutside)
              EntryRow(
                name: strings('legal.everybody.title'),
                goesOn: true,
                onTap: () =>
                    openPage<void>(context, EverybodysWorkScreen(auth: auth, filters: filters)),
              ),
            FoldRow(
              name: strings('legal.inbox.howItWorks'),
              within: (context) => SmallWords([
                strings('legal.inbox.howDates'),
                strings('legal.inbox.howLate'),
                strings('legal.inbox.howStatus'),
              ]),
            ),
          ],
        ),
      ],
    );
  }

  Future<Json> _read(Map<String, String> view) async {
    final answer = await WorkRepository(auth.api).inbox(view);
    auth.heardWaiting((mapOf(answer['meta'])['waiting'] as num?)?.toInt());

    return answer;
  }
}

class _Inbox extends StatefulWidget {
  const _Inbox({
    required this.auth,
    required this.filters,
    required this.view,
    required this.answer,
    required this.entities,
    this.task,
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> view;

  /// All that waits there, with nothing else left out. How much there is stays on screen while the list under
  /// it is narrowed.
  final Json answer;
  final List<Json> entities;
  final int? task;

  @override
  State<_Inbox> createState() => _InboxState();
}

class _InboxState extends State<_Inbox> {
  Map<String, String> _filters = const {};

  /// The one a link was about stands alone until the reader asks for the rest.
  late bool _following = widget.task != null;

  WorkRepository get _work => WorkRepository(widget.auth.api);
  Json get _meta => mapOf(widget.answer['meta']);

  /// Those chosen for the whole app. One of them alone is no choice.
  List<Company> get _companies => [
    for (final company in widget.filters.available)
      if (widget.filters.companyIds.contains(company.id)) company,
  ];

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(:key, :value) in filters.entries)
        if (value.isNotEmpty) key: value,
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
          FormAsk.choice('kind', strings('legal.inbox.kind'), choices(_meta['kinds'])),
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
      _narrow({for (final MapEntry(:key, :value) in answers.entries) key: '${value ?? ''}'});
    }
  }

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
      'kind': ?among(_meta['kinds'], 'kind'),
      'due': ?among(_meta['due_states'], 'due'),
      'state': ?among(_meta['states'], 'state'),
      if (_filters['company'] case final id?)
        'company': isolated(_companies.firstWhere((one) => '${one.id}' == id).name),
    };
  }

  static const _hues = <String, HueStep Function(Spectrum hues)>{
    'decision': _violet,
    'task': _sky,
    'step_in': _coral,
  };
  static HueStep _violet(Spectrum hues) => hues.violet;
  static HueStep _sky(Spectrum hues) => hues.sky;
  static HueStep _coral(Spectrum hues) => hues.coral;

  int _count(String name) => (mapOf(_meta['counts'])[name] as num?)?.toInt() ?? 0;

  /// How many wait in companies that are not chosen.
  int get _away => (_meta['elsewhere'] as num?)?.toInt() ?? 0;

  /// One entity needs no name beside every line of it.
  bool get _whose => _filters['entity'] == null && widget.entities.length > 1;

  Future<void> Function()? _leads(Object? address) =>
      legalLink(context, address as String?, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final away = _away;
    final elsewhere = away > 0 ? strings.plural('legal.inbox.elsewhere', away) : null;

    final after = [
      if (rowsOf(mapOf(_meta['alerts'])['latest']).isNotEmpty)
        _Alerts(auth: widget.auth, filters: widget.filters, alerts: mapOf(_meta['alerts'])),
      _Recurring(auth: widget.auth, entities: widget.entities, entity: _filters['entity']),
    ];
    if (_count('total') == 0) {
      return Sides([
        Tile(
          child: Blank(
            title: strings(elsewhere == null ? 'legal.inbox.none' : 'legal.inbox.noneHere'),
            body:
                elsewhere ??
                strings(widget.view.isEmpty ? 'legal.inbox.noneBody' : 'legal.view.nothing'),
            sign: Signs.check,
          ),
        ),
        ...after,
      ]);
    }
    if (_filters.isEmpty && !_following) {
      return _Turns(
        items: _inTurn(widget.answer),
        above: (grip) => _lead(strings, grip),
        turn: _turn,
        rest: (left) => _named(_rows(strings, widget.answer, left), widget.answer),
        after: after,
      );
    }

    return Sides([
      _lead(strings, null),
      NarrowedTo(
        _said(strings),
        onMore: () => _more(strings),
        onDrop: (name) => _narrow({..._filters, name: ''}),
        onAll: () => _narrow(const {}),
      ),
      Aside(
        _filters.isEmpty
            ? _followed(strings)
            : AsyncSection<Json>(
                key: ValueKey('$_filters'),
                rows: 4,
                load: () => _work.inbox({...widget.view, ..._filters}),
                builder: (context, answer) => rowsOf(answer['data']).isEmpty
                    ? Tile(
                        child: Blank(title: strings('legal.inbox.noneMatch'), room: Room.row),
                      )
                    : _Turns(
                        items: _inTurn(answer),
                        turn: _turn,
                        rest: (left) => _named(_rows(strings, answer, left), answer),
                      ),
              ),
      ),
      ...after,
    ]);
  }

  /// How much waits and of what kind, a dot for each. What is asked is pressed there to be worked through alone.
  Widget _lead(Strings strings, Cuts? grip) {
    final kinds = [
      for (final one in rowsOf(_meta['kinds']))
        if (_count('${one['code']}') > 0) one,
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(
              strings('legal.inbox.waiting'),
              beside: RoundAct(
                Signs.tune,
                says: strings('filters.title'),
                onPressed: () => _more(strings),
              ),
            ),
            FigureBeside(
              _count('total'),
              CountDots([
                for (final one in kinds)
                  (
                    saidOf(strings, one) ?? '',
                    _count('${one['code']}'),
                    _hues[one['code']] ?? _sky,
                  ),
              ], says: ''),
            ),
            if (kinds.length > 1)
              LeadPress.line(context, [
                for (final one in kinds)
                  LeadPress(
                    saidOf(strings, one) ?? '',
                    formatsOf(context).count(_count('${one['code']}')),
                    hue: _hues[one['code']] ?? _sky,
                    isChosen: _filters['kind'] == one['code'],
                    onTap: () => _narrow({
                      ..._filters,
                      'kind': _filters['kind'] == one['code'] ? '' : '${one['code']}',
                    }),
                  ),
              ]),
            AboveGrip(
              grip,
              child: SmallWords([
                for (final due in dueStates.take(3))
                  if (_count(due) > 0) strings.plural('legal.inbox.count.$due', _count(due)),
                if (_away > 0) strings.plural('legal.inbox.elsewhere', _away),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// What waits in the order it is worked through: the late first, and what has no date last.
  static List<Json> _inTurn(Json answer) => [
    for (final group in byDue(rowsOf(answer['data']))) ...group.items,
  ];

  /// The one that stands on the signal, with what can be done with it.
  Widget _turn(List<Json> items, Cuts? grip, ValueChanged<int> onTurn) {
    final strings = Strings.of(context);

    return WorkTurn(
      grip: grip,
      keys: [for (final item in items) '${item['key']}'],
      onTurn: onTurn,
      title: (at) => saidOf(strings, items[at]['due']) ?? '',
      builder: (context, at) =>
          WorkInTurn(items[at], whose: _whose, open: _leads(items[at]['link'])),
      act: (at) => _acts(strings, items[at]),
      foot: (context, at) => WorkCame(items[at], link: _leads),
    );
  }

  /// The piece a link was about, alone until the rest is asked for.
  Widget _followed(Strings strings) {
    final items = _inTurn(widget.answer);
    final one = items.where((item) => item['key'] == 'task:${widget.task}').firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (one == null)
          // Followed to nowhere, it must not be looked for in silence.
          StateLine([Caution(title: strings('legal.inbox.notHere'))])
        else
          Headline(strings('legal.inbox.followed')),
        _Turns(
          items: one == null ? items : [one],
          turn: _turn,
          rest: (left) =>
              one == null ? _rows(strings, widget.answer, left) : const SizedBox.shrink(),
        ),
        if (one != null)
          LeadsOn(strings('legal.inbox.showAll'), () => setState(() => _following = false)),
      ],
    );
  }

  /// The list, and beneath it which of its tasks an AI employee has in hand.
  Widget _named(Widget list, Json answer) => BehindIt.tasks(
    [
      for (final item in rowsOf(answer['data']))
        if ('${item['key']}'.startsWith('task:'))
          {'id': item['id'], 'title': saidOf(Strings.of(context), item['title'])},
    ],
    auth: widget.auth,
    filters: widget.filters,
    child: list,
  );

  /// The others by when they are due. Many decisions of one kind are one line that opens on them.
  Widget _rows(Strings strings, Json answer, List<Json> items) {
    final formats = formatsOf(context);
    final total = (mapOf(mapOf(answer['meta'])['counts'])['total'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final group in byDue(items)) _group(strings, group.words, group.items),
        if (rowsOf(answer['data']).length == (_meta['limit'] as num?)?.toInt())
          SmallWords([
            strings('legal.inbox.firstOnly', {
              'shown': formats.count(rowsOf(answer['data']).length),
              'total': formats.count(total),
            }),
          ]),
      ],
    );
  }

  Widget _group(Strings strings, Json due, List<Json> items) {
    final usual = _whose ? usualEntity(context, items) : null;
    final formats = formatsOf(context);

    return RowPanel(
      title: saidOf(strings, due) ?? '',
      about: usual?.says,
      beside: Text(formats.count(items.length), style: context.type.titleSmall),
      children: [
        ShortList([
          for (final alike in _alike(strings, items))
            alike.length < 3
                ? _row(strings, alike.first, usual?.id)
                : FoldRow(
                    name: workName(strings, alike.first),
                    figureText: formats.count(alike.length),
                    within: (_) => ShortList([
                      for (final item in alike) _row(strings, item, usual?.id, isNamed: true),
                    ]),
                  ),
        ], first: 6),
      ],
    );
  }

  /// Decisions that are called the same stand together where there are three or more of them; everything else alone.
  static List<List<Json>> _alike(Strings strings, List<Json> items) {
    final together = <String, List<Json>>{};
    for (final item in items) {
      if (mapOf(item['kind'])['code'] == 'decision') {
        (together[workName(strings, item)] ??= []).add(item);
      }
    }
    final said = <String>{};

    return [
      for (final item in items)
        if (together[workName(strings, item)] case final those?
            when those.length > 2 && mapOf(item['kind'])['code'] == 'decision') ...[
          if (said.add(workName(strings, item))) those,
        ] else
          [item],
    ];
  }

  /// A decision is read and taken on its request, so its row goes there; a piece of work opens where it stands.
  Widget _row(Strings strings, Json item, Object? usual, {bool isNamed = false}) {
    final whose = _whose && mapOf(item['entity'])['id'] != usual;
    final open = _leads(item['link']);
    if (mapOf(item['kind'])['code'] != 'decision') {
      return WorkRow(
        item,
        whose: whose,
        link: _leads,
        open: open,
        acts: _acts(strings, item, isRow: true),
      );
    }
    final from = item['from'] == null
        ? (item['since'] == null
              ? null
              : strings('legal.inbox.since', {
                  'date': isolated(formatsOf(context).date('${item['since']}')),
                }))
        : strings('legal.inbox.from', {
            'name': named(mapOf(item['from'])['name']),
            'date': item['since'] == null
                ? ''
                : isolated(formatsOf(context).date('${item['since']}')),
          });
    final about = [
      if (item['about'] != null || item['what'] != null || item['period_key'] != null)
        workAbout(strings, item, whose: false),
      if (!isNamed) ?from,
      if (whose && item['entity'] != null) named(nameOf(strings, item['entity'])),
      if (item['detail'] case final String words) isolated(words),
    ];

    return EntryRow(
      name: isNamed ? from ?? workName(strings, item) : workName(strings, item),
      about: about.isEmpty ? null : about.join('\n'),
      figureText: workFar(strings, item),
      goesOn: open != null,
      onTap: open,
    );
  }

  /// What can be done with it, what usually comes next first. [isRow] leaves out the way to what it is about, which a row
  /// has for itself.
  List<RecordAct> _acts(Strings strings, Json item, {bool isRow = false}) {
    final title = saidOf(strings, item['title']) ?? '';
    final open = _leads(item['link']);
    RecordAct goes(String words, Future<void> Function() way) =>
        RecordAct(words, () => way().then((_) => true), quiet: true);

    return [
      for (final (index, step) in stepsFor(item).indexed)
        _act(strings, item, step, title, quiet: index > 0),
      if (!isRow && mapOf(item['kind'])['code'] != 'task' && open != null)
        goes(
          strings(
            mapOf(item['kind'])['code'] == 'decision'
                ? 'legal.approval.decide'
                : 'legal.work.about',
          ),
          open,
        ),
      if (_leads(item['record']) case final record?)
        goes(strings('legal.approval.openRecord'), record),
    ];
  }

  /// Starting is said at once. Stopping needs a reason, and finishing takes it off the list, so
  /// both are asked about first.
  RecordAct _act(Strings strings, Json item, String step, String title, {required bool quiet}) {
    final label = strings('legal.inbox.step.$step');
    final id = idOf(item['id']);

    if (step == 'handOn') {
      // Everything on this page is the reader's own.
      return RecordAct.asking(
        label,
        () => handOverSheet(
          strings,
          widget.auth,
          task: id,
          kind: mapOf(item['what'])['code'],
          title: title.isEmpty ? null : title,
          holder: widget.auth.user?.id,
          entity: mapOf(item['entity'])['id'],
          company: mapOf(item['company'])['id'],
        ),
        quiet: quiet,
      );
    }

    final state = stepStates[step]!;

    return switch (step) {
      'stop' => RecordAct.asking(
        label,
        () => FormSheet(
          title: strings('legal.inbox.stopTitle'),
          about: title.isEmpty ? null : isolated(title),
          body: strings('legal.inbox.stopBody'),
          action: label,
          asks: (_) => [
            FormAsk.words('reason', strings('legal.inbox.reason'), required: true, lines: 3),
          ],
          send: (answers) => _work.say(id, state, reason: '${answers['reason']}').then((_) => true),
        ),
        quiet: quiet,
      ),
      'done' => RecordAct.asking(
        label,
        () => finishWorkSheet(
          strings,
          title: strings('legal.inbox.doneTitle'),
          body: strings('legal.inbox.doneBody'),
          action: label,
          head: [if (title.isNotEmpty) QuoteText(title)],
          desk: switch (mapOrNull(item['entity'])) {
            null => null,
            final entity => Desk(auth: widget.auth, filters: widget.filters, entity: entity),
          },
          send: (told) => _work.finish(id, told).then((_) => strings('legal.inbox.isDone')),
        ),
        quiet: quiet,
      ),
      _ => RecordAct(label, () => _work.say(id, state).then((_) => true), quiet: quiet),
    };
  }
}

/// The piece that stands on the signal and all the others beneath it, so that none is said twice.
class _Turns extends StatefulWidget {
  const _Turns({
    required this.items,
    required this.turn,
    required this.rest,
    this.above,
    this.after = const [],
  });

  final List<Json> items;

  /// The black piece it grips into. None where the list was narrowed.
  final Widget Function(Cuts? grip)? above;
  final Widget Function(List<Json> items, Cuts? grip, ValueChanged<int> onTurn) turn;
  final Widget Function(List<Json> left) rest;

  /// What stands under the piece that is answered, where the others have a column of their own.
  final List<Widget> after;

  @override
  State<_Turns> createState() => _TurnsState();
}

class _TurnsState extends State<_Turns> {
  int _at = 0;

  @override
  void didUpdateWidget(_Turns old) {
    super.didUpdateWidget(old);
    final now = widget.items.indexWhere(
      (item) => item['key'] == old.items.elementAtOrNull(_at)?['key'],
    );
    _at = now >= 0 ? now : _at.clamp(0, widget.items.isEmpty ? 0 : widget.items.length - 1);
  }

  @override
  Widget build(BuildContext context) {
    Widget turn(Cuts? grip) => widget.turn(widget.items, grip, (at) => setState(() => _at = at));

    final rest = widget.rest([
      for (final (at, item) in widget.items.indexed)
        if (at != _at) item,
    ]);

    return switch (widget.above) {
      final above? => Sides([
        ...gripped(context, above: above, below: widget.items.isEmpty ? null : turn),
        Aside(rest),
        ...widget.after,
      ]),
      null => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [turn(null), rest],
      ),
    };
  }
}

/// The latest this person was told about the center and has not read. All of it, read or not, is a
/// list of its own.
class _Alerts extends StatelessWidget {
  const _Alerts({required this.auth, required this.filters, required this.alerts});

  final AuthController auth;
  final FiltersController filters;
  final Json alerts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      children: [
        FoldRow(
          name: strings('legal.inbox.alerts.title'),
          about: strings.plural('notifications.unread', (alerts['unread'] as num?)?.toInt() ?? 0),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              for (final row in rowsOf(alerts['latest'])) _row(context, row),
              LeadsOn(strings('legal.inbox.alerts.all'), () async {
                await openPage<void>(context, NotificationsScreen(auth: auth, filters: filters));
                if (context.mounted) await SectionedPage.refresh(context);
              }),
            ],
          ),
        ),
      ],
    );
  }

  Widget _row(BuildContext context, Json row) {
    final follow = followNotice(context, row, auth: auth, filters: filters);

    return InkWell(
      onTap: follow == null
          ? null
          : () async {
              await openNotice(context, row, follow, auth: auth, filters: filters);
              if (context.mounted) await SectionedPage.refresh(context);
            },
      child: NoticeWords(
        row,
        takeOn: () => auth.notifications.takeOn(idOf(row['id'])),
        onTaken: (_) => SectionedPage.refresh(context),
      ),
    );
  }
}

/// Work that comes round: when each turn is, who does it, and what became of the last one.
class _Recurring extends StatelessWidget {
  const _Recurring({required this.auth, required this.entities, required this.entity});

  final AuthController auth;
  final List<Json> entities;

  /// The one entity the page is narrowed to.
  final String? entity;

  WorkRepository get _work => WorkRepository(auth.api);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayWrite = auth.user?.can('legal.manage_obligations') ?? false;

    return AsyncSection<Json>(
      key: ValueKey('recurring $entity'),
      rows: 2,
      load: () => _work.recurring(entity),
      builder: (context, answer) {
        final rows = rowsOf(answer['data']);
        final cadences = rowsOf(mapOf(answer['meta'])['cadences']);
        // Nothing set up is worth a line only to whoever could set something up.
        if (rows.isEmpty && (!mayWrite || entities.isEmpty)) return const SizedBox.shrink();

        return RowPanel(
          children: [
            FoldRow(
              name: strings('legal.inbox.recurring.title'),
              about: strings(
                rows.isEmpty ? 'legal.inbox.recurring.none' : 'legal.inbox.recurring.subtitle',
              ),
              figureText: rows.isEmpty ? null : formatsOf(context).count(rows.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (rows.isNotEmpty)
                    ShortList([
                      for (final row in rows)
                        _row(context, strings, row, cadences, mayWrite: mayWrite),
                    ]),
                  if (mayWrite && entities.isNotEmpty)
                    ActRow([
                      RecordAct(
                        strings('legal.inbox.recurring.add'),
                        () => _add(context, strings, cadences),
                      ),
                    ], done: (answer) => workDone(context, answer)),
                ],
              ),
            ),
          ],
        );
      },
    );
  }

  /// One of them: when its turn comes and who does it, the day of the next one at its end. Opened, what became of the
  /// last one, who has the turn that is open, and what can be done with it.
  Widget _row(
    BuildContext context,
    Strings strings,
    Json row,
    List<Json> cadences, {
    required bool mayWrite,
  }) {
    final formats = formatsOf(context);
    String day(Object? on) => isolated(formats.date('$on'));
    final last = mapOf(row['last']);
    final outcome = saidOf(strings, last['why'] ?? last['outcome']);
    final title = '${row['title']}';
    final isOn = row['enabled'] == true;

    return FoldRow(
      name: isolated(title),
      about: together(strings, [
        turnOf(strings, row),
        if (row['assignee'] != null)
          strings('legal.inbox.recurring.holder', {'name': named(mapOf(row['assignee'])['name'])}),
        if (entity == null && entities.length > 1) named(nameOf(strings, row['entity'])),
      ]),
      state: isOn ? null : NewsMark(strings('legal.inbox.recurring.off')),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          SmallWords([
            if (row['detail'] case final String words) isolated(words),
            if (isOn && row['next_on'] != null)
              strings('legal.inbox.recurring.next', {'date': day(row['next_on'])}),
            if (outcome != null)
              strings('legal.inbox.recurring.last', {'date': day(last['at']), 'outcome': outcome}),
            if (last['late_since'] case final String due)
              strings('legal.inbox.recurring.late', {'date': day(due)}),
          ]),
          // The turn that is open, with whoever has it now.
          if (mapOrNull(row['work']) case final open?) WorkHeld(open, auth: auth, bare: true),
          if (mayWrite)
            ActRow([
              RecordAct.asking(
                strings('legal.inbox.recurring.change'),
                () => _form(strings, cadences, idOf(mapOf(row['entity'])['id']), row),
                quiet: true,
              ),
              RecordAct.asking(
                strings('legal.inbox.recurring.remove'),
                () => FormSheet(
                  title: strings('legal.inbox.recurring.removeTitle', {'what': quoted(title)}),
                  body: strings('legal.inbox.recurring.removeBody'),
                  action: strings('legal.inbox.recurring.remove'),
                  danger: true,
                  send: (_) => _work
                      .remove(idOf(row['id']))
                      .then((_) => strings('legal.inbox.recurring.removed')),
                ),
                quiet: true,
              ),
            ], done: (answer) => workDone(context, answer)),
        ],
      ),
    );
  }

  /// Whose it is comes first, because it decides who may be given the work.
  Future<Object?> _add(BuildContext context, Strings strings, List<Json> cadences) async {
    final owner = switch (entity) {
      final id? => id,
      null when entities.length == 1 => '${entities.first['id']}',
      _ => await showChoiceSheet<String>(
        context,
        title: strings('legal.frame.entity'),
        value: null,
        choices: [
          for (final one in entities)
            ('${one['id']}', isolated(legalEntityName(strings, one)), null),
        ],
      ),
    };
    if (owner == null || !context.mounted) return null;

    return showSheet<Object>(context, _form(strings, cadences, int.parse(owner)));
  }

  Widget _form(Strings strings, List<Json> cadences, int owner, [Json? row]) =>
      LoadedSheet<List<Json>>(
        load: () => LegalChoices(auth.api).holders('general', entity: owner),
        builder: (context, people) {
          final title = '${row?['title'] ?? ''}';
          String? held(String name) => row?[name] == null ? null : '${row![name]}';
          List<FormAsk> asks(Json answers) =>
              _asks(strings, answers, cadences: cadences, people: people, changing: row != null);

          return FormSheet(
            title: row == null
                ? strings('legal.inbox.recurring.add')
                : strings('legal.inbox.recurring.changeOf', {'what': quoted(title)}),
            action: strings(row == null ? 'legal.inbox.recurring.add' : 'app.save'),
            held: {
              for (final name in ['title', 'detail', 'weekday', 'month', 'day_of_month'])
                name: held(name),
              'days_to_do_it': held('days_to_do_it'),
              'hour': held('hour') ?? '9',
              'cadence': mapOf(row?['cadence'])['code'],
              'assigned_to': switch (mapOf(row?['assignee'])['id']) {
                null => null,
                final id => '$id',
              },
              'enabled': row?['enabled'] ?? true,
            },
            // A month of the quarter is not a month of the year.
            settle: (name, answers) {
              if (name == 'cadence') answers['month'] = null;
            },
            asks: asks,
            send: (answers) async {
              await _work.keep({
                for (final ask in asks(answers)) ask.name: _sent(ask.name, answers[ask.name]),
                if (row == null)
                  'entity_id': owner
                else
                  // Not asked about here, and not lost by changing the rest.
                  'company_id': mapOf(row['company'])['id'],
              }, id: row == null ? null : idOf(row['id']));

              return strings(row == null ? 'legal.inbox.recurring.added' : 'app.saved');
            },
          );
        },
      );

  static Object? _sent(String name, Object? answer) =>
      const {'title', 'detail', 'cadence'}.contains(name) || answer is! String
      ? answer
      : int.tryParse(answer.trim()) ?? (answer.trim().isEmpty ? null : answer);

  List<FormAsk> _asks(
    Strings strings,
    Json answers, {
    required List<Json> cadences,
    required List<Json> people,
    required bool changing,
  }) {
    final locale = strings.locale.languageCode;
    final cadence = answers['cadence'];

    return [
      FormAsk.words('title', strings('legal.inbox.recurring.what'), required: true),
      FormAsk.words('detail', strings('legal.inbox.recurring.how'), lines: 3),
      FormAsk.choice(
        'assigned_to',
        strings('legal.inbox.recurring.who'),
        peopleChoices(people),
        required: true,
      ),
      FormAsk.choice('cadence', strings('legal.inbox.recurring.cadence'), [
        for (final one in cadences) ('${one['code']}', saidOf(strings, one) ?? '', null),
      ], required: true),
      if (cadence == 'weekly')
        FormAsk.choice('weekday', strings('legal.inbox.recurring.weekday'), [
          for (var day = 0; day < 7; day++) ('$day', turnDay(day, locale), null),
        ], required: true),
      if (cadence == 'quarterly')
        FormAsk.choice('month', strings('legal.inbox.recurring.quarterMonth'), [
          for (var month = 1; month <= 3; month++)
            ('$month', strings('legal.inbox.recurring.quarterMonths.$month'), null),
        ], required: true),
      if (cadence == 'annual')
        FormAsk.choice('month', strings('legal.inbox.recurring.month'), [
          for (var month = 1; month <= 12; month++)
            ('$month', inTheYear(month, null, locale), null),
        ], required: true),
      if (byTheMonth.contains(cadence))
        FormAsk.words(
          'day_of_month',
          strings('legal.inbox.recurring.day'),
          hint: strings('legal.inbox.recurring.dayHint'),
          required: true,
          number: true,
        ),
      FormAsk.choice(
        'hour',
        strings('legal.inbox.recurring.hour'),
        [for (var hour = 0; hour < 24; hour++) ('$hour', clockTime(hour), null)],
        hint: strings('legal.inbox.recurring.hourHint'),
        required: true,
      ),
      FormAsk.words(
        'days_to_do_it',
        strings('legal.inbox.recurring.days'),
        hint: strings('legal.inbox.recurring.daysHint'),
        number: true,
      ),
      if (changing) FormAsk.yes('enabled', strings('legal.inbox.recurring.on')),
    ];
  }
}
