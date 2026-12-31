/// The lists of what is followed, one list, one thing on it, and how far all of it is really seen.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/look_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../kit/kit.dart' as kit show Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../know/brands_drawn.dart' show leading;
import '../know/know_parts.dart' show FactsCard;
import '../parts/charts.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/the_rest.dart';
import '../parts/words.dart' show PartsBelow;
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'look_words.dart';
import 'watch_forms.dart';
import 'watched_drawn.dart';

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
      final toCoverage = _to(context, '/strategy/coverage');

      return [
        AsyncSection<Json>(
          load: () => naming(subject.desk, repository.watchlists(), 'lists'),
          rows: 5,
          panel: true,
          called: words('watch.lists'),
          builder: (context, answer) => _lists(context, subject, repository, answer),
        ),
        _changes(words, subject, repository),
        if (toCoverage != null)
          RowPanel(
            children: [
              EntryRow(
                name: words('pages.coverage'),
                about: words('coverage.subtitle'),
                goesOn: true,
                onTap: toCoverage,
              ),
            ],
          ),
      ];
    },
  );

  VoidCallback? _to(BuildContext context, String address) =>
      centerTap(context, address, auth: widget.auth, filters: widget.filters);

  /// The lists somebody made lead, a mark for each thing on them. What the center would follow waits beside them until somebody says so.
  Widget _lists(
    BuildContext context,
    StrategySubject subject,
    LookRepository repository,
    Json answer,
  ) {
    final words = LookWords(context);
    final meta = mapOf(answer['meta']);
    final lists = rowsOf(answer['data']);
    final suggested = lists.where((one) => one['is_the_centers'] == true).toList();
    final own = lists.where((one) => one['is_the_centers'] != true).toList();
    List<(String, String, int)> stands(Json one) => standsOf(words, [
      for (final state in rowsOf(meta['stands']))
        {...state, 'count': mapOf(one['stands'])[state['code']]},
    ]);
    final may = widget.auth.user?.can(mayWatch) ?? false;

    return PartsBelow(spacing: Space.two, [
      leading(
        context,
        (grip) => ListBoard(
          own,
          standsOfList: stands,
          to: (one) => _to(context, '/strategy/watchlists/${one['id']}'),
          foot: may
              ? ActBar(
                  firm: own.isEmpty,
                  first: WatchForms(words, subject.desk, meta).ofList(
                    words('watch.newList'),
                    title: words('watch.newList'),
                    action: words('watch.makeList'),
                    done: words('watch.madeList'),
                    send: repository.makeList,
                  ),
                )
              : null,
          grip: grip,
        ),
        suggested.isEmpty
            ? null
            : (grip) =>
                  _suggested(context, words, suggested.first, stands(suggested.first), may, grip),
      ),
      for (final one in suggested.skip(1))
        RowPanel(
          children: [
            EntryRow(
              name: words.name(one),
              about: standsSaid(words, stands(one)),
              goesOn: true,
              onTap: _to(context, '/strategy/watchlists/${one['id']}'),
            ),
          ],
        ),
      if (lists.any((one) => (shareOf(one['items']) ?? 0) > 0))
        RowPanel(
          children: [
            FoldRow(
              name: words('watch.use'),
              about: words('watch.usedNow'),
              within: (context) => Padding(
                padding: const EdgeInsets.only(bottom: Space.three),
                child: PartsBelow(spacing: Space.three, [
                  for (final one in lists)
                    if ((shareOf(one['items']) ?? 0) > 0)
                      PartsBelow([
                        Text(words.name(one), style: context.type.titleSmall),
                        Text(words.pages(one), style: context.type.bodySmall),
                      ]),
                ]),
              ),
            ),
          ],
        ),
    ]);
  }

  /// What the center would follow. Lime only while something on it waits for this reader.
  Widget _suggested(
    BuildContext context,
    LookWords words,
    Json one,
    List<(String, String, int)> stands,
    bool may,
    Cuts? grip,
  ) {
    final waits = stands.where((stand) => stand.$1 == 'suggested').firstOrNull;
    final open = _to(context, '/strategy/watchlists/${one['id']}');

    return Tile(
      rank: may && waits != null && open != null ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(words.name(one), style: context.type.titleSmall)),
          if (waits != null)
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              spacing: Space.three,
              children: [
                Digits(Decimal.tryParse('${waits.$3}'), style: FigureSize.lead.style(context)),
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: Text(waits.$2, style: context.type.titleMedium),
                  ),
                ),
              ],
            )
          else if (stands.isNotEmpty)
            Text(standsSaid(words, stands), style: context.type.titleMedium)
          else
            Text(words.counted('watch.items', one['items']), style: context.type.titleMedium),
          Text(words('watch.suggestedSubtitle'), style: context.type.bodySmall),
          ?stateNews(context, 'list', one['state'], usual: 'watched'),
          if (one['paused_because'] != null) Text(_pausedBecause(words, one)),
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                words.strings('strategy.phone.look.openList'),
                kind: ActKind.main,
                onPressed: open,
              ),
            ),
        ]),
      ),
    );
  }

  Widget _changed(BuildContext context, LookRepository repository, List<Json> changes) => RowPanel(
    children: [
      for (final change in changes)
        ChangeRow(
          change,
          repository: repository,
          onOpen: _to(context, '/strategy/watched/${change['item_id']}'),
        ),
    ],
  );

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
      row: (change) => _changed(context, repository, [change]),
      together: (rows, _) => _changed(context, repository, rows),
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
    final held = worstFirst(of(const {'watched', 'snoozed', 'paused'}));
    VoidCallback? toItem(Object? item) =>
        centerTap(context, '/strategy/watched/$item', auth: auth, filters: filters);
    final changes = rowsOf(one['latest_changes']);

    return [
      leading(
        context,
        (grip) =>
            _list(context, words, one, held, toItem, _acts(words, repository, one, forms), grip),
        suggested.isEmpty
            ? null
            : (grip) => _asked(context, words, repository, suggested.first, toItem, grip),
      ),
      if (suggested.length > 1)
        RowPanel(
          title: words('watch.suggestions'),
          about: words('watch.suggestionsSubtitle'),
          children: [
            FewRows(most: 10, isUnderHead: false, [
              for (final item in suggested.skip(1))
                PartsBelow(key: ValueKey(item['id']), [
                  EntryRow(
                    lead: StoodMark(stoodOf(item)),
                    name: isolated('${item['name']}'),
                    about: [
                      ?words.said(item['kind']),
                      ...sentencesOf(words.strings, item['because']),
                    ].join('\n'),
                    goesOn: toItem(item['id']) != null,
                    onTap: toItem(item['id']),
                  ),
                  if (_may) _answers(words, repository, item, firm: false),
                ]),
            ]),
          ],
        ),
      if (changes.isNotEmpty)
        RowPanel(
          title: words('watch.changes'),
          about: words('watch.lastOf30'),
          children: [
            for (final change in changes)
              ChangeRow(change, repository: repository, onOpen: toItem(change['item_id'])),
          ],
        ),
      RowPanel(
        children: [
          if (changes.isEmpty && held.isNotEmpty)
            EntryRow(name: words('watch.changes'), about: words('watch.noChanges')),
          if (stopped.isNotEmpty)
            FoldRow(
              name: words('watch.stoppedItems', {'n': words.count(stopped.length)}),
              within: (context) => PartsBelow([
                for (final item in stopped)
                  WatchedRow(item, words: words, tellsState: false, onTap: toItem(item['id'])),
              ]),
            ),
          FoldRow(
            name: words('watch.rules'),
            about: words.pages(one),
            within: (context) => Padding(
              padding: const EdgeInsets.only(bottom: Space.three),
              child: PartsBelow([
                for (final (label, value) in _rules(words, one))
                  if (value != null && value.isNotEmpty) FactRow(label, value: value),
              ]),
            ),
          ),
        ],
      ),
    ];
  }

  /// The list by its name, and each thing on it over its days up to now. What needs somebody stands first.
  Widget _list(
    BuildContext context,
    LookWords words,
    Json one,
    List<Json> held,
    VoidCallback? Function(Object? item) toItem,
    Widget acts,
    Cuts? grip,
  ) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.three, [
        PartsBelow([
          NameText(words.name(one), style: context.type.headlineSmall),
          ?stateNews(context, 'list', one['state'], usual: 'watched'),
          if (one['paused_because'] != null) Text(_pausedBecause(words, one)),
          if (one['is_the_centers'] == true)
            Text(words('watch.suggestedSubtitle'), style: context.type.bodySmall),
        ]),
        if (held.isEmpty)
          Text(words('watch.noItems'), style: context.type.titleMedium)
        else if (laneDays(held) case final days)
          PartsBelow([
            DaysOver(days),
            FewRows(most: 8, isUnderHead: false, [
              for (final item in held)
                WatchedRow(item, words: words, days: days, onTap: toItem(item['id'])),
            ]),
          ]),
        acts,
        if (grip != null) AboveGrip(grip),
      ]),
    ),
  );

  /// The first suggestion with what speaks for it, and both answers under the thumb of whoever may give them.
  Widget _asked(
    BuildContext context,
    LookWords words,
    LookRepository repository,
    Json item,
    VoidCallback? Function(Object? item) toItem,
    Cuts? grip,
  ) => Tile(
    key: ValueKey('asked ${item['id']}'),
    rank: _may ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.two, [
        BesideGrip(
          grip,
          child: Text(words.said(item['stands']) ?? '', style: context.type.titleSmall),
        ),
        MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.25,
          child: NameText(isolated('${item['name']}'), style: context.type.titleLarge),
        ),
        Text(words.said(item['kind']) ?? '', style: context.type.bodySmall),
        for (final why in sentencesOf(words.strings, item['because'])) Text(why),
        if (_may) _answers(words, repository, item, firm: true),
        if (toItem(item['id']) case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(words.strings('strategy.phone.look.itsPage'), onPressed: open),
          ),
      ]),
    ),
  );

  /// A suggestion is taken up or let go of where it stands.
  Widget _answers(LookWords words, LookRepository repository, Json item, {required bool firm}) {
    PageAct turn(String label, String state) => doesAtOnce(
      words('watch.$label'),
      words.strings('strategy.parts.decision.done'),
      () => repository.turnWatched(idOf(item['id']), state),
    );

    return ActBar(
      firm: firm,
      isEven: firm,
      first: turn('follow', 'watched'),
      others: [turn('leave', 'stopped')],
    );
  }

  List<(String, String?)> _rules(LookWords words, Json one) {
    String t(String key) => words('watch.form.$key');
    final countries = listOf(one['countries']);

    return [
      (t('about'), words.about(one)),
      (
        t('owner'),
        mapOrNull(one['owner']) == null ? words('watch.noOwner') : words.name(one['owner']),
      ),
      (t('priority'), words.said(one['priority'])),
      (t('tellsFrom'), words.said(one['tells_from'])),
      (t('threshold'), words.share(one['threshold'])),
      (
        t('languages'),
        words.formats.list([for (final code in listOf(one['languages'])) words('languages.$code')]),
      ),
      (
        t('countries'),
        countries.isEmpty ? words('watch.ofTheProfile') : words.countries(countries),
      ),
      (t('leftOut'), words.names(listOf(one['left_out']))),
      (t('suggestions'), words.strings(one['follows_suggestions'] == true ? 'app.yes' : 'app.no')),
    ];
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
        AsyncSection<Json>(
          load: LookRepository(subject.desk).coverage,
          rows: 6,
          panel: true,
          builder: (context, all) => _coverage(context, LookRepository(subject.desk), all),
        ),
        RowPanel(
          children: [
            for (final (said, open) in [
              (words('pages.watchlists'), to('/strategy/watchlists')),
              (words('coverage.toSources'), to('/strategy/sources')),
            ])
              if (open != null) EntryRow(name: said, goesOn: true, onTap: open),
          ],
        ),
      ];
    },
  );

  Widget _coverage(BuildContext context, LookRepository repository, Json all) {
    final words = LookWords(context);
    final items = worstFirst(rowsOf(all['items']));
    if (items.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => PartsBelow(spacing: Space.three, [
            Text(words('coverage.none'), style: context.type.headlineSmall),
            Text(words('coverage.note'), style: context.type.bodySmall),
          ]),
        ),
      );
    }
    final stands = standsOf(words, rowsOf(all['stands']));
    // A state nothing stands in any more is nothing to choose, and shows all of them.
    final chosen = stands.any((one) => one.$1 == _stands) ? _stands : '';
    final shown = [
      for (final item in items)
        if (chosen.isEmpty || codeOf(item['stands']) == chosen) item,
    ];
    final refused = items
        .where((one) => const {Stood.cannot, Stood.held}.contains(stoodOf(one)))
        .firstOrNull;
    VoidCallback? toItem(Json one) => centerTap(
      context,
      '/strategy/watched/${one['id']}',
      auth: widget.auth,
      filters: widget.filters,
    );
    final cost = mapOf(all['cost']);

    return PartsBelow(spacing: Space.two, [
      leading(
        context,
        (grip) => _howAllStand(words, stands, chosen, grip),
        refused == null
            ? null
            : (grip) => CannotBeSeen(
                refused,
                words: words,
                repository: repository,
                may: widget.auth.user?.can(mayWatch) ?? false,
                onOpen: toItem(refused),
                grip: grip,
              ),
      ),
      if (chosen.isNotEmpty)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: kit.Choice(
            stands.firstWhere((one) => one.$1 == chosen).$2,
            isOn: true,
            sign: Signs.close,
            onChange: (_) => setState(() => _stands = ''),
          ),
        ),
      if (shown.where((one) => stoodOf(one).isLookedAt).toList() case final looked
          when looked.isNotEmpty)
        if (laneDays(looked) case final days)
          RowPanel(
            title: words('coverage.each'),
            about: words('coverage.eachSubtitle'),
            children: [
              DaysOver(days),
              FewRows(key: ValueKey(chosen), most: 20, isUnderHead: false, [
                for (final item in looked)
                  WatchedRow(
                    item,
                    words: words,
                    days: days,
                    withList: true,
                    tellsTrouble: item != refused,
                    onTap: toItem(item),
                  ),
              ]),
            ],
          ),
      if (shown.where((one) => !stoodOf(one).isLookedAt).toList() case final resting
          when resting.isNotEmpty)
        RowPanel(
          title: words('coverage.rests'),
          about: words('coverage.restsNote'),
          children: [
            FewRows(key: ValueKey('rests $chosen'), most: 20, isUnderHead: false, [
              for (final item in resting)
                WatchedRow(item, words: words, withList: true, onTap: toItem(item)),
            ]),
          ],
        ),
      RowPanel(
        children: [
          FoldRow(
            name: words('coverage.cost'),
            about: words('coverage.costSubtitle'),
            figureText: words.count(cost['pages']),
            under: words('coverage.pagesRead'),
            within: (context) => Padding(
              padding: const EdgeInsets.only(bottom: Space.three),
              child: PartsBelow([
                for (final (label, value) in [
                  (words('coverage.renders'), words.count(cost['renders'])),
                  (words('coverage.searches'), words.count(cost['searches'])),
                  (words('coverage.paid'), words.paid(cost['paid']) ?? words('run.nothing')),
                  (words('coverage.expected'), words.count(cost['pages_expected'])),
                ])
                  FactRow(label, value: value),
              ]),
            ),
          ),
        ],
      ),
    ]);
  }

  /// How many were seen on time of all that is followed, over a line for each standing. A suggestion is not followed yet, so it is no
  /// gap.
  Widget _howAllStand(
    LookWords words,
    List<(String, String, int)> stands,
    String chosen,
    Cuts? grip,
  ) {
    int all(bool Function(String code) isOne) =>
        stands.where((one) => isOne(one.$1)).fold(0, (sum, one) => sum + one.$3);
    final followed = all((code) => code != 'suggested');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: words('coverage.title'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          if (followed == 0)
            Text(words('coverage.noneFollowed'), style: context.type.titleLarge)
          else
            MergeSemantics(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.three,
                children: [
                  Digits(
                    Decimal.tryParse('${all((code) => code == 'fresh')}'),
                    style: FigureSize.lead.style(context),
                  ),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: Text(
                        words('coverage.leadSays', {'all': words.count(followed)}),
                        style: context.type.titleMedium,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          StandLines(stands, chosen: chosen, onChoose: (code) => setState(() => _stands = code)),
          Text(words('coverage.note'), style: context.type.bodySmall),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );
  }
}
