/// Where the connectivity center works: its switch and that of each company, and the way to what is set
/// elsewhere. It is read while the center is off, because here is where it is turned on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/enterprise/enterprise_desk.dart';
import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/compliance_pieces.dart' show RowTile, RowsCard;
import '../legal/legal_links.dart';
import '../strategy/center_switch.dart';
import 'enterprise_links.dart';
import 'enterprise_modules.dart';
import 'enterprise_page.dart';

/// Pages of the platform that stand where they always stood, by the key of the name each has in the menu.
/// Those this phone has no page for are not drawn.
const enterpriseLeadsTo = <String, String>{
  '/workforce': 'nav.workforce',
  '/reports': 'nav.reports',
  '/strategy/decisions': 'strategy.board.pages.decisions',
};

class EnterpriseSettingsScreen extends StatefulWidget {
  const EnterpriseSettingsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<EnterpriseSettingsScreen> createState() => _EnterpriseSettingsScreenState();
}

class _EnterpriseSettingsScreenState extends State<EnterpriseSettingsScreen> {
  static const _own = {
    'turnOnBody': 'enterprise.base.settings.turnOnBody',
    'turnOffBody': 'enterprise.base.settings.turnOffBody',
    'turnOnForBody': 'enterprise.base.settings.turnOnForBody',
    'turnOffForBody': 'enterprise.base.settings.turnOffForBody',
    'paused': 'enterprise.base.settings.paused',
    'companiesNote': 'enterprise.base.settings.companiesNote',
    'noCompany': 'enterprise.base.settings.noCompany',
  };

  final _switches = GlobalKey<AsyncSectionState<Map<String, dynamic>>>();
  late final _repository = EnterpriseCenterRepository(widget.auth.api);

  /// The pages somebody may open follow from the switch, so who they are is asked again.
  Future<void> _reread() async {
    widget.filters.enterprise.askAgain();
    await widget.auth.refreshSession();
    await _switches.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final ways = [
      for (final MapEntry(key: address, value: name) in enterpriseLeadsTo.entries)
        if (legalLink(context, address, auth: widget.auth, filters: widget.filters)
            case final open?)
          (name, open),
    ];

    final within = [
      for (final page in pagesWithin('enterprise.settings'))
        if (enterpriseLink(context, page.address, auth: widget.auth, filters: widget.filters)
            case final open?)
          RowTile(title: strings(page.label), onTap: open),
    ];

    return EnterprisePage(
      page: 'enterprise.settings',
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, subject) => [
        ProseText(strings('enterprise.base.settings.subtitle')),
        AsyncSection<Map<String, dynamic>>(
          key: _switches,
          load: _repository.center,
          rows: 5,
          panel: true,
          builder: (context, center) => CenterSwitch(
            // What is closed to this reader is not theirs to turn, and is said on the pages themselves.
            now: {
              ...center,
              'companies': [
                for (final row in center['companies'] as List<Map<String, dynamic>>)
                  if (row['closed'] == null) row,
              ],
            },
            own: _own,
            turn: (company, {required on, reason}) => company == null
                ? _repository.turnCenter(on: on, reason: reason)
                : _repository.turnCompany(company, on: on, reason: reason),
            done: _reread,
          ),
        ),
        if (within.isNotEmpty)
          RowsCard(title: strings('enterprise.base.area.besides'), rows: within),
        if (ways.isNotEmpty)
          SectionCard(
            title: strings('enterprise.base.settings.elsewhere'),
            padding: EdgeInsets.zero,
            child: Column(
              children: [
                for (final (name, open) in ways)
                  ListTile(
                    title: Text(strings(name)),
                    trailing: const Icon(Signs.onward),
                    onTap: open,
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
