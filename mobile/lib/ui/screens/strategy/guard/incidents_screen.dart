/// What the guardians found and what was chosen against it, each a list that is read by page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'guard_words.dart';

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
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);
      String t(String key) => say(context, 'incidents.$key');

      return [
        ProseText(t('subtitle'), style: Theme.of(context).textTheme.bodySmall),
        CenterList(
          title: t('list'),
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
          row: (one) => IncidentRow(one, desk: desk),
          notes: (answer) => [
            if ((shareOf(mapOf(answer['meta'])['withheld']) ?? 0) > 0)
              sayMany(context, 'incidents.withheld', mapOf(answer['meta'])['withheld']),
          ],
        ),
        if (desk.tap(context, '/strategy/guardians') case final open?)
          LinkLine(t('toGuardians'), open),
      ];
    },
  );
}

class IncidentRow extends StatelessWidget {
  const IncidentRow(this.one, {super.key, required this.desk});

  final Json one;
  final GuardDesk desk;

  @override
  Widget build(BuildContext context) => RowTile(
    title: isolated(sentence(context, one['title']) ?? ''),
    chips: [
      SeverityChip('${one['severity']}'),
      StateChip(sentence(context, one['state_said']) ?? '', signalOfIncident(one['state'])),
    ],
    lines: [
      sentence(context, one['said']),
      _together(context, [
        sentence(context, one['guardian_name']),
        '${say(context, 'incidents.urgency')}: ${sentence(context, one['urgency_said'])}',
      ]),
      _together(context, [
        switch (mapOrNull(one['holder'])) {
          final holder? => '${say(context, 'incidents.holder')}: ${isolated('${holder['name']}')}',
          null => say(context, 'incidents.nobody'),
        },
        '${say(context, 'incidents.since')}: '
            '${isolated(dayOf(context, one['opened_at']) ?? notKnown(context))}',
      ]),
    ],
    onTap: desk.tap(context, '/strategy/incidents/${one['id']}'),
  );

  /// Short facts on one line, so that more than two things found stand on one screen.
  static String _together(BuildContext context, List<String?> facts) =>
      Formats(Localizations.localeOf(context).languageCode).facts(facts);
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
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);
      String t(String key) => say(context, 'remedies.$key');

      return [
        ProseText(t('subtitle'), style: Theme.of(context).textTheme.bodySmall),
        CenterList(
          title: t('list'),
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
          head: (_, filters) => filters.containsKey('state')
              ? const SizedBox.shrink()
              : _aside(context, t('goingOnly')),
          row: (one) => _row(context, one, desk),
        ),
        if (desk.tap(context, '/strategy/incidents') case final open?)
          LinkLine(t('toIncidents'), open),
      ];
    },
  );

  Widget _aside(BuildContext context, String words) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
    child: ProseText(words, style: Theme.of(context).textTheme.bodySmall),
  );

  Widget _row(BuildContext context, Json one, GuardDesk desk) {
    final result = mapOrNull(one['result']);
    final incident = mapOf(one['incident']);

    return RowTile(
      title: isolated(sentence(context, incident['title']) ?? notKnown(context)),
      chips: [
        if (result != null)
          StateChip(
            sentence(context, result['outcome_said']) ?? '',
            signalOfOutcome(result['outcome']),
          )
        else
          StateChip(sentence(context, one['state_said']) ?? '', signalOfRemedy(one['state'])),
        if (one['is_late'] == true) StateChip(say(context, 'work.late'), Signal.danger),
      ],
      lines: [
        '${say(context, 'remedies.name')}: ${sentence(context, one['name'])}',
        switch (mapOrNull(one['holder'])) {
          final holder? => '${say(context, 'remedies.holder')}: ${isolated('${holder['name']}')}',
          null => say(context, 'incidents.nobody'),
        },
        _next(context, one, result),
        sentence(context, one['waits_for']),
      ],
      onTap: desk.tap(context, '/strategy/incidents/${one['incident_id']}'),
    );
  }

  /// The day that comes next for it, or the last one it had.
  static String _next(BuildContext context, Json one, Json? result) {
    String on(String key, Object? day) =>
        say(context, 'remedies.$key', {'day': isolated(dayOf(context, day) ?? '')});

    if (result?['measured_at'] case final day?) return on('measured', day);
    if (one['done_on'] != null) {
      return one['measure_on'] == null
          ? say(context, 'work.notMeasured')
          : on('measureOn', one['measure_on']);
    }
    // What was refused or dropped is due on no day any more.
    if (const {'refused', 'dropped'}.contains(one['state']) || one['due_on'] == null) {
      return say(context, 'remedies.noDay');
    }

    return on(one['is_late'] == true ? 'lateSince' : 'due', one['due_on']);
  }
}
