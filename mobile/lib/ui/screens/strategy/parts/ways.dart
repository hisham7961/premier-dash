import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../strategy_links.dart';

/// The ways to search and to read, folded away: how many work now, and which do not and why.
class WaysOut extends StatelessWidget {
  const WaysOut(this.ways, {super.key, required this.auth, required this.filters});

  /// `{key, does, provider, state, is_held, reason, last_success_at}`, as every piece hands them on.
  final List<Json> ways;
  final AuthController auth;
  final FiltersController filters;

  static bool _works(Json way) => way['state'] == 'ready' && way['is_held'] != true;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final searching = ways.where((way) => way['does'] == 'search');
    final some = searching.where(_works).length;
    final open = centerTap(context, '/strategy/sources', auth: auth, filters: filters);

    return Folded(
      title: some == 0
          ? strings('strategy.parts.ways.none')
          : strings('strategy.parts.ways.some', {
              'n': formats.count(some),
              'all': formats.count(searching.length),
            }),
      bare: true,
      children: [
        for (final way in ways)
          RowTile(
            title: way['provider'] == null
                ? strings('strategy.fetch.ways.${way['key']}.name')
                : isolated('${way['provider']}'),
            chips: [
              StateChip(
                strings(
                  'strategy.fetch.ways.states.${way['is_held'] == true ? 'held' : way['state']}',
                ),
                _works(way)
                    ? Signal.positive
                    : way['state'] == 'off' && way['is_held'] != true
                    ? Signal.none
                    : Signal.warning,
              ),
            ],
            lines: [
              strings('strategy.parts.ways.does.${way['does']}'),
              if (!_works(way)) saidOf(strings, way['reason']),
              if (way['last_success_at'] case final String day)
                strings('strategy.parts.ways.lastSuccess', {'when': formats.dateTime(day)}),
            ],
          ),
        if (open != null) LinkLine(strings('strategy.parts.ways.more'), open),
      ],
    );
  }
}
