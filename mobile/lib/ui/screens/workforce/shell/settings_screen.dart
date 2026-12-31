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
import '../../../kit/kit.dart';
import '../../../widgets/choice_menu.dart' show legalEntityName;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks, pickAsk, picked;
import '../../users_screen.dart' show UsersScreen;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../workforce_page.dart';
import 'office_doors.dart';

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
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, _) => [
      AsyncSection<Json>(
        initial: filters.workforce.kept,
        load: _read,
        rows: 5,
        panel: true,
        builder: _offices,
      ),
      ?_elsewhere(context),
    ],
  );

  static Future<List<FormAsk> Function(Json)> _nothingAsked() async =>
      (_) => const <FormAsk>[];

  String Function(String key, [Map<String, Object?>? args]) _words(Strings strings) =>
      (key, [args]) => strings('workforce.shell.settings.$key', args);

  Widget _offices(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final t = _words(strings);
    final isOn = answer['on'] == true;
    final offices = rowsOf(answer['offices']);
    final opened = [
      for (final one in offices)
        if (one['id'] != null) one,
    ];
    final planned = [
      for (final one in offices)
        if (one['id'] == null) one,
    ];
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
    final hasMore = planned.isNotEmpty || mayGroup;

    Widget center(Cuts? grip) => _Center(
      isOn: isOn,
      turn: listOfActs(answer).contains('turn') ? _turnCenter(strings, isOn: isOn) : null,
      grip: grip,
    );
    Widget doors(Cuts? grip) => Tile(
      rank: Rank.lead,
      title: t('offices'),
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              if (!isOn) Text(t('waits'), style: quiet),
              if (offices.isEmpty)
                Text(t('none'), style: context.type.titleLarge)
              else if (opened.isEmpty)
                Text(t('without'), style: context.type.titleLarge)
              else
                OfficeDoors(
                  opened,
                  isOn: isOn,
                  actsOf: (office) => _acts(strings, office, isOn: isOn),
                ),
              if (offices.isNotEmpty) AboveGrip(grip, child: Text(t('officesNote'), style: quiet)),
            ],
          );
        },
      ),
    );

    final others = [
      if (hasMore)
        RowPanel(
          title: t('without'),
          about: planned.isEmpty ? t('eachHas') : null,
          children: [
            for (final one in planned)
              _Planned(
                legalEntityName(strings, one),
                open: _acts(strings, one, isOn: isOn).firstOrNull?.act,
              ),
            if (mayGroup)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: ActBar(firm: false, first: _openGroup(strings, whole)),
              ),
          ],
        ),
    ];

    // Until the center is on there is one thing to do, and it is read before the doors that wait for it.
    return isOn && MediaQuery.sizeOf(context).width < Sides.window && Gripping.isFor(context)
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Gripping(above: doors, below: center),
              ...others,
            ],
          )
        : Sides(
            isOn
                ? [doors(null), Aside(center(null)), for (final one in others) Aside(one)]
                : [center(null), doors(null), for (final one in others) Aside(one)],
          );
  }

  PageAct _turnCenter(Strings strings, {required bool isOn}) {
    final t = _words(strings);
    final way = isOn ? 'turnOff' : 'turnOn';

    return askAct(
      t(way),
      title: t('${way}Title'),
      body: t('${way}Body'),
      danger: isOn,
      asks: () async =>
          (_) => [reasonAsk(strings, required: false)],
      send: (answers) => _then(() => _center.turnCenter(on: !isOn, reason: reasonIn(answers))),
      done: t(isOn ? 'turnedOff' : 'turnedOn'),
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

  /// What the server lets this reader do about it, the likeliest first.
  List<OfficeAct> _acts(Strings strings, Json office, {required bool isOn}) {
    final t = _words(strings);
    final may = listOfActs(office);
    final name = legalEntityName(strings, office);
    final state = office['state'];
    if (office['id'] == null) {
      return [
        if (isOn && may.contains('open'))
          (
            act: askAct(
              t('open'),
              title: t('openFor', {'company': isolated(name)}),
              body: t('openForBody'),
              asks: _nothingAsked,
              send: (_) => _then(
                () => _center.open([idOf(mapOf(listOf(office['companies']).firstOrNull)['id'])]),
              ),
              done: t('opened'),
            ),
            means: t('openForBody'),
          ),
      ];
    }

    final id = idOf(office['id']);
    Future<void> to(String state, String? reason) =>
        _then(() => _center.turnOffice(id, state, reason: reason));
    OfficeAct turn(String to_, {required bool isDanger}) => (
      act: askAct(
        t(isDanger ? 'turnOff' : 'turnOn'),
        title: t(isDanger ? 'turnOffFor' : 'turnOnFor', {'office': isolated(name)}),
        body: t(isDanger ? 'turnOffForBody' : 'turnOnForBody'),
        danger: isDanger,
        asks: () async =>
            (_) => [reasonAsk(strings, required: false)],
        send: (answers) => to(to_, reasonIn(answers)),
        done: t(isDanger ? 'turnedOff' : 'turnedOn'),
      ),
      means: t(isDanger ? 'turnOffForBody' : 'turnOnForBody'),
    );
    OfficeAct hold({required bool isPause}) => (
      act: holdAct(
        strings,
        HoldOf.office,
        name: name,
        isPause: isPause,
        send: (reason) => to(isPause ? 'paused' : 'stopped', reason),
        done: strings('workforce.phone.settings.${isPause ? 'paused' : 'stopped'}'),
      ),
      means: strings('workforce.parts.stop.${isPause ? 'pause' : 'stop'}Body.office'),
    );

    return [
      if (const {'paused', 'stopped'}.contains(state) && may.contains('lift'))
        (
          act: askAct(
            strings('workforce.phone.settings.goOn'),
            title: strings('workforce.phone.settings.goOnFor', {'office': isolated(name)}),
            body: strings('workforce.phone.settings.goOnBody.$state'),
            // A stop is lifted with a reason. Behind a pause none is needed.
            asks: () async =>
                (_) => [reasonAsk(strings, required: state == 'stopped')],
            send: (answers) => to('on', reasonIn(answers)),
            done: strings('workforce.phone.settings.wentOn'),
          ),
          means: strings('workforce.phone.settings.goOnBody.$state'),
        ),
      if (state == 'off' && isOn && may.contains('turn')) turn('on', isDanger: false),
      if (state == 'on' && may.contains('stop')) hold(isPause: true),
      if (const {'on', 'paused'}.contains(state) && may.contains('stop')) hold(isPause: false),
      if (state == 'on' && may.contains('turn')) turn('off', isDanger: true),
    ];
  }

  Widget? _elsewhere(BuildContext context) {
    final t = _words(Strings.of(context));
    if (!auth.opensPage('admin.users')) return null;

    return RowPanel(
      title: t('elsewhere'),
      children: [
        EntryRow(
          name: t('links.users'),
          goesOn: true,
          onTap: () => openPage<void>(context, UsersScreen(auth: auth)),
        ),
      ],
    );
  }
}

/// The switch of the whole center. It is lime while everything waits for this reader to turn it on.
class _Center extends StatelessWidget {
  const _Center({required this.isOn, required this.turn, this.grip});

  final bool isOn;
  final PageAct? turn;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final page = context;
    final strings = Strings.of(context);
    String t(String key) => strings('workforce.shell.settings.$key');
    final asks = !isOn && turn != null;

    return Tile(
      rank: asks ? Rank.signal : Rank.usual,
      block: asks ? null : (hues) => isOn ? hues.teal : hues.mute,
      grip: grip,
      child: Builder(
        builder: (context) {
          final head = Headline(t('center'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (grip case final cut?) BesideGrip(cut, child: head) else head,
              Text(t(isOn ? 'on' : 'off'), style: FigureSize.head.words(context)),
              Text(t('centerNote'), style: context.type.bodyMedium),
              if (turn case final act?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    act.label,
                    kind: asks ? ActKind.main : ActKind.usual,
                    onPressed: () => act.form!(page),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}

/// A company that has no office yet. A press on it opens one, where this reader may.
class _Planned extends StatelessWidget {
  const _Planned(this.name, {required this.open});

  final String name;
  final PageAct? open;

  @override
  Widget build(BuildContext context) {
    final row = RowTouch(
      onTap: open == null ? null : () => open!.form!(context),
      child: Row(
        spacing: Space.three,
        children: [
          const DoorMark('none', size: 34),
          Expanded(child: NameText(name, style: context.type.titleSmall)),
          if (open != null) Icon(Signs.add, size: 20, color: context.shades.text2),
        ],
      ),
    );

    return open == null
        ? row
        : Tooltip(
            message: open!.label,
            child: MergeSemantics(child: Semantics(button: true, child: row)),
          );
  }
}
