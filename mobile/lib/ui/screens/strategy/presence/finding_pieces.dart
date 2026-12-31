/// What was found on our own sites: the list, the most severe first, and one of them with the page it stands
/// on and what somebody decided about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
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
