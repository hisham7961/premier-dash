/// Where the connectivity center works: its switch and that of each company, and the way to what is set
/// elsewhere. It is read while the center is off, because here is where it is turned on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/enterprise/enterprise_desk.dart';
import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import '../legal/legal_links.dart';
import '../strategy/center_switch.dart';
import '../center/purposes.dart' show purposes;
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

  /// What the switch said last: the companies stand beside it, in a piece of their own.
  Map<String, dynamic>? _center;

  Future<Map<String, dynamic>> _read() async {
    final center = await _repository.center();
    final now = {
      ...center,
      // What is closed to this reader is not theirs to turn, and is said on the pages themselves. Those it works for are read first.
      'companies': [
        for (final isOn in const [true, false])
          for (final row in center['companies'] as List<Map<String, dynamic>>)
            if (row['closed'] == null && (row['is_on'] == true) == isOn) row,
      ],
    };
    if (mounted) setState(() => _center = now);

    return now;
  }

  Widget _switch(Map<String, dynamic> center, SwitchPart only) => CenterSwitch(
    now: center,
    own: _own,
    only: only,
    turn: (company, {required on, reason}) => company == null
        ? _repository.turnCenter(on: on, reason: reason)
        : _repository.turnCompany(company, on: on, reason: reason),
    done: _reread,
  );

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
          EntryRow(
            name: strings(page.label),
            about: switch (purposes[page.page]) {
              final said? => strings(said),
              null => null,
            },
            goesOn: true,
            onTap: open,
          ),
    ];

    return EnterprisePage(
      page: 'enterprise.settings',
      auth: widget.auth,
      filters: widget.filters,
      hasSides: true,
      regions: (context, subject) => [
        // On a tablet what is set elsewhere stands under the switch, beside the companies.
        Sides([
          AsyncSection<Map<String, dynamic>>(
            key: _switches,
            load: _read,
            rows: 5,
            panel: true,
            builder: (context, center) => _switch(center, SwitchPart.center),
          ),
          if (_center case final center?) Aside(_switch(center, SwitchPart.companies)),
          if (within.isNotEmpty || ways.isNotEmpty)
            RowPanel(
              title: strings('enterprise.base.settings.elsewhere'),
              children: [
                ...within,
                for (final (name, open) in ways)
                  EntryRow(name: strings(name), goesOn: true, onTap: open),
              ],
            ),
        ]),
      ],
    );
  }
}
