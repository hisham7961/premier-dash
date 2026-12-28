/// What is expected for the months ahead as it was first said, what came in where they are over, and how
/// good the forecasts were.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../strategy_page.dart';
import 'guard_words.dart';

class ForecastsScreen extends StatelessWidget {
  const ForecastsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.forecasts',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      ProseText(say(context, 'forecasts.subtitle'), style: Theme.of(context).textTheme.bodySmall),
      AsyncSection<Json>(
        load: GuardDesk(auth, filters, subject).repository.forecasts,
        rows: 6,
        builder: _parts,
      ),
    ],
  );

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'forecasts.$key', args);

  Widget _parts(BuildContext context, Json all) {
    final told = rowsOf(all['forecasts']);
    if (told.isEmpty) {
      return RowsCard(title: _t(context, 'ahead'), empty: _t(context, 'none'));
    }
    // What was said last is read first, what is nearest before the rest of it, and what was said before
    // that is behind "show all".
    String saidOn(Json one) => '${one['made_on']}';
    final waiting = [
      for (final one in told.reversed)
        if (one['state'] == 'waiting') one,
    ];
    final days = {for (final one in waiting) saidOn(one)}.toList()..sort((a, b) => b.compareTo(a));
    final ahead = [
      for (final day in days)
        for (final one in waiting)
          if (saidOn(one) == day) one,
    ];
    final saidLast = ahead.where((one) => saidOn(one) == days.first).length;
    final over = [
      for (final one in told)
        if (one['state'] != 'waiting') one,
    ];
    final names = {for (final one in told) one['metric']: figureName(context, one)};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: _t(context, 'ahead'),
          empty: _t(context, 'aheadNone'),
          most: saidLast < 3 ? 3 : saidLast,
          rows: [for (final one in ahead) _ahead(context, one)],
        ),
        RowsCard(
          title: _t(context, 'over'),
          empty: _t(context, 'overNone'),
          most: 12,
          rows: [for (final one in over) _over(context, one)],
        ),
        RowsCard(
          title: _t(context, 'reliability'),
          note: _t(context, 'reliabilityNote'),
          rows: [
            for (final one in rowsOf(all['figures']))
              RowTile(
                title: names[one['metric']] ?? notKnown(context),
                lines: [
                  '${_t(context, 'checked')}: ${isolated(countOf(context, one['checked']))}',
                  if (one['checked'] != 0)
                    '${_t(context, 'within')}: ${isolated(countOf(context, one['within']))}',
                  '${_t(context, 'off')}: ${one['off_on_average'] == null ? _t(context, 'tooFew') : shareIn(context, one['off_on_average'])}',
                ],
              ),
          ],
          foot: [
            for (final key in const ['kept', 'range', 'basis'])
              ProseText(_t(context, 'method.$key'), style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
      ],
    );
  }

  /// How it was worked out, with the number of that way.
  static String? _method(BuildContext context, Json one) {
    final said = mapOrNull(one['method_label']);
    return said == null ? null : inLanguage(Strings.of(context), said['en'], said['ar']);
  }

  Widget _ahead(BuildContext context, Json one) {
    final (low, high) = (mapOrNull(one['low']), mapOrNull(one['high']));

    return RowTile(
      title: figureName(context, one),
      lines: [spanOf(context, one['days']), _method(context, one)],
      children: [
        FiguresOf(
          [(_t(context, 'expected'), one['expected'])],
          kind: one['kind'],
          beneath: [
            FigureRow(
              start: Text(_t(context, 'range'), style: Theme.of(context).textTheme.bodySmall),
              end: low == null || high == null
                  ? Text(_t(context, 'noRange'), style: Theme.of(context).textTheme.bodySmall)
                  : _Range(Metric.from(low), Metric.from(high), kind: one['kind']),
            ),
          ],
        ),
        ProseText(
          '${_t(context, 'madeOn')}: ${isolated(dayOf(context, one['made_on']) ?? notKnown(context))}',
          style: Theme.of(context).textTheme.bodySmall,
        ),
        ProseText(
          '${_t(context, 'basis')}: '
          '${sayMany(context, 'forecasts.basisOf', one['months_known'])}',
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }

  Widget _over(BuildContext context, Json one) => RowTile(
    title: figureName(context, one),
    chips: [
      switch (one['was_within']) {
        true => StateChip(_t(context, 'inside'), Signal.positive),
        false => StateChip(_t(context, 'outside'), Signal.warning),
        _ => StateChip(sentence(context, one['state_said']) ?? notKnown(context), Signal.none),
      },
    ],
    lines: [
      spanOf(context, one['days']),
      _method(context, one),
      sentence(context, one['waits_for']),
    ],
    children: [
      FiguresOf(
        [(_t(context, 'expected'), one['expected']), (_t(context, 'actual'), one['actual'])],
        kind: one['kind'],
        beneath: [
          FigureRow(
            start: Text(_t(context, 'offBy'), style: Theme.of(context).textTheme.bodySmall),
            end: Text(shareIn(context, one['off_percent'])),
          ),
        ],
      ),
    ],
  );
}

/// Between which figures the outcome is expected.
class _Range extends StatelessWidget {
  const _Range(this.low, this.high, {required this.kind});

  final Metric low;
  final Metric high;
  final Object? kind;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 6,
    children: [
      MetricText(low, kind: kindIn(kind, low)),
      const ExcludeSemantics(child: Text('–')),
      MetricText(high, kind: kindIn(kind, high)),
    ],
  );
}
