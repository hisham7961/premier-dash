/// One question: both sides, what speaks for it and against it, what a yes moves, and the answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/area_pieces.dart' show SmallWords;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart';
import '../enterprise_page.dart';
import '../record_of.dart';
import 'match_parts.dart';
import 'two_sides.dart';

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
    hasSides: true,
    regions: (context, subject) {
      final things = ThingsRepository(subject.desk);

      return [
        RecordSection<Json>(
          subject,
          record: match,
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

    final isTwo = '${mapOf(match['state'])['key']}' != 'proposed' && match['other_thing'] != null;
    Widget lead(Cuts? grip) => Tile(
      rank: Rank.lead,
      title: t('pages.match'),
      // Answered, the piece that grips in says by which rule the two were found.
      about: isOpen || grip == null ? ruleOf(strings, match) : null,
      // An answer that was given is the name of the piece that grips in, and is said there.
      beside: isOpen || grip == null
          ? Builder(
              builder: (context) => Text(
                saidBy(strings, mapOf(isOpen ? match['sureness'] : match['state'])['title']) ?? '',
                style: context.type.titleSmall,
              ),
            )
          : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            FaceToFace(match, isOne: !isOpen && !isTwo),
            if (against.isNotEmpty) Reasons(against, against: true, within: match),
            AboveGrip(grip, child: Reasons(rowsOf(match['for']), within: match)),
          ],
        ),
      ),
    );
    Widget answer(Cuts? grip) => isOpen
        ? _Answer(match, touches: touches, acts: acts, grip: grip)
        : _MadeOf(match, opens: opens, entity: entity, grip: grip);

    final rest = [
      for (final side in const ['ours', 'theirs'])
        if (rowsOf(match[side]).skip(1).toList() case final others when others.isNotEmpty)
          RowPanel(
            title: t(side),
            children: [for (final part in others) PartTile(part, opens: opens)],
          ),
      if (isOpen) _MadeOf(match, opens: opens, entity: entity),
    ];

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: answer, beneath: rest)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), answer(null), ...rest],
          );
  }
}

/// What a yes moves, and the three answers.
class _Answer extends StatelessWidget {
  const _Answer(this.match, {required this.touches, required this.acts, this.grip});

  final Json match;
  final Json touches;
  final ThingActs acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayDecide = match['may_decide'] == true;
    final money = rowsOf(touches['money']);
    final rests = rowsOf(touches['rests']);

    return Tile(
      rank: mayDecide ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(linkSay(strings, 'moves.title'))),
            for (final (at, one) in money.indexed)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Figure(
                    Metric.from(one['amount']),
                    size: at == 0 ? FigureSize.lead : FigureSize.head,
                  ),
                  ProseText(
                    together(strings, [
                      saidBy(strings, one['dataset']) ?? '',
                      if (one['rows'] is int)
                        strings.plural('enterprise.links.moves.rows', idOf(one['rows'])),
                    ]),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
            ProseText(
              [
                strings.plural('enterprise.links.moves.keys', idOf(touches['keys'])),
                for (final one in rests) ?saidBy(strings, one),
              ].join('\n'),
              style: context.type.bodyMedium,
            ),
            if (money.isEmpty && rests.isEmpty)
              ProseText(linkSay(strings, 'moves.nothing'), style: context.type.bodyMedium),
            if (mayDecide) ...[
              ActBar(isEven: true, first: acts.yes(match)),
              ActBar(isEven: true, others: [acts.no(match), acts.another(match)]),
            ] else
              ProseText(linkSay(strings, 'mayNotDecide'), style: context.type.bodyMedium),
          ],
        ),
      ),
    );
  }
}

/// The ways on from both sides: what each is made of, where an answer is taken back too, and its record in Odoo.
class _MadeOf extends StatelessWidget {
  const _MadeOf(this.match, {required this.opens, required this.entity, this.grip});

  final Json match;
  final VoidCallback? Function(String link) opens;
  final Object? entity;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final ways = [
      for (final (id, words, side) in [
        (match['thing'], 'madeOf', 'ours'),
        if (match['other_thing'] != match['thing']) (match['other_thing'], 'otherMadeOf', 'theirs'),
      ])
        if (id != null)
          if (opens('/enterprise/things/$id?entity=$entity') case final open?)
            EntryRow(
              name: linkSay(strings, words),
              about: rowsOf(match[side]).firstOrNull == null
                  ? null
                  : saidBy(strings, rowsOf(match[side]).first['calls']),
              goesOn: true,
              onTap: open,
            ),
      for (final side in const ['ours', 'theirs'])
        if (rowsOf(match[side]).firstOrNull case final part?)
          if (part['link'] != null)
            if (opens('${part['link']}') case final open?)
              EntryRow(
                name: linkSay(strings, 'openInOdoo'),
                about: partName(strings, part),
                goesOn: true,
                onTap: open,
              ),
    ];
    if (ways.isEmpty && grip == null) return const SizedBox.shrink();

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (grip != null)
            BesideGrip(
              grip,
              child: Headline(
                saidBy(strings, mapOf(match['state'])['title']) ?? '',
                about: saidBy(strings, mapOf(match['rule'])['title']),
              ),
            ),
          ...ways,
        ],
      ),
    );
  }
}

/// One record of a side: where it stands, what it goes by there, and what it says of itself under its row.
class PartTile extends StatelessWidget {
  const PartTile(
    this.part, {
    super.key,
    required this.opens,
    this.lines = const [],
    this.state,
    this.lead,
    this.isOpen = false,
    this.whole,
  });

  final Json part;
  final VoidCallback? Function(String link) opens;

  /// What is known of its belonging, first under the row.
  final List<String?> lines;
  final NewsMark? state;
  final Widget? lead;
  final bool isOpen;

  /// The name of the whole: a part that has no other name is known by where it stands.
  final String? whole;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final open = part['link'] == null ? null : opens('${part['link']}');
    final isSeen = part['hidden'] != true;
    final isNamed = !isSeen || part['name'] != null && part['name'] != whole;

    return FoldRow(
      lead: lead,
      isOpen: isOpen,
      name: isolated(isNamed ? partName(strings, part) : saidBy(strings, part['origin']) ?? ''),
      state: state,
      about: together(
        strings,
        <String>[
          if (isNamed) isolated(saidBy(strings, part['origin']) ?? ''),
          if (isSeen) isolated(saidBy(strings, part['calls']) ?? ''),
          if (part['is_there'] == false) linkSay(strings, 'gone'),
        ].where((one) => one.isNotEmpty).toList(),
      ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Pairs([
            for (final value in rowsOf(part['values']))
              if (value['key'] != 'name')
                (saidBy(strings, value['title']) ?? '', valueOf(context, value)),
          ]),
          SmallWords(lines),
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(linkSay(strings, 'openInOdoo'), onPressed: open),
            ),
        ],
      ),
    );
  }
}
