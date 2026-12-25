/// Where the center works: the switch for all of it, an office for each company or for a group, and which
/// of them are turned on, paused or stopped. It is read while the center is off, because here is where it
/// is turned on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../../../widgets/choice_menu.dart' show legalEntityName;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks, pickAsk, picked;
import '../../users_screen.dart' show UsersScreen;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/moments.dart' show momentOf;
import '../parts/states.dart';
import '../workforce_page.dart';

class OfficeSettingsScreen extends StatelessWidget {
  const OfficeSettingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  WorkforceCenterRepository get _center => WorkforceCenterRepository(auth.api);

  Future<Json> _read() async {
    final answer = await _center.offices();
    filters.workforce.remember(answer);

    return answer;
  }

  /// Which pages somebody has follows from it, here and in the menu.
  Future<void> _then(Future<void> Function() change) async {
    await change();
    await auth.refreshSession();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.settings',
    auth: auth,
    filters: filters,
    regions: (context, _) => [
      AsyncSection<Json>(
        initial: filters.workforce.kept,
        load: _read,
        rows: 5,
        panel: true,
        builder: (context, answer) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [_whole(context, answer), _offices(context, answer)],
        ),
      ),
      _elsewhere(context),
    ],
  );

  static Future<List<FormAsk> Function(Json)> _nothingAsked() async =>
      (_) => const <FormAsk>[];

  String Function(String key, [Map<String, Object?>? args]) _words(Strings strings) =>
      (key, [args]) => strings('workforce.shell.settings.$key', args);

  Widget _whole(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final t = _words(strings);
    final isOn = answer['on'] == true;
    final way = isOn ? 'turnOff' : 'turnOn';

    return SectionCard(
      title: t('center'),
      subtitle: t('centerNote'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          StateMark(StateOf.office, isOn ? 'on' : 'off'),
          if (listOfActs(answer).contains('turn'))
            ActBar(
              firm: !isOn,
              first: askAct(
                t(way),
                title: t('${way}Title'),
                body: t('${way}Body'),
                danger: isOn,
                asks: () async =>
                    (_) => [reasonAsk(strings, required: false)],
                send: (answers) =>
                    _then(() => _center.turnCenter(on: !isOn, reason: reasonIn(answers))),
                done: t(isOn ? 'turnedOff' : 'turnedOn'),
              ),
            ),
        ],
      ),
    );
  }

  Widget _offices(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final t = _words(strings);
    final isOn = answer['on'] == true;
    final offices = rowsOf(answer['offices']);
    // Every company somebody holds completely stands in the list, with an office or without.
    final whole = [
      for (final one in offices)
        if (one['kind'] == 'company' && one['why'] == null)
          (
            '${mapOf(listOf(one['companies']).firstOrNull)['id']}',
            legalEntityName(strings, one),
            null as String?,
          ),
    ];
    final mayGroup =
        isOn &&
        whole.length > 1 &&
        listOfActs(answer).contains('turn') &&
        const [
          'workforce.view_group',
          'reports.view_combined',
        ].every((permission) => auth.user?.can(permission) ?? false);

    return RowsCard(
      title: t('offices'),
      note: t(isOn ? 'officesNote' : 'waits'),
      empty: t('none'),
      rows: [for (final office in offices) _office(context, office, isOn: isOn)],
      foot: [
        if (mayGroup)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: ActBar(firm: false, first: _openGroup(strings, whole)),
          ),
      ],
    );
  }

  PageAct _openGroup(Strings strings, List<(String, String, String?)> companies) {
    final t = _words(strings);

    return askAct(
      t('openGroup'),
      body: t('openGroupBody'),
      action: t('open'),
      asks: () async =>
          (_) => [
            ...bothAsks(strings, 'name', t('groupName'), required: true),
            pickAsk(
              'companies',
              t('groupCompanies'),
              companies,
              hint: t('groupHint'),
              required: true,
            ),
          ],
      send: (answers) => _then(
        () => _center.open(
          [for (final id in picked(answers['companies'])) int.parse(id)],
          name: '${answers['name']}',
          nameAr: '${answers['name_ar']}',
        ),
      ),
      done: t('opened'),
    );
  }

  Widget _office(BuildContext context, Json office, {required bool isOn}) {
    final strings = Strings.of(context);
    final t = _words(strings);
    final isGroup = WorkforceView.isGroup(office);
    final at = office['state_at'];
    final isHeld = const {'paused', 'stopped'}.contains(office['state']);

    return RowTile(
      title: isolated(legalEntityName(strings, office)),
      chips: [StateMark(StateOf.office, office['state'])],
      lines: [
        if (isGroup)
          together(strings, [
            t('kinds.group'),
            for (final one in WorkforceView.companiesOf(office))
              isolated(legalEntityName(strings, one)),
          ]),
        if (isHeld && at != null)
          strings('workforce.parts.when.since', {'when': momentOf(context, at)}),
        if (isHeld)
          if (office['state_reason'] case final String why) isolated(why),
      ],
      acts: _acts(strings, office, isOn: isOn),
    );
  }

  /// What the server lets this reader do about it, the likeliest first.
  List<PageAct> _acts(Strings strings, Json office, {required bool isOn}) {
    final t = _words(strings);
    final may = listOfActs(office);
    final name = legalEntityName(strings, office);
    final state = office['state'];
    if (office['id'] == null) {
      return [
        if (isOn && may.contains('open'))
          askAct(
            t('open'),
            title: t('openFor', {'company': isolated(name)}),
            body: t('openForBody'),
            asks: _nothingAsked,
            send: (_) => _then(
              () => _center.open([idOf(mapOf(listOf(office['companies']).firstOrNull)['id'])]),
            ),
            done: t('opened'),
          ),
      ];
    }

    final id = idOf(office['id']);
    Future<void> to(String state, String? reason) =>
        _then(() => _center.turnOffice(id, state, reason: reason));
    PageAct turn(String to_, {required bool isDanger}) => askAct(
      t(isDanger ? 'turnOff' : 'turnOn'),
      title: t(isDanger ? 'turnOffFor' : 'turnOnFor', {'office': isolated(name)}),
      body: t(isDanger ? 'turnOffForBody' : 'turnOnForBody'),
      danger: isDanger,
      asks: () async =>
          (_) => [reasonAsk(strings, required: false)],
      send: (answers) => to(to_, reasonIn(answers)),
      done: t(isDanger ? 'turnedOff' : 'turnedOn'),
    );
    PageAct hold({required bool isPause}) => holdAct(
      strings,
      HoldOf.office,
      name: name,
      isPause: isPause,
      send: (reason) => to(isPause ? 'paused' : 'stopped', reason),
      done: strings('workforce.phone.settings.${isPause ? 'paused' : 'stopped'}'),
    );

    return [
      if (const {'paused', 'stopped'}.contains(state) && may.contains('lift'))
        askAct(
          strings('workforce.phone.settings.goOn'),
          title: strings('workforce.phone.settings.goOnFor', {'office': isolated(name)}),
          body: strings('workforce.phone.settings.goOnBody.$state'),
          // A stop is lifted with a reason. Behind a pause none is needed.
          asks: () async =>
              (_) => [reasonAsk(strings, required: state == 'stopped')],
          send: (answers) => to('on', reasonIn(answers)),
          done: strings('workforce.phone.settings.wentOn'),
        ),
      if (state == 'off' && isOn && may.contains('turn')) turn('on', isDanger: false),
      if (state == 'on' && may.contains('stop')) hold(isPause: true),
      if (const {'on', 'paused'}.contains(state) && may.contains('stop')) hold(isPause: false),
      if (state == 'on' && may.contains('turn')) turn('off', isDanger: true),
    ];
  }

  Widget _elsewhere(BuildContext context) {
    final t = _words(Strings.of(context));
    if (!auth.opensPage('admin.users')) return const SizedBox.shrink();

    return SectionCard(
      title: t('elsewhere'),
      padding: EdgeInsets.zero,
      child: ListTile(
        title: Text(t('links.users')),
        trailing: const Icon(Icons.chevron_right_rounded),
        onTap: () =>
            Navigator.of(context)
                .push(MaterialPageRoute<void>(builder: (_) => UsersScreen(auth: auth))),
      ),
    );
  }
}
