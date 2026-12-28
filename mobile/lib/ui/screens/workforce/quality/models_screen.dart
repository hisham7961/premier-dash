/// Which approved model is good enough for which kind of work: the answer for each kind, then the cases it
/// rests on. A model that was not asked enough is not called bad, and two that agree prove nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../cost/cost_words.dart' show amountSaid;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../workforce_page.dart';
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
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) => [
      AsyncSection<Json>(rows: 8, load: QualityRepository(office.desk).models, builder: _models),
    ],
  );

  Widget _models(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'models.$key', args);
    final kinds = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    if (kinds.every((one) => rowsOf(one['models']).isEmpty)) {
      return StateBlock(state: LoadState.empty, title: t('none'));
    }
    String codeOf(Json one) => '${mapOf(one['kind'])['code']}';
    final shown = kinds.where((one) => codeOf(one) == _kind).firstOrNull ?? kinds.first;
    final never = listOf(meta['never_cheaper']);
    List<String> good(Json one) => [
      for (final model in rowsOf(one['models']))
        if (mapOf(model['state'])['code'] == 'good_enough') isolated(namedIn(strings, model)),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        QuietLine(t('subtitle')),
        RowsCard(
          title: t('overview'),
          rows: [
            for (final one in kinds)
              RowTile(
                title: saidIn(strings, one['kind']) ?? '',
                lines: [
                  '${t('fits')}: ${good(one).isEmpty ? t('noneFits') : formatsOf(context).list(good(one))}',
                  '${t('floor')}: ${shareSaid(context, one['floor']) ?? ''}',
                  if (never.contains(codeOf(one))) t('neverCheaper'),
                ],
              ),
          ],
          foot: [QuietLine(t('agreeing'))],
        ),
        ChoiceMenu<String>(
          label: t('kind'),
          value: codeOf(shown),
          choices: [for (final one in kinds) (codeOf(one), saidIn(strings, one['kind']) ?? '')],
          onChanged: (kind) => setState(() => _kind = kind),
        ),
        RowsCard(
          title: t('rests'),
          note: t('least', {
            'n': countOf(context, shown['least_cases']),
            'days': countOf(context, meta['most_days']),
          }),
          empty: t('none'),
          rows: [
            for (final model in rowsOf(shown['models']))
              _model(context, model, mayCost: listOfActs(meta).contains('view_costs')),
          ],
        ),
      ],
    );
  }

  Widget _model(BuildContext context, Json model, {required bool mayCost}) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'models.$key', args);
    final missing = strings('strategy.parts.notKnown');
    final work = mapOf(model['work']);
    final right = countsSaid(context, {'numerator': model['right'], 'denominator': model['cases']});

    return RowTile(
      title: isolated(namedIn(strings, model)),
      children: [
        saidMark(strings, 'fit', model['state']),
        if (saidIn(strings, model['why']) case final why?) QuietLine(why),
        if (model['provider'] case final provider?) QuietLine(isolated('$provider')),
        FactRow(
          t('right'),
          value: together(strings, [
            shareSaid(context, model['share']) ?? missing,
            right,
            if (model['broke'] case final int many when many > 0)
              t('broke', {'n': countOf(context, many)}),
          ]),
        ),
        FactRow(
          t('reviewed'),
          value: (work['looked_at'] as num? ?? 0) > 0
              ? t('accepted', {
                  'n': countOf(context, work['accepted']),
                  'all': countOf(context, work['looked_at']),
                })
              : t('notReviewed'),
        ),
        FactRow(
          t('time'),
          value: switch (model['milliseconds']) {
            final num length => t('seconds', {
              'n': isolated(
                formatsOf(context)
                    .decimal(Decimal.tryParse((length / 1000).toStringAsFixed(1)), places: 1),
              ),
            }),
            _ => missing,
          },
        ),
        FactRow(
          t('where'),
          value: t(
            model['evaluated_on'] == null
                ? 'whereUnknown'
                : model['is_local'] == true
                ? 'inside'
                : 'outside',
          ),
        ),
        if (mayCost)
          FactRow(
            t('cost'),
            value: switch (model['cost_micros']) {
              final num micros => amountSaid(context, (micros / 1e6).toStringAsFixed(6), 'USD'),
              _ => missing,
            },
          ),
        FactRow(
          t('asked'),
          value: model['evaluated_on'] == null ? t('never') : dayOf(context, model['evaluated_on']),
        ),
      ],
    );
  }
}
