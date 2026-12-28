/// One company's duties: whether each applies, what its rule was told, the version that answered and
/// the text behind it. A duty opens on its own page, with its evidence.
///
/// A place and an activity narrow every count. An answer and a subject only narrow the list, so that
/// what nobody can decide stays in sight.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/what_applies.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'add_duty.dart';
import 'compliance_pieces.dart' show StateChip;
import 'discovery_screen.dart' show answerFigures, howApplied;
import 'duty_pieces.dart';
import 'duty_screen.dart';
import 'law_pieces.dart' show intoRule;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';

class WhatAppliesScreen extends StatefulWidget {
  const WhatAppliesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.only = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// The part of the list a link was about.
  final Map<String, String> only;

  @override
  State<WhatAppliesScreen> createState() => _WhatAppliesScreenState();
}

class _WhatAppliesScreenState extends State<WhatAppliesScreen> {
  final _company = GlobalKey<_CompanyState>();

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.discovery,
    page: 'legal.discovery.duties',
    title: Strings.of(context)('legal.applies.oneTitle'),
    auth: widget.auth,
    filters: widget.filters,
    entity: true,
    follows: const {ViewPart.place, ViewPart.activity},
    floatingAction: addDutyButton(context, widget.auth, () => _company.currentState?.add),
    regions: (context, subject) => [
      AsyncSection<Json>(
        rows: 5,
        panel: true,
        load: () => DutiesRepository(widget.auth.api).whatAppliesTo(subject.entityId, subject.view),
        builder: (context, answer) => _Company(
          key: _company,
          desk: Desk(auth: widget.auth, filters: widget.filters, entity: subject.entity),
          view: subject.view,
          first: answer,
          only: widget.only,
        ),
      ),
    ],
  );
}

class _Company extends StatefulWidget {
  const _Company({
    super.key,
    required this.desk,
    required this.view,
    required this.first,
    required this.only,
  });

  final Desk desk;
  final Map<String, String> view;

  /// All of it, with no duty left out. What is true of the company stays on screen while the list
  /// under it is narrowed.
  final Json first;
  final Map<String, String> only;

  @override
  State<_Company> createState() => _CompanyState();
}

class _CompanyState extends State<_Company> {
  final _list = GlobalKey();
  late Map<String, String> _filters = widget.only;

  /// Its duties as a list is read, made once: a list handed a new first page starts over from it.
  late Json _all = _rowsIn(widget.first);

  Desk get _desk => widget.desk;
  Json get _data => mapOf(widget.first['data']);

  @override
  void didUpdateWidget(_Company old) {
    super.didUpdateWidget(old);
    if (!identical(old.first, widget.first)) _all = _rowsIn(widget.first);
  }

  Future<void> add() => addDuty(context, _desk);

  Future<Json> _ask(int page) async => _rowsIn(
    await DutiesRepository(_desk.auth.api)
        .whatAppliesTo(_desk.entityId, {...widget.view, ..._filters}, page: page),
  );

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<void> _more(Strings strings) async {
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice('answer', strings('legal.duty.applies'), [
            for (final answer in const ['yes', ...otherAnswers])
              (answer, strings('legal.duty.applicability.$answer'), null),
          ]),
          FormAsk.choice('topic', strings('legal.duty.subject'), [
            for (final topic in rowsOf(_data['topics']))
              ('${topic['key']}', strings('legal.topic.${topic['key']}'), null),
          ]),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
    }
  }

  Future<void> _open(int id) async {
    await openPage<void>(context, DutyScreen(desk: _desk, id: id));
    if (mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final counts = mapOf(_data['counts']);
    final unspoken = mapOf(_data['unspoken']);
    int of(String key) => (counts[key] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (of('in_all') == 0)
          Padding(padding: const EdgeInsets.symmetric(vertical: 28), child: _nothing(strings))
        else ...[
          LeadFigure(
            label: strings('legal.applies.counts.yes'),
            metric: counted(counts['yes']),
            kind: MetricKind.count,
            scope: [
              for (final line in [
                strings.plural('legal.applies.ofAll', of('in_all')),
                strings('legal.applies.goneThroughOn', {
                  'when': goneThrough(strings, mapOrNull(_data['pass'])),
                }),
                strings('legal.duty.judgedOn', {
                  'date': named(formatsOf(context).date('${_data['today']}')),
                }),
              ])
                ProseText(line, style: small),
            ],
          ),
          FigureStrip(
            figures: answerFigures(
              strings,
              counts,
              onTap: (answer) => answer == 'by_a_person' || of(answer) == 0
                  ? null
                  : () {
                      _narrow({'answer': answer});
                      bringIntoView(_list);
                    },
            ),
          ),
          NarrowedBy(
            said: {
              if (_filters['answer'] case final answer?)
                'answer': strings('legal.duty.applicability.$answer'),
              if (_filters['topic'] case final topic?) 'topic': strings('legal.topic.$topic'),
            },
            onMore: () => _more(strings),
            onDrop: (name) => _narrow({..._filters, name: ''}),
          ),
          FoundList(
            key: _list,
            title: strings('legal.duty.list'),
            all: strings('legal.applies.anyAnswer'),
            onAll: _filters.isEmpty ? null : () => _narrow(const {}),
            child: AsyncSection<Json>(
              key: ValueKey('$_filters'),
              initial: _filters.isEmpty ? _all : null,
              load: () => _ask(1),
              builder: (context, answer) => PagedRows(
                first: answer,
                page: _ask,
                row: (duty) => _DutyRow(duty, desk: _desk, onTap: () => _open(idOf(duty['id']))),
                empty: StateBlock(state: LoadState.empty, body: strings('legal.duty.noneMatch')),
              ),
            ),
          ),
        ],
        if (rowsOf(_data['not_worked_out']) case final stopped when stopped.isNotEmpty)
          Panel(
            title: strings('legal.applies.notWorkedOut'),
            note: strings('legal.applies.notWorkedOutBody'),
            rows: [
              for (final one in stopped)
                PanelRow(
                  children: [
                    ProseText(
                      saidOf(strings, one) ?? '',
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                  ],
                ),
            ],
          ),
        if (rowsOf(unspoken['places']) case final places when places.isNotEmpty)
          UncoveredSubjects(places, note: saidOf(strings, unspoken['note'])),
        howApplied(strings),
      ],
    );
  }

  /// The duties stand inside the answer about the company, and a list is read from the top of one.
  static Json _rowsIn(Json answer) => {
    'data': mapOf(answer['data'])['rows'],
    'meta': answer['meta'],
  };

  /// Why there is nothing: it is only planned, nothing in this place, nobody has looked, or no rule
  /// here asks anything of it.
  Widget _nothing(Strings strings) {
    StateBlock said(LoadState state, String title) => StateBlock(
      state: state,
      title: strings('legal.applies.$title'),
      body: strings('legal.applies.${title}Body'),
    );

    if (mapOf(_data['company'])['is_planned'] == true) return said(LoadState.empty, 'planned');
    if (widget.view.isNotEmpty) {
      return StateBlock(state: LoadState.empty, body: strings('legal.view.nothing'));
    }

    return said(
      LoadState.unknown,
      isGoneThrough(mapOrNull(_data['pass'])) ? 'noneFound' : 'notGone',
    );
  }
}

/// One duty with its reason: whether it applies and why, what its rule still needs to be told, and
/// behind a line of its own what the rule was told, its version and the texts it rests on.
class _DutyRow extends StatelessWidget {
  const _DutyRow(this.duty, {required this.desk, required this.onTap});

  final Json duty;
  final Desk desk;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final rules = rowsOf(duty['rules']);
    final due = duty['due_on'];

    return PanelRow(
      onTap: onTap,
      children: [
        Text(isolated(saidOf(strings, duty['title']) ?? ''), style: theme.textTheme.titleMedium),
        ProseText(
          placeAndPeriod(strings, nameOf(strings, duty['place']), duty['period_key']),
          style: small,
        ),
        ProseText(
          due is String
              ? strings('legal.applies.dueOn', {'date': named(formatsOf(context).date(due))})
              : strings('legal.duty.noDate'),
          style: small,
        ),
        if (cameBy(strings, duty) case final who?) ProseText(who, style: small),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StateChip(
            strings('legal.duty.applicability.${duty['answer']}'),
            answerSignal(duty['answer']),
          ),
        ),
        if (saidOf(strings, duty['because']) case final why?)
          ProseText(why, style: theme.textTheme.bodyMedium),
        for (final piece in rowsOf(duty['missing'])) _missing(context, strings, piece),
        if (rules.isEmpty)
          _unruled(context, strings)
        else
          FoldedPart(
            title: strings('legal.duty.howAnswered'),
            inset: 0,
            children: [
              for (final fact in factsTold(duty)) _fact(context, strings, fact),
              for (final rule in rules) _rule(context, strings, rule, alone: rules.length == 1),
            ],
          ),
      ],
    );
  }

  Widget _fact(BuildContext context, Strings strings, Json fact) {
    final theme = Theme.of(context).textTheme;

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ProseText(saidOf(strings, fact['text']) ?? '', style: theme.labelLarge),
          if (saidOf(strings, fact['because']) case final why?)
            ProseText(why, style: theme.bodySmall),
        ],
      ),
    );
  }

  /// What was not known, why it is missing, and the way to where it is recorded.
  Widget _missing(BuildContext context, Strings strings, Json piece) {
    final theme = Theme.of(context).textTheme;
    final path = mapOf(piece['remediation'])['path'];
    final open = path is String ? linkerOf(context, desk)(path) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(isolated(pieceName(strings, piece)), style: theme.labelLarge),
        if (saidOf(strings, piece['why']) case final why?) ProseText(why, style: theme.bodySmall),
        if (open != null)
          LinkText(
            '$path'.startsWith('/legal/entities')
                ? strings('legal.applies.recordIt')
                : wayOut(strings, '$path'),
            onTap: open,
          ),
      ],
    );
  }

  /// One a person added, or one read off a paper: what it came from, or that no rule describes it.
  Widget _unruled(BuildContext context, Strings strings) {
    final from = mapOf(duty['came_from']);
    final open = switch (from['link']) {
      final String link => linkerOf(context, desk)(link),
      _ => null,
    };

    return switch (saidOf(strings, from)) {
      final said? when open != null => LinkText(said, onTap: open),
      final said => ProseText(
        said ?? strings('legal.applies.noRuleNamesIt'),
        style: Theme.of(context).textTheme.bodySmall,
      ),
    };
  }

  /// A duty goes by its rule's name, so the name is said again only where there is another one.
  Widget _rule(BuildContext context, Strings strings, Json rule, {required bool alone}) {
    final small = Theme.of(context).textTheme.bodySmall;
    final version = mapOf(rule['version']);
    final label = named(version['version_label']);
    final called = saidOf(strings, rule['title']);
    final isNamed = !alone || called != saidOf(strings, duty['title']);
    final since = switch (version['effective_from']) {
      final String from => strings('legal.applies.versionSince', {
        'version': label,
        'date': named(formatsOf(context).date(from)),
      }),
      _ => strings('legal.duty.version', {'version': label}),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isNamed && called != null)
          Text(isolated(called), style: Theme.of(context).textTheme.labelLarge),
        if (!alone)
          if (saidOf(strings, rule['because']) case final why?) ProseText(why, style: small),
        LinkText(since, onTap: intoRule(context, desk, version['id'])),
        for (final text in rowsOf(rule['texts']))
          switch ((
            linkerOf(context, desk)('${text['to']}'),
            together(strings, [
              if (nameOf(strings, text) case final name?) named(name),
              if (text['article'] != null) named(text['article']),
            ]),
          )) {
            (final open?, final words) => LinkText(words, onTap: open),
            (_, final words) => ProseText(words, style: small),
          },
      ],
    );
  }
}
