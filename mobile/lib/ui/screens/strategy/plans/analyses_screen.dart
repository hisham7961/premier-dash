/// The analyses a company keeps, by kind: what each is for, how many points were kept, and how many wait for
/// somebody to look at them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'plans_words.dart';

class AnalysesScreen extends StatelessWidget {
  const AnalysesScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `{'kind': 'swot', 'state': 'ended'}` as a link names them.
  final Map<String, String> at;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'studies.$key', args);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.analyses',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = PlansDesk(auth, filters, subject);

      return [
        PageNote(_t(context, 'subtitle')),
        CenterList(
          title: _t(context, 'title'),
          ask: desk.repository.analyses,
          start: {
            if (analysisKinds.contains(at['kind'])) 'kind': at['kind']!,
            if (at['state'] == 'ended' || at['state'] == 'all') 'state': at['state']!,
          },
          filters: [
            FormAsk.choice('kind', _t(context, 'kind'), [
              for (final kind in analysisKinds) (kind, say(context, 'kinds.$kind.name'), null),
            ]),
            FormAsk.choice('state', _t(context, 'state'), [
              ('ended', _t(context, 'ended'), null),
              ('all', Strings.of(context)('app.all'), null),
            ]),
          ],
          opening: Opening('state', all: 'all', said: _t(context, 'live')),
          // Without a state the server gives those in use, and the others are not among them.
          head: (rows, filters) => filters['state'] == null
              ? Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                  child: PageNote(_t(context, 'inUseOnly')),
                )
              : const SizedBox.shrink(),
          none: (_, {required isNarrowed}) => _t(context, isNarrowed ? 'noneFound' : 'noneInUse'),
          row: (one) => _row(context, one, desk),
          notes: (_) => [if (desk.mayPrepare) _t(context, 'beginOnTheWeb')],
        ),
        RowsCard(
          title: _t(context, 'which'),
          rows: [
            for (final kind in analysisKinds)
              RowTile(
                title: say(context, 'kinds.$kind.name'),
                lines: [say(context, 'kinds.$kind.for')],
              ),
          ],
        ),
      ];
    },
  );

  Widget _row(BuildContext context, Json one, PlansDesk desk) {
    final waiting = shareOf(one['suggested']) ?? 0;

    return RowTile(
      title: asSaid(one['name']) ?? '',
      chips: [
        if (waiting > 0) StateChip(sayMany(context, 'studies.wait', waiting), Signal.warning),
      ],
      lines: [
        formatsOf(context).facts([
          codeSaid(context, one['kind']),
          sayMany(context, 'studies.points', one['points']),
          if (asSaid(mapOf(one['plan'])['name']) case final name?)
            _t(context, 'ofPlan', {'name': name}),
        ]),
        _t(context, 'begun', {
          'name': asSaid(one['made_by']) ?? notKnown(context),
          'at': isolated(moment(context, one['made_at']) ?? notKnown(context)),
        }),
      ],
      onTap: desk.tap(context, '/strategy/analyses/${one['id']}'),
    );
  }
}
