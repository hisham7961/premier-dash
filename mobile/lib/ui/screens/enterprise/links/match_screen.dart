/// One question: both sides, what speaks for it and against it, what a yes moves, and the answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart';
import '../enterprise_page.dart';
import 'match_parts.dart';

class MatchScreen extends StatelessWidget {
  const MatchScreen(this.match, {super.key, required this.auth, required this.filters});

  final int match;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.match',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final things = ThingsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$match'),
          rows: 6,
          load: () => things.match(match),
          builder: (context, told) => _Question(
            told,
            acts: ThingActs(Strings.of(context), things),
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
            entity: subject.companies.single['id'],
          ),
        ),
      ];
    },
  );
}

class _Question extends StatelessWidget {
  const _Question(this.match, {required this.acts, required this.opens, required this.entity});

  final Json match;
  final ThingActs acts;
  final VoidCallback? Function(String link) opens;
  final Object? entity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => linkSay(strings, key);
    final touches = mapOrNull(match['touches']);
    final isOpen = touches != null;
    final against = rowsOf(match['against']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: saidBy(strings, match['name']) ?? '',
          note: saidBy(strings, mapOf(match['rule'])['title']),
          head: [
            isOpen
                ? sureChip(strings, match['sureness'])
                : StateChip(saidBy(strings, mapOf(match['state'])['title']) ?? '', Signal.none),
          ],
          foot: [
            if (isOpen && match['may_decide'] == true)
              ActBar(first: acts.yes(match), others: [acts.no(match), acts.another(match)]),
            if (isOpen && match['may_decide'] != true) ProseText(t('mayNotDecide')),
          ],
        ),
        for (final side in const ['ours', 'theirs'])
          RowsCard(
            title: t(side),
            rows: [for (final part in rowsOf(match[side])) PartTile(part, opens: opens)],
          ),
        RowsCard(title: t('speaksFor'), head: [Reasons(rowsOf(match['for']))]),
        if (against.isNotEmpty)
          RowsCard(title: t('speaksAgainst'), head: [Reasons(against, against: true)]),
        if (isOpen)
          RowsCard(
            title: t('moves.title'),
            head: [
              ProseText(strings.plural('enterprise.links.moves.keys', idOf(touches['keys']))),
              for (final one in rowsOf(touches['money']))
                FactRow(
                  saidBy(strings, one['dataset']) ?? '',
                  child: MetricText(Metric.from(one['amount'])),
                ),
              for (final one in rowsOf(touches['rests'])) ProseText(saidBy(strings, one) ?? ''),
              if (rowsOf(touches['money']).isEmpty && rowsOf(touches['rests']).isEmpty)
                ProseText(t('moves.nothing')),
            ],
          ),
        for (final (id, words) in [
          (match['thing'], t('madeOf')),
          if (match['other_thing'] != null && match['other_thing'] != match['thing'])
            (match['other_thing'], t('otherMadeOf')),
        ])
          if (opens('/enterprise/things/$id?entity=$entity') case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(onPressed: open, child: Text(words)),
            ),
      ],
    );
  }
}

/// One record of a side: where it stands, what it goes by there, and what it says of itself.
class PartTile extends StatelessWidget {
  const PartTile(
    this.part, {
    super.key,
    required this.opens,
    this.lines = const [],
    this.chips = const [],
  });

  final Json part;
  final VoidCallback? Function(String link) opens;
  final List<String?> lines;
  final List<Widget> chips;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final open = part['link'] == null ? null : opens('${part['link']}');

    return RowTile(
      title: isolated(partName(strings, part)),
      chips: chips,
      lines: [
        isolated(saidBy(strings, part['origin']) ?? ''),
        if (part['hidden'] != true) saidBy(strings, part['calls']),
        if (part['is_there'] == false) linkSay(strings, 'gone'),
        ...lines,
      ],
      action: open == null ? null : (linkSay(strings, 'openInOdoo'), open),
      children: [
        for (final value in rowsOf(part['values']))
          if (value['key'] != 'name')
            FactRow(saidBy(strings, value['title']) ?? '', child: valueOf(context, value)),
      ],
    );
  }
}
