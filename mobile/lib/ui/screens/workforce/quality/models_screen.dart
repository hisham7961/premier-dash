/// Which approved model is good enough for which kind of work: every kind on one scale, with where good enough begins and
/// where each model stands, and under it what the answer for the pressed kind rests on. A model that was not asked
/// enough is not called bad, and two that agree prove nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/states.dart';
import '../closed_office.dart' show listOfActs;
import '../workforce_page.dart';
import 'model_levels.dart';
import 'quality_words.dart';

class ModelsScreen extends StatefulWidget {
  const ModelsScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// The `kind` of work a link named.
  final Map<String, String> start;

  @override
  State<ModelsScreen> createState() => _ModelsScreenState();
}

class _ModelsScreenState extends State<ModelsScreen> {
  late String? _kind = widget.start['kind'];

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.models',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) => [
      AsyncSection<Json>(
        rows: 8,
        panel: true,
        load: QualityRepository(office.desk).models,
        builder: _models,
      ),
    ],
  );

  Widget _models(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final kinds = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    if (kinds.every((one) => rowsOf(one['models']).isEmpty)) {
      return StateBlock(
        state: LoadState.empty,
        title: qualitySay(strings, 'models.noneApproved'),
        body: qualitySay(strings, 'models.noneMeans'),
      );
    }
    final shown =
        kinds.where((one) => ModelLevels.codeOf(one) == _kind).firstOrNull ??
        kinds.where((one) => rowsOf(one['models']).any(isGoodEnough)).firstOrNull ??
        kinds.first;

    Widget lead(Cuts? grip) => ModelLevels(
      kinds,
      chosen: ModelLevels.codeOf(shown),
      guarded: listOf(meta['never_cheaper']),
      onChoose: (kind) => setState(() => _kind = kind),
      grip: grip,
    );
    Widget told(Cuts? grip) => ModelEvidence(
      shown,
      mayCost: listOfActs(meta).contains('view_costs'),
      mostDays: meta['most_days'],
      grip: grip,
    );
    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([lead(null), Aside(told(null))]);
    }

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: told)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), told(null)],
          );
  }
}
