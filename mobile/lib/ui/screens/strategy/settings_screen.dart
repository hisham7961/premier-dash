/// Where the strategic center works, and who may do what in it: its switch, the switch of each company,
/// and its permissions in words. What is set elsewhere is reached from here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/strategy/strategy_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/papers.dart' show inLanguage;
import '../../../state/app_state.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/compliance_pieces.dart';
import '../legal/legal_links.dart';
import '../users_screen.dart';
import 'center_switch.dart';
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
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, subject) => [
        ProseText(t('subtitle')),
        AsyncSection<Map<String, dynamic>>(
          key: _switches,
          load: _repository.switches,
          rows: 5,
          panel: true,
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
          rows: 6,
          panel: true,
          builder: _drawPermissions,
        ),
        _elsewhere(context, strings),
      ],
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
            Navigator.of(context)
                .push(MaterialPageRoute<void>(builder: (_) => UsersScreen(auth: widget.auth)));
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
              trailing: const Icon(Signs.onward),
              onTap: open,
            ),
        ],
      ),
    );
  }
}
