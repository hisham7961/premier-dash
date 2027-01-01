/// What was found on our own sites: the list, the most severe first, and one of them with the page it stands
/// on and what somebody decided about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../parts/lights.dart';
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

    return CenterList(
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
      notes: (_) => [t('subtitle')],
      row: (one) => findingRow(context, reader, one, isOfAll: site == null),
      leads: (context, rows, about) => PartsBelow(spacing: Space.two, [
        about.line(),
        // How severe they are is said once, at the head of those it is true of.
        for (final severity in const ['critical', 'high', 'medium', 'low'])
          if ([
                for (final one in rows)
                  if (one['severity'] == severity) one,
              ]
              case final some when some.isNotEmpty)
            _panel(context, severity, some),
      ]),
    );
  }

  /// All that is as severe as this. Where all of it was seen over the same days, those stand once at its head.
  Widget _panel(BuildContext context, String severity, List<Json> some) {
    final days = {for (final one in some) _seen(context, one)};
    final isOnce = some.length > 1 && days.length == 1;

    return RowPanel(
      title: presenceSays(context, 'severities.$severity'),
      about: isOnce ? days.single : null,
      beside: ExcludeSemantics(child: PointLight(hueOfGravity(severity, context.hues))),
      children: [
        for (final one in some)
          findingRow(context, reader, one, isOfAll: site == null, saysDays: !isOnce),
      ],
    );
  }
}

String _seen(BuildContext context, Json one) {
  final (first, last) = (one['first_seen_on'], one['last_seen_on']);
  String? day(Object? on) => dayOf(context, on);

  return first == last
      ? presenceSays(context, 'seenOnce', {'day': day(first)})
      : presenceSays(context, 'seen', {'first': day(first), 'last': day(last)});
}

/// What was found, what kind of thing it is and since when it is seen.
Widget findingRow(
  BuildContext context,
  PresenceReader reader,
  Json one, {
  bool isOfAll = false,
  bool saysDays = true,
}) {
  final strings = Strings.of(context);
  final open = reader.tap(context, one['link'] as String?);
  final said = sentenceOf(strings, one['said']) ?? '';

  return EntryRow(
    name: strings.isArabic ? isolateFiguresInProse(said) : said,
    about: [
      beside(strings, [
        codedOf(strings, one['nature']),
        if (mapOf(one['state'])['value'] != 'open') amidLine(codedOf(strings, one['state'])),
        if (isOfAll) isolated('${mapOf(one['place'])['host'] ?? ''}'),
        if (one['asks_the_law'] == true) amidLine(presenceSays(context, 'asksLaw')),
      ]),
      if (saysDays) _seen(context, one),
    ].join('\n'),
    goesOn: open != null,
    onTap: open,
  );
}
