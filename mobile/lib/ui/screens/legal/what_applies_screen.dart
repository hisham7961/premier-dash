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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'add_duty.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'compliance_pieces.dart' show newsOfSignal;
import 'discovery_screen.dart' show answerBand, howApplied;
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

  int _of(String key) => (mapOf(_data['counts'])[key] as num?)?.toInt() ?? 0;

  /// The list of one answer alone, brought into sight.
  void _show(String answer) {
    _narrow({'answer': answer});
    bringIntoView(_list);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final unspoken = mapOf(_data['unspoken']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_of('in_all') == 0)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.six),
            child: _nothing(strings),
          )
        else ...[
          ...gripped(
            context,
            above: (grip) => _lead(context, grip),
            below: _of('unknown') > 0 ? (grip) => _lacking(context, grip) : null,
          ),
          KeyedSubtree(
            key: _list,
            child: AsyncSection<Json>(
              key: ValueKey('$_filters'),
              initial: _filters.isEmpty ? _all : null,
              load: () => _ask(1),
              builder: (context, answer) => PagedRows(
                first: answer,
                page: _ask,
                line: (rows) => _line(
                  strings,
                  shown: rows.length,
                  total: (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? rows.length,
                ),
                row: (duty) => Padding(
                  padding: const EdgeInsets.symmetric(horizontal: Space.four),
                  child: _DutyRow(duty, desk: _desk, onTap: () => _open(idOf(duty['id']))),
                ),
                empty: StateBlock(state: LoadState.empty, body: strings('legal.duty.noneMatch')),
              ),
            ),
          ),
        ],
        if (rowsOf(_data['not_worked_out']) case final stopped when stopped.isNotEmpty)
          StateLine([
            Caution(
              title: strings('legal.applies.notWorkedOut'),
              points: [
                strings('legal.applies.notWorkedOutBody'),
                for (final one in stopped) saidOf(strings, one) ?? '',
              ],
              news: News.watch,
            ),
          ]),
        if (rowsOf(unspoken['places']) case final places when places.isNotEmpty)
          UncoveredSubjects(places, note: saidOf(strings, unspoken['note'])),
        howApplied(strings),
      ],
    );
  }

  /// How many duties apply, over the band of every answer. An answer that is not said beside it is a press that shows its
  /// duties.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Tile(
      title: strings('legal.applies.counts.yes'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(counted(_of('yes')), kind: MetricKind.count, size: FigureSize.lead),
            ProseText(
              strings.plural('legal.applies.ofAll', _of('in_all')),
              style: context.type.bodySmall,
            ),
            answerBand(strings, mapOf(_data['counts'])),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (name, hue) in <(String, HueStep Function(Spectrum))>[
                  ('exempt', (hues) => hues.teal),
                  ('no', (hues) => hues.mute),
                ])
                  if (_of(name) > 0)
                    EntryRow(
                      lead: HueMark(hue),
                      name: strings('legal.applies.columns.$name'),
                      figureText: formats.count(_of(name)),
                      goesOn: true,
                      onTap: () => _show(name),
                    ),
                if (_of('by_a_person') > 0)
                  EntryRow(
                    lead: HueMark((hues) => hues.mute),
                    name: strings('legal.applies.counts.by_a_person'),
                    figureText: formats.count(_of('by_a_person')),
                  ),
              ],
            ),
            AboveGrip(
              grip,
              child: SmallWords([
                strings('legal.applies.goneThroughOn', {
                  'when': goneThrough(strings, mapOrNull(_data['pass'])),
                }),
                strings('legal.duty.judgedOn', {'date': named(formats.date('${_data['today']}'))}),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// What nobody can say yet: each thing the rules do not know once, however many duties wait for it, with the way to
  /// where it is recorded.
  Widget _lacking(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final waiting = <String, (Json, int)>{};
    final read = [
      for (final duty in rowsOf(_all['data']))
        if (duty['answer'] == 'unknown') duty,
    ];
    // The page holds the first of a long list: how many wait for each thing is known only where it holds all of them.
    final isAll = read.length >= _of('unknown');
    for (final duty in read) {
      for (final piece in rowsOf(duty['missing'])) {
        final name = pieceName(strings, piece);
        waiting[name] = (waiting[name]?.$1 ?? piece, (waiting[name]?.$2 ?? 0) + 1);
      }
    }
    final pieces = [...waiting.entries]..sort((a, b) => b.value.$2 - a.value.$2);

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(strings('legal.applies.counts.unknown')),
              ),
            ),
            Figure(counted(_of('unknown')), kind: MetricKind.count, size: FigureSize.high),
            ShortList([
              for (final MapEntry(key: name, value: (piece, count)) in pieces)
                _piece(context, strings, name, piece, isAll ? count : 1),
            ], first: 3),
            if (!isAll && pieces.isNotEmpty)
              SmallWords([
                strings('legal.inbox.firstOnly', {
                  'shown': formatsOf(context).count(read.length),
                  'total': formatsOf(context).count(_of('unknown')),
                }),
              ]),
            LeadsOn.more(strings('legal.applies.showUnknown'), () => _show('unknown')),
          ],
        ),
      ),
    );
  }

  Widget _piece(BuildContext context, Strings strings, String name, Json piece, int count) {
    final path = mapOf(piece['remediation'])['path'];
    final open = path is String ? linkerOf(context, _desk)(path) : null;

    return EntryRow(
      name: isolated(name),
      about: open == null
          ? null
          : '$path'.startsWith('/legal/entities')
          ? strings('legal.applies.recordIt')
          : wayOut(strings, '$path'),
      figureText: count > 1 ? formatsOf(context).count(count) : null,
      goesOn: open != null,
      onTap: open,
    );
  }

  /// What the rows are, and what they are narrowed by, each with the way out of it.
  Widget _line(Strings strings, {required int shown, required int total}) => RegisterLine(
    shown: shown,
    total: total,
    counts: '${strings('legal.duty.list')}: ${formatsOf(context).count(total)}',
    picks: [
      ScopePick(
        label: strings('filters.title'),
        value: strings('filters.title'),
        sign: Signs.tune,
        onTap: () => _more(strings),
      ),
      for (final (name, words) in [
        if (_filters['answer'] case final answer?)
          ('answer', strings('legal.duty.applicability.$answer')),
        if (_filters['topic'] case final topic?) ('topic', strings('legal.topic.$topic')),
      ])
        ScopePick(
          label: strings('filters.title'),
          value: words,
          onTap: () => _more(strings),
          onClear: () => _narrow({..._filters, name: ''}),
        ),
      if (_filters.isNotEmpty)
        WordLink(strings('legal.applies.anyAnswer'), onPressed: () => _narrow(const {})),
    ],
  );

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

/// One duty and its day. It opens on why it applies or not, what its rule still needs to be told, what the rule was told,
/// its version and the texts it rests on, and leads from there to the duty itself. That it applies is the usual answer.
class _DutyRow extends StatelessWidget {
  const _DutyRow(this.duty, {required this.desk, required this.onTap});

  final Json duty;
  final Desk desk;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final rules = rowsOf(duty['rules']);
    final due = duty['due_on'];
    final why = saidOf(strings, duty['because']);
    final applies = duty['answer'] == 'yes';

    return FoldRow(
      name: isolated(saidOf(strings, duty['title']) ?? ''),
      about: together(strings, [
        placeAndPeriod(strings, nameOf(strings, duty['place']), duty['period_key']),
        if (due is! String) amidLine(strings('legal.duty.noDate')),
      ]),
      figureText: due is String ? isolated(formatsOf(context).date(due)) : null,
      state: applies
          ? null
          : NewsMark(
              strings('legal.duty.applicability.${duty['answer']}'),
              news: newsOfSignal(answerSignal(duty['answer'])),
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (why != null) ProseText(why, style: context.type.bodyMedium),
          SmallWords([cameBy(strings, duty)]),
          for (final piece in rowsOf(duty['missing'])) _missing(context, strings, piece),
          if (rules.isEmpty)
            _unruled(context, strings)
          else ...[
            Text(strings('legal.duty.howAnswered'), style: small),
            for (final fact in factsTold(duty)) _fact(context, strings, fact),
            for (final rule in rules) _rule(context, strings, rule, alone: rules.length == 1),
          ],
          LeadsOn(strings('legal.applies.toDuty'), onTap),
        ],
      ),
    );
  }

  Widget _fact(BuildContext context, Strings strings, Json fact) {
    final theme = Theme.of(context).textTheme;

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.two),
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
