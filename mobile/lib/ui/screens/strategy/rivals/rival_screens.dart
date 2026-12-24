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
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asking.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'ahead_screens.dart';
import 'rival_words.dart';
import 'rivals_screen.dart' show kindAsked;

const _tabs = ['overview', 'items', 'prices', 'offers', 'changes', 'evidence'];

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
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = RivalReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.rival(widget.id),
          builder: (context, rival) => PartsBelow([
            _Head(rival, reader: reader),
            CenterTabs(
              tabs: [for (final tab in _tabs) (tab, rivalSays(context, 'one.tabs.$tab'))],
              value: _tab,
              onChanged: _go,
            ),
            // Named by the part, so that nothing chosen in one is taken for the other.
            KeyedSubtree(
              key: ValueKey('$_tab $_start'),
              child: PartsBelow(_part(context, reader, rival)),
            ),
          ]),
        ),
      ];
    },
  );

  List<Widget> _part(BuildContext context, RivalReader reader, Json rival) => switch (_tab) {
    'items' || 'prices' => [
      _Items(reader, rival: rival, shows: _tab, start: _start),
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
    'evidence' => [
      _Sightings(reader, rival: rival, start: _start),
      if (reader.mayJudge) const _EnteredOnTheWeb(),
    ],
    _ => _overview(context, reader, rival),
  };

  List<Widget> _overview(BuildContext context, RivalReader reader, Json rival) {
    String t(String key) => rivalSays(context, 'overview.$key');
    final fit = mapOrNull(rival['fit']);

    return [
      _Who(rival, reader: reader),
      if (fit == null)
        NoteBox(lines: [t('noFit')])
      else ...[
        ScoreCard(
          title: t('fit'),
          score: {...fit, 'blockers': const <Object?>[]},
          partName: (key) =>
              codedOf(
                Strings.of(context),
                rowsOf(fit['parts']).where((part) => part['key'] == key).firstOrNull,
              ) ??
              key,
          confidence: mapOrNull(rival['confidence']),
        ),
        // It stands with the figure it is about, before what the figure means.
        if (fit['out_of_date'] != null)
          NoteBox(
            tone: Urgency.warning,
            lines: [?sentenceOf(Strings.of(context), fit['out_of_date'])],
          ),
        ListNote(t('fitNote')),
      ],
      _KnownSides(rival, onOpen: _go),
      _Pages(rival, reader: reader),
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
  const _Head(this.rival, {required this.reader});

  final Json rival;
  final RivalReader reader;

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

    return SectionCard(
      title: name,
      subtitle: codedOf(strings, rival['kind']),
      child: PartsBelow(spacing: 10, [
        Wrap(children: [codedChip(context, rival['state'], signalOfRival)]),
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
        if (compare != null) LinkLine(rivalSays(context, 'one.compare'), compare),
      ]),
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
      title: t('who'),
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
      title: t('title'),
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
        title: t('titles.$shows'),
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
    final gone = dayOf(context, one['gone_since']);
    final last = gone == null
        ? line('last', dayOf(context, one['last_seen_on']))
        : t('goneSince', {'day': gone});
    final ours = t(one['is_beside_ours'] == true ? 'besideOurs' : 'besideNone');
    Widget price(String key, String kind) =>
        FactRow(t('columns.$key'), child: RivalPrice(mapOrNull(prices[kind]), isPlain: true));

    return RowTile(
      title: _nameOf(strings, one),
      lines: [
        [
          ?sentenceOf(strings, one['kind_label']),
          ?sentenceOf(strings, mapOf(one['size'])['said']),
          ?codedOf(strings, one['period']),
        ].join('. '),
        ...switch (shows) {
          'items' => [
            if (one['category'] case final String category) isolated(category),
            ours,
            line('first', dayOf(context, one['first_seen_on'])),
            last,
          ],
          'prices' => [last],
          _ => [
            line('until', dayOf(context, mapOf(prices['offer'])['valid_until']) ?? t('noEnd')),
            ours,
          ],
        },
      ],
      onTap: reader.tap(
        context,
        '/strategy/competitors/${rival['id']}?tab=$shows&item=${one['id']}',
      ),
      children: [
        if (shows != 'items') ...[price('list', 'list'), price('offer', 'offer')],
        if (shows == 'prices')
          for (final kind in const ['from', 'to'])
            if (mapOrNull(prices[kind]) case final some?)
              FactRow(
                rivalSays(context, 'words.price_kinds.$kind'),
                child: RivalPrice(some, isPlain: true),
              ),
      ],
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
      ListNote(t(only == null ? 'note' : 'onlyNote')),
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
          builder: (context, one) => PartsBelow(_parts(context, reader, one)),
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, RivalReader reader, Json one) {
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

    return [
      SectionCard(
        title: _nameOf(strings, one),
        child: PartsBelow(spacing: 0, [
          if (open != null) LinkLine(_nameOf(strings, whose), open),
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
            if (value != null && value.isNotEmpty) FactRow(t(key), value: value),
          if (dayOf(context, one['gone_since']) case final day?) ProseText(t('gone', {'day': day})),
          if (webAddress(one['address']) case final address?)
            FactRow(t('address'), child: AddressLine(address)),
        ]),
      ),
      RowsCard(
        title: t('prices'),
        note: t('pricesNote'),
        empty: t('noPrices'),
        most: 8,
        head: [
          if (history != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
              child: PriceLine(
                title: t('listPrices'),
                readings: history.readings,
                method: [if (history.isConverted) rivalSays(context, 'chart.converted')],
              ),
            ),
        ],
        rows: [for (final price in readings.reversed) _reading(context, reader, one, price)],
      ),
      RowsCard(
        title: t('matches'),
        note: t('matchesNote'),
        empty: t('noMatches'),
        rows: [for (final match in matches) MatchTile(match, reader: reader, isOpened: false)],
        foot: [
          if (judges)
            Padding(
              padding: const EdgeInsets.all(12),
              child: ActBar(firm: false, first: _lay(context, reader)),
            ),
        ],
      ),
      if (reader.mayJudge) const _EnteredOnTheWeb(),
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
            what: '$kind, $day',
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
