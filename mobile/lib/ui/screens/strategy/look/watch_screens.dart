/// The lists of what is followed, one list, one thing on it, and how far all of it is really seen.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/look_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../know/know_parts.dart' show FactsCard;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/the_rest.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'look_words.dart';
import 'watch_forms.dart';

/// The lists somebody made, the one the center fills with its suggestions, and what changed lately on any
/// of them.
class WatchlistsScreen extends StatefulWidget {
  const WatchlistsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<WatchlistsScreen> createState() => _WatchlistsScreenState();
}

class _WatchlistsScreenState extends State<WatchlistsScreen> with NamedByItsList {
  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.watchlists',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = LookWords(context);
      final repository = LookRepository(subject.desk);
      final toCoverage = centerTap(
        context,
        '/strategy/coverage',
        auth: widget.auth,
        filters: widget.filters,
      );

      return [
        ProseText(words('watch.subtitle')),
        AsyncSection<Json>(
          load: () => naming(subject.desk, repository.watchlists(), 'lists'),
          rows: 5,
          panel: true,
          builder: (context, answer) => _lists(context, subject, repository, answer),
        ),
        _changes(words, subject, repository),
        if (toCoverage != null) LinkLine(words('pages.coverage'), toCoverage),
      ];
    },
  );

  Widget _lists(
    BuildContext context,
    StrategySubject subject,
    LookRepository repository,
    Json answer,
  ) {
    final words = LookWords(context);
    final meta = mapOf(answer['meta']);
    final lists = rowsOf(answer['data']);
    List<Widget> rows({required bool ofTheCenter}) => [
      for (final one in lists)
        if ((one['is_the_centers'] == true) == ofTheCenter) _list(context, words, meta, one),
    ];
    final suggested = rows(ofTheCenter: true);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: words('watch.lists'),
          empty: words('watch.noLists'),
          rows: rows(ofTheCenter: false),
          foot: [
            if (widget.auth.user?.can(mayWatch) ?? false)
              ActBar(
                firm: false,
                first: WatchForms(words, subject.desk, meta).ofList(
                  words('watch.newList'),
                  title: words('watch.newList'),
                  action: words('watch.makeList'),
                  done: words('watch.madeList'),
                  send: repository.makeList,
                ),
              ),
          ],
        ),
        if (suggested.isNotEmpty)
          RowsCard(
            title: words('watch.suggested'),
            note: words('watch.suggestedSubtitle'),
            rows: suggested,
          ),
      ],
    );
  }

  RowTile _list(BuildContext context, LookWords words, Json meta, Json one) {
    final stands = mapOf(one['stands']);
    final hasItems = (shareOf(one['items']) ?? 0) > 0;

    return RowTile(
      title: words.name(one),
      chips: stateChips(context, 'list', one['state']),
      onTap: centerTap(
        context,
        '/strategy/watchlists/${one['id']}',
        auth: widget.auth,
        filters: widget.filters,
      ),
      lines: [
        words.line([
          words.about(one),
          words.counted('watch.items', one['items']),
          if (mapOrNull(one['owner']) case final owner?)
            words('watch.ownedBy', {'name': words.name(owner)}),
        ]),
        words.formats.list([
          // In the order the server names the states in.
          for (final state in rowsOf(meta['stands']))
            if ((shareOf(stands[state['code']]) ?? 0) > 0)
              words('run.each', {
                'what': words.said(state) ?? '',
                'n': words.count(stands[state['code']]),
              }),
        ]),
        if (hasItems)
          words.line([
            words.pages(one),
            if (words.moment(one['changed_at']) case final moment?)
              words('watch.lastChange', {'when': moment}),
          ]),
        if (one['paused_because'] != null) _pausedBecause(words, one),
      ],
    );
  }

  Widget _changes(LookWords words, StrategySubject subject, LookRepository repository) {
    final named = namesOf(subject.desk);

    return CenterList(
      title: words('watch.changes'),
      ask: (filters, page) => naming(subject.desk, repository.changes(filters, page)),
      start: widget.at,
      opening: Opening('days', all: '365', said: words('watch.days', {'n': words.count(30)})),
      filters: [
        FormAsk.choice('days', words('watch.period'), [
          for (final n in const [7, 90, 365])
            ('$n', words('watch.days', {'n': words.count(n)}), null),
        ], hint: words('watch.days', {'n': words.count(30)})),
        FormAsk.choice(
          'weight',
          words('watch.weight'),
          choicesOrHeld(words.strings, named['weights'], widget.at['weight']),
        ),
        FormAsk.choice(
          'watched',
          words('kind'),
          choicesOrHeld(
            words.strings,
            namesOf(subject.desk, 'lists')['kinds'],
            widget.at['watched'],
          ),
        ),
      ],
      row: (change) =>
          ChangeTile(change, repository: repository, auth: widget.auth, filters: widget.filters),
      none: (_, {required isNarrowed}) => words(
        namesOf(subject.desk, 'lists')['rows'] == 0 ? 'watch.nothingFollowed' : 'watch.noChanges',
      ),
      notes: (_) => [words('watch.changesSubtitle')],
    );
  }
}

String _pausedBecause(LookWords words, Json one) =>
    words('watch.pausedBecause', {'because': isolated('${one['paused_because']}')});

/// One list: what it is about and what it may take, what is followed on it, what the center suggests for
/// it, and what changed.
class WatchlistScreen extends StatelessWidget {
  const WatchlistScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  bool get _may => auth.user?.can(mayWatch) ?? false;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.watchlist',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = LookRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.watchlist(id),
          builder: (context, answer) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: _record(
              context,
              repository,
              mapOf(answer['data']),
              WatchForms(LookWords(context), subject.desk, mapOf(answer['meta'])),
            ),
          ),
        ),
      ];
    },
  );

  Widget _acts(LookWords words, LookRepository repository, Json one, WatchForms forms) {
    if (!_may) return const ActBar();
    final state = codeOf(one['state']);
    final name = words.name(one);

    return ActBar(
      first: state == 'watched'
          ? forms.toFollow(id)
          : doesAtOnce(
              words('watch.resume'),
              words.strings('strategy.parts.decision.done'),
              () => repository.turnList(id, 'watched'),
            ),
      others: [
        if (state == 'paused') forms.toFollow(id),
        if (state == 'watched')
          asksFirst(
            words('watch.pause'),
            title: words('watch.pauseTitle', {'name': name}),
            body: words('watch.pauseNote'),
            asks: (context, _) => [whyAsk(context)],
            send: (said) => repository.turnList(id, 'paused', because: '${said['because']}'),
          ),
        if (state != 'stopped')
          asksFirst(
            words('watch.stop'),
            title: words('watch.stopTitle', {'name': name}),
            body: words('watch.stopNote'),
            danger: true,
            send: (_) => repository.turnList(id, 'stopped'),
          ),
        forms.ofList(
          words('watch.changeList'),
          title: words('watch.changeList'),
          action: words.strings('app.save'),
          done: words('watch.savedList'),
          list: one,
          send: (said) => repository.changeList(id, said),
        ),
      ],
    );
  }

  List<Widget> _record(
    BuildContext context,
    LookRepository repository,
    Json one,
    WatchForms forms,
  ) {
    final words = LookWords(context);
    final followed = rowsOf(one['followed']);
    List<Json> of(Set<String> states) => [
      for (final item in followed)
        if (states.contains(codeOf(item['state']))) item,
    ];
    final (suggested, stopped) = (of(const {'suggested'}), of(const {'stopped'}));

    return [
      SectionCard(
        title: words.name(one),
        subtitle: one['is_the_centers'] == true ? words('watch.suggestedSubtitle') : null,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Wrap(children: stateChips(context, 'list', one['state'])),
            if (one['paused_because'] != null) ProseText(_pausedBecause(words, one)),
            _acts(words, repository, one, forms),
          ],
        ),
      ),
      if (suggested.isNotEmpty)
        RowsCard(
          title: words('watch.suggestions'),
          note: words('watch.suggestionsSubtitle'),
          most: 10,
          rows: [
            for (final item in suggested)
              WatchedTile(
                item,
                key: ValueKey(item['id']),
                auth: auth,
                filters: filters,
                acts: _may ? _answers(words, repository, item) : null,
              ),
          ],
        ),
      RowsCard(
        title: words('watch.followed'),
        empty: words('watch.noItems'),
        most: 20,
        rows: [
          for (final item in of(const {'watched', 'snoozed', 'paused'}))
            WatchedTile(item, auth: auth, filters: filters),
        ],
      ),
      if (stopped.isNotEmpty)
        Folded(
          title: words('watch.stoppedItems', {'n': words.count(stopped.length)}),
          flush: true,
          children: [for (final item in stopped) WatchedTile(item, auth: auth, filters: filters)],
        ),
      RowsCard(
        title: words('watch.changes'),
        note: words('watch.lastOf30'),
        empty: words('watch.noChanges'),
        rows: [
          for (final change in rowsOf(one['latest_changes']))
            ChangeTile(change, repository: repository, auth: auth, filters: filters),
        ],
      ),
      _rules(words, one),
    ];
  }

  /// A suggestion is taken up or let go of where it stands.
  Widget _answers(LookWords words, LookRepository repository, Json item) {
    PageAct turn(String label, String state) => doesAtOnce(
      words('watch.$label'),
      words.strings('strategy.parts.decision.done'),
      () => repository.turnWatched(idOf(item['id']), state),
    );

    return ActBar(
      firm: false,
      first: turn('follow', 'watched'),
      others: [turn('leave', 'stopped')],
    );
  }

  Widget _rules(LookWords words, Json one) {
    String t(String key) => words('watch.form.$key');
    final countries = listOf(one['countries']);

    return FactsCard(
      title: words('watch.rules'),
      facts: [
        (t('about'), words.about(one)),
        (
          t('owner'),
          mapOrNull(one['owner']) == null ? words('watch.noOwner') : words.name(one['owner']),
        ),
        (t('priority'), words.said(one['priority'])),
        (t('tellsFrom'), words.said(one['tells_from'])),
        (t('threshold'), words.share(one['threshold'])),
        (words('watch.pagesTitle'), words.pages(one)),
        (
          t('languages'),
          words.formats.list([
            for (final code in listOf(one['languages'])) words('languages.$code'),
          ]),
        ),
        (
          t('countries'),
          countries.isEmpty ? words('watch.ofTheProfile') : words.countries(countries),
        ),
        (t('leftOut'), words.names(listOf(one['left_out']))),
        (
          t('suggestions'),
          words.strings(one['follows_suggestions'] == true ? 'app.yes' : 'app.no'),
        ),
      ],
    );
  }
}

/// One thing that is followed: what it is now beside what it was before, when it was seen and when it was
/// only tried, what it takes, and everything that ever changed at it.
class WatchedScreen extends StatelessWidget {
  const WatchedScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.watched',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = LookRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.watched(id),
          builder: (context, answer) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: _record(
              context,
              repository,
              mapOf(answer['data']),
              WatchForms(LookWords(context), subject.desk, mapOf(answer['meta'])),
            ),
          ),
        ),
      ];
    },
  );

  Widget _acts(LookWords words, LookRepository repository, Json one, WatchForms forms) {
    if (!(auth.user?.can(mayWatch) ?? false)) return const ActBar();
    final now = codeOf(one['state']);
    final isOn = codeOf(mapOf(one['list'])['state']) == 'watched';
    final done = words.strings('strategy.parts.decision.done');
    final look = isOn && const {'watched', 'snoozed'}.contains(now)
        ? doesAtOnce(words('item.look'), words('item.looking'), () => repository.lookNow(id))
        : null;
    final goOn = now != 'watched'
        ? doesAtOnce(
            words(now == 'suggested' ? 'item.follow' : 'item.resume'),
            done,
            () => repository.turnWatched(id, 'watched'),
          )
        : null;
    PageAct turn(
      String label,
      String state, {
      List<FormAsk> Function(BuildContext context, Json answers)? asks,
      bool danger = false,
    }) => asksFirst(
      words('item.$label'),
      title: words('item.$label'),
      about: words.name(one),
      body: words('item.${label}Note'),
      danger: danger,
      asks: asks,
      send: (said) => repository.turnWatched(id, state, said),
    );

    return ActBar(
      first: goOn ?? look,
      others: [
        if (goOn != null) ?look,
        if (now == 'watched') ...[
          turn(
            'snooze',
            'snoozed',
            asks: (_, _) => [FormAsk.day('until', words('item.until'), required: true)],
          ),
          turn('pause', 'paused', asks: (context, _) => [whyAsk(context)]),
        ],
        if (now != 'stopped') ...[turn('stop', 'stopped', danger: true), forms.toChange(one)],
      ],
    );
  }

  List<Widget> _record(
    BuildContext context,
    LookRepository repository,
    Json one,
    WatchForms forms,
  ) {
    final words = LookWords(context);
    final state = codeOf(one['state']);
    final list = mapOf(one['list']);
    VoidCallback? to(Object? address) =>
        centerTap(context, address as String?, auth: auth, filters: filters);
    final (toList, toLaw) = (to('/strategy/watchlists/${list['id']}'), to(one['link']));
    final toFind = one['find_id'] == null ? null : to('/strategy/finds/${one['find_id']}');

    return [
      SectionCard(
        title: isolated('${one['name']}'),
        subtitle: words.said(one['kind']),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Wrap(children: stateChips(context, 'stands', one['stands'])),
            ProseText(words.seen(one)),
            if (words.trouble(one) case final said?) NoteBox(tone: Urgency.warning, lines: [said]),
            if (codeOf(list['state']) != 'watched' && state != 'stopped')
              NoteBox(tone: Urgency.warning, lines: [words('item.listRests')]),
            if (state == 'suggested') SaidLines(one['because'], title: words('item.whySuggested')),
            if (webAddress(one['address']) case final address?) AddressLine(address),
            _acts(words, repository, one, forms),
            if (toList != null) LinkLine(words('item.ofList', {'name': words.name(list)}), toList),
            if (toLaw != null) LinkLine(words('item.openLaw'), toLaw),
            if (toFind != null) LinkLine(words('item.findOf'), toFind),
          ],
        ),
      ),
      _NowAndBefore(one),
      WithTheRest(
        answer: one,
        first: rowsOf(one['history']),
        total: (one['changes_in_all'] as num?)?.toInt() ?? 0,
        page: (page) => repository.history(idOf(one['id']), page),
        builder: (history, rest) => RowsCard(
          title: words('item.history'),
          note: words('item.historySubtitle'),
          empty: words((shareOf(one['visits']) ?? 0) == 0 ? 'item.noVisit' : 'item.noHistory'),
          most: 10,
          rows: [
            for (final change in history)
              ChangeTile(
                change,
                repository: repository,
                auth: auth,
                filters: filters,
                leads: false,
              ),
          ],
          foot: rest,
        ),
      ),
      _searches(words, one),
      _about(words, one),
    ];
  }

  /// The words that left for it. Whoever may not read them is told so.
  Widget _searches(LookWords words, Json one) {
    final searches = rowsOf(one['searches']);
    if (searches.isEmpty && one['withheld'] == null) return const SizedBox.shrink();

    return RowsCard(
      title: words('item.searches'),
      empty: words.said(one['withheld']),
      rows: [
        for (final search in searches)
          RowTile(
            title: isolated('${search['words']}'),
            lines: [
              words.line([
                words.where(search),
                words.said(search['state']),
                words.moment(search['asked_at']),
              ]),
              words.said(search['reason']),
            ],
          ),
      ],
    );
  }

  Widget _about(LookWords words, Json one) {
    String t(String key) => words('item.$key');
    String own(String? value, Object? its) => [
      value ?? words.strings('strategy.parts.notKnown'),
      if (its == null) words('watch.form.isFromTheList'),
    ].join('. ');
    final cost = mapOf(one['cost']);

    return FactsCard(
      title: t('about'),
      facts: [
        (t('way'), words.said(one['way'])),
        (
          t('words'),
          one['words'] == null ? words.said(one['withheld']) : isolated('${one['words']}'),
        ),
        (t('only'), one['only'] == null ? null : isolated('${one['only']}')),
        (t('country'), countryName(words.strings, one['country'])),
        (t('seenAt'), words.moment(one['seen_at']) ?? t('notSeen')),
        (t('changedAt'), words.moment(one['changed_at']) ?? t('neverChanged')),
        (
          t('nextAt'),
          words.line([
            words.next(one) ?? t('noNext'),
            words.counted('item.every', one['every_hours']),
          ]),
        ),
        (words('watch.form.priority'), own(words.said(one['priority']), one['own_priority'])),
        (words('watch.form.threshold'), own(words.share(one['threshold']), one['own_threshold'])),
        (
          words('watch.form.owner'),
          mapOrNull(one['owner']) == null ? null : words.name(one['owner']),
        ),
        (t('origin'), words.said(one['origin'])),
        (
          t('cost'),
          words.line([
            words('item.costIs', {
              'pages': words.count(cost['pages']),
              'searches': words.count(cost['searches']),
            }),
            if (words.paid(cost['paid']) case final sum?) words('item.paid', {'sum': sum}),
            words('item.expected', {'n': words.count(cost['pages_expected'])}),
          ]),
        ),
      ],
    );
  }
}

/// What a followed thing is now, beside what it was at the visit before its last change. Only what is on
/// both sides is compared; what is on one side alone says so, and is no nought.
class _NowAndBefore extends StatelessWidget {
  const _NowAndBefore(this.item);

  final Json item;

  static List<Json> _facts(Object? side) => [
    for (final fact in rowsOf(mapOf(side)['facts']))
      // A name that repeats what the line is about says nothing.
      if (!(codeOf(fact['attribute']) == 'name' && fact['value'] == fact['about'])) fact,
  ];

  static String _keyOf(Json fact) => [
    codeOf(fact['attribute']),
    for (final name in const ['about', 'currency', 'unit', 'place']) fact[name],
  ].join('|');

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final now = mapOrNull(item['now']);
    if (now == null) {
      return RowsCard(title: words('item.value'), empty: words('item.noValue'));
    }

    return switch (codeOf(item['way'])) {
      'page' => _page(context, words, now),
      'search' => _search(words, now),
      _ => _law(words, now),
    };
  }

  Widget _page(BuildContext context, LookWords words, Json now) {
    final before = mapOrNull(item['before']);
    final is_ = {for (final fact in _facts(now)) _keyOf(fact): fact};
    final was = {for (final fact in _facts(before)) _keyOf(fact): fact};
    final (moved, still) = (<Widget>[], <Widget>[]);
    for (final key in {...is_.keys, ...was.keys}) {
      final (one, other) = (is_[key], was[key]);
      final hasMoved = one != null && other != null && one['value'] != other['value'];
      (hasMoved ? moved : still).add(
        _line(context, words, one, other, hasMoved: hasMoved, wasSeenBefore: before != null),
      );
    }
    final unclear = shareOf(now['unclear']) ?? 0;

    return RowsCard(
      title: words('item.value'),
      note: words('item.valueSubtitle'),
      empty: words('value.nothingRead'),
      most: 10,
      rows: [...moved, ...still],
      foot: [
        if (unclear > 0) ProseText(words('value.unclear', {'n': words.count(unclear)})),
      ],
    );
  }

  Widget _line(
    BuildContext context,
    LookWords words,
    Json? now,
    Json? before, {
    required bool hasMoved,
    required bool wasSeenBefore,
  }) {
    final either = (now ?? before)!;
    final what = words.said(either['attribute']) ?? '';
    final about = '${either['about'] ?? ''}';
    String? written(Json? fact) =>
        fact == null ? null : words.value(fact, codeOf(fact['attribute']));
    final style = Theme.of(context).textTheme.bodyMedium;

    return RowTile(
      title: about.isEmpty ? what : isolated(about),
      lines: [
        words.line([if (about.isNotEmpty) what, countryName(words.strings, either['place'])]),
        if (words.day(now?['valid_until']) case final day?) words('value.until', {'day': day}),
        for (final doubt in rowsOf(now?['doubts'])) words.said(doubt),
      ],
      children: [
        FactRow(
          words('value.now'),
          child: Text(
            written(now) ?? words('value.notShown'),
            style: hasMoved ? style?.copyWith(fontWeight: FontWeight.w500) : style,
          ),
        ),
        FactRow(
          words('value.before'),
          value: written(before) ?? words(wasSeenBefore ? 'value.notThere' : 'value.noBefore'),
        ),
      ],
    );
  }

  Widget _search(LookWords words, Json now) {
    final pages = listOf(now['pages']);
    // How many are kept of all its searches. What the last one found is another figure.
    final known = shareOf(now['known']) ?? 0;

    return RowsCard(
      title: words('item.value'),
      head: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final key in const ['found', 'new', 'read'])
                FactRow(words('value.$key'), value: words.count(now[key])),
              if ((shareOf(now['waiting']) ?? 0) > 0)
                FactRow(words('value.waiting'), value: words.count(now['waiting'])),
            ],
          ),
        ),
      ],
      most: 8,
      rows: [
        for (final address in pages)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
            child: AddressLine('$address'),
          ),
      ],
      foot: [
        if (pages.isNotEmpty && pages.length < known)
          ProseText(
            words('phone.shownOf', {'n': words.count(pages.length), 'all': words.count(known)}),
          ),
      ],
    );
  }

  Widget _law(LookWords words, Json now) {
    final before = mapOrNull(item['before']);
    String said(Json side) =>
        sentenceOf(words.strings, mapOf(side['law'])['said']) ??
        words.strings('strategy.parts.notKnown');

    return FactsCard(
      title: words('item.value'),
      note: words('item.valueSubtitle'),
      facts: [
        (words('value.now'), said(now)),
        (words('value.before'), before == null ? words('value.noBefore') : said(before)),
        (words('value.references'), words.count(now['references'])),
        (words('value.asOf'), words.day(now['as_of'])),
      ],
    );
  }
}

/// What is followed and how far it is really seen: on time, late, never yet, refused, waiting for money.
class CoverageScreen extends StatefulWidget {
  const CoverageScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<CoverageScreen> createState() => _CoverageScreenState();
}

class _CoverageScreenState extends State<CoverageScreen> {
  late String _stands = widget.at['stands'] ?? '';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.coverage',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = LookWords(context);
      VoidCallback? to(String address) =>
          centerTap(context, address, auth: widget.auth, filters: widget.filters);

      return [
        ProseText(words('coverage.subtitle')),
        AsyncSection<Json>(
          load: LookRepository(subject.desk).coverage,
          rows: 6,
          panel: true,
          builder: _coverage,
        ),
        if (to('/strategy/watchlists') case final open?) LinkLine(words('pages.watchlists'), open),
        if (to('/strategy/sources') case final open?) LinkLine(words('coverage.toSources'), open),
      ];
    },
  );

  Widget _coverage(BuildContext context, Json all) {
    final words = LookWords(context);
    final items = rowsOf(all['items']);
    if (items.isEmpty) {
      return RowsCard(title: words('coverage.title'), empty: words('coverage.none'));
    }
    num of(Json one) => shareOf(one['count']) ?? 0;
    final stands = [
      for (final one in rowsOf(all['stands']))
        if (of(one) > 0) one,
    ];
    // A suggestion is not followed yet, so it is no gap.
    final followed = stands
        .where((one) => one['code'] != 'suggested')
        .fold<num>(0, (sum, one) => sum + of(one));
    final fresh = stands.where((one) => one['code'] == 'fresh').fold<num>(0, (_, one) => of(one));
    final cost = mapOf(all['cost']);
    // A state nothing stands in any more is nothing to choose, and shows all of them.
    final chosen = stands.any((one) => one['code'] == _stands) ? _stands : '';
    final shown = [
      for (final item in items)
        if (chosen.isEmpty || codeOf(item['stands']) == chosen) item,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          title: words('coverage.title'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              ProseText(
                followed == 0
                    ? words('coverage.none')
                    : words('coverage.lead', {
                        'fresh': words.count(fresh),
                        'all': words.count(followed),
                      }),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              for (final one in stands)
                FigureRow(
                  start: Wrap(children: stateChips(context, 'stands', one)),
                  end: Text(words.count(one['count'])),
                ),
              ProseText(words('coverage.note'), style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
        ),
        CenterTabs(
          value: chosen,
          onChanged: (value) => setState(() => _stands = value),
          tabs: [
            ('', words('any')),
            for (final one in stands)
              (
                '${one['code']}',
                words('run.each', {'what': words.said(one) ?? '', 'n': words.count(one['count'])}),
              ),
          ],
        ),
        RowsCard(
          key: ValueKey(chosen),
          title: words('coverage.each'),
          note: words('coverage.eachSubtitle'),
          most: 20,
          rows: [for (final item in shown) _item(context, words, item)],
        ),
        FactsCard(
          title: words('coverage.cost'),
          note: words('coverage.costSubtitle'),
          facts: [
            (words('coverage.pagesRead'), words.count(cost['pages'])),
            (words('coverage.renders'), words.count(cost['renders'])),
            (words('coverage.searches'), words.count(cost['searches'])),
            (words('coverage.paid'), words.paid(cost['paid']) ?? words('run.nothing')),
            (words('coverage.expected'), words.count(cost['pages_expected'])),
          ],
        ),
      ],
    );
  }

  /// The last try with what became of it, or why there is none.
  String? _last(LookWords words, Json item) {
    final stands = codeOf(item['stands']);
    final last = mapOf(item['last']);
    if (stands == 'suggested') return null;
    if (last['asked_at'] == null) {
      return const {'snoozed', 'paused'}.contains(stands)
          ? words.trouble(item)
          : words('coverage.notTried');
    }

    return words('coverage.lastIs', {
      'when': words.moment(last['asked_at']),
      'what':
          words.said(last['reason']) ??
          words.said(last['came_to']) ??
          words.strings('strategy.parts.notKnown'),
    });
  }

  RowTile _item(BuildContext context, LookWords words, Json item) => RowTile(
    title: isolated('${item['name']}'),
    chips: stateChips(context, 'stands', item['stands']),
    onTap: centerTap(
      context,
      '/strategy/watched/${item['id']}',
      auth: widget.auth,
      filters: widget.filters,
    ),
    lines: [
      words.line([words.said(item['kind']), words.name(item['list'])]),
    ],
    children: [
      FactRow(
        words('coverage.seen'),
        value: words.moment(item['seen_at']) ?? words('item.notSeen'),
      ),
      if (_last(words, item) case final said?) FactRow(words('coverage.last'), value: said),
      if (item['next_at'] != null)
        FactRow(
          words('coverage.next'),
          value: LookWords.isDue(item['next_at'])
              ? words('coverage.due')
              : words.moment(item['next_at']),
        ),
    ],
  );
}
