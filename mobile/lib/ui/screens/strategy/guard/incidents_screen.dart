/// What the guardians found and what was chosen against it, each a list that is read by page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../parts/listing.dart';
import '../parts/lights.dart';
import '../parts/words.dart' show PartsBelow;
import '../parts/said.dart';
import '../strategy_page.dart';
import '../know/brands_drawn.dart' show leading;
import 'guard_words.dart';
import 'incidents_drawn.dart';
import 'remedies_drawn.dart';

const _live = 'live';

List<(String, String, String?)> _choices(Iterable<String> codes, String Function(String) name) => [
  for (final code in codes) (code, name(code), null),
];

class IncidentsScreen extends StatelessWidget {
  const IncidentsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrows it to: `{'severity': 'high', 'guardian': 'revenue'}`.
  final Map<String, String> at;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.incidents',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);
      String t(String key) => say(context, 'incidents.$key');

      return [
        CenterList(
          title: '',
          called: t('list'),
          // It opens on what is open, and says so. All of it is there once that is taken away.
          start: {'state': _live, ...at},
          opening: Opening('state', value: _live, said: t('live')),
          ask: (filters, page) =>
              desk.repository.incidents({...filters, 'state': filters['state'] ?? 'all'}, page),
          filters: [
            FormAsk.choice('state', t('state'), [
              (_live, t('live'), null),
              ..._choices(incidentStates, (one) => t('states.$one')),
            ]),
            FormAsk.choice(
              'guardian',
              t('guardian'),
              _choices(guardians, (one) => say(context, 'names.$one')),
            ),
            FormAsk.choice(
              'severity',
              t('severity'),
              _choices(severities, (one) => gravity(context, one)),
            ),
            FormAsk.choice('whose', t('whose'), _choices(const ['mine', 'nobody'], t)),
          ],
          none: (filters, {required isNarrowed}) => filters.length == 1 && filters['state'] == _live
              ? t('none')
              : nothingHere(Strings.of(context), isNarrowed: isNarrowed),
          // What the guardians could look at stands under it, and leads on.
          firstStep: (_) => null,
          row: (one) => IncidentRow(one, desk: desk),
          leads: (context, rows, about) => _Found(
            rows,
            desk: desk,
            meta: about.meta,
            filters: about.filters,
            line: about.line(isCounted: false),
            narrow: about.narrow,
          ),
          notes: (answer) => [
            if ((shareOf(mapOf(answer['meta'])['withheld']) ?? 0) > 0)
              sayMany(context, 'incidents.withheld', mapOf(answer['meta'])['withheld']),
          ],
        ),
        if (desk.tap(context, '/strategy/guardians') case final open?)
          RowPanel(
            children: [EntryRow(name: t('toGuardians'), goesOn: true, onTap: open)],
          ),
      ];
    },
  );
}

/// What is open: the gravest that nobody has, since when all of it is open, and the rest by how grave it is.
class _Found extends StatelessWidget {
  const _Found(
    this.rows, {
    required this.desk,
    required this.meta,
    required this.filters,
    required this.line,
    required this.narrow,
  });

  final List<Json> rows;
  final GuardDesk desk;
  final Json meta;
  final Map<String, String> filters;
  final Widget line;
  final void Function(Map<String, String> filters) narrow;

  @override
  Widget build(BuildContext context) {
    final total = (shareOf(meta['total']) ?? rows.length).toInt();
    // What leads is of the first page and stays as it is while more rows are read under it.
    final drawn = rows.take((shareOf(meta['per_page']) ?? rows.length).toInt()).toList();
    final first = gravestOfNobody(drawn);
    final rest = [
      for (final one in rows)
        if (one != first) one,
    ];

    final grave = [
      for (final severity in severities)
        if (rest.any((one) => one['severity'] == severity)) severity,
    ];

    Widget lanes(Cuts? above, Cuts? below) => Tile(
      rank: Rank.lead,
      grip: above ?? below,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              below,
              child: Headline(
                sayMany(
                  context,
                  filters['state'] == _live ? 'incidents.openNow' : 'incidents.counted',
                  total,
                ),
                about: total > drawn.length
                    ? say(context, 'incidents.drawnOf', {'n': countOf(context, drawn.length)})
                    : null,
              ),
            ),
            OpenLanes(
              drawn,
              grip: above,
              onlyOf: filters['guardian'] == null
                  ? (guardian) => narrow({'guardian': guardian})
                  : null,
            ),
          ],
        ),
      ),
    );

    return Sides.led([
      if (first == null)
        lanes(null, null)
      else if (Gripping.isFor(context))
        Gripping(
          above: (grip) => NobodyHas(first, desk: desk, grip: grip),
          below: (grip) => lanes(null, grip),
        )
      else
        leading(context, (_) => lanes(null, null), (_) => NobodyHas(first, desk: desk)),
      PartsBelow(spacing: Space.two, [
        line,
        for (final severity in grave)
          _ofGravity(context, severity, [
            for (final one in rest)
              if (one['severity'] == severity) one,
          ], isLast: severity == grave.last),
      ]),
    ]);
  }

  /// Those of one gravity. When to act is said once over them where it is the same for all.
  Widget _ofGravity(
    BuildContext context,
    String severity,
    List<Json> some, {
    required bool isLast,
  }) {
    final urgencies = {for (final one in some) sentence(context, one['urgency_said'])};
    final usual = urgencies.length == 1 ? urgencies.single : null;

    return RowPanel(
      title: gravity(context, severity),
      about: usual == null ? null : '${say(context, 'incident.urgency')}: $usual',
      beside: PointLight(hueOfGravity(severity, context.hues)),
      foot: isLast && rows.any((one) => isLive(one) && one['holder'] == null)
          ? Text(say(context, 'incidents.unnamed'), style: context.type.bodySmall)
          : null,
      children: [
        for (final one in some)
          IncidentRow(
            one,
            desk: desk,
            isUrgencySaid: usual != null,
            isStateSaid: filters['state'] != null,
          ),
      ],
    );
  }
}

/// One of them: what was found and its figures, who looks after it, and since when it is open. That it is open and that
/// nobody has it is the usual, and has no word.
class IncidentRow extends StatelessWidget {
  const IncidentRow(
    this.one, {
    super.key,
    required this.desk,
    this.isUrgencySaid = false,
    this.isStateSaid = false,
  });

  final Json one;
  final GuardDesk desk;
  final bool isUrgencySaid;

  /// The list is narrowed to one state, which its pick names.
  final bool isStateSaid;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, '/strategy/incidents/${one['id']}');
    final holder = mapOrNull(one['holder']);

    return EntryRow(
      name: sentenceApart(context, one['title']) ?? notKnown(context),
      state: isStateSaid || isLive(one)
          ? null
          : NewsMark(sentence(context, one['state_said']) ?? ''),
      about: [
        ?sentence(context, one['said']),
        formatsOf(context).facts([
          sentence(context, one['guardian_name']),
          say(context, 'incidents.sinceDay', {
            'day': isolated(formatsOf(context).dayInList(one['opened_at'] as String?)),
          }),
          if (holder != null)
            '${say(context, 'incidents.holder')}: ${isolated('${holder['name']}')}',
          if (!isUrgencySaid)
            '${say(context, 'incident.urgency')}: ${sentence(context, one['urgency_said']) ?? notKnown(context)}',
        ]),
      ].join('\n'),
      goesOn: open != null,
      onTap: open,
    );
  }
}

class RemediesScreen extends StatelessWidget {
  const RemediesScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.remedies',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);
      String t(String key) => say(context, 'remedies.$key');

      return [
        CenterList(
          title: '',
          called: t('list'),
          start: at,
          ask: desk.repository.remedies,
          opening: Opening('state', all: 'all', said: t('going')),
          filters: [
            FormAsk.choice('state', t('state'), [
              ..._choices(remedyStates, (one) => t('states.$one')),
              ('all', Strings.of(context)('app.all'), null),
            ]),
            FormAsk.choice('whose', t('whose'), _choices(const ['mine'], t)),
          ],
          none: (_, {required isNarrowed}) =>
              nothingHere(Strings.of(context), isNarrowed: isNarrowed, otherwise: t('none')),
          firstStep: (_) => null,
          row: (one) => RemedyRow(one, desk: desk),
          leads: (context, rows, about) => _Chosen(
            rows,
            desk: desk,
            total: (shareOf(about.meta['total']) ?? rows.length).toInt(),
            page: (shareOf(about.meta['per_page']) ?? rows.length).toInt(),
            filters: about.filters,
            line: about.line,
          ),
        ),
        if (desk.tap(context, '/strategy/incidents') case final open?)
          RowPanel(
            children: [EntryRow(name: t('toIncidents'), goesOn: true, onTap: open)],
          ),
      ];
    },
  );
}

/// What was chosen: the one that waits for somebody, those on their way, and after them those that are over or were never
/// chosen.
class _Chosen extends StatelessWidget {
  const _Chosen(
    this.rows, {
    required this.desk,
    required this.total,
    required this.page,
    required this.filters,
    required this.line,
  });

  final List<Json> rows;
  final GuardDesk desk;
  final int total;
  final int page;
  final Map<String, String> filters;
  final Widget Function({int above, bool isCounted}) line;

  @override
  Widget build(BuildContext context) {
    final state = filters['state'];
    final isGoing = state == null;
    // Of the first page, so that it does not change under a reader who reads on.
    final first = firstRemedy(rows.take(page).toList());
    final going = [
      for (final one in rows)
        if (one != first && goesOn(one)) one,
    ];
    final others = [
      for (final one in rows)
        if (one != first && !goesOn(one)) one,
    ];
    final isStateSaid = state != null && state != 'all';
    // What goes on and what is over come from the server in one order, so how many there are of each is not known until all
    // are read: where both stand here the line over them counts them together.
    final isMixed = others.isNotEmpty && (first != null || going.isNotEmpty);
    final counted = first != null
        ? total > 1
              ? sayMany(context, 'remedies.more', total - 1)
              : null
        : sayMany(context, isGoing ? 'remedies.goingOn' : 'remedies.counted', total);
    // Several ways against one incident stand under it, and it is said once.
    List<Widget> rowsOf(BuildContext context, List<Json> some) => [
      for (final (at, one) in some.indexed)
        if ([at - 1, at + 1].any(
              (beside) =>
                  beside >= 0 &&
                  beside < some.length &&
                  some[beside]['incident_id'] == one['incident_id'],
            )
            case final isOfSeveral) ...[
          if (isOfSeveral && (at == 0 || some[at - 1]['incident_id'] != one['incident_id']))
            Padding(
              padding: EdgeInsets.only(top: at == 0 ? Space.two : Space.four, bottom: Space.one),
              child: Semantics(
                header: true,
                child: ProseText(
                  sentenceApart(context, mapOf(one['incident'])['title']) ?? notKnown(context),
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                ),
              ),
            ),
          RemedyRow(one, desk: desk, isStateSaid: isStateSaid, isAgainstSaid: isOfSeveral),
        ],
    ];

    Widget onTheWay(Cuts? grip) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(say(context, 'remedies.onTheWay'), about: isMixed ? null : counted),
            ),
            ...rowsOf(context, going),
            if (isGoing)
              ProseText(say(context, 'remedies.goingOnly'), style: context.type.bodySmall),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        line(isCounted: isMixed),
        Sides.led([
          if (first != null && going.isNotEmpty && Gripping.isFor(context))
            Gripping(
              above: (grip) => RemedyWaits(first, desk: desk, grip: grip),
              below: onTheWay,
            )
          else ...[
            if (first != null) RemedyWaits(first, desk: desk),
            if (going.isNotEmpty) onTheWay(null),
          ],
          if (others.isNotEmpty)
            if (first == null && going.isEmpty)
              RowPanel(title: counted, children: rowsOf(context, others))
            else
              RowPanel(title: say(context, 'remedies.others'), children: rowsOf(context, others)),
          if (isGoing && going.isEmpty)
            Tile(
              rank: Rank.quiet,
              child: ProseText(say(context, 'remedies.goingOnly'), style: context.type.bodySmall),
            ),
        ]),
      ],
    );
  }
}
