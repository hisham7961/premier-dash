/// Who could take which place on the way from the maker to the buyer, the first that waits for a word, a business as a row,
/// and what one of them is judged by.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart' show listOf, mapOf, mapOrNull;
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../kit/rows.dart' as kit show EntryRow;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/charts.dart' show Bead, Beads, PartFields, WayStop, WayThreads;
import '../parts/coded.dart';
import '../parts/lights.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow, beside;
import 'market_desk.dart';

/// From who makes a thing to who sells it, and last whoever does several of these with the company.
const _way = ['manufacturer', 'supplier', 'distributor', 'reseller', 'marketplace', 'partner'];

int _onTheWay(Object? role) => switch (_way.indexOf('$role')) {
  -1 => _way.length,
  final at => at,
};

/// What it could be for us, by its place on the way. That it competes with us is said apart.
List<Json> rolesOf(Json one) => [
  for (final role in rowsOf(one['roles']))
    if (role['value'] != 'competitor') role,
]..sort((one, other) => _onTheWay(one['value']).compareTo(_onTheWay(other['value'])));

/// Still on the list: not left out, and not found to be somebody else.
bool isStillMeant(Json one) => !const ['excluded', 'rejected'].contains(wordOf(one['state']));

/// A ring while nobody said yes to it, full where somebody did, and amber where it competes with us as well.
(HueStep, Bead) markOfPartner(BuildContext context, Json one) => (
  !isStillMeant(one)
      ? context.hues.petrol
      : one['is_a_competitor_too'] == true
      ? context.hues.amber
      : context.hues.teal,
  wordOf(one['state']) == 'suggested' ? Bead.ahead : Bead.done,
);

/// Those with a score first, then those too little is known of, then what was put aside under its own word.
Map<String, List<Json>> partnersByStanding(List<Json> rows) {
  String of(Json one) => !isStillMeant(one)
      ? wordOf(one['state'])
      : mapOf(one['fit'])['value'] == null
      ? 'unscored'
      : 'scored';
  final groups = <String, List<Json>>{'scored': [], 'unscored': []};
  for (final one in rows) {
    (groups[of(one)] ??= []).add(one);
  }

  return groups..removeWhere((_, some) => some.isEmpty);
}

/// How much of what counts is known, as the server says it.
String knownOfFit(MarketDesk desk, Json one) =>
    desk.says(desk.t('ranking.known'), shareText(mapOf(one['fit'])['coverage']) ?? desk.notKnown);

/// Every place on the way from the maker to the buyer, a thread for each country: who hangs where, and where nobody does.
/// A stop narrows the list to its role.
class PartnersOnTheWay extends StatelessWidget {
  const PartnersOnTheWay(
    this.partners, {
    super.key,
    required this.desk,
    required this.isWhole,
    required this.onRole,
    required this.onSearch,
    this.grip,
  });

  final List<Json> partners;
  final MarketDesk desk;

  /// All that there are stand here. Before that nobody says that a place is open.
  final bool isWhole;
  final void Function(String role) onRole;
  final VoidCallback? onSearch;
  final Cuts? grip;

  /// More threads than this have no room beside the names of the stops: the last one gathers what is left.
  static const _most = 4;

  static bool _isIn(Json one, String? code) => code == null
      ? rowsOf(one['markets']).isEmpty
      : rowsOf(one['markets']).any((place) => place['code'] == code);

  @override
  Widget build(BuildContext context) => Tile(
    title: desk.t('partners.threads'),
    about: desk.t('partners.subtitle'),
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final places = <String, Json>{
          for (final one in partners)
            for (final place in rowsOf(one['markets'])) '${place['code']}': place,
        };
        int many(String code) => partners.where((one) => _isIn(one, code)).length;
        final codes = places.keys.toList()..sort((one, other) => many(other).compareTo(many(one)));
        final hasNowhere = partners.any((one) => _isIn(one, null));
        final room = _most - (hasNowhere ? 1 : 0);
        final alone = codes.length <= room ? codes : codes.take(room - 1).toList();
        final threads = <(String, bool Function(Json))>[
          for (final code in alone) (desk.name(places[code]), (one) => _isIn(one, code)),
          if (codes.length > alone.length)
            (
              desk.t('phone.elsewhere'),
              (one) => codes.skip(alone.length).any((code) => _isIn(one, code)),
            ),
          if (hasNowhere) (desk.notKnown, (one) => _isIn(one, null)),
        ];
        final roles = <String, String>{
          if (isWhole)
            for (final (role, name, _) in desk.options('roles'))
              if (role != 'competitor') role: name,
          for (final one in partners)
            for (final role in rolesOf(one)) '${role['value']}': desk.label(role) ?? '',
        };
        final stops = roles.keys.toList()
          ..sort((one, other) => _onTheWay(one).compareTo(_onTheWay(other)));
        List<Json> taking(String role) => [
          for (final one in partners)
            if (rolesOf(one).any((own) => own['value'] == role)) one,
        ];
        bool has(bool Function(Json) test) => partners.any(test);
        final hues = context.hues;

        return PartsBelow(spacing: Space.three, [
          WayThreads(
            places: [for (final (name, _) in threads) name],
            stops: [
              for (final role in stops)
                WayStop(
                  roles[role]!,
                  [
                    for (final (_, isHere) in threads)
                      [
                        for (final one in taking(role))
                          if (isHere(one)) markOfPartner(context, one),
                      ],
                  ],
                  about: taking(role).isEmpty ? desk.t('partners.nobody') : null,
                  says: taking(role).isEmpty
                      ? desk.t('partners.nobody')
                      : beside(desk.strings, [
                          for (final one in taking(role)) isolated(desk.name(one)),
                        ]),
                  onTap: taking(role).isEmpty || stops.length < 2 ? null : () => onRole(role),
                ),
            ],
          ),
          Wrap(
            spacing: Space.three,
            runSpacing: Space.one,
            children: [
              for (final (words, mark, isHere) in [
                (
                  desk.t('partners.kept'),
                  (hues.teal, Bead.done),
                  has((one) => wordOf(one['state']) != 'suggested'),
                ),
                (
                  desk.t('partners.suggestedOne'),
                  (hues.teal, Bead.ahead),
                  has((one) => wordOf(one['state']) == 'suggested'),
                ),
                (
                  desk.t('partners.competitorToo'),
                  (hues.amber, Bead.done),
                  has((one) => one['is_a_competitor_too'] == true),
                ),
              ])
                if (isHere)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.one,
                    children: [
                      Beads(size: 12, [mark]),
                      Flexible(child: Text(words, style: context.type.bodySmall)),
                    ],
                  ),
            ],
          ),
          AboveGrip(
            grip,
            child: onSearch == null
                ? null
                : Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: WordLink.on(desk.t('partners.toResearch'), onPressed: onSearch),
                  ),
          ),
        ]);
      },
    ),
  );
}

/// The first that was only suggested: what it was taken for, where, and why. The word on it is given on its own page.
class FirstPartner extends StatelessWidget {
  const FirstPartner(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final MarketDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: desk.mayJudge ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.two, [
        BesideGrip(
          grip,
          child: Text(desk.label(one['state']) ?? '', style: context.type.titleSmall),
        ),
        MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.25,
          child: NameText(isolated(desk.name(one)), style: context.type.titleLarge),
        ),
        Text(
          beside(desk.strings, [
            desk.labels(rolesOf(one)) ?? '',
            ?desk.names(rowsOf(one['markets'])),
          ]),
          style: context.type.bodySmall,
        ),
        if ([for (final role in rolesOf(one)) ...sentencesOf(desk.strings, role['why'])].firstOrNull
            case final why?)
          ProseText(why),
        if (desk.tap(context, '/strategy/partners/${one['id']}') case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(
              desk.t(desk.mayJudge ? 'phone.openPartner' : 'phone.seePartner'),
              onPressed: open,
            ),
          ),
      ]),
    ),
  );
}

/// Those that stand alike, and once under their heading what all of them share.
class PartnersOfOneStanding extends StatelessWidget {
  const PartnersOfOneStanding(
    this.partners, {
    super.key,
    required this.desk,
    required this.standing,
    this.foot,
  });

  final List<Json> partners;
  final MarketDesk desk;
  final String standing;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final isPutAside = !isStillMeant(partners.first);
    final known = {for (final one in partners) knownOfFit(desk, one)};
    final isShared = standing != 'scored' && partners.length > 1 && known.length == 1;

    return RowPanel(
      title: isPutAside
          ? desk.label(partners.first['state'])
          : standing == 'scored'
          ? desk.t('partners.title')
          : desk.t('ranking.noScore'),
      about: isShared ? known.single : null,
      foot: foot,
      children: [
        for (final one in partners)
          PartnerRow(one, desk: desk, saysState: !isPutAside, saysKnown: !isShared),
      ],
    );
  }
}

/// A business: its name, how far it would do as the three parts of its score, what it could be and where it works.
class PartnerRow extends StatelessWidget {
  const PartnerRow(
    this.one, {
    super.key,
    required this.desk,
    this.saysState = true,
    this.saysKnown = true,
  });

  final Json one;
  final MarketDesk desk;

  /// Whether the heading over it has not said so already.
  final bool saysState;
  final bool saysKnown;

  @override
  Widget build(BuildContext context) {
    final fit = mapOf(one['fit']);
    final points = pointsText(desk.strings, fit['value']);
    final roles = desk.labels(rolesOf(one));

    return kit.EntryRow(
      name: isolated(desk.name(one)),
      lead: Beads(size: 12, [markOfPartner(context, one)]),
      figureText: points == null
          ? null
          : desk.strings('strategy.parts.score.of', {'value': points}),
      about: beside(desk.strings, [
        if (saysState) desk.label(one['state']) ?? '',
        if (one['is_a_competitor_too'] == true)
          saysState ? amidLine(desk.t('partners.competitorToo')) : desk.t('partners.competitorToo'),
        // Over the others their heading says it.
        if (!saysState && points == null)
          one['is_a_competitor_too'] == true
              ? amidLine(desk.t('ranking.noScore'))
              : desk.t('ranking.noScore'),
      ]),
      beneath: PartsBelow(spacing: Space.one, [
        quietly(context, [
          roles,
          desk.says(desk.t('form.worksIn'), desk.names(rowsOf(one['markets'])) ?? desk.notKnown),
          if (saysKnown) knownOfFit(desk, one),
        ]),
        if (rowsOf(fit['parts']) case final parts when parts.isNotEmpty) FitFields(parts),
      ]),
      onTap: desk.tap(context, '/strategy/partners/${one['id']}'),
      goesOn: true,
    );
  }
}

/// The parts of a score as low fields: how far each reaches, and hatched where nothing is known of it.
class FitFields extends StatelessWidget {
  const FitFields(this.parts, {super.key});

  final List<Json> parts;

  @override
  Widget build(BuildContext context) => PartFields(high: Space.three, [
    for (final part in parts)
      (weight: shareOf(part['weight'])?.toDouble() ?? 0, value: shareOf(part['value'])?.toDouble()),
  ]);
}

/// A yes whose paper has run out is no longer one.
bool isSettled(Json check) => wordOf(check['answer']) != 'unknown' && check['has_run_out'] != true;

/// Labels in one line, of which only the first keeps its capital.
String amidEach(Strings strings, List<String> labels) => beside(strings, [
  for (final (index, label) in labels.indexed) index == 0 ? label : amidLine(label),
]);

/// How a point stands: full where it is answered with yes, full and coral where with no, hatched where its paper has run
/// out, and a ring while nobody has said anything.
(HueStep?, Bead) markOfPoint(BuildContext context, Json check) => switch (wordOf(check['answer'])) {
  _ when check['has_run_out'] == true => (context.hues.amber, Bead.amiss),
  'yes' => (context.hues.teal, Bead.done),
  'no' => (context.hues.coral, Bead.done),
  _ => (null, Bead.ahead),
};

/// Those a paper has to prove first, then those that rest on what somebody knows or sees.
List<(String, List<Json>)> pointsByGround(Json one) {
  final checks = rowsOf(one['checks']);

  return [
    (
      'onPaper',
      [
        for (final check in checks)
          if (check['needs_a_paper'] == true) check,
      ],
    ),
    (
      'byWord',
      [
        for (final check in checks)
          if (check['needs_a_paper'] != true) check,
      ],
    ),
  ].where((some) => some.$2.isNotEmpty).toList();
}

/// Who it is, and how many of the points somebody has settled: a large mark for each, those on paper apart.
class PartnerLead extends StatelessWidget {
  const PartnerLead(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final MarketDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    title: desk.labels(rolesOf(one)),
    about: desk.names(rowsOf(one['markets'])),
    child: Builder(
      builder: (context) {
        final checks = rowsOf(one['checks']);
        final small = context.type.bodySmall;
        bool has(bool Function(Json) test) => checks.any(test);
        final hasRunOut = has((check) => check['has_run_out'] == true);

        return PartsBelow(spacing: Space.four, [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: PartsBelow(spacing: Space.one, [
              NameText(isolated(desk.name(one)), style: context.type.headlineSmall),
              if (one['is_a_competitor_too'] == true)
                NewsMark(desk.t('partners.competitorToo'), news: News.watch),
            ]),
          ),
          MergeSemantics(
            child: Wrap(
              crossAxisAlignment: WrapCrossAlignment.end,
              spacing: Space.two,
              children: [
                Digits(
                  Decimal.tryParse(checks.where(isSettled).length),
                  style: FigureSize.lead.style(context),
                ),
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: Text(
                    desk.t('partner.ofThese', {'of': desk.count(checks.length)}),
                    style: context.type.titleSmall,
                  ),
                ),
              ],
            ),
          ),
          LayoutBuilder(
            builder: (context, room) {
              const beside = 5;
              final half = (room.maxWidth - Space.four) / 2;
              final size = ((half - Space.two * (beside - 1)) / beside).clamp(20.0, 32.0);

              return Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.four,
                children: [
                  for (final (ground, some) in pointsByGround(one))
                    Expanded(
                      child: PartsBelow(spacing: Space.two, [
                        Text(desk.t('partner.$ground'), style: small),
                        Beads(size: size.floorToDouble(), [
                          for (final check in some) markOfPoint(context, check),
                        ]),
                      ]),
                    ),
                ],
              );
            },
          ),
          AboveGrip(
            grip,
            child: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                for (final (words, mark) in [
                  for (final (answer, name, _) in desk.options('answers'))
                    if (has(
                      (check) => check['has_run_out'] != true && wordOf(check['answer']) == answer,
                    ))
                      (
                        name,
                        markOfPoint(context, {
                          'answer': {'value': answer},
                        }),
                      ),
                  if (hasRunOut) (desk.t('phone.noLongerHolds'), (context.hues.amber, Bead.amiss)),
                ])
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.one,
                    children: [
                      Beads(size: 12, [mark]),
                      Flexible(child: Text(words, style: small)),
                    ],
                  ),
              ],
            ),
          ),
        ]);
      },
    ),
  );
}

/// What it waits for: a word on whether it is what it was taken for, the next point nobody has settled, or nothing, with
/// why it was put aside. Lime only while this reader can take the step.
class PartnerNext extends StatelessWidget {
  const PartnerNext(
    this.one, {
    super.key,
    required this.desk,
    required this.next,
    this.acts,
    this.grip,
  });

  final Json one;
  final MarketDesk desk;

  /// The point that is asked next, or null where none is.
  final Json? next;
  final Widget? acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final isSuggested = wordOf(one['state']) == 'suggested';
    final waits = isSuggested || next != null;

    return Tile(
      rank: acts != null && waits ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall;

          return PartsBelow(spacing: Space.three, [
            BesideGrip(
              grip,
              child: Text(desk.label(one['state']) ?? '', style: context.type.titleSmall),
            ),
            if (isSuggested)
              PartsBelow(spacing: Space.one, [
                Text(desk.t('partner.isItThem'), style: context.type.titleLarge),
                ProseText(
                  desk.t('partner.takenFor', {'what': desk.labels(rolesOf(one)) ?? desk.notKnown}),
                ),
              ])
            else if (next case final point?)
              PartsBelow(spacing: Space.one, [
                Text(desk.t('partner.next'), style: small),
                Text(desk.label(point) ?? '', style: context.type.titleLarge),
                if (point['has_run_out'] == true) Text(desk.t('partner.ranOut'), style: small),
                if (point['needs_a_paper'] == true)
                  ProseText(desk.t('partner.takesPaper'), style: small),
              ])
            else if (!isStillMeant(one))
              PartsBelow(spacing: Space.one, [
                if (one['decided_because'] case final String why) QuoteText(why),
                if (desk.byAndAt(one['decided_by'], one['decided_at']) case final by?)
                  Text(by, style: small),
              ]),
            if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
            ?acts,
          ]);
        },
      ),
    );
  }
}

/// Every point with its answer, what that rests on, until when it holds and who gave it. A row is answered where it stands.
class PartnerPoints extends StatelessWidget {
  const PartnerPoints(this.one, {super.key, required this.desk, required this.settle});

  final Json one;
  final MarketDesk desk;

  /// Answers a point, or null for whoever may only read.
  final PageAct Function(Json check)? settle;

  @override
  Widget build(BuildContext context) {
    final checks = rowsOf(one['checks']);

    return RowPanel(
      title: desk.t('partner.checks'),
      about: desk.t('partner.checksNote', {
        'n': desk.count(checks.where(isSettled).length),
        'of': desk.count(checks.length),
      }),
      children: [
        for (final (ground, some) in pointsByGround(one)) ...[
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: PartsBelow(spacing: 0, [
              Text(desk.t('partner.$ground'), style: context.type.titleSmall),
              if (ground == 'onPaper')
                ProseText(desk.t('partner.takesPaper'), style: context.type.bodySmall),
            ]),
          ),
          for (final check in some) _point(context, check),
        ],
      ],
    );
  }

  Widget _point(BuildContext context, Json check) {
    final hasRunOut = check['has_run_out'] == true;
    final answer = hasRunOut ? desk.t('partner.ranOut') : desk.label(check['answer']);
    // The ring says it for all that nobody has looked into, and the lead names it once.
    final isUntold =
        !hasRunOut && wordOf(check['answer']) == 'unknown' && check['answered_by'] == null;
    final act = settle?.call(check).form;
    final paper = mapOrNull(check['paper']);
    final said = [
      if (paper != null) desk.t('partner.restsOn', {'what': named(paperName(desk.strings, paper))}),
      if (check['valid_until'] != null)
        desk.t(hasRunOut ? 'partner.wasValid' : 'partner.isValid', {
          'day': desk.day(check['valid_until']),
        }),
      if (check['answered_by'] != null)
        desk.t('partner.answeredBy', {
          'name': named(check['answered_by']),
          'day': desk.day(check['answered_at']),
        }),
      // What was answered of one who turned out to be the same.
      for (final other in rowsOf(check['also_said']))
        desk.t('partner.alsoSaid', {
          'what': desk.label(other['answer']),
          'name': named(other['by'] ?? desk.t('partner.somebody')),
          'day': desk.day(other['at']),
          'why': other['note'] == null ? '' : named(other['note']),
        }).trim(),
    ];

    return kit.EntryRow(
      name: desk.label(check) ?? '',
      lead: Semantics(
        label: isUntold ? answer : null,
        child: Beads(size: 14, [markOfPoint(context, check)]),
      ),
      about: isUntold ? null : answer,
      figureText: act == null ? null : desk.t('partner.settle'),
      onTap: act == null ? null : () => act(context),
      beneath: said.isEmpty && check['note'] == null
          ? null
          : PartsBelow(spacing: Space.one, [
              if (said.isNotEmpty) quietly(context, said),
              if (check['note'] case final String note) QuoteText(note),
            ]),
    );
  }
}

/// Why it is on the list, the roles that rest on the same words together, and what speaks against it.
class PartnerWhy extends StatelessWidget {
  const PartnerWhy(this.one, {super.key, required this.desk});

  final Json one;
  final MarketDesk desk;

  @override
  Widget build(BuildContext context) {
    final reasons = <String, List<Json>>{};
    for (final role in rolesOf(one)) {
      (reasons[sentencesOf(desk.strings, role['why']).join('\n')] ??= []).add(role);
    }

    return Tile(
      title: desk.t('partner.found'),
      child: PartsBelow(spacing: Space.four, [
        for (final roles in reasons.values)
          SaidLines(roles.first['why'], title: desk.labels(roles)),
        if (listOf(one['risks']).isEmpty)
          ProseText(desk.t('partner.noRisks'), style: context.type.bodySmall)
        else
          SaidLines(one['risks'], title: desk.t('form.risks'), isInTheWay: true),
      ]),
    );
  }
}
