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
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show FoldedParts;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/put_to_rest.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'emergency_parts.dart';
import 'gov_words.dart';

/// What has a ground of its own in the drawing.
const _grounds = {'everything', 'office', 'department', 'employee', 'run', 'budget'};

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
    hasSides: true,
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
    VoidCallback? tap(String link) => workforceLink(
      context,
      '${link.split('?').first}?office=${office.desk.office}',
      auth: auth,
      filters: filters,
    );
    RestsNow rests(Cuts? grip) => RestsNow(
      standing,
      tap: tap,
      lift: (hold) => _lift(context, office, hold),
      whoLifts: may.contains('office') ? t('scopes.office.says') : null,
      grip: grip,
    );
    StopReach reach(String scope) =>
        _reach(context, office, scope, now.targets, rowsOf(now.office['standing']));
    final reaches = <StopReach>[
      if (all != null && listOfActs(all).isNotEmpty && rowsOf(all['standing']).isEmpty)
        (
          name: t('everything'),
          isOffice: false,
          says: t('everythingNote'),
          isChoice: false,
          acts: [
            (
              act: PageAct.asking(
                t('stopEverything'),
                (page) => putToRest(
                  page,
                  _center,
                  scope: 'everything',
                  kind: 'stop',
                  name: t('names.everything'),
                ),
              ),
              harms: true,
            ),
          ],
          rests: const <String>[],
        ),
      for (final scope in const ['office', 'department', 'employee', 'run'])
        if (may.contains(scope)) reach(scope),
    ];
    final beside = may.contains('budget') ? reach('budget') : null;
    HoldRow row(Json hold) => HoldRow(hold, tap: tap);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (reaches.isEmpty && beside == null)
          rests(null)
        else
          LedPair(
            isBeside: true,
            above: (grip) => WhatToStop(reaches: reaches, beside: beside, grip: grip),
            below: rests,
          ),
        if (switches.isNotEmpty)
          RowPanel(
            title: t('switches'),
            about: t('switchesNote'),
            foot: switches.length > 1 && switches.any((one) => one['on'] == true)
                ? Text(
                    t(switches.every((one) => one['on'] == true) ? 'allRun' : 'othersRun'),
                    style: context.type.bodySmall,
                  )
                : null,
            children: [
              for (final one in switches)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  child: TurnRow(
                    one,
                    isAlone: switches.length == 1,
                    turn: _turn(context, GovRepository(office.desk), one),
                  ),
                ),
            ],
          ),
        if (before.isNotEmpty)
          FoldedParts([
            (
              title: t('before'),
              said: null,
              children: [
                for (final (index, one) in before.indexed)
                  Padding(
                    padding: EdgeInsets.only(top: index == 0 ? 0 : Space.four),
                    child: row(one),
                  ),
              ],
            ),
          ]),
        WhileUnderWay(isOn: standing.any((one) => one['state'] == 'stopping')),
      ],
    );
  }

  /// One thing that can be put to rest, or the word why not now.
  StopReach _reach(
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
    // Pausing and stopping an office are two decisions and stand side by side, neither behind the other.
    final acts = [
      if (isOne ? !rests() : choices!.isNotEmpty)
        (act: act(t('scopes.$scope.act'), 'pause'), harms: false),
      if (scope == 'office' && !isStopped) (act: act(t('stopOffice'), 'stop'), harms: true),
    ];

    return (
      name: t('scopes.$scope.name'),
      isOffice: scope == 'office',
      says: [
        // Who lifts a pause and who a stop stands with what rests.
        if (scope != 'office') t('scopes.$scope.says'),
        if (choices != null && choices.isEmpty) t('scopes.$scope.none'),
        if (acts.isEmpty && isOne) t('restsAlready'),
      ].join(' '),
      isChoice: !isOne || scope == 'budget' && acts.isNotEmpty,
      acts: acts,
      rests: [
        for (final one in standing)
          if (mapOf(one['scope'])['key'] == scope ||
              // What has no ground of its own, a schedule, lies in the office.
              scope == 'office' && !_grounds.contains(mapOf(one['scope'])['key']))
            nameIn(strings, one['about']) ?? nameIn(strings, one['scope']) ?? '',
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

  PageAct _turn(BuildContext context, GovRepository gov, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'emergency.$key', args);
    final what = mapOf(one['what']);
    final name = [nameIn(strings, what), nameIn(strings, one)].nonNulls.join(': ');
    final isOn = one['on'] == true;
    final warnings = isOn ? rowsOf(one['warnings']) : const <Json>[];

    return askAct(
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
    );
  }
}
