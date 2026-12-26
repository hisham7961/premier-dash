/// Which companies are put side by side. Several are never taken from what is chosen elsewhere: somebody
/// names them here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/strategy_view.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';

/// Whether this reader may put several companies beside one another. It costs two permissions, and the
/// server refuses it whatever is asked.
bool mayCompare(AuthController auth) =>
    (auth.user?.can('strategy.view_portfolio') ?? false) &&
    (auth.user?.can('reports.view_combined') ?? false);

/// What a company of the center is called in a list, with why it does not open where it does not.
String companyTold(Strings strings, Map<String, dynamic> row) {
  final company = isolated(legalEntityName(strings, row));

  return switch (row) {
    _ when row['closed'] != null => strings('strategy.web.view.companyClosed', {
      'company': company,
    }),
    _ when row['is_on'] != true => strings('strategy.web.view.companyOff', {'company': company}),
    _ => company,
  };
}

/// Asked on any center that shows several: [view] is what that one has in view.
Future<void> chooseSeveral(BuildContext context, StrategyView view) =>
    showSheet<void>(context, _Several(view));

class _Several extends StatefulWidget {
  const _Several(this.view);

  final StrategyView view;

  @override
  State<_Several> createState() => _SeveralState();
}

class _SeveralState extends State<_Several> {
  late final _view = widget.view;
  late final _chosen = {..._view.group};
  bool _isTooFew = false;

  void _show() {
    if (_chosen.length < 2) return setState(() => _isTooFew = true);
    Navigator.of(context).pop();
    _view.chooseGroup(_chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.web.several.$key');

    return ActSheet(
      title: t('title'),
      body: t('body'),
      action: t('show'),
      onDone: _show,
      busy: false,
      refusals: [if (_isTooFew) t('least')],
      children: [
        for (final row in _view.companies)
          CheckboxListTile(
            value: _chosen.contains(row['id']),
            onChanged: _view.isOpenFor(row)
                ? (yes) => setState(() {
                    _isTooFew = false;
                    final id = idOf(row['id']);
                    yes == true ? _chosen.add(id) : _chosen.remove(id);
                  })
                : null,
            title: Text(companyTold(strings, row)),
            controlAffinity: ListTileControlAffinity.leading,
            contentPadding: EdgeInsets.zero,
          ),
      ],
    );
  }
}
