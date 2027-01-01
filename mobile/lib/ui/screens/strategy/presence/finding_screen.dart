/// One finding on a site of ours: what is wrong, how grave and since when, and what the page itself says.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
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

/// One finding: what is so, how sure that is, the page it stands on, and what was decided about it.
class FindingScreen extends StatelessWidget {
  const FindingScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presenceSite',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.finding(id),
          builder: (context, one) => Sides.led([
            leading(
              context,
              (grip) => _lead(context, reader, one, grip),
              (grip) => RestsOn(reader, 'finding', id, grip: grip),
            ),
            ?_ways(context, reader, one),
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

  Widget _lead(BuildContext context, PresenceReader reader, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    final state = mapOf(one['state'])['value'];
    final (first, last) = (one['first_seen_on'], one['last_seen_on']);
    final isDrawn = SeenMonths.isDrawn(first, last);
    final act = _act(context, reader, one, '$state');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Wrap(
            spacing: Space.three,
            runSpacing: Space.one,
            children: [
              SeverityChip('${one['severity']}'),
              codedChip(context, one['nature'], signalOfNature),
              if (state != 'open') codedChip(context, one['state'], signalOfState),
            ],
          ),
          Semantics(
            header: true,
            child: LargeSentence(
              sentenceOf(strings, one['said']) ?? strings('strategy.parts.notKnown'),
              style: context.type.headlineSmall,
            ),
          ),
          if (webAddress(one['address']) case final address?) AddressLine(address),
          if (countryName(strings, one['country']) case final country?)
            Text(country, style: context.type.bodySmall),
          if (isDrawn)
            SeenMonths(
              first as String?,
              last as String?,
              gone: one['cleared_on'] as String?,
              hue: (hues) => hueOfGravity(one['severity'], hues) ?? hues.sky,
            )
          else if (first != null)
            Text(
              presenceSays(context, 'seenOnce', {'day': dayOf(context, first)}),
              style: context.type.bodySmall,
            ),
          if (dayOf(context, one['cleared_on']) case final day?)
            Pairs([(presenceSays(context, 'findings.cleared_on'), day)]),
          DecidedNote(one),
          if (one['because'] case final String why) QuoteText(why),
          FormerAnswers(one['answered_before']),
          AboveGrip(
            grip,
            child: PartsBelow(spacing: Space.three, [
              ConfidenceNote(mapOf(one['confidence'])),
              if (act != null) ActBar(firm: false, first: act),
            ]),
          ),
        ]),
      ),
    );
  }

  PageAct? _act(BuildContext context, PresenceReader reader, Json one, String state) {
    if (!reader.mayJudge) return null;
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'findings.$key');

    return switch (state) {
      'open' => actAsking(
        t('setAside'),
        title: t('setAsideTitle'),
        about: sentenceOf(strings, one['said']),
        body: t('setAsideBody'),
        done: t('wasSetAside'),
        asks: (_) => [reasonAsked(strings)],
        send: (said) async {
          await reader.repository.decideFinding(id, 'set_aside', because: '${said['because']}');

          return null;
        },
      ),
      'set_aside' => PageAct(t('openAgain'), (_) async {
        final done = t('isOpen');
        await reader.repository.decideFinding(id, 'open');

        return done;
      }),
      _ => null,
    };
  }

  /// On to the site it stands on, and to what could be done about that site: in a piece of its own, so that the ways stand
  /// whatever becomes of the evidence.
  Widget? _ways(BuildContext context, PresenceReader reader, Json one) {
    final place = mapOf(one['place']);
    if (place['id'] == null) return null;
    final advice = reader.tap(context, '/strategy/presence-advice?place=${place['id']}');
    final site = reader.tap(context, '/strategy/presence/${place['id']}');
    if (advice == null && site == null) return null;

    return RowPanel(
      children: [
        if (advice != null)
          EntryRow(name: presenceSays(context, 'site.advice'), goesOn: true, onTap: advice),
        if (site != null) EntryRow(name: isolated('${place['host']}'), goesOn: true, onTap: site),
      ],
    );
  }
}
