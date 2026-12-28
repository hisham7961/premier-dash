/// Putting work to rest and letting it go on: what rests now and whether it has come to rest, what can be put
/// to rest, the switches of research, providers and models, and what rested before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../cost/cost_words.dart' show amountSaid, sizeOf;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/put_to_rest.dart';
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';

const _lists = {'department': 'departments', 'employee': 'employees', 'run': 'runs'};

/// What the page reads: the office, whom one of several can be chosen from, and what holds over every office.
typedef _Now = ({Json office, Json targets, Json? all});

class EmergencyScreen extends StatelessWidget {
  const EmergencyScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.emergency',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<_Now>(
        rows: 6,
        panel: true,
        load: () => _read(office),
        builder: (context, now) => _parts(context, office, now),
      ),
    ],
  );

  WorkforceDesk get _center => WorkforceDesk.ofTheCenter(auth.api);

  Future<_Now> _read(OfficeSubject office) async {
    final gov = GovRepository(office.desk);
    final now = await gov.emergency();
    final names = listOfActs(now).any(_lists.containsKey);

    return (
      office: now,
      targets: names ? await gov.targets() : const <String, dynamic>{},
      all: now['everywhere'] == true ? await GovRepository(_center).emergency() : null,
    );
  }

  Widget _parts(BuildContext context, OfficeSubject office, _Now now) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'emergency.$key', args);
    final may = listOfActs(now.office);
    final all = now.all;
    // What stands over every office is told in each. Whoever could press it lifts it there.
    final standing = [
      for (final one in rowsOf(now.office['standing']))
        one['office_id'] == null
            ? rowsOf(all?['standing']).where((its) => its['id'] == one['id']).firstOrNull ?? one
            : one,
    ];
    final before = rowsOf(now.office['before']);
    final switches = rowsOf(now.office['switches']);
    Widget row(Json hold) => HoldRow(
      hold,
      tap: (link) => workforceLink(
        context,
        '${link.split('?').first}?office=${office.desk.office}',
        auth: auth,
        filters: filters,
      ),
      lift: _lift(context, office, hold),
    );
    final scopes = [
      for (final scope in const ['office', 'department', 'employee', 'run', 'budget'])
        if (may.contains(scope)) scope,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: t('standing'),
          empty: t('nothingRests'),
          rows: [for (final one in standing) row(one)],
        ),
        if (scopes.isNotEmpty)
          RowsCard(
            title: t('put'),
            note: t('putNote'),
            rows: [
              for (final scope in scopes)
                _scope(context, office, scope, now.targets, rowsOf(now.office['standing'])),
            ],
          ),
        if (all != null && listOfActs(all).isNotEmpty && rowsOf(all['standing']).isEmpty)
          SectionCard(
            title: t('everything'),
            subtitle: t('everythingNote'),
            child: ActBar(
              firm: false,
              first: PageAct.asking(
                t('stopEverything'),
                (page) => putToRest(
                  page,
                  _center,
                  scope: 'everything',
                  kind: 'stop',
                  name: t('names.everything'),
                ),
              ),
            ),
          ),
        if (switches.isNotEmpty)
          RowsCard(
            title: t('switches'),
            note: t('switchesNote'),
            most: 6,
            rows: [for (final one in switches) _switch(context, GovRepository(office.desk), one)],
          ),
        if (before.isNotEmpty)
          Card(
            clipBehavior: Clip.antiAlias,
            child: Folded(
              title: t('before'),
              flush: true,
              children: [for (final one in before) row(one)],
            ),
          ),
        WhileUnderWay(isOn: standing.any((one) => one['state'] == 'stopping')),
      ],
    );
  }

  /// One thing that can be put to rest, or the word why not now.
  Widget _scope(
    BuildContext context,
    OfficeSubject office,
    String scope,
    Json targets,
    List<Json> standing,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'emergency.$key', args);
    bool rests([int? id]) => standing.any(
      (one) =>
          mapOf(one['scope'])['key'] == scope && (id == null || mapOf(one['about'])['id'] == id),
    );
    final isOne = !_lists.containsKey(scope);
    final choices = isOne
        ? null
        : [
            for (final one in rowsOf(targets[_lists[scope]]))
              if (!rests(idOf(one['id'])))
                (
                  idOf(one['id']),
                  nameIn(strings, one) ??
                      one['title'] as String? ??
                      t('kept', {'n': isolated('${one['id']}')}),
                ),
          ];
    final isStopped = standing.any(
      (one) => mapOf(one['scope'])['key'] == 'office' && mapOf(one['kind'])['key'] == 'stop',
    );
    final named = isolated(
      inLanguage(strings, office.office['name'], office.office['name_ar']) ?? '',
    );
    PageAct act(String label, String kind) => PageAct.asking(
      label,
      (page) => putToRest(
        page,
        office.desk,
        scope: scope,
        kind: kind,
        name: t('names.$scope', {'office': named}),
        choices: choices,
      ),
    );
    final acts = [
      if (isOne ? !rests() : choices!.isNotEmpty) act(t('scopes.$scope.act'), 'pause'),
      if (scope == 'office' && !isStopped) act(t('stopOffice'), 'stop'),
    ];

    return RowTile(
      title: t('scopes.$scope.name'),
      lines: [
        t('scopes.$scope.says'),
        if (choices != null && choices.isEmpty) t('scopes.$scope.none'),
        if (acts.isEmpty && isOne) t('restsAlready'),
      ],
      children: [
        // Pausing and stopping an office are two decisions and stand side by side, neither behind the other.
        for (final one in acts) ActBar(first: one, firm: false),
      ],
    );
  }

  PageAct? _lift(BuildContext context, OfficeSubject office, Json hold) {
    if (!listOfActs(hold).contains('lift')) return null;
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'emergency.$key', args);
    final gov = GovRepository(hold['office_id'] == null ? _center : office.desk);

    return askAct(
      t('lift'),
      title: t('liftTitle', {
        'name': isolated(
          [nameIn(strings, hold['scope']), nameIn(strings, hold['about'])].nonNulls.join(': '),
        ),
      }),
      body: t('liftBody'),
      asks: () async =>
          (_) => [noteAsk('why', t('liftWhy'), required: hold['lifting_takes_a_reason'] == true)],
      send: (answers) => gov.lift(idOf(hold['id']), switch ('${answers['why'] ?? ''}'.trim()) {
        '' => null,
        final words => words,
      }),
      done: t('lifted'),
    );
  }

  Widget _switch(BuildContext context, GovRepository gov, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'emergency.$key', args);
    final what = mapOf(one['what']);
    final name = [nameIn(strings, what), nameIn(strings, one)].nonNulls.join(': ');
    final (isOn, stopped) = (one['on'] == true, mapOrNull(one['stopped']));
    final warnings = isOn ? rowsOf(one['warnings']) : const <Json>[];

    return RowTile(
      title: name,
      chips: [StateMark(StateOf.office, isOn ? 'on' : 'off')],
      lines: [
        if (stopped != null)
          t('since', {
            'what': nameIn(strings, stopped['what']) ?? '',
            'when': momentOf(context, stopped['since']),
          }),
      ],
      children: [
        if (stopped?['because'] case final String why when why.isNotEmpty) QuoteText(why),
        ActBar(
          firm: false,
          first: askAct(
            t(isOn ? 'turnOff' : 'turnOn'),
            title: t(isOn ? 'turnOffTitle' : 'turnOnTitle', {'name': isolated(name)}),
            body: t(isOn ? 'turnOffBody' : 'turnOnBody'),
            danger: isOn,
            asks: () async =>
                (_) => [
                  for (final (index, its) in warnings.indexed)
                    FormAsk.yes(
                      'warning_$index',
                      nameIn(strings, its) ?? '',
                      hint: strings('workforce.parts.rest.confirm'),
                      required: true,
                    ),
                  noteAsk('why', t('why')),
                ],
            send: (answers) => gov.turn({
              'what': what['key'],
              'id': one['id'],
              'on': !isOn,
              'why': '${answers['why']}'.trim(),
              'confirmed': [for (final its in warnings) '${its['key']}'],
            }),
            done: t('turned'),
          ),
        ),
      ],
    );
  }
}

/// Something that was put to rest: whether it was only asked for or has come to rest, what still runs, what is
/// held for it, why, by whom, and how it was let go on.
class HoldRow extends StatelessWidget {
  const HoldRow(this.hold, {super.key, required this.tap, this.lift});

  final Json hold;
  final VoidCallback? Function(String link) tap;
  final PageAct? lift;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'hold.$key', args);
    final about = mapOrNull(hold['about']);
    final still = hold['still_running'] as int? ?? 0;
    final held = mapOf(hold['in_flight']);
    String? signed(String key, Object? who, Object? at) => at == null
        ? null
        : t(who == null ? '${key}Nobody' : key, {
            'name': signedBy(strings, who),
            'when': momentOf(context, at),
          });

    return RowTile(
      title: [
        nameIn(strings, hold['scope']),
        if (about != null) isolated(nameIn(strings, about) ?? t('number', {'n': '${about['id']}'})),
      ].nonNulls.join(': '),
      onTap: switch (about?['to']) {
        final String to => tap(to),
        _ => null,
      },
      chips: [
        Text(nameIn(strings, hold['kind']) ?? '', style: Theme.of(context).textTheme.bodySmall),
        markOf(strings, 'hold', hold['state']),
      ],
      lines: [
        if (still > 0)
          strings.plural('workforce.gov.hold.still', still, {'n': countOf(context, still)}),
        if (sizeOf(held['amount']) > 0)
          t('inFlight', {'amount': amountSaid(context, held['amount'], held['currency'])}),
        if (hold['confirmed_at'] case final at?) t('confirmed', {'when': momentOf(context, at)}),
        signed('askedBy', hold['asked_by'], hold['asked_at']),
        signed('liftedBy', hold['lifted_by'], hold['lifted_at']),
        if (hold['state'] != 'lifted' && lift == null)
          t(
            hold['office_id'] == null
                ? 'liftedElsewhere'
                : hold['lifting_takes_a_reason'] == true
                ? 'liftedByWhoGoverns'
                : 'liftedByOthers',
          ),
      ],
      children: [
        for (final key in const ['why', 'lifted_why'])
          if (hold[key] case final String words when words.isNotEmpty) QuoteText(words),
        if (lift case final act?) ActBar(first: act, firm: false),
      ],
    );
  }
}
