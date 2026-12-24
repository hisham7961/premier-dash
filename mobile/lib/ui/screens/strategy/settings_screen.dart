/// Where the strategic center works, and who may do what in it: its switch, the switch of each company,
/// and its permissions in words. What is set elsewhere is reached from here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart' show inLanguage;
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart';
import '../legal/legal_links.dart';
import '../users_screen.dart';
import 'strategy_page.dart';

class StrategySettingsScreen extends StatefulWidget {
  const StrategySettingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<StrategySettingsScreen> createState() => _StrategySettingsScreenState();
}

class _StrategySettingsScreenState extends State<StrategySettingsScreen> {
  final _switches = GlobalKey<AsyncSectionState<Map<String, dynamic>>>();
  late final _repository = StrategyCenterRepository(widget.auth.api);

  /// Turns the center, or one company of it, with a reason that is kept. The pages somebody may open
  /// follow from it, so who they are is asked again.
  Future<void> _turn(Map<String, dynamic>? company, {required bool on}) async {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('strategy.web.settings.$key', args);
    final of = company == null ? '' : 'For';
    final turn = on ? 'turnOn' : 'turnOff';

    final isDone = await showSheet<Object>(
      context,
      FormSheet(
        title: company == null
            ? t('${turn}Title')
            : t(turn + of, {'company': isolated(legalEntityName(strings, company))}),
        body: t('$turn${of}Body'),
        action: t(turn),
        danger: !on,
        asks: (_) => [FormAsk.words('reason', t('reason'), hint: t('reasonHint'), lines: 2)],
        send: (answers) async {
          final reason = '${answers['reason'] ?? ''}'.trim();
          final said = reason.isEmpty ? null : reason;
          await (company == null
              ? _repository.turnCenter(on: on, reason: said)
              : _repository.turnCompany(idOf(company['id']), on: on, reason: said));

          return true;
        },
      ),
    );
    if (isDone == null || !mounted) return;

    sayDone(context, t(on ? 'turnedOn' : 'turnedOff'));
    widget.filters.strategy.askAgain();
    await widget.auth.refreshSession();
    await _switches.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.web.settings.$key');

    return StrategyPage(
      page: 'strategy.settings',
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, subject) => [
        ProseText(t('subtitle')),
        AsyncSection<Map<String, dynamic>>(
          key: _switches,
          load: _repository.switches,
          rows: 5,
          panel: true,
          builder: _drawSwitches,
        ),
        AsyncSection<List<Map<String, dynamic>>>(
          title: t('permissions'),
          load: _repository.permissions,
          rows: 6,
          panel: true,
          builder: _drawPermissions,
        ),
        _elsewhere(context, strings),
      ],
    );
  }

  Widget _drawSwitches(BuildContext context, Map<String, dynamic> center) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.web.settings.$key');
    final isOn = center['is_on'] == true;
    final rows = [for (final row in listOf(center['companies'])) mapOf(row)];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        SectionCard(
          title: t('center'),
          trailing: _chip(strings, isOn),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              Text(_since(strings, center)),
              if (center['reason'] case final String why) ProseText(isolated(why)),
              ProseText(t('centerNote'), style: Theme.of(context).textTheme.bodySmall),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: OutlinedButton(
                  onPressed: () => _turn(null, on: !isOn),
                  child: Text(t(isOn ? 'turnOff' : 'turnOn')),
                ),
              ),
            ],
          ),
        ),
        RowsCard(
          title: t('companies'),
          note: t(isOn ? 'companiesNote' : 'waitsForCenter'),
          empty: t('noCompany'),
          rows: [for (final row in rows) _company(strings, row, centerIsOn: isOn)],
        ),
      ],
    );
  }

  Widget _company(Strings strings, Map<String, dynamic> row, {required bool centerIsOn}) {
    String t(String key) => strings('strategy.web.settings.$key');
    final isOn = row['is_on'] == true;

    return RowTile(
      title: isolated(legalEntityName(strings, row)),
      chips: [_chip(strings, isOn, isPaused: row['is_paused'] == true)],
      lines: [
        if (row['since'] != null) _since(strings, row),
        if (row['reason'] case final String why) isolated(why),
        if (row['is_paused'] == true)
          if (row['pause_reason'] case final String why) isolated(why),
      ],
      // It can always be turned off. Turned on it can be once the center is.
      action: isOn || centerIsOn
          ? (t(isOn ? 'turnOff' : 'turnOn'), () => _turn(row, on: !isOn))
          : null,
    );
  }

  Widget _chip(Strings strings, bool isOn, {bool isPaused = false}) => StateChip(
    strings('strategy.web.settings.${!isOn ? 'off' : (isPaused ? 'paused' : 'on')}'),
    !isOn ? Signal.none : (isPaused ? Signal.warning : Signal.positive),
  );

  String _since(Strings strings, Map<String, dynamic> row) {
    final isOn = row['is_on'] == true;
    final day = row['since'] as String?;
    final by = switch (row['by']) {
      final Map<dynamic, dynamic> person => '${person['name'] ?? ''}',
      final Object name => '$name',
      null => '',
    };
    if (day == null) return strings('strategy.web.settings.${isOn ? 'on' : 'off'}');

    return strings(
      'strategy.web.settings.center${isOn ? 'On' : 'Off'}${by.isEmpty ? (isOn ? '' : 'Since') : 'By'}',
      {'date': Formats(strings.locale.languageCode).date(day), 'name': isolated(by)},
    );
  }

  Widget _drawPermissions(BuildContext context, List<Map<String, dynamic>> rows) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.web.settings.$key');

    return RowsCard(
      title: t('permissions'),
      note: t('permissionsNote'),
      rows: [
        for (final row in rows)
          RowTile(
            title: inLanguage(strings, row['name'], row['name_ar']) ?? '',
            chips: [if (row['is_sensitive'] == true) StateChip(t('sensitive'), Signal.warning)],
            lines: [?inLanguage(strings, row['does'], row['does_ar'])],
          ),
      ],
    );
  }

  Widget _elsewhere(BuildContext context, Strings strings) {
    String t(String key) => strings('strategy.web.settings.$key');
    VoidCallback? link(String address) =>
        legalLink(context, address, auth: widget.auth, filters: widget.filters);
    final ways = [
      if (widget.auth.opensPage('admin.users'))
        (
          'users',
          () {
            Navigator.of(context).push(
              MaterialPageRoute<void>(builder: (_) => UsersScreen(auth: widget.auth)),
            );
          } as VoidCallback,
        ),
      if (link('/legal') case final open?) ('legal', open),
      if (link('/strategy/budget') case final open?) ('budget', open),
      if (link('/strategy/sources') case final open?) ('sources', open),
    ];
    if (ways.isEmpty) return const SizedBox.shrink();

    return SectionCard(
      title: t('elsewhere'),
      padding: EdgeInsets.zero,
      child: Column(
        children: [
          for (final (name, open) in ways)
            ListTile(
              title: Text(t('links.$name')),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: open,
            ),
        ],
      ),
    );
  }
}
