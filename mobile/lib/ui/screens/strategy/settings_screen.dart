/// Where the strategic center works, and who may do what in it: its switch, the switch of each company,
/// and its permissions in words. What is set elsewhere is reached from here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/papers.dart' show inLanguage;
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import '../legal/legal_links.dart';
import '../users_screen.dart';
import 'center_switch.dart';
import 'office/brief_points.dart' show PointLight;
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

  /// The pages somebody may open follow from the switch, so who they are is asked again.
  Future<void> _reread() async {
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
      hasSides: true,
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, subject) => [
        AsyncSection<Map<String, dynamic>>(
          key: _switches,
          load: _repository.switches,
          rows: 5,
          panel: true,
          shape: const LeadShape(),
          builder: (context, center) => CenterSwitch(
            now: center,
            turn: (company, {required on, reason}) => company == null
                ? _repository.turnCenter(on: on, reason: reason)
                : _repository.turnCompany(company, on: on, reason: reason),
            done: _reread,
          ),
        ),
        AsyncSection<List<Map<String, dynamic>>>(
          title: t('permissions'),
          load: _repository.permissions,
          rows: 2,
          panel: true,
          builder: _drawPermissions,
        ),
        _elsewhere(context, strings),
      ],
    );
  }

  /// Looked up when a role is made, and else in nobody's way: what can do harm by itself, and the rest.
  Widget _drawPermissions(BuildContext context, List<Map<String, dynamic>> rows) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final grave = [...rows.where((row) => row['is_sensitive'] == true)];
    final others = [...rows.where((row) => row['is_sensitive'] != true)];

    return RowPanel(
      title: strings('strategy.web.settings.permissions'),
      about: strings('strategy.web.settings.permissionsNote'),
      children: [
        for (final (name, group, hue) in [
          (strings('strategy.web.settings.sensitive'), grave, context.hues.amber),
          (strings('strategy.phone.settings.others'), others, null),
        ])
          if (group.isNotEmpty)
            FoldRow(
              name: name,
              lead: PointLight(hue),
              figureText: formats.count(group.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final row in group)
                    EntryRow(
                      name: inLanguage(strings, row['name'], row['name_ar']) ?? '',
                      about: inLanguage(strings, row['does'], row['does_ar']),
                    ),
                ],
              ),
            ),
      ],
    );
  }

  Widget _elsewhere(BuildContext context, Strings strings) {
    String t(String key) => strings('strategy.web.settings.$key');
    VoidCallback? link(String address) =>
        legalLink(context, address, auth: widget.auth, filters: widget.filters);
    final ways = <(String, VoidCallback)>[
      if (widget.auth.opensPage('admin.users'))
        ('users', () => openPage<void>(context, UsersScreen(auth: widget.auth))),
      if (link('/legal') case final open?) ('legal', open),
      if (link('/strategy/budget') case final open?) ('budget', open),
      if (link('/strategy/sources') case final open?) ('sources', open),
    ];
    if (ways.isEmpty) return const SizedBox.shrink();

    return RowPanel(
      title: t('elsewhere'),
      children: [
        for (final (name, open) in ways)
          EntryRow(name: t('links.$name'), goesOn: true, onTap: open),
      ],
    );
  }
}
