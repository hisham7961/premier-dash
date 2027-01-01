/// Who competes with the company, how close each is to it, and what weighed a lot at them lately.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show PickField, picked;
import '../parts/asking.dart';
import '../parts/charts.dart' show Near, NearUs;
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show GapsNote;
import '../strategy_page.dart';
import 'rival_words.dart';
import 'rivals_changed.dart';
import 'rivals_drawn.dart';

class RivalsScreen extends StatefulWidget {
  const RivalsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<RivalsScreen> createState() => _RivalsScreenState();
}

class _RivalsScreenState extends State<RivalsScreen> {
  late final _link = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rivals',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      _Directory(
        RivalReader(auth: widget.auth, filters: widget.filters, subject: subject),
        start: _link.of(subject),
      ),
    ],
  );
}

class _Directory extends StatefulWidget {
  const _Directory(this.reader, {required this.start});

  final RivalReader reader;
  final Map<String, String> start;

  @override
  State<_Directory> createState() => _DirectoryState();
}

class _DirectoryState extends State<_Directory> {
  /// What the list says of all of them while nothing narrows it, and what the company does not know of itself. No
  /// gaps at all: the list could not be read, and what was seen at them stands without it.
  final _whole = ValueNotifier<({List<Json> rivals, List<Object?>? gaps})?>(null);

  /// Nobody was ever named: the register says so with the act itself, and no row repeats it.
  final _isFirstDay = ValueNotifier(false);

  RivalReader get _reader => widget.reader;

  @override
  void dispose() {
    _isFirstDay.dispose();
    _whole.dispose();
    super.dispose();
  }

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final Json answer;
    try {
      answer = await _reader.repository.rivals(filters, page);
    } on Exception {
      if (mounted) _whole.value ??= (rivals: const [], gaps: null);
      rethrow;
    }
    // Asked for in every state only where the list opens on nothing.
    if (mounted && filters.length == 1 && filters['state'] == 'all') {
      _isFirstDay.value = rowsOf(answer['data']).isEmpty && !_reader.subject.isNarrowed;
    }
    if (mounted && page == 1 && (filters.isEmpty || _whole.value?.gaps == null)) {
      _whole.value = (
        rivals: rowsOf(answer['data']),
        gaps: listOf(mapOf(mapOf(answer['meta'])['readiness'])['gaps']),
      );
    }

    return answer;
  }

  /// The three changes that weighed most.
  Future<Json> _lately() =>
      _reader.repository.changes(const {'weight': 'material', 'per_page': '3'}, 1);

  /// What leads, once the list has answered: with what was seen at them lately, and without it where that could
  /// not be read.
  Widget _led(Widget Function(BuildContext context, List<Json> rivals) builder) =>
      ValueListenableBuilder(
        valueListenable: _whole,
        builder: (context, whole, _) =>
            whole == null ? const LeadShape() : builder(context, whole.rivals),
      );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        rivalSays(context, 'directory.$key', args);
    final compare = _reader.tap(context, '/strategy/comparisons');
    final changes = _reader.tap(context, '/strategy/changes');
    final profile = _reader.tap(context, '/strategy/knowledge');

    return Sides.led([
      AsyncSection<Json>(
        rows: 4,
        panel: true,
        load: _lately,
        // That it could not be read takes nothing from the competitors.
        over: (_) => _led((_, rivals) {
          final near = nearestOf(rivals);

          return near.isEmpty ? const SizedBox.shrink() : _Nearest(near, reader: _reader);
        }),
        builder: (_, news) => _led((context, rivals) => _leading(context, rivals, news)),
      ),
      CenterList(
        title: t('title'),
        search: t('search'),
        start: {...widget.start, 'q': ?widget.start['words']},
        isNarrowed: _reader.subject.isNarrowed,
        ask: _ask,
        opening: Opening('state', all: 'all', said: t('live')),
        filters: [
          FormAsk.choice('state', t('state'), [
            ...choicesOf(strings, 'states', ['suggested', 'confirmed', 'excluded', 'rejected']),
            ('all', strings('app.all'), null),
          ]),
          FormAsk.choice(
            'kind',
            t('columns.kind'),
            choicesOf(strings, 'kinds', ['direct', 'indirect', 'aspirational', 'open']),
          ),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? strings('strategy.parts.region.narrowed') : t('none'),
        notes: (answer) => [
          if (mapOf(answer['meta'])['withheld'] == true) strings('strategy.parts.region.withheld'),
        ],
        firstStep: (context) =>
            _reader.mayManage ? ActBar(isStep: true, first: _naming(context)) : null,
        together: (rows, _) => _Rivals(rows, reader: _reader),
        row: (one) => _Rival(one, reader: _reader),
      ),
      ValueListenableBuilder(
        valueListenable: _isFirstDay,
        builder: (context, isFirst, _) => RowPanel(
          children: [
            if (_reader.mayManage && !isFirst)
              EntryRow(
                name: t('name'),
                lead: const SignMark(Signs.add),
                goesOn: true,
                onTap: () => _naming(context).form!(context),
              ),
            if (compare != null)
              EntryRow(
                name: rivalSays(context, 'pages.comparisons'),
                about: rivalSays(context, 'compare.subtitle'),
                lead: const SignMark(Signs.scale),
                goesOn: true,
                onTap: compare,
              ),
            if (changes != null)
              EntryRow(
                name: rivalSays(context, 'pages.changes'),
                about: rivalSays(context, 'changes.subtitle'),
                lead: const SignMark(Signs.trendUp),
                goesOn: true,
                onTap: changes,
              ),
          ],
        ),
      ),
      ValueListenableBuilder(
        valueListenable: _whole,
        builder: (context, whole, _) => whole == null || (whole.gaps ?? const []).isEmpty
            ? const SizedBox.shrink()
            : GapsNote(
                whole.gaps!,
                note: t('gapsNote'),
                way: profile == null ? null : LinkLine(t('toProfile'), profile),
              ),
      ),
    ]);
  }

  /// Who stands nearest, and gripping into it what weighed most at them lately.
  Widget _leading(BuildContext context, List<Json> rivals, Json news) {
    final near = nearestOf(rivals);
    final some = rowsOf(news['data']).take(3).toList();
    Widget? lead([Cuts? grip]) => near.isEmpty ? null : _Nearest(near, reader: _reader, grip: grip);
    Widget lately([Cuts? grip]) => LatelyChanged(some, reader: _reader, grip: grip);
    if (some.isEmpty) {
      return PartsBelow([
        ?lead(),
        // Of nobody there is nothing to be seen.
        if (rivals.isNotEmpty) ListNote(rivalSays(context, 'directory.noNews')),
      ]);
    }

    return near.isNotEmpty && Gripping.isFor(context)
        ? Gripping(share: 0.4, above: (grip) => lead(grip)!, below: lately)
        : Sides([?lead(), Aside(lately())]);
  }

  PageAct _naming(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'directory.$key');
    String ask(String key) => rivalSays(context, 'forms.$key');

    return actAsking(
      t('name'),
      body: t('nameNote'),
      done: t('named'),
      // Who they are and where they are read is enough to begin; the rest is worked out or added later.
      mayWait: const {'name_ar', 'markets', 'kind', 'because', 'scope'},
      asks: (answers) => [
        FormAsk.words('name', ask('name'), required: true),
        FormAsk.words('name_ar', strings('strategy.know.form.nameAr')),
        FormAsk.words('address', ask('address'), hint: ask('hints.address')),
        FormAsk.own(
          'markets',
          ask('markets'),
          (value, onChanged, error) => PickField(
            label: ask('markets'),
            choices: [
              for (final MapEntry(key: code, value: name) in countriesOf(strings).entries)
                (code, name, null),
            ],
            chosen: picked(value),
            onChanged: onChanged,
            error: error,
          ),
        ),
        ...kindAsked(context, answers),
        FormAsk.words('scope', ask('scope'), hint: ask('hints.scope')),
      ],
      send: (said) =>
          _reader.repository.name(said['kind'] == null ? ({...said}..remove('because')) : said),
      then: (page, answer) =>
          _reader.tap(page, '/strategy/competitors/${mapOf(answer)['id']}')?.call(),
    );
  }
}

/// Who stands nearest to us and how near, with everybody else whose closeness was worked out round us.
class _Nearest extends StatefulWidget {
  const _Nearest(this.near, {required this.reader, this.grip});

  final List<Near> near;
  final RivalReader reader;
  final Cuts? grip;

  @override
  State<_Nearest> createState() => _NearestState();
}

class _NearestState extends State<_Nearest> {
  int _chosen = 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('strategy.phone.rivals.$key');
    final one = widget.near[_chosen.clamp(0, widget.near.length - 1)];
    final fit = mapOf(one.rival['fit']);
    final open = widget.reader.tap(context, '/strategy/competitors/${one.rival['id']}');
    String nameOf(Near near) =>
        isolated(inLanguage(strings, near.rival['name'], near.rival['name_ar']) ?? '');
    final known = rivalSays(context, 'directory.fit', {
      'value': pointsText(strings, fit['value']),
      'share': shareText(fit['coverage']) ?? strings('strategy.parts.notKnown'),
    });

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      title: _chosen == 0 ? said('nearest') : rivalSays(context, 'overview.fit'),
      padding: Tile.room.copyWith(bottom: widget.grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            // A long name is set large already: it grows by a quarter at most, so that the drawing stays in sight.
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: InkWell(
                onTap: open,
                child: Row(
                  spacing: Space.two,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          ProseText(nameOf(one), style: context.type.titleLarge),
                          ProseText(
                            beside(strings, [codedOf(strings, one.rival['kind']), known]),
                            style: context.type.bodySmall,
                          ),
                        ],
                      ),
                    ),
                    Text(
                      pointsText(strings, fit['value']) ?? '',
                      textDirection: TextDirection.ltr,
                      style: FigureSize.high.style(context),
                    ),
                    if (open != null) const Icon(Signs.goOn, size: 20),
                  ],
                ),
              ),
            ),
            NearUs(
              widget.near,
              us: said('us'),
              chosen: _chosen.clamp(0, widget.near.length - 1),
              onChoose: (at) => setState(() => _chosen = at),
              nameOf: (near) => '${nameOf(near)}: ${pointsText(strings, near.score)}',
            ),
          ],
        ),
      ),
    );
  }
}

/// Which kind of competitor they are, and why once one is named.
List<FormAsk> kindAsked(BuildContext context, Json answers) {
  String ask(String key) => rivalSays(context, 'forms.$key');

  return [
    FormAsk.choice(
      'kind',
      ask('kind'),
      choicesOf(Strings.of(context), 'kinds', ['direct', 'indirect', 'aspirational']),
      hint: ask('hints.kind'),
    ),
    if ('${answers['kind'] ?? ''}'.isNotEmpty)
      FormAsk.words('because', ask('kindBecause'), required: true, lines: 3),
  ];
}

/// Those something was seen of, the nearest first, and under them those who are only named. What all of the
/// latter lack is said once over them.
class _Rivals extends StatelessWidget {
  const _Rivals(this.rows, {required this.reader});

  final List<Json> rows;
  final RivalReader reader;

  static bool isOnlyNamed(Json one) =>
      shareOf(mapOf(one['fit'])['value']) == null &&
      (shareOf(one['items']) ?? 0) == 0 &&
      (shareOf(one['material_changes']) ?? 0) == 0 &&
      (shareOf(one['pages']) ?? 0) == 0;

  @override
  Widget build(BuildContext context) {
    final near = nearestOf(rows);
    final places = {for (final one in near) one.rival['id']: one.place};
    final others = [
      for (final one in rows)
        if (!places.containsKey(one['id'])) one,
    ];
    final named = others.where(isOnlyNamed).toList();

    final seen = [
      for (final one in near) _Rival(one.rival, reader: reader, place: one.place),
      for (final one in others)
        if (!isOnlyNamed(one)) _Rival(one, reader: reader),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (seen.isNotEmpty) RowPanel(children: seen),
        if (named.isNotEmpty)
          RowPanel(
            title: Strings.of(context)('strategy.phone.rivals.onlyNamed'),
            about: Strings.of(context)('strategy.phone.rivals.onlyNamedNote'),
            children: [for (final one in named) _Rival(one, reader: reader)],
          ),
      ],
    );
  }
}

class _Rival extends StatelessWidget {
  const _Rival(this.one, {required this.reader, this.place});

  final Json one;
  final RivalReader reader;

  /// The number they have in the drawing.
  final int? place;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        rivalSays(context, 'directory.$key', args);
    String line(String key, String value) =>
        strings('strategy.know.says.figure', {'name': t('columns.$key'), 'value': value});
    final fit = mapOf(one['fit']);
    final (pages, notRead) = (shareOf(one['pages']), shareOf(one['pages_not_read']));
    final (items, changes) = (shareOf(one['items']) ?? 0, shareOf(one['material_changes']) ?? 0);
    final name = isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');
    final markets = [
      for (final code in listOf(one['markets'])) countryName(strings, code) ?? '$code',
    ];
    final seen = [
      // A closeness is as good as what is known of it, so both stand in the row.
      if (shareOf(fit['value']) == null)
        line('fit', t('noFit'))
      else if (shareText(fit['coverage']) case final share?)
        strings('strategy.parts.coverage.says', {'share': share}),
      if (items > 0) line('items', countOf(context, items)),
      if (changes > 0) line('changes', countOf(context, changes)),
      if (dayInRow(context, one['last_read_at']) case final day?)
        line('read', day)
      else if (pages != null)
        line('read', t(pages > 0 ? 'neverRead' : 'noPage')),
    ];

    return EntryRow(
      name: name,
      lead: place == null ? Initial(name) : PlaceMark(place!),
      about: beside(strings, [
        codedOf(strings, one['kind']),
        if (markets.isNotEmpty) formatsOf(context).list(markets),
        if (one['domain'] case final String domain) isolated(domain),
        if (mapOrNull(one['our_company']) case final ours?)
          rivalSays(context, 'standing.ourCompany', {
            'name': isolated(inLanguage(strings, ours['name'], ours['name_ar']) ?? ''),
          }),
      ]),
      state: mapOf(one['state'])['value'] == 'confirmed'
          ? null
          : NewsMark(
              codedOf(strings, one['state']) ?? '',
              news: mapOf(one['state'])['value'] == 'suggested' ? News.watch : News.calm,
            ),
      figureText: pointsText(strings, fit['value']),
      beneath: _Rivals.isOnlyNamed(one)
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (seen.isNotEmpty) ProseText(seen.join(' · '), style: context.type.bodySmall),
                // One engine works out both. A kind that somebody said is no answer of it.
                for (final said in [
                  sentenceOf(strings, fit['out_of_date'] ?? workedKindOfBefore(mapOf(one['kind']))),
                  if ((notRead ?? 0) > 0)
                    t('notRead', {'n': countOf(context, notRead), 'of': countOf(context, pages)}),
                ])
                  if (said != null)
                    ProseText(
                      said,
                      style: context.type.bodySmall?.copyWith(color: context.hues.amber.ink),
                    ),
              ],
            ),
      goesOn: true,
      onTap: reader.tap(context, '/strategy/competitors/${one['id']}'),
    );
  }
}
