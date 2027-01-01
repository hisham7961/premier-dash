/// What holds for the research of every company, and which model is asked first. Looked at once in a while, so both are folded.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/budget_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct, settledOn;
import '../office/brief_points.dart' show PointLight;
import '../parts/said.dart' show shareOf;
import 'pauses_part.dart';
import 'spend_words.dart';

const _units = ['pages', 'searches', 'renders', 'bytes', 'seconds'];
const _windows = ['run', 'day', 'month'];

/// The limits and ceilings that hold for every company, for whoever minds them.
class EveryCompany extends StatelessWidget {
  const EveryCompany(this.now, {super.key, required this.repository});

  final Json now;
  final BudgetRepository repository;

  @override
  Widget build(BuildContext context) {
    final may = mapOf(now['may']);
    final ceilings = rowsOf(now['ceilings']);
    final mayAdminister = may['administer'] == true;
    if (!mayAdminister && ceilings.isEmpty) return const SizedBox.shrink();

    final isPaused = now['pause'] != null;
    String everybody(String key) => told(context, 'everybody.$key');

    return RowPanel(
      title: Strings.of(context)('strategy.phone.budget.everybody'),
      foot: mayAdminister
          ? ActBar(
              firm: false,
              first: isPaused
                  ? goOnAct(
                      told(context, 'still.goOnAll'),
                      () => repository.pauseEveryCompany(null),
                    )
                  : pauseAct(
                      told(context, 'still.pauseAll'),
                      title: told(context, 'still.pauseAll'),
                      send: (what, because) => repository.pauseEveryCompany(what, because: because),
                    ),
            )
          : null,
      children: [
        FoldRow(
          name: everybody('limits'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(everybody('limitsNote')),
              for (final unit in _units)
                EntryRow(
                  name: told(context, 'units.$unit'),
                  about:
                      '${everybody('most')}: ${together(Strings.of(context), [for (final window in _windows) '${amountIn(context, unit, mapOf(mapOf(now['free_limits'])[unit])[window])} ${told(context, 'windows.$window')}'])}',
                ),
              if (mayAdminister || may['set_ceilings'] == true)
                ProseText(told(context, 'phone.limitsOnTheWeb')),
            ],
          ),
        ),
        if (may['set_ceilings'] == true || ceilings.isNotEmpty)
          FoldRow(
            name: everybody('ceilings'),
            figureText: ceilings.isEmpty ? null : countOf(context, ceilings.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(everybody('ceilingsNote')),
                if (ceilings.isEmpty) ProseText(everybody('noCeiling')),
                for (final one in ceilings)
                  FoldRow(
                    name: isolated('${one['name']}'),
                    lead: PointLight(one['is_on'] == true ? context.hues.teal : null),
                    about: everybody(one['is_on'] == true ? 'on' : 'off'),
                    figure: SaidFigure(_bound(context, one)),
                    within: (context) => Pairs([
                      (
                        everybody('companies'),
                        one['reaches_all'] == true
                            ? everybody('all')
                            : formatsOf(context).list([
                                for (final company in listOf(one['companies']))
                                  isolated(nameHere(context, company)),
                              ]),
                      ),
                      (everybody('bound'), _bound(context, one)),
                      if (one['module'] != null)
                        (everybody('module'), nameHere(context, one['module'])),
                      if (one['because'] case final String because)
                        (everybody('because'), isolated(because)),
                    ]),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  String _bound(BuildContext context, Json one) => formatsOf(context).list([
    if (one['month_usd'] != null) amount(context, one['month_usd'], 'USD', places: 2),
    if (one['month_pages'] != null)
      told(context, 'everybody.pagesOf', {'count': countOf(context, one['month_pages'])}),
  ]);
}

/// Which model is asked first for each kind of work, and which one the benchmark would ask. Where it would ask another,
/// the row says so and holds the press.
class ModelAdvice extends StatelessWidget {
  const ModelAdvice(this.rows, {super.key, required this.repository});

  final List<Json> rows;
  final BudgetRepository repository;

  /// A model, how much of what it answered was right, and when that was measured.
  List<(String, Object)> _side(BuildContext context, String key, Object? side) {
    if (side == null) return const [];
    final one = mapOf(side);
    final share = mapOf(one['quality'])['share'];

    return [
      (
        told(context, 'advice.$key'),
        [
          isolated(nameHere(context, one)),
          if (shareOf(share) != null)
            told(context, 'advice.right', {
              'share': isolated(
                '${formatsOf(context).decimal(Decimal.tryParse('$share'), places: 1)}%',
              ),
              'answers': countOf(context, one['answers']),
            }),
          if (one['measured_on'] case final String day)
            told(context, 'advice.measuredOn', {'date': formatsOf(context).date(day)}),
        ].join('\n'),
      ),
    ];
  }

  /// What a kind of work is called. Where several carry one name, each is called by what it is for.
  String _work(BuildContext context, Object? profile) {
    final name = nameHere(context, profile);
    final isShared = rows.where((one) => nameHere(context, one['profile']) == name).length > 1;
    final key = 'workforce.cost.purposes.${mapOf(profile)['purpose']}';
    final purpose = Strings.of(context)(key);

    return isShared && purpose != key ? purpose : name;
  }

  @override
  Widget build(BuildContext context) {
    bool isCompared(Json one) =>
        one['now'] != null || one['proposed'] != null || listOf(one['better_in']).isNotEmpty;
    final compared = rows.where(isCompared).toList();
    // The kinds of work nothing can be said of, by the reason: it is all there is to tell of them.
    final untold = <String, List<String>>{};
    for (final one in rows.where((one) => !isCompared(one))) {
      final why = inLanguage(Strings.of(context), one['said'], one['said_ar']) ?? '';
      (untold[why] ??= []).add(_work(context, one['profile']));
    }

    return RowPanel(
      title: told(context, 'advice.title'),
      about: told(context, 'advice.note'),
      children: [
        if (rows.isEmpty) ProseText(Strings.of(context)('state.empty')),
        for (final one in [
          ...compared.where((one) => mapOf(one['proposed'])['id'] != null),
          ...compared.where((one) => mapOf(one['proposed'])['id'] == null),
        ])
          FoldRow(
            name: _work(context, one['profile']),
            lead: PointLight(mapOf(one['proposed'])['id'] == null ? null : context.hues.amber),
            about: one['now'] == null ? null : isolated(nameHere(context, one['now'])),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                ProseText(
                  listOf(one['better_in']).isNotEmpty
                      ? formatsOf(context).list([
                          for (final key in listOf(one['better_in']))
                            told(context, 'advice.better_in.$key'),
                        ])
                      : inLanguage(Strings.of(context), one['said'], one['said_ar']) ?? '',
                ),
                Pairs([
                  ..._side(context, 'now', one['now']),
                  ..._side(context, 'proposed', one['proposed']),
                ]),
                if (mapOf(one['proposed'])['id'] case final model?)
                  ActBar(
                    firm: false,
                    first: PageAct.asking(told(context, 'advice.accept'), (context) async {
                      final done = await showSheet<bool>(
                        context,
                        FormSheet(
                          title: told(context, 'advice.acceptTitle', {
                            'model': isolated(nameHere(context, one['proposed'])),
                          }),
                          body: told(context, 'advice.acceptBody'),
                          action: told(context, 'advice.accept'),
                          send: (_) async {
                            await repository.askFirst(mapOf(one['profile'])['id'], model);

                            return true;
                          },
                        ),
                      );
                      if (done == true && context.mounted) {
                        await settledOn(context, told(context, 'advice.accepted'));
                      }
                    }),
                  ),
              ],
            ),
          ),
        for (final MapEntry(key: why, value: works) in untold.entries)
          EntryRow(
            name: formatsOf(context).list(works),
            lead: const PointLight(null),
            about: why.isEmpty ? null : why,
          ),
      ],
    );
  }
}
