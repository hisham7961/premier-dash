/// Public pages of others that name us. A fact, a possible issue and a question are told apart, each with the
/// strength of its signs, and nobody is accused, written to or asked to take anything down.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asking.dart';
import '../parts/former.dart';
import '../parts/law_link.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'presence_words.dart';

class ReputationScreen extends StatefulWidget {
  const ReputationScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<ReputationScreen> createState() => _ReputationScreenState();
}

class _ReputationScreenState extends State<ReputationScreen> {
  late final _link = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.reputation',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      _Mentions(
        PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject),
        start: _link.of(subject),
      ),
    ],
  );
}

class _Mentions extends StatefulWidget {
  const _Mentions(this.reader, {required this.start});

  final PresenceReader reader;
  final Map<String, String> start;

  @override
  State<_Mentions> createState() => _MentionsState();
}

class _MentionsState extends State<_Mentions> {
  /// What recurs and what was found in which month. It is of the whole company, whatever the list is narrowed
  /// to, and comes with the list.
  final _whole = ValueNotifier<Json>(const {});

  PresenceReader get _reader => widget.reader;

  @override
  void dispose() {
    _whole.dispose();
    super.dispose();
  }

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final answer = await _reader.repository.mentions(filters, page);
    if (mounted) _whole.value = mapOf(answer['meta']);

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    String t(String key) => presenceSays(context, 'mentions.$key');

    return PartsBelow([
      ListNote(t('subtitle')),
      if (_reader.mayManage)
        ActBar(
          first: actAsking(
            t('add'),
            title: t('addTitle'),
            body: t('addBody'),
            action: t('read'),
            done: t('added'),
            asks: (_) => [
              FormAsk.words('address', t('address'), hint: t('addressHint'), required: true),
            ],
            send: (said) async {
              await _reader.repository.nameAPage('${said['address']}');

              return null;
            },
          ),
        ),
      ValueListenableBuilder(
        valueListenable: _whole,
        builder: (context, meta, _) => _recurring(context, rowsOf(meta['recurring'])),
      ),
      CenterList(
        title: t('title'),
        search: presenceSays(context, 'words'),
        start: {...widget.start, 'q': ?widget.start['words']},
        ask: _ask,
        filters: [
          FormAsk.choice(
            'state',
            presenceSays(context, 'state'),
            wordsOf(context, 'mentions.', ['open', 'looked_at', 'set_aside']),
          ),
          FormAsk.choice('issue', t('issue'), [
            ('any', t('anyIssue'), null),
            ('none', t('noIssue'), null),
            ...wordsOf(context, 'mentions.issues.', issues),
          ]),
          FormAsk.choice(
            'kind',
            presenceSays(context, 'kind'),
            wordsOf(context, 'mentions.kinds.', mentionKinds),
          ),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? presenceSays(context, 'findings.noneSo') : t('none'),
        row: (one) => _row(context, one),
      ),
      ValueListenableBuilder(
        valueListenable: _whole,
        builder: (context, meta, _) => _months(context, rowsOf(meta['months'])),
      ),
    ]);
  }

  Widget _recurring(BuildContext context, List<Json> all) => all.isEmpty
      ? const SizedBox.shrink()
      : NoteBox(
          title: presenceSays(context, 'mentions.recurring'),
          lines: [
            for (final one in all)
              presenceSays(context, 'mentions.concernOn', {
                'label': codedOf(Strings.of(context), one),
                'pages': presenceCounts(context, 'mentions.pagesOf', one['pages']),
                'sites': presenceCounts(context, 'mentions.sitesOf', one['sites']),
              }),
          ],
        );

  Widget _months(BuildContext context, List<Json> months) {
    String t(String key) => presenceSays(context, 'mentions.$key');
    if (months.every((one) => (shareOf(one['pages']) ?? 0) == 0)) return const SizedBox.shrink();

    return Card(
      child: Folded(
        title: t('months'),
        children: [
          ListNote(t('monthsNote')),
          for (final one in months.reversed)
            RowTile(
              title: formatsOf(context).bucket('${one['month']}-01', 'month'),
              children: [
                Facts([
                  (t('found'), countOf(context, one['pages'])),
                  (t('toAsk'), countOf(context, one['to_ask'])),
                ]),
              ],
            ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final names = calledOf(strings, one['names'], one['called']);
    final issue = codedOf(strings, one['issue']);

    return RowTile(
      title: isolated('${one['title'] ?? one['host']}'),
      chips: [
        codedChip(context, one['nature'], signalOfNature),
        if (mapOf(one['state'])['value'] != 'open') codedChip(context, one['state'], signalOfState),
      ],
      lines: [
        [
          ?codedOf(strings, one['kind']),
          if (one['title'] != null) isolated('${one['host']}'),
        ].join('. '),
        if (issue != null) [issue, ?codedOf(strings, one['strength'])].join('. '),
        ratingOf(context, one['rating']),
        if (mapOrNull(one['price']) case final price?)
          if (figureOf(strings, price['amount'], price['currency']) case final amount?)
            presenceSays(context, 'mentions.price', {'price': amount}),
        if (namesOf(context, names) case final said?)
          presenceSays(context, 'called', {'names': said}),
        presenceSays(context, 'seenOnce', {'day': dayOf(context, one['last_seen_on'])}),
      ],
      onTap: _reader.tap(context, '/strategy/reputation?mention=${one['id']}'),
    );
  }
}

/// One page of somebody else that names us: what was seen, how strong that is, and what a person can do next.
/// Whose right it is stands with the compliance center.
class MentionScreen extends StatelessWidget {
  const MentionScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.reputation',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.mention(id),
          builder: (context, answer) {
            final one = mapOf(answer['data']);

            return PartsBelow([
              _head(context, one),
              _signs(context, reader, one),
              if (one['asks_the_law'] == true || one['law_link'] != null)
                LawQuestion(
                  link: one['law_link'] as String?,
                  reader: reader,
                  keep: reader.mayJudge
                      ? (link) => reader.repository.keepLaw('mentions', id, link)
                      : null,
                ),
              _about(context, reader, one, mapOf(answer['meta'])['called']),
            ]);
          },
        ),
      ];
    },
  );

  Widget _head(BuildContext context, Json one) {
    final state = mapOf(one['state'])['value'];

    return SectionCard(
      title: isolated('${one['title'] ?? one['host']}'),
      subtitle: codedOf(Strings.of(context), one['kind']),
      child: PartsBelow(spacing: 8, [
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [
            codedChip(context, one['nature'], signalOfNature),
            if (one['issue'] != null) codedChip(context, one['strength'], signalOfStrength),
            if (state != 'open') codedChip(context, one['state'], signalOfState),
          ],
        ),
        if (webAddress(one['address']) case final address?) AddressLine(address),
        DecidedNote(one),
        if (one['because'] case final String why) QuoteText(why),
        FormerAnswers(one['answered_before']),
      ]),
    );
  }

  Widget _signs(BuildContext context, PresenceReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'mentions.$key');
    final issue = codedOf(strings, one['issue']);

    return SectionCard(
      title: issue ?? t('signs'),
      child: PartsBelow(spacing: 10, [
        if (sentencesOf(strings, one['signs']).isEmpty)
          ProseText(t('noSigns'))
        else
          SaidLines(one['signs'], title: issue == null ? null : t('signs')),
        SaidLines(one['next_step'], title: t('next')),
        if (reader.mayJudge) _acts(context, reader, one),
      ]),
    );
  }

  Widget _acts(BuildContext context, PresenceReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'mentions.$key');
    final isOpen = mapOf(one['state'])['value'] == 'open';
    final isShop = mapOf(one['kind'])['value'] == 'shop' && one['party'] == null;
    PageAct decide(
      String state,
      String label,
      String title,
      List<FormAsk> asks,
      String done, {
      String? body,
    }) => actAsking(
      t(label),
      title: t(title),
      about: isolated('${one['title'] ?? one['host']}'),
      body: body,
      done: t(done),
      asks: (_) => asks,
      send: (said) async {
        await reader.repository.decideMention(id, state, because: said['because'] as String?);

        return null;
      },
    );

    return ActBar(
      first: isOpen
          ? decide('looked_at', 'done', 'doneTitle', [
              FormAsk.words('because', t('note'), lines: 3),
            ], 'isDone')
          : PageAct(t('openAgain'), (_) async {
              final done = t('isOpen');
              await reader.repository.decideMention(id, 'open');

              return done;
            }),
      others: [
        if (isShop)
          actAsking(
            t('toParty'),
            body: t('toPartyBody'),
            done: t('isParty'),
            asks: (_) => [FormAsk.words('name', t('partyName'), required: true)],
            send: (said) async {
              await reader.repository.suggestCompany(id, '${said['name']}');

              return null;
            },
          ),
        if (isOpen)
          decide(
            'set_aside',
            'setAside',
            'setAsideTitle',
            [reasonAsked(strings)],
            'wasSetAside',
            body: t('setAsideBody'),
          ),
      ],
    );
  }

  Widget _about(BuildContext context, PresenceReader reader, Json one, Object? called) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'mentions.$key', args);
    final price = mapOf(one['price']);
    final party = mapOrNull(one['party']);

    return SectionCard(
      title: t('about'),
      child: PartsBelow(spacing: 8, [
        Facts([
          (t('names'), namesOf(context, calledOf(strings, one['names'], called))),
          (
            t('concerns'),
            namesOf(context, [
              for (final theme in rowsOf(one['concerns'])) ?codedOf(strings, theme),
            ]),
          ),
          (t('rating'), ratingOf(context, one['rating'])),
          (t('asked'), figureOf(strings, price['amount'], price['currency'])),
          (presenceSays(context, 'findings.country'), countryName(strings, one['country'])),
          (presenceSays(context, 'advice.language'), languageName(strings, one['language'])),
          (
            t('published'),
            dayOf(context, one['published_on']) ?? strings('strategy.parts.notKnown'),
          ),
          (presenceSays(context, 'first'), dayOf(context, one['first_seen_on'])),
          (presenceSays(context, 'last'), dayOf(context, one['last_seen_on'])),
          (
            t('foundBy'),
            switch ((one['found_by'], one['added_by'])) {
              ('search', _) => t('bySearch'),
              ('research', _) => t('byResearch'),
              (_, final String name) => t('byPersonOf', {'name': isolated(name)}),
              _ => t('byPerson'),
            },
          ),
          (
            t('party'),
            party == null
                ? null
                : isolated(inLanguage(strings, party['name'], party['name_ar']) ?? ''),
          ),
        ]),
        LinkLine(
          t('evidence'),
          () => showEvidence(
            context,
            what: isolated('${one['title'] ?? one['host']}'),
            load: () => reader.repository.evidence('mention', id),
          ),
        ),
      ]),
    );
  }
}
