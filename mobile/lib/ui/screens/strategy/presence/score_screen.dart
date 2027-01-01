/// The digital brand score, of the company or of one brand: the value or why there is none, every part with its weight and
/// what it was worked out from, and its course for as long as it was worked out the same way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/states.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'presence_words.dart';
import 'score_drawn.dart';

class BrandScoreScreen extends StatelessWidget {
  const BrandScoreScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.brandScore',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      _Score(PresenceReader(auth: auth, filters: filters, subject: subject)),
    ],
  );
}

class _Score extends StatefulWidget {
  const _Score(this.reader);

  final PresenceReader reader;

  @override
  State<_Score> createState() => _ScoreState();
}

class _ScoreState extends State<_Score> {
  int _days = 90;

  /// The sites and channels by their numbers, to name those a part was read on. They are asked for apart, and
  /// where they do not come the parts stand without their names.
  final _places = ValueNotifier<List<Json>>(const []);

  @override
  void initState() {
    super.initState();
    _name().ignore();
  }

  @override
  void dispose() {
    _places.dispose();
    super.dispose();
  }

  Future<void> _name() async {
    final now = await widget.reader.repository.home();
    if (mounted) _places.value = [...rowsOf(now['sites']), ...rowsOf(now['channels'])];
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    // What the days were before stays on the page while the others are on their way.
    beside: _days,
    rows: 6,
    panel: true,
    load: () => widget.reader.repository.score(_days),
    builder: (context, answer) => ValueListenableBuilder(
      valueListenable: _places,
      builder: (context, places, _) => _page(context, ScoreNow(answer), places),
    ),
  );

  Widget _page(BuildContext context, ScoreNow now, List<Json> places) {
    final choice = ScoreDays(_days, (days) => setState(() => _days = days));
    final kept = now.now['kept_id'];
    List<(String, VoidCallback)> way(Json part) => _way(context, now, part, places);

    return Sides([
      leading(
        context,
        (grip) => ScoreLead(
          now,
          grip: grip,
          choice: choice,
          evidence: kept == null
              ? null
              : () => showEvidence(
                  context,
                  what: presenceSays(context, 'score.what'),
                  load: () => widget.reader.repository.evidence('score', idOf(kept)),
                ),
        ),
        HoldsItBack.isThere(now)
            ? (grip) => HoldsItBack(now, reader: widget.reader, grip: grip, way: way)
            : null,
      ),
      ScoreParts(now, way: way),
      if (now.trend != null) Aside(ScoreCourse(now, choice: choice)),
    ]);
  }

  /// Where a part was read: the sites and channels by their names, and for the ratings the pages they stand on.
  List<(String, VoidCallback)> _way(
    BuildContext context,
    ScoreNow now,
    Json part,
    List<Json> places,
  ) {
    if (part['key'] == 'feedback') {
      final open = part['value'] == null
          ? null
          : widget.reader.tap(context, '/strategy/reputation?kind=review');

      return [if (open != null) (presenceSays(context, 'pages.reputation'), open)];
    }

    return [
      for (final id in listOf(mapOf(mapOf(now.now['basis'])[part['key']])['places']))
        if (places.where((one) => one['id'] == id).firstOrNull case final place?)
          if (widget.reader.tap(
                context,
                mapOf(place['kind'])['value'] == 'site'
                    ? '/strategy/presence/$id'
                    : '/strategy/channels?channel=$id',
              )
              case final open?)
            (nameOfPlace(Strings.of(context), place), open),
    ];
  }
}
