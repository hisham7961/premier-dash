/// One page of somebody else that names us: what is odd about it, what it asks for our article, and what a person can do
/// next. Whose right it is stands with the compliance center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../know/brands_drawn.dart' show leading;
import '../parts/asking.dart';
import '../parts/former.dart';
import '../parts/law_link.dart';
import '../parts/lights.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'presence_words.dart';
import 'seen_drawn.dart';

class MentionScreen extends StatelessWidget {
  const MentionScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.reputation',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.mention(id),
          builder: (context, answer) {
            final one = mapOf(answer['data']);
            final called = mapOf(answer['meta'])['called'];

            return Sides.led([
              leading(
                context,
                (grip) => _lead(context, one, called, grip),
                (grip) => _next(context, reader, one, grip),
              ),
              RestsOn(reader, 'mention', id),
              if (one['asks_the_law'] == true || one['law_link'] != null)
                LawQuestion(
                  link: one['law_link'] as String?,
                  reader: reader,
                  keep: reader.mayJudge
                      ? (link) => reader.repository.keepLaw('mentions', id, link)
                      : null,
                ),
              _about(context, one, called),
            ]);
          },
        ),
      ];
    },
  );

  static String _nameOf(Json one) => isolated('${one['title'] ?? one['host']}');

  /// What is odd about it leads, then what was seen, what it asks for our article, and since when it stands there.
  Widget _lead(BuildContext context, Json one, Object? called, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'mentions.$key');
    final state = mapOf(one['state'])['value'];
    final issue = codedOf(strings, one['issue']);
    final (first, last) = (one['first_seen_on'], one['last_seen_on']);
    final price = mapOf(one['price']);
    final amount = Decimal.tryParse('${price['amount']}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          if (issue != null) Text(_nameOf(one), style: context.type.titleSmall),
          Semantics(
            header: true,
            child: LargeSentence(issue ?? _nameOf(one), style: context.type.headlineSmall),
          ),
          Wrap(
            spacing: Space.three,
            runSpacing: Space.one,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              codedChip(context, one['nature'], signalOfNature),
              if (codedOf(strings, one['kind']) case final kind?)
                Text(kind, style: context.type.bodySmall),
              if (issue != null) codedChip(context, one['strength'], signalOfStrength),
              if (state != 'open') codedChip(context, one['state'], signalOfState),
            ],
          ),
          if (webAddress(one['address']) case final address?) AddressLine(address),
          if (amount != null)
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(t('asked'), style: context.type.bodySmall),
                Digits(
                  amount,
                  currency: price['currency'] as String?,
                  decimals: placesOf(price['amount']),
                  style: FigureSize.lead.style(context),
                ),
                if (namesOf(context, calledOf(strings, one['names'], called)) case final names?)
                  Text(names, style: context.type.titleSmall),
              ],
            ),
          if (SeenMonths.isDrawn(first, last))
            SeenMonths(
              first as String?,
              last as String?,
              hue: (hues) => switch (mapOf(one['nature'])['value']) {
                'possible_issue' => hues.amber,
                'question' => hues.sky,
                _ => hues.teal,
              },
            )
          else if (first != null)
            Text(
              presenceSays(context, 'seenOnce', {'day': dayOf(context, first)}),
              style: context.type.bodySmall,
            ),
          // What is read has the whole width: why, and who had answered before. Whose answer it is now stands under it, and
          // while nobody has answered, the line that opens what was answered before.
          if (state != 'open') FormerAnswers(one['answered_before']),
          if (one['because'] case final String why) QuoteText(why),
          AboveGrip(
            grip,
            isRead: true,
            child: state == 'open' ? FormerAnswers(one['answered_before']) : DecidedNote(one),
          ),
        ]),
      ),
    );
  }

  /// What was noticed and what a person can do about it. On the signal only while it is open and this reader may answer.
  Widget _next(BuildContext context, PresenceReader reader, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'mentions.$key');
    final isOpen = mapOf(one['state'])['value'] == 'open';
    final signs = sentencesOf(strings, one['signs']);
    final next = sentenceOf(strings, one['next_step']);

    return Tile(
      rank: isOpen && reader.mayJudge ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(grip, child: Text(t('signs'), style: context.type.titleSmall)),
          if (signs.isEmpty)
            ProseText(t('noSigns'))
          else
            for (final sign in signs) ProseText(sign, style: context.type.titleMedium),
          if (next != null) ...[Text(t('next'), style: context.type.titleSmall), ProseText(next)],
          if (reader.mayJudge) _acts(context, reader, one),
        ]),
      ),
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
      about: _nameOf(one),
      body: body,
      done: t(done),
      asks: (_) => asks,
      send: (said) async {
        await reader.repository.decideMention(id, state, because: said['because'] as String?);

        return null;
      },
    );

    return ActBar(
      firm: isOpen,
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
            about: _nameOf(one),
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

  /// What is told of the page and is not drawn above.
  Widget _about(BuildContext context, Json one, Object? called) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'mentions.$key', args);
    final party = mapOrNull(one['party']);
    final facts = [
      if (Decimal.tryParse('${mapOf(one['price'])['amount']}') == null)
        (t('names'), namesOf(context, calledOf(strings, one['names'], called))),
      (
        t('concerns'),
        namesOf(context, [for (final theme in rowsOf(one['concerns'])) ?codedOf(strings, theme)]),
      ),
      (t('rating'), ratingOf(context, one['rating'])),
      (
        t('foundBy'),
        switch ((one['found_by'], one['added_by'])) {
          ('search', _) => t('bySearch'),
          ('research', _) => t('byResearch'),
          (_, final String name) => t('byPersonOf', {'name': isolated(name)}),
          _ => t('byPerson'),
        },
      ),
      (t('published'), dayOf(context, one['published_on']) ?? strings('strategy.parts.notKnown')),
      (presenceSays(context, 'findings.country'), countryName(strings, one['country'])),
      (presenceSays(context, 'advice.language'), languageName(strings, one['language'])),
      (
        t('party'),
        party == null ? null : isolated(inLanguage(strings, party['name'], party['name_ar']) ?? ''),
      ),
    ];

    return Tile(
      title: t('about'),
      child: Pairs([
        for (final (label, value) in facts)
          if (value != null) (label, value as Object),
      ]),
    );
  }
}
