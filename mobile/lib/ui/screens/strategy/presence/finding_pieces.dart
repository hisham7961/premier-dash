/// What was found on our own sites: the list, the most severe first, and one of them with the page it stands
/// on and what somebody decided about it.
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

/// Of one site, or of all of them. It opens on what is open and says so; without that filter it is everything.
class FindingList extends StatelessWidget {
  const FindingList(this.reader, {super.key, this.site, this.start = const {}});

  final PresenceReader reader;
  final int? site;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    String t(String key) => presenceSays(context, 'findings.$key');

    return PartsBelow(spacing: 8, [
      ListNote(t('subtitle')),
      CenterList(
        title: t('title'),
        start: {'state': 'open', ...start},
        opening: Opening('state', value: 'open', all: 'all', said: t('open')),
        ask: (filters, page) =>
            reader.repository.findings({'state': 'all', ...filters}, page, site: site),
        filters: [
          FormAsk.choice(
            'state',
            presenceSays(context, 'state'),
            wordsOf(context, 'findings.', ['open', 'cleared', 'set_aside', 'all']),
          ),
          FormAsk.choice(
            'severity',
            presenceSays(context, 'severity'),
            wordsOf(context, 'severities.', ['critical', 'high', 'medium', 'low']),
          ),
          FormAsk.choice(
            'nature',
            presenceSays(context, 'nature'),
            wordsOf(context, 'natures.', ['fact', 'possible_issue', 'question']),
          ),
        ],
        none: (filters, {required isNarrowed}) =>
            t(filters.length == 1 && filters['state'] == 'open' ? 'none' : 'noneSo'),
        row: (one) => findingTile(context, reader, one, isOfAll: site == null),
      ),
    ]);
  }
}

Widget findingTile(BuildContext context, PresenceReader reader, Json one, {bool isOfAll = false}) {
  final strings = Strings.of(context);
  final (first, last) = (one['first_seen_on'], one['last_seen_on']);

  return RowTile(
    title: sentenceOf(strings, one['said']) ?? '',
    chips: [
      SeverityChip('${one['severity']}'),
      codedChip(context, one['nature'], signalOfNature),
      if (mapOf(one['state'])['value'] != 'open') codedChip(context, one['state'], signalOfState),
    ],
    lines: [
      if (isOfAll) isolated('${mapOf(one['place'])['host'] ?? ''}'),
      first == last
          ? presenceSays(context, 'seenOnce', {'day': dayOf(context, first)})
          : presenceSays(context, 'seen', {
              'first': dayOf(context, first),
              'last': dayOf(context, last),
            }),
      if (one['asks_the_law'] == true) presenceSays(context, 'asksLaw'),
    ],
    onTap: reader.tap(context, one['link'] as String?),
  );
}

/// One finding: what is so, how sure that is, the page it stands on, and what was decided about it.
class FindingScreen extends StatelessWidget {
  const FindingScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presenceSite',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.finding(id),
          builder: (context, one) => PartsBelow([
            _head(context, reader, one),
            if (one['asks_the_law'] == true || one['law_link'] != null)
              LawQuestion(
                link: one['law_link'] as String?,
                reader: reader,
                keep: reader.mayJudge
                    ? (link) => reader.repository.keepLaw('findings', id, link)
                    : null,
              ),
          ]),
        ),
      ];
    },
  );

  Widget _head(BuildContext context, PresenceReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'findings.$key');
    final said = sentenceOf(strings, one['said']) ?? strings('strategy.parts.notKnown');
    final place = mapOf(one['place']);
    final state = mapOf(one['state'])['value'];

    return SectionCard(
      child: PartsBelow(spacing: 8, [
        Semantics(
          header: true,
          child: ProseText(said, style: Theme.of(context).textTheme.titleMedium),
        ),
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [
            SeverityChip('${one['severity']}'),
            codedChip(context, one['nature'], signalOfNature),
            if (state != 'open') codedChip(context, one['state'], signalOfState),
          ],
        ),
        if (webAddress(one['address']) case final address?) AddressLine(address),
        DecidedNote(one),
        if (one['because'] case final String why) QuoteText(why),
        FormerAnswers(one['answered_before']),
        ConfidenceNote(mapOf(one['confidence'])),
        Facts([
          (t('country'), countryName(strings, one['country'])),
          (presenceSays(context, 'first'), dayOf(context, one['first_seen_on'])),
          (presenceSays(context, 'last'), dayOf(context, one['last_seen_on'])),
          (t('cleared_on'), dayOf(context, one['cleared_on'])),
        ]),
        LinkLine(
          t('evidence'),
          () => showEvidence(
            context,
            what: said,
            load: () => reader.repository.evidence('finding', id),
          ),
        ),
        if (reader.tap(context, '/strategy/presence/${place['id']}') case final open?)
          LinkLine(isolated('${place['host']}'), open),
        if (reader.mayJudge && state == 'open')
          ActBar(
            firm: false,
            first: actAsking(
              t('setAside'),
              title: t('setAsideTitle'),
              about: said,
              body: t('setAsideBody'),
              done: t('wasSetAside'),
              asks: (_) => [reasonAsked(strings)],
              send: (said) async {
                await reader.repository.decideFinding(
                  id,
                  'set_aside',
                  because: '${said['because']}',
                );

                return null;
              },
            ),
          ),
        if (reader.mayJudge && state == 'set_aside')
          ActBar(
            firm: false,
            first: PageAct(t('openAgain'), (_) async {
              final done = t('isOpen');
              await reader.repository.decideFinding(id, 'open');

              return done;
            }),
          ),
      ]),
    );
  }
}
