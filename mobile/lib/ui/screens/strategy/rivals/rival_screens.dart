/// One competitor: who they are to us, what they offer, what it costs over time, what is on offer now, what
/// changed, and everything that was seen with what it rests on. And one thing they offer, by itself.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asked_beside.dart';
import '../parts/asking.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'ahead_screens.dart';
import 'rival_words.dart';
import 'rivals_changed.dart';
import 'rivals_drawn.dart';
import 'rivals_screen.dart' show kindAsked;

const _tabs = [
  'overview',
  'fit',
  'who',
  'pages',
  'items',
  'prices',
  'offers',
  'changes',
  'evidence',
];

/// Every side of them but their prices, which are counted by their items.
const _sides = ['product', 'marketing', 'customers', 'market', 'technology', 'claims'];

/// Whom somebody follows can be read, corrected and judged. Whom nobody follows is on record alone.
bool _isFollowed(Json rival) =>
    const {'suggested', 'confirmed'}.contains(mapOf(rival['state'])['value']);

String _nameOf(Strings strings, Json one) =>
    isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');

class RivalScreen extends StatefulWidget {
  const RivalScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;
  final Map<String, String> at;

  @override
  State<RivalScreen> createState() => _RivalScreenState();
}

class _RivalScreenState extends State<RivalScreen> {
  late String _tab = _tabs.contains(widget.at['tab']) ? widget.at['tab']! : _tabs.first;

  /// What the part that opens is narrowed to: by the link, or by the side somebody pressed.
  late Map<String, String> _start = widget.at;

  void _go(String tab, [Map<String, String> start = const {}]) => setState(() {
    _tab = tab;
    _start = start;
  });

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rival',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = RivalReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => reader.repository.rival(widget.id),
          // What moved last and how their prices lie beside ours. The record stands without either.
          builder: (context, rival) => Sides.led([
            AskedBeside(
              record: rival,
              load: () => reader.repository.changes(const {'per_page': '3'}, 1, rival: widget.id),
              builder: (context, moved) => AskedBeside(
                record: rival,
                load: () => reader.repository.beside(rivals: ['${widget.id}']),
                builder: (context, prices) => _opening(context, reader, rival, moved, prices),
              ),
            ),
            _folds(context, reader, rival),
          ]),
        ),
      ];
    },
  );

  /// What changed at them last, and gripping into it their prices beside ours.
  Widget _opening(
    BuildContext context,
    RivalReader reader,
    Json rival,
    Beside moved,
    Beside prices,
  ) {
    final pairs = pairsOf(rowsOf(mapOf(prices.said?['data'])['rows']));
    // Of whom nothing on offer is known there is nothing to lay beside ours, and no place to keep.
    final waits = (shareOf(rival['items']) ?? 0) > 0 ? prices.place(context, height: 120) : null;
    Widget lead([Cuts? grip]) => _Head(
      rival,
      reader: reader,
      moved: moved,
      grip: grip,
      comparesBelow: pairs.isNotEmpty || waits != null,
    );
    Widget below([Cuts? grip]) =>
        PricesBesideOurs(pairs, of: widget.id, reader: reader, grip: grip, instead: waits);
    if (pairs.isEmpty && waits == null) return lead();

    return Gripping.isFor(context)
        ? Gripping(share: 0.4, above: lead, below: below)
        : Sides([lead(), Aside(below())]);
  }

  /// Everything else that is known of them, each part under its name with how much lies in it.
  Widget _folds(BuildContext context, RivalReader reader, Json rival) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, key);
    num count(String side) =>
        rowsOf(rival['dimensions'])
            .where((one) => one['value'] == side)
            .fold<num>(0, (sum, one) => sum + (shareOf(one['count']) ?? 0));
    final seen = _sides.fold<num>(0, (sum, side) => sum + (side == 'product' ? 0 : count(side)));
    final fit = pointsText(strings, mapOf(rival['fit'])['value']);
    final items = shareOf(rival['items']) ?? 0;
    final pages = rowsOf(rival['pages']);
    final disputed = listOf(mapOf(rival['terms'])['disputed']);
    final range = _tab == 'prices' || _tab == 'offers' ? _tab : 'items';
    FoldRow fold(
      String tab,
      String name, {
      String? about,
      String? figure,
      NewsMark? state,
      required WidgetBuilder within,
    }) {
      final isOpen = _tab == tab || (tab == 'items' && range != 'items');

      return FoldRow(
        key: ValueKey('$tab $isOpen ${isOpen ? _start : ''}'),
        name: name,
        about: about,
        state: state,
        figureText: figure,
        isOpen: isOpen,
        within: within,
      );
    }

    return PartsBelow([
      RowPanel(
        children: [
          fold(
            'items',
            t('items.titles.items'),
            figure: countOf(context, items),
            within: (context) => PartsBelow([
              CenterTabs(
                tabs: [
                  for (final tab in const ['items', 'prices', 'offers']) (tab, t('one.tabs.$tab')),
                ],
                value: range,
                onChanged: _go,
              ),
              KeyedSubtree(
                key: ValueKey('$range $_start'),
                child: PartsBelow(_part(context, reader, rival, range)),
              ),
            ]),
          ),
          fold(
            'changes',
            t('one.tabs.changes'),
            about: t('ahead.title'),
            within: (context) => PartsBelow(_part(context, reader, rival, 'changes')),
          ),
          fold(
            'evidence',
            t('seen.title'),
            about: t('seen.note'),
            figure: countOf(context, seen),
            within: (context) => PartsBelow([
              _KnownSides(rival, onOpen: _go),
              ..._part(context, reader, rival, 'evidence'),
            ]),
          ),
        ],
      ),
      RowPanel(
        children: [
          fold(
            'fit',
            t('overview.fit'),
            // That it is of before stands with the figure it is about.
            about: fit == null
                ? t('overview.noFit')
                : sentenceOf(strings, mapOf(rival['fit'])['out_of_date']),
            figure: fit,
            within: (context) => PartsBelow(_closeness(context, rival)),
          ),
          fold(
            'who',
            t('overview.who'),
            about: beside(strings, [
              codedOf(strings, rival['kind']),
              if (rival['scope'] case final String scope) isolated(scope),
            ]),
            // Two answers that wait to be settled are known before anything is opened.
            state: disputed.isEmpty
                ? null
                : NewsMark(
                    rivalSays(context, 'overview.twoAnswers', {
                      'said': beside(strings, [
                        for (final term in disputed) _answersOn(strings, rival, '$term'),
                      ]),
                    }),
                    news: News.watch,
                  ),
            within: (context) => _Who(rival, reader: reader),
          ),
          fold(
            'pages',
            t('read.title'),
            about: pages.isEmpty ? t('directory.noPage') : null,
            figure: pages.isEmpty ? null : countOf(context, pages.length),
            within: (context) => _Pages(rival, reader: reader),
          ),
        ],
      ),
    ]);
  }

  List<Widget> _part(BuildContext context, RivalReader reader, Json rival, String tab) =>
      switch (tab) {
        'items' || 'prices' => [
          _Items(reader, rival: rival, shows: tab, start: _start),
          if (reader.mayJudge) const _EnteredOnTheWeb(),
        ],
        'offers' => [
          _Items(reader, rival: rival, shows: 'offers', start: _start),
          _Sightings(reader, rival: rival, only: 'marketing'),
          if (reader.mayJudge) const _EnteredOnTheWeb(),
        ],
        'changes' => [
          ChangeList(reader, rival: idOf(rival['id']), start: _start),
          OutlookList(reader, rival: idOf(rival['id'])),
        ],
        _ => [
          _Sightings(reader, rival: rival, start: _start),
          if (reader.mayJudge) const _EnteredOnTheWeb(),
        ],
      };

  List<Widget> _closeness(BuildContext context, Json rival) {
    String t(String key) => rivalSays(context, 'overview.$key');
    final fit = mapOrNull(rival['fit']);

    return [
      if (fit == null)
        NoteBox(lines: [t('noFit')])
      else ...[
        ScoreCard(
          // The line it opened from has the same name.
          title: '',
          score: {...fit, 'blockers': const <Object?>[]},
          partName: (key) =>
              codedOf(
                Strings.of(context),
                rowsOf(fit['parts']).where((part) => part['key'] == key).firstOrNull,
              ) ??
              key,
          confidence: mapOrNull(rival['confidence']),
        ),
        ListNote(t('fitNote')),
      ],
    ];
  }
}

/// What is entered on the web, said where somebody would look for it here.
class _EnteredOnTheWeb extends StatelessWidget {
  const _EnteredOnTheWeb();

  @override
  Widget build(BuildContext context) => ListNote(rivalSays(context, 'phone.onTheWeb'));
}

/// Whether they are followed, since when it has been said, and what may be decided about them.
class _Head extends StatelessWidget {
  const _Head(
    this.rival, {
    required this.reader,
    required this.moved,
    required this.comparesBelow,
    this.grip,
  });

  final Json rival;
  final RivalReader reader;

  /// What changed at them last.
  final Beside moved;

  /// Their prices stand under this and lead to the comparison themselves.
  final bool comparesBelow;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'standing.$key', args);
    final id = idOf(rival['id']);
    final state = mapOf(rival['state'])['value'];
    final name = _nameOf(strings, rival);
    final twins = rowsOf(rival['may_be_the_same']);
    final compare = reader.tap(context, '/strategy/comparisons?rivals=$id');

    PageAct decide(
      String decision,
      String note, {
      bool danger = false,
      List<FormAsk> more = const [],
    }) => actAsking(
      t(decision),
      title: t('${decision}Title', {'name': name}),
      body: t(note),
      danger: danger,
      asks: (_) => [...more, reasonAsked(strings)],
      send: (said) => reader.repository.decide(
        id,
        decision,
        because: '${said['because']}',
        into: said['into'] == null ? null : idOf(said['into']),
      ),
      // Two records that were joined are read under the one that stays.
      then: (page, answer) {
        final stands = mapOf(answer)['id'];
        if (stands != null && stands != id) {
          reader.tap(page, '/strategy/competitors/$stands')?.call();
        }
      },
    );

    final mayRead = reader.mayManage && _isFollowed(rival) && rowsOf(rival['pages']).isNotEmpty;
    final judges = reader.mayJudge && state != 'merged';

    final last = rowsOf(moved.said?['data']).firstOrNull;
    final effect = last == null
        ? null
        : reader.tap(context, '/strategy/changes?change=${last['id']}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Semantics(
                header: true,
                child: ProseText(
                  name,
                  style: last == null ? context.type.headlineSmall : context.type.titleMedium,
                ),
              ),
              ProseText(
                beside(strings, [
                  codedOf(strings, rival['kind']),
                  if (state != 'confirmed') codedOf(strings, rival['state']),
                ]),
                style: context.type.bodySmall,
              ),
            ],
          ),
          if (last != null) ...[
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(strings('strategy.phone.rivals.last'), style: context.type.labelLarge),
                Text(
                  sentenceRow(strings, sentenceOf(strings, last['said']) ?? ''),
                  textAlign: readersEdge(context),
                  style: context.type.headlineSmall,
                ),
                ProseText(seenOf(context, last), style: context.type.bodySmall),
              ],
            ),
            ?PriceMoved.of(context, last),
            if (effect != null) LinkLine(rivalSays(context, 'changes.effect'), effect),
          ] else if (moved.said != null)
            ProseText(rivalSays(context, 'changes.none'))
          else if (moved.place(context, height: 96) case final waits?)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(strings('strategy.phone.rivals.last'), style: context.type.labelLarge),
                waits,
              ],
            ),
          if (state != 'confirmed')
            if (rival['state_because'] case final String why) QuoteText(why),
          if (mapOrNull(rival['our_company']) case final ours?)
            ProseText(t('ourCompany', {'name': _nameOf(strings, ours)})),
          if (twins.isNotEmpty) ProseText(t('twins')),
          for (final twin in twins)
            if (reader.tap(context, '/strategy/competitors/${twin['id']}') case final open?)
              LinkLine(isolated('${twin['name']}'), open)
            else
              ProseText(isolated('${twin['name']}')),
          ActBar(
            first: judges && state != 'confirmed'
                ? PageAct(t('confirm'), (_) async {
                    await reader.repository.decide(id, 'confirm');

                    return null;
                  })
                : null,
            others: [
              if (mayRead)
                PageAct(rivalSays(context, 'one.readNow'), (_) async {
                  final answer = await reader.repository.readNow(id);

                  return sentenceOf(strings, answer['said']);
                }),
              if (judges) ...[
                if (_isFollowed(rival)) decide('exclude', 'excludeNote'),
                if (state == 'suggested') decide('reject', 'rejectNote', danger: true),
                if (twins.isNotEmpty)
                  decide(
                    'merge',
                    'mergeNote',
                    danger: true,
                    more: [
                      FormAsk.choice('into', t('into'), [
                        for (final twin in twins)
                          ('${twin['id']}', isolated('${twin['name']}'), twin['domain'] as String?),
                      ], required: true),
                    ],
                  ),
              ],
            ],
          ),
          if (compare != null && !comparesBelow)
            LinkLine(rivalSays(context, 'one.compare'), compare),
        ]),
      ),
    );
  }
}

/// Who they are to us, and who says so. What somebody said goes first, and what was worked out is still told
/// where it differs.
class _Who extends StatelessWidget {
  const _Who(this.rival, {required this.reader});

  final Json rival;
  final RivalReader reader;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'overview.$key', args);
    String word(String family, Object? key) => rivalSays(context, 'words.$family.$key');
    final kind = mapOf(rival['kind']);
    final isSaid = kind['is_said_by_a_person'] == true;
    final worked = kind['worked_out'];
    final markets = [
      for (final code in listOf(rival['markets'])) countryName(strings, code) ?? '$code',
    ];
    final aliases = [for (final one in listOf(rival['aliases'])) isolated('$one')];
    final small = Theme.of(context).textTheme.bodySmall;
    final terms = mapOf(rival['terms']);
    final disputed = listOf(terms['disputed']);
    String termsOf(Json one) => '${word('tax', one['tax'])}. ${word('shipping', one['shipping'])}';
    Widget said(Json one) => ProseText(
      t('saidBy', {
        'name': isolated('${one['by'] ?? t('somebody')}'),
        'day': dayOf(context, one['at']) ?? strings('strategy.parts.notKnown'),
      }),
      style: small,
    );

    return SectionCard(
      // The line it opened from has the same name.
      title: '',
      child: PartsBelow(spacing: 0, [
        FactRow(t('kind'), value: codedOf(strings, kind)),
        if (isSaid)
          said({'by': kind['said_by'], 'at': kind['said_at']})
        else
          ProseText(t('workedOut'), style: small),
        if (sentenceOf(strings, workedKindOfBefore(kind)) case final before?)
          NoteBox(tone: Urgency.warning, lines: [before]),
        if (isSaid && kind['said_because'] is String)
          QuoteText('${kind['said_because']}')
        else
          SaidLines(kind['because'], isQuiet: true),
        if (isSaid && worked != null && worked != kind['value']) ...[
          FactRow(t('reckoned'), value: word('kinds', worked)),
          if (sentenceOf(strings, kind['out_of_date']) case final before?)
            NoteBox(tone: Urgency.warning, lines: [before]),
          SaidLines(kind['worked_out_because'], isQuiet: true),
        ],
        for (final other in rowsOf(kind['also_said'])) ...[
          FactRow(t('alsoSaid'), value: codedOf(strings, other)),
          said(other),
          if (other['because'] case final String why) QuoteText(why),
        ],
        FactRow(
          t('markets'),
          value: markets.isEmpty
              ? strings('strategy.parts.notKnown')
              : formatsOf(context).list(markets),
        ),
        if (rival['scope'] case final String scope) FactRow(t('scope'), value: isolated(scope)),
        FactRow(
          t('terms'),
          value: [
            for (final term in const ['tax', 'shipping'])
              disputed.contains(term)
                  ? t('twoAnswers', {'said': _answersOn(strings, rival, term)})
                  : '${word(term, rival[term])}.',
          ].join(' '),
        ),
        if (terms['said_by'] != null) said({'by': terms['said_by'], 'at': terms['said_at']}),
        if (disputed.isNotEmpty)
          NoteBox(tone: Urgency.warning, lines: [t('termsDisputed')])
        else
          ProseText(t('termsNote'), style: small),
        for (final other in rowsOf(terms['also_said'])) ...[
          FactRow(
            t('alsoSaid'),
            value: [
              termsOf(other),
              if (other['scope'] case final String scope) isolated(scope),
            ].join(' '),
          ),
          said(other),
        ],
        if (aliases.isNotEmpty) FactRow(t('aliases'), value: beside(strings, aliases)),
        if (webAddress(rival['address']) case final address?) ...[
          FactRow(t('address'), child: AddressLine(address)),
        ],
        if (reader.mayJudge) ...[const SizedBox(height: 8), ActBar(others: _acts(context))],
      ]),
    );
  }

  List<PageAct> _acts(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'overview.$key');
    String ask(String key) => rivalSays(context, 'forms.$key');
    final kind = mapOf(rival['kind']);
    final id = idOf(rival['id']);
    final disputed = listOf(mapOf(rival['terms'])['disputed']);
    String? both(String term) => disputed.contains(term)
        ? rivalSays(context, 'overview.twoToSettle', {'said': _answersOn(strings, rival, term)})
        : null;

    return [
      actAsking(
        t('changeKind'),
        body: t('changeKindNote'),
        action: strings('app.save'),
        held: {
          if (kind['is_said_by_a_person'] == true) ...{
            'kind': kind['value'],
            'because': kind['said_because'],
          },
        },
        asks: (answers) => kindAsked(context, answers),
        send: (said) => reader.repository.say(id, {
          'kind': said['kind'],
          if (said['kind'] != null) 'because': said['because'],
        }),
      ),
      actAsking(
        t('changeTerms'),
        body: t('changeTermsNote'),
        action: strings('app.save'),
        held: {
          // What two answers stand on is left open: whoever saves says which one holds.
          for (final key in const ['tax', 'shipping', 'scope'])
            if (!disputed.contains(key)) key: rival[key],
        },
        asks: (_) => [
          FormAsk.choice(
            'tax',
            ask('tax'),
            choicesOf(strings, 'tax', ['included', 'excluded', 'unknown']),
            hint: [?both('tax'), ask('hints.tax')].join(' '),
            required: true,
          ),
          FormAsk.choice(
            'shipping',
            ask('shipping'),
            choicesOf(strings, 'shipping', ['included', 'extra', 'unknown']),
            hint: both('shipping'),
            required: true,
          ),
          FormAsk.words('scope', ask('scope'), hint: ask('hints.scope'), lines: 2),
        ],
        send: (said) => reader.repository.say(id, {'scope': null, ...said}),
      ),
    ];
  }
}

/// The answers that stand against each other on a [term] of their prices, one time each.
String _answersOn(Strings strings, Json rival, String term) => beside(strings, [
  for (final said in {
    for (final one in [rival, ...rowsOf(mapOf(rival['terms'])['also_said'])]) one[term],
  })
    if (said != null && said != 'unknown') strings('strategy.rivals.words.$term.$said'),
]);

/// How much is known of each side of them. What is missing was not seen, which does not mean there is none.
class _KnownSides extends StatelessWidget {
  const _KnownSides(this.rival, {required this.onOpen});

  final Json rival;
  final void Function(String tab, [Map<String, String> start]) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'overview.$key', args);

    return RowsCard(
      title: t('sides'),
      note: t('sidesNote'),
      rows: [
        for (final side in rowsOf(rival['dimensions']))
          if ((shareOf(side['count']) ?? 0) == 0)
            RowTile(
              title: codedOf(strings, side) ?? '',
              lines: [sentenceOf(strings, side['why_none'])],
              quiet: true,
            )
          else
            RowTile(
              title: codedOf(strings, side) ?? '',
              lines: [
                t(const {'product', 'price'}.contains(side['value']) ? 'items' : 'seen', {
                  'n': countOf(context, side['count']),
                }),
                if (dayOf(context, side['last_seen_on']) case final day?) '${t('lastSeen')}: $day',
              ],
              onTap: () => switch (side['value']) {
                'product' => onOpen('items'),
                'price' => onOpen('prices'),
                final value => onOpen('evidence', {'dimension': '$value'}),
              },
            ),
      ],
    );
  }
}

/// The pages of theirs that are read, how each answered last, and those that could not be read with the reason.
class _Pages extends StatelessWidget {
  const _Pages(this.rival, {required this.reader});

  final Json rival;
  final RivalReader reader;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'read.$key', args);
    String ask(String key) => rivalSays(context, 'forms.$key');
    final id = idOf(rival['id']);
    final manages = reader.mayManage && _isFollowed(rival);

    String? lastTime(Json page) {
      final state = mapOrNull(page['state']);

      return state == null || const {'read', 'unchanged'}.contains(state['value'])
          ? null
          : [?codedOf(strings, state), ?sentenceOf(strings, page['reason'])].join(': ');
    }

    return RowsCard(
      // The line it opened from has the same name.
      title: '',
      note: t('note'),
      empty: t('none'),
      most: 8,
      rows: [
        for (final page in rowsOf(rival['pages']))
          RowTile(
            title: isolated('${page['address']}'),
            chips: [
              if (lastTime(page) case final why? when why.isNotEmpty) StateChip(why, Signal.danger),
            ],
            lines: [
              '${codedOf(strings, page['kind']) ?? ''}. ${codedOf(strings, page['found_by']) ?? ''}.',
              page['read_at'] is String
                  ? t('at', {'at': formatsOf(context).dateTime('${page['read_at']}')})
                  : t('never'),
            ],
            acts: [
              if (manages)
                actAsking(
                  t('leave'),
                  title: t('leaveTitle'),
                  about: isolated('${page['address']}'),
                  body: t('leaveNote'),
                  danger: true,
                  send: (_) async {
                    await reader.repository.leave(id, idOf(page['id']));

                    return null;
                  },
                ),
            ],
          ),
      ],
      foot: [
        if (manages)
          Padding(
            padding: const EdgeInsets.all(12),
            child: ActBar(
              firm: false,
              first: actAsking(
                t('add'),
                body: t('addNote'),
                asks: (_) => [
                  FormAsk.words('address', ask('address'), hint: ask('hints.page'), required: true),
                  FormAsk.choice(
                    'kind',
                    ask('pageKind'),
                    choicesOf(strings, 'page_kinds', [
                      'site',
                      'catalogue',
                      'product',
                      'plans',
                      'offers',
                      'news',
                      'app',
                      'channel',
                    ]),
                    required: true,
                  ),
                ],
                send: (said) async {
                  await reader.repository.follow(id, said);

                  return null;
                },
              ),
            ),
          ),
      ],
    );
  }
}

/// What they offer, as a range, as prices or as what is on offer at the moment. An offer price never stands
/// under the word for a list price.
class _Items extends StatelessWidget {
  const _Items(this.reader, {required this.rival, required this.shows, this.start = const {}});

  final RivalReader reader;
  final Json rival;

  /// `items`, `prices` or `offers`.
  final String shows;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'items.$key', args);
    final id = idOf(rival['id']);

    return PartsBelow(spacing: 8, [
      ListNote(t('notes.$shows')),
      CenterList(
        // The line it opened from has the same name.
        title: shows == 'items' ? '' : t('titles.$shows'),
        search: t('search'),
        start: {...start, 'q': ?start['words']},
        ask: (filters, page) =>
            reader.repository.items(id, filters, page, isOnOffer: shows == 'offers'),
        // What is on offer is there today, and leaves nothing out that would be.
        opening: shows == 'offers'
            ? null
            : Opening('gone', all: '1', said: rivalSays(context, 'stillThere')),
        filters: [
          FormAsk.choice(
            'kind',
            t('kind'),
            choicesOf(strings, 'item_kinds', ['product', 'service', 'plan', 'app']),
          ),
          FormAsk.choice('beside_ours', t('columns.beside'), [
            ('1', t('beside.yes'), null),
            ('0', t('beside.no'), null),
          ]),
          FormAsk.choice('gone', t('goneToo'), [('1', t('gone.yes'), null)]),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? strings('strategy.parts.region.narrowed') : t('none.$shows'),
        row: (one) => _row(context, one),
      ),
    ]);
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'items.$key', args);
    String line(String key, String? value) => strings('strategy.know.says.figure', {
      'name': t('columns.$key'),
      'value': value ?? strings('strategy.parts.notKnown'),
    });
    final prices = mapOf(one['prices']);
    final gone = dayInRow(context, one['gone_since']);
    final last = gone == null
        ? line('last', dayInRow(context, one['last_seen_on']))
        : t('goneSince', {'day': gone});
    final ours = t(one['is_beside_ours'] == true ? 'besideOurs' : 'besideNone');
    Widget price(String key, String kind) =>
        FactRow(t('columns.$key'), child: RivalPrice(mapOrNull(prices[kind]), isPlain: true));

    final asked = mapOrNull(prices[shows == 'offers' ? 'offer' : 'list']);

    return EntryRow(
      name: _nameOf(strings, one),
      about: beside(strings, [
        sentenceOf(strings, one['kind_label']),
        sentenceOf(strings, mapOf(one['size'])['said']),
        codedOf(strings, one['period']),
        if (one['category'] case final String category) isolated(category),
      ]),
      figureText: moneyOf(asked?['amount']),
      goesOn: true,
      onTap: reader.tap(
        context,
        '/strategy/competitors/${rival['id']}?tab=$shows&item=${one['id']}',
      ),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final said in [
            if (shows != 'prices') ours,
            if (shows == 'items') line('first', dayInRow(context, one['first_seen_on'])),
            if (shows != 'offers')
              last
            else
              line('until', dayInRow(context, mapOf(prices['offer'])['valid_until']) ?? t('noEnd')),
          ])
            ProseText(said, style: context.type.bodySmall),
          if (shows != 'items') ...[price('list', 'list'), price('offer', 'offer')],
          if (shows == 'prices')
            for (final kind in const ['from', 'to'])
              if (mapOrNull(prices[kind]) case final some?)
                FactRow(
                  rivalSays(context, 'words.price_kinds.$kind'),
                  child: RivalPrice(some, isPlain: true),
                ),
        ],
      ),
    );
  }
}

/// What was seen of them beside items and prices, each with its day and what it rests on. What they or others
/// say of themselves stays a claim, and a rating never stands without how many gave one.
class _Sightings extends StatelessWidget {
  const _Sightings(this.reader, {required this.rival, this.only, this.start = const {}});

  final RivalReader reader;
  final Json rival;

  /// One side of them, where the part is about that side.
  final String? only;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'seen.$key');
    final id = idOf(rival['id']);

    return PartsBelow(spacing: 8, [
      // The line that opens everything seen says its note itself.
      if (only != null) ListNote(t('onlyNote')),
      CenterList(
        title: t(only == null ? 'title' : 'onlyTitle'),
        start: start,
        ask: (filters, page) => reader.repository.sightings(id, filters, page, side: only),
        opening: only == null
            ? Opening('gone', all: '1', said: rivalSays(context, 'stillThere'))
            : null,
        filters: [
          if (only == null) ...[
            FormAsk.choice('dimension', t('side'), choicesOf(strings, 'dimensions', _sides)),
            FormAsk.choice('gone', t('gone'), [('1', t('goneToo'), null)]),
          ],
        ],
        none: (_, {required isNarrowed}) => isNarrowed
            ? strings('strategy.parts.region.narrowed')
            : t(only == null ? 'none' : 'onlyNone'),
        row: (one) => _row(context, one),
      ),
    ]);
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'seen.$key', args);
    String? on(String key, Object? day) => switch (dayOf(context, day)) {
      final told? => t(key, {'day': told}),
      null => null,
    };
    final isRating = one['kind'] == 'rating';
    final says =
        sentenceOf(strings, one['value_label']) ??
        (isRating && one['number'] != null
            ? t(one['unit'] == null ? 'rating' : 'ratingOf', {
                'n': isolated('${one['number']}'),
                'of': isolated('${one['unit']}'),
              })
            : isolated('${one['value'] ?? ''}'));
    final (first, last) = (one['seen_on'], one['last_seen_on']);

    return RowTile(
      title: says,
      chips: [
        if (one['is_a_claim'] == true)
          StateChip(rivalSays(context, 'words.sightings.claim'), Signal.warning),
        if (one['is_by_hand'] == true) StateChip(t('byHand'), Signal.none),
      ],
      lines: [
        beside(strings, [
          sentenceOf(strings, one['kind_label']),
          codedOf(strings, one['topic']),
          if (mapOrNull(one['item']) case final item?) isolated('${item['name']}'),
          countryName(strings, one['place']),
        ]),
        if (isRating)
          one['sample'] == null
              ? t('noSample')
              : t('sample', {'n': countOf(context, one['sample'])}),
        if (one['is_a_claim'] == true) sentenceOf(strings, one['claim_note']),
        [
          ?on('published', one['published_on']),
          ?on('happened', one['happened_on']),
          ?on('until', one['valid_until']),
          if (first == last)
            ?on('on', first)
          else
            t('between', {'from': dayOf(context, first), 'to': dayOf(context, last)}),
          ?on('goneSince', one['gone_since']),
        ].join(' '),
      ],
      children: [
        SaidLines(one['doubts'], isInTheWay: true, isQuiet: true),
        LinkLine(
          strings('strategy.parts.evidence.open'),
          () => showEvidence(
            context,
            what: says,
            load: () => reader.repository.evidence(idOf(rival['id']), 'sighting', one['id']),
          ),
        ),
      ],
    );
  }
}

/// One thing they offer: what is known of it, its prices over time with every reading, and which of our
/// offers it stands beside.
class RivalItemScreen extends StatelessWidget {
  const RivalItemScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.rival,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int rival;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rival',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = RivalReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () async {
            // Whose it is and whether anybody follows them stands on their own record.
            final (one, whose) = await (
              reader.repository.item(rival, id),
              reader.repository.rival(rival),
            ).wait;

            return {...one, 'rival': whose};
          },
          builder: (context, one) {
            final offers = [
              for (final match in rowsOf(one['matches']))
                if (mapOf(match['state'])['value'] != 'refused') '${match['offer_key']}',
            ];
            if (offers.isEmpty) return Sides.led(_parts(context, reader, one, null));

            // How far apart they are is worked out for the offers it is laid beside.
            return AskedBeside(
              record: one,
              load: () => reader.repository.beside(offers: offers, rivals: ['$rival']),
              builder: (context, prices) => Sides.led(_parts(context, reader, one, prices)),
            );
          },
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, RivalReader reader, Json one, Beside? prices) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'item.$key', args);
    final whose = mapOf(one['rival']);
    final judges = reader.mayJudge && _isFollowed(whose);
    final open = reader.tap(context, '/strategy/competitors/$rival');
    List<String> words(Object? all) => [for (final word in listOf(all)) isolated('$word')];
    final features = words(one['features']);
    final readings = rowsOf(one['history']);
    final history = historyOf(readings);
    final matches = rowsOf(one['matches']);

    final pairs = [
      for (final pair in pairsOf(rowsOf(mapOf(prices?.said?['data'])['rows'])))
        if ('${mapOf(pair.cell['item'])['id']}' == '$id') pair,
    ];
    final waits = [
      for (final match in matches)
        if (mapOf(match['state'])['value'] == 'suggested' && reader.mayJudge) match,
    ];
    final asked = waits.firstOrNull;
    final settled = [
      for (final match in matches)
        if (match != asked) match,
    ];
    final now = readings.lastOrNull;
    // An offer of the last day stands beside the list price and never under its word.
    final onOffer = readings
        .where((one) => one['kind'] == 'offer' && one['seen_on'] == now?['seen_on'])
        .lastOrNull;

    Widget lead([Cuts? grip]) => Tile(
      rank: Rank.lead,
      grip: grip,
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Semantics(
                header: true,
                child: ProseText(_nameOf(strings, one), style: context.type.titleLarge),
              ),
              if (open != null)
                LinkLine(_nameOf(strings, whose), open)
              else
                ProseText(_nameOf(strings, whose), style: context.type.bodySmall),
            ],
          ),
          if (dayOf(context, one['gone_since']) case final day?) ProseText(t('gone', {'day': day})),
          // How far it lies from ours answers first; the day and the course of the price follow.
          for (final (at, pair) in pairs.indexed)
            PairLane(
              pair,
              widest: widestOf(pairs),
              name: strings('strategy.phone.rivals.besideOffer', {
                'name': _nameOf(strings, pair.offer),
              }),
              isLed: at == 0,
            ),
          ?prices?.place(context, height: 56),
          if (now == null)
            ProseText(t('noPrices'))
          else if (history == null || byMonth(history.readings).length < 2)
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(moneyOf(now['amount']) ?? '', style: FigureSize.high.style(context)),
                ProseText(
                  beside(strings, [
                    sentenceOf(strings, now['kind_label']),
                    if (dayOf(context, now['seen_on']) case final day?)
                      rivalSays(context, 'price.seen', {'day': day}),
                  ]),
                  style: context.type.bodySmall,
                ),
              ],
            ),
          if (history != null)
            PriceLine(
              title: t('listPrices'),
              readings: history.readings,
              method: [if (history.isConverted) rivalSays(context, 'chart.converted')],
            ),
          if (onOffer != null)
            NameAndFigure(
              least: 90,
              way: Directionality.of(context),
              children: [
                Text(sentenceOf(strings, onOffer['kind_label']) ?? ''),
                Text(moneyOf(onOffer['amount']) ?? '', style: context.type.titleMedium),
              ],
            ),
        ]),
      ),
    );
    Widget question([Cuts? grip]) => Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(strings('strategy.phone.rivals.same'), style: context.type.titleSmall),
          ),
          MatchTile(asked!, reader: reader, isOpened: false, isAsked: true),
        ]),
      ),
    );

    return [
      if (asked == null)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: question)
      else
        Sides([lead(), Aside(question())]),
      if (settled.isNotEmpty || judges || matches.isEmpty)
        RowsCard(
          title: t('matches'),
          note: t('matchesNote'),
          // One that is asked about over it stands beside ours already.
          empty: matches.isEmpty ? t('noMatches') : null,
          rows: [for (final match in settled) MatchTile(match, reader: reader, isOpened: false)],
          foot: [
            if (judges)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.three),
                child: ActBar(firm: false, first: _lay(context, reader)),
              ),
          ],
        ),
      RowPanel(
        children: [
          if (readings.isNotEmpty)
            FoldRow(
              name: t('prices'),
              about: t('pricesNote'),
              figureText: countOf(context, readings.length),
              within: (context) => PartsBelow(spacing: 0, [
                for (final price in readings.reversed) _reading(context, reader, one, price),
              ]),
            ),
          FoldRow(
            name: strings('strategy.phone.rivals.about'),
            about: beside(strings, [
              sentenceOf(strings, one['kind_label']),
              if (one['brand'] case final String brand) isolated(brand),
              sentenceOf(strings, mapOf(one['size'])['said']),
            ]),
            within: (context) => PartsBelow(spacing: Space.two, [
              Pairs([
                for (final (key, value) in [
                  ('kind', sentenceOf(strings, one['kind_label'])),
                  ('brand', one['brand'] as String?),
                  ('category', one['category'] as String?),
                  ('size', sentenceOf(strings, mapOf(one['size'])['said']) ?? t('noSize')),
                  ('period', codedOf(strings, one['period'])),
                  ('gtin', mapOf(one['identifiers'])['gtin'] as String?),
                  ('features', features.isEmpty ? t('noFeatures') : beside(strings, features)),
                  ('limits', beside(strings, words(one['limits']))),
                  (
                    'seen',
                    t('fromTo', {
                      'from': dayOf(context, one['first_seen_on']),
                      'to': dayOf(context, one['last_seen_on']),
                    }),
                  ),
                ])
                  if (value != null && value.isNotEmpty) (t(key), value),
              ]),
              if (webAddress(one['address']) case final address?) AddressLine(address),
            ]),
          ),
          if (reader.mayJudge)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: Space.three),
              child: _EnteredOnTheWeb(),
            ),
        ],
      ),
    ];
  }

  Widget _reading(BuildContext context, RivalReader reader, Json item, Json price) {
    final strings = Strings.of(context);
    final day = dayOf(context, price['seen_on']) ?? strings('strategy.parts.notKnown');
    final kind = sentenceOf(strings, price['kind_label']) ?? '';

    return RowTile(
      title: day,
      lines: [
        kind,
        '${codedOf(strings, price['tax']) ?? ''}. ${codedOf(strings, price['shipping']) ?? ''}',
        whereOf(strings, price),
      ],
      children: [
        RivalPrice(price, isPlain: true),
        LinkLine(
          strings('strategy.parts.evidence.open'),
          () => showEvidence(
            context,
            what: beside(strings, [kind, day]),
            load: () => reader.repository.evidence(rival, 'price', price['id']),
          ),
        ),
      ],
    );
  }

  /// Lays it beside an offer of ours by hand. Our offers are asked for when somebody wants to.
  PageAct _lay(BuildContext context, RivalReader reader) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'item.$key');

    return PageAct.asking(t('match'), (page) async {
      final offers = rowsOf(mapOf((await reader.repository.beside())['meta'])['offers_to_choose']);
      if (!page.mounted) return;
      await actAsking(
        t('match'),
        body: t('matchNote'),
        action: strings('app.save'),
        asks: (answers) => [
          FormAsk.choice('offer', t('ourOffer'), [
            for (final offer in offers) ('${offer['key']}', _nameOf(strings, offer), null),
          ], required: true),
          FormAsk.choice(
            'verdict',
            t('verdict'),
            choicesOf(strings, 'verdicts', ['exact', 'substitute', 'refused']),
            required: true,
          ),
          if (answers['verdict'] == 'refused') reasonAsked(strings, label: t('because')),
        ],
        send: (said) async {
          await reader.repository.judge(
            offer: said['offer'],
            item: id,
            verdict: '${said['verdict']}',
            because: said['verdict'] == 'refused' ? '${said['because']}' : null,
          );

          return null;
        },
      ).form!(page);
    });
  }
}
