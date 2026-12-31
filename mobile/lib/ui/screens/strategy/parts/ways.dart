import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart' show isolated;
import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../strategy_links.dart';
import 'lights.dart';
import 'words.dart' show beside;

/// How many ways to search work now, a light for each of them. It opens on all ways, those that only read a page as
/// well: which do not work and why.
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

    return FoldRow(
      name: some == 0
          ? strings('strategy.parts.ways.none')
          : strings('strategy.parts.ways.some', {
              'n': formats.count(some),
              'all': formats.count(searching.length),
            }),
      beneath: lightsOf([for (final way in searching) _hue(context, way)]),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final way in ways)
            EntryRow(
              name: way['provider'] == null
                  ? strings('strategy.fetch.ways.${way['key']}.name')
                  : isolated('${way['provider']}'),
              lead: PointLight(_hue(context, way)),
              about: beside(strings, [
                strings(
                  'strategy.fetch.ways.states.${way['is_held'] == true ? 'held' : way['state']}',
                ),
                amidLine(strings('strategy.parts.ways.does.${way['does']}')),
              ]),
              beneath: quietly(context, [
                if (!_works(way)) saidOf(strings, way['reason']),
                if (way['last_success_at'] case final String day)
                  strings('strategy.parts.ways.lastSuccess', {'when': formats.dateTime(day)}),
              ]),
            ),
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(strings('strategy.parts.ways.more'), onPressed: open),
            ),
        ],
      ),
    );
  }

  /// Teal works, amber does not though it should, an outline is off.
  static HueStep? _hue(BuildContext context, Json way) => _works(way)
      ? context.hues.teal
      : way['state'] == 'off' && way['is_held'] != true
      ? null
      : context.hues.amber;
}
