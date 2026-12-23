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
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../notice_pieces.dart';
import '../notifications_screen.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'finish_work.dart';
import 'hand_over.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';
import 'searched_list.dart';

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
        ExplainNotes([
          strings('legal.inbox.howDates'),
          strings('legal.inbox.howLate'),
          strings('legal.inbox.howStatus'),
        ], title: strings('legal.inbox.howItWorks')),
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final counts = mapOf(_meta['counts']);
    int count(String name) => (counts[name] as num?)?.toInt() ?? 0;
    final away = (_meta['elsewhere'] as num?)?.toInt() ?? 0;
    final elsewhere = away > 0 ? strings.plural('legal.inbox.elsewhere', away) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (count('total') == 0)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: strings(elsewhere == null ? 'legal.inbox.none' : 'legal.inbox.noneHere'),
              body:
                  elsewhere ??
                  strings(widget.view.isEmpty ? 'legal.inbox.noneBody' : 'legal.view.nothing'),
            ),
          )
        else ...[
          LeadFigure(
            label: strings('legal.inbox.waiting'),
            metric: counted(counts['total']),
            kind: MetricKind.count,
            scope: [
              for (final line in [
                for (final due in dueStates)
                  if (count(due) > 0) strings.plural('legal.inbox.count.$due', count(due)),
                ?elsewhere,
              ])
                ProseText(line, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
          NarrowedBy(
            said: _said(strings),
            onMore: () => _more(strings),
            onDrop: (name) => _narrow({..._filters, name: ''}),
          ),
          if (_filters.isEmpty)
            _list(context, strings, widget.answer)
          else
            AsyncSection<Json>(
              key: ValueKey('$_filters'),
              rows: 4,
              load: () => _work.inbox({...widget.view, ..._filters}),
              builder: (context, answer) => _list(context, strings, answer),
            ),
        ],
        if (rowsOf(mapOf(_meta['alerts'])['latest']).isNotEmpty)
          _Alerts(auth: widget.auth, filters: widget.filters, alerts: mapOf(_meta['alerts'])),
        _Recurring(auth: widget.auth, entities: widget.entities, entity: _filters['entity']),
      ],
    );
  }

  Widget _list(BuildContext context, Strings strings, Json answer) {
    final items = rowsOf(answer['data']);
    final total = (mapOf(mapOf(answer['meta'])['counts'])['total'] as num?)?.toInt() ?? 0;
    final small = Theme.of(context).textTheme.bodySmall;
    // One entity needs no name beside every line of it.
    final whose = _filters['entity'] == null && widget.entities.length > 1;

    Future<void> Function()? leads(Object? address) =>
        legalLink(context, address as String?, auth: widget.auth, filters: widget.filters);
    _Item row(Json item) => _Item(
      item,
      auth: widget.auth,
      whose: whose,
      work: _work,
      desk: switch (mapOrNull(item['entity'])) {
        null => null,
        final entity => Desk(auth: widget.auth, filters: widget.filters, entity: entity),
      },
      open: leads(item['link']),
      record: leads(item['record']),
      link: leads,
    );

    final followed = _following
        ? items.where((one) => one['key'] == 'task:${widget.task}').firstOrNull
        : null;
    if (followed != null) {
      return FoundList(
        title: strings('legal.inbox.followed'),
        all: strings('legal.inbox.showAll'),
        onAll: () => setState(() => _following = false),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [const Divider(), row(followed)],
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        // Followed to nowhere, it must not be looked for in silence.
        if (_following)
          ProseText(strings('legal.inbox.notHere'), style: Theme.of(context).textTheme.bodyMedium),
        if (items.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 20),
            child: StateBlock(state: LoadState.empty, title: strings('legal.inbox.noneMatch')),
          ),
        for (final group in byDue(items))
          Panel(
            title: saidOf(strings, group.words) ?? '',
            rows: [for (final item in group.items) row(item)],
          ),
        if (items.length == (_meta['limit'] as num?)?.toInt())
          ProseText(
            strings('legal.inbox.firstOnly', {
              'shown': formatsOf(context).count(items.length),
              'total': formatsOf(context).count(total),
            }),
            style: small,
          ),
      ],
    );
  }
}

/// One thing that waits: what it is, whose, by when, and how far along they say it is.
class _Item extends StatelessWidget {
  const _Item(
    this.item, {
    required this.auth,
    required this.whose,
    required this.work,
    required this.desk,
    required this.open,
    required this.record,
    required this.link,
  });

  final Json item;
  final AuthController auth;

  /// More than one legal entity is in reach, so each line says whose it is.
  final bool whose;
  final WorkRepository work;

  /// Whose papers can show that it was done. Null for work of no legal entity.
  final Desk? desk;
  final VoidCallback? open;

  /// What a decision is about, on its own page. The row itself opens the request, where it is
  /// decided.
  final Future<void> Function()? record;

  /// Opens any other address it names.
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;
    final formats = formatsOf(context);
    final withheld = item['is_title_withheld'] == true;
    final title = saidOf(strings, item['title']) ?? '';
    final duty = saidOf(strings, item['about']);
    final since = item['since'] == null ? null : isolated(formats.date('${item['since']}'));
    final on = item['on'];
    final law = item['statutory_due_on'];
    final state = mapOf(item['state']);
    final acts = [
      for (final (index, step) in stepsFor(item).indexed)
        _act(strings, step, title, quiet: index > 0),
      if (record case final open?)
        RecordAct(
          strings('legal.approval.openRecord'),
          () => open().then((_) => true),
          quiet: true,
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        PanelRow(
          onTap: open,
          children: [
            Text(
              withheld ? strings('legal.calendar.withheld') : isolated(title),
              style: withheld ? theme.textTheme.bodyMedium : theme.textTheme.titleMedium,
            ),
            ProseText(
              together(strings, [
                saidOf(strings, item['what'] ?? item['kind']),
                if (duty != null) strings('legal.inbox.forDuty', {'duty': named(duty)}),
                if (item['period_key'] != null) periodName(strings, item['period_key']),
                if (whose && item['entity'] != null) named(nameOf(strings, item['entity'])),
              ]),
              style: small,
            ),
            if (on is String || state['code'] != 'waiting')
              Wrap(
                spacing: 10,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  if (on is String) ...[
                    SaidText((
                      text: howFar(strings, idOf(item['days_left'] ?? 0)),
                      tone: mapOf(item['due'])['code'] == 'overdue' ? Urgency.danger : null,
                    )),
                    Text(isolated(formats.date(on)), style: small),
                  ],
                  if (state['code'] != 'waiting')
                    StatusChip(
                      saidOf(strings, state) ?? '',
                      tone: switch (state['code']) {
                        'in_progress' => colors.info,
                        'blocked' => colors.warning,
                        _ => null,
                      },
                    ),
                ],
              ),
            // The law's day, where the work was given for an earlier one.
            if (law is String && law != on)
              ProseText(
                strings('legal.inbox.lawSays', {'date': isolated(formats.date(law))}),
                style: small,
              ),
            if (item['detail'] case final String words)
              Text(isolated(words), style: theme.textTheme.bodyMedium),
            if (item['blocked_reason'] case final String reason)
              ProseText(
                strings('legal.inbox.stopped', {'reason': quoted(reason)}),
                style: theme.textTheme.bodyMedium,
              ),
            if (item['from_the_officer'] != null)
              OfficerMark(item['from_the_officer'], link: link)
            else if (item['from'] != null)
              ProseText(
                strings('legal.inbox.from', {
                  'name': named(mapOf(item['from'])['name']),
                  'date': since ?? '',
                }),
                style: small,
              )
            else if (since != null)
              ProseText(strings('legal.inbox.since', {'date': since}), style: small),
            if (noDeadlineOf(strings, item) case final why?) Text(why, style: small),
          ],
        ),
        if (acts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: ActRow(acts, done: (answer) => _done(context, answer)),
          ),
      ],
    );
  }

  /// Starting is said at once. Stopping needs a reason, and finishing takes it off the list, so
  /// both are asked about first.
  RecordAct _act(Strings strings, String step, String title, {required bool quiet}) {
    final label = strings('legal.inbox.step.$step');
    final id = idOf(item['id']);

    if (step == 'handOn') {
      // Everything on this page is the reader's own.
      return RecordAct.asking(
        label,
        () => handOverSheet(
          strings,
          auth,
          task: id,
          kind: mapOf(item['what'])['code'],
          title: title.isEmpty ? null : title,
          holder: auth.user?.id,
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
          body: strings('legal.inbox.stopBody'),
          action: label,
          asks: (_) => [
            FormAsk.words('reason', strings('legal.inbox.reason'), required: true, lines: 3),
          ],
          send: (answers) => work.say(id, state, reason: '${answers['reason']}').then((_) => true),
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
          desk: desk,
          send: (told) => work.finish(id, told).then((_) => strings('legal.inbox.isDone')),
        ),
        quiet: quiet,
      ),
      _ => RecordAct(label, () => work.say(id, state).then((_) => true), quiet: quiet),
    };
  }
}

/// Says what was done where the act has words for it, and reads the page again.
Future<void> _done(BuildContext context, Object answer) {
  if (answer is String) sayDone(context, answer);

  return SectionedPage.refresh(context);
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

    return Panel(
      title: strings('legal.inbox.alerts.title'),
      note: strings.plural('notifications.unread', (alerts['unread'] as num?)?.toInt() ?? 0),
      rows: [for (final row in rowsOf(alerts['latest'])) _row(context, row)],
      foot: ActRow([
        RecordAct(
          strings('legal.inbox.alerts.all'),
          () => openPage<void>(
            context,
            NotificationsScreen(auth: auth, filters: filters),
          ).then((_) => true),
          quiet: true,
        ),
      ], done: (answer) => _done(context, answer)),
    );
  }

  Widget _row(BuildContext context, Json row) {
    final follow = followNotice(context, row, auth: auth, filters: filters);

    return PanelRow(
      onTap: follow == null
          ? null
          : () async {
              await openNotice(context, row, follow, auth: auth, filters: filters);
              if (context.mounted) await SectionedPage.refresh(context);
            },
      children: [
        NoticeWords(
          row,
          takeOn: () => auth.notifications.takeOn(idOf(row['id'])),
          onTaken: (_) => SectionedPage.refresh(context),
        ),
      ],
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

        return Panel(
          title: strings('legal.inbox.recurring.title'),
          note: strings(
            rows.isEmpty ? 'legal.inbox.recurring.none' : 'legal.inbox.recurring.subtitle',
          ),
          rows: [for (final row in rows) _row(context, strings, row, cadences, mayWrite: mayWrite)],
          foot: !mayWrite || entities.isEmpty
              ? null
              : ActRow([
                  RecordAct(
                    strings('legal.inbox.recurring.add'),
                    () => _add(context, strings, cadences),
                  ),
                ], done: (answer) => _done(context, answer)),
        );
      },
    );
  }

  Widget _row(
    BuildContext context,
    Strings strings,
    Json row,
    List<Json> cadences, {
    required bool mayWrite,
  }) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final formats = formatsOf(context);
    final last = mapOf(row['last']);
    final outcome = saidOf(strings, last['why'] ?? last['outcome']);
    final title = '${row['title']}';

    return PanelRow(
      children: [
        Text(isolated(title), style: theme.textTheme.titleMedium),
        ProseText(
          together(strings, [
            turnOf(strings, row),
            if (row['assignee'] != null)
              strings('legal.inbox.recurring.holder', {
                'name': named(mapOf(row['assignee'])['name']),
              }),
            if (entity == null && entities.length > 1) named(nameOf(strings, row['entity'])),
          ]),
          style: theme.textTheme.bodyMedium,
        ),
        if (row['detail'] case final String words) Text(isolated(words), style: small),
        if (row['enabled'] != true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(strings('legal.inbox.recurring.off')),
          )
        else if (row['next_on'] != null)
          ProseText(
            strings('legal.inbox.recurring.next', {
              'date': isolated(formats.date('${row['next_on']}')),
            }),
            style: small,
          ),
        if (outcome != null)
          ProseText(
            strings('legal.inbox.recurring.last', {
              'date': isolated(formats.date('${last['at']}')),
              'outcome': outcome,
            }),
            style: small,
          ),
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
          ], done: (answer) => _done(context, answer)),
      ],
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
