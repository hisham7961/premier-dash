/// One plan, item by item: which steps are shown, by what, and who saw it at work.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/technology_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../widgets/primitives.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'tech_parts.dart';

class PlanScreen extends StatelessWidget {
  const PlanScreen(this.plan, {super.key, required this.auth, required this.filters});

  final int plan;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.project_plan',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final its = TechnologyRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk} $plan'),
          rows: 6,
          load: () => its.plan(plan),
          builder: (context, told) {
            final one = mapOf(told['data']);
            final items = rowsOf(one['items']);
            final mayAct = mapOf(told['meta'])['may_propose'] == true && stateOf(one) == 'holds';

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                RowsCard(
                  title: '${mapOf(one['project'])['name']}',
                  rows: [
                    RowTile(
                      title: '${one['name']}',
                      figure: MetricText(Metric.from(one['progress'])),
                      chips: [stateChip(strings, one)],
                      lines: [
                        techWord(strings, 'version', {'n': isolated('${one['version']}')}),
                        '${one['why']}',
                        ...signedBy(context, one),
                      ],
                      children: [
                        if (mayAct)
                          ActBar(others: [_end(strings, its, '${one['name']}')], firm: false),
                      ],
                    ),
                  ],
                ),
                RowsCard(
                  title: techWord(strings, 'itemsOf', {'n': isolated('${items.length}')}),
                  rows: [for (final item in items) _item(context, item, mayAct ? its : null)],
                ),
              ],
            );
          },
        ),
      ];
    },
  );

  Widget _item(BuildContext context, Json item, TechnologyRepository? its) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);
    final seen = item['seen'];
    final shownBy = [
      for (final key in item['shown_by'] as List? ?? const [])
        if ('$key'.split(':') case [final kind, ...final which])
          '${t('kinds.$kind')} ${isolated(which.join(':'))}',
    ];

    return RowTile(
      title: '${item['code']} ${item['title']}',
      chips: [
        StateChip(
          t(switch (item['is_done']) {
            true => 'isDone',
            false => 'isOpen',
            _ => 'isUntold',
          }),
          item['is_done'] == true ? Signal.positive : Signal.none,
        ),
      ],
      lines: [
        t('needsOf', {
          'step': saidTitle(strings, item['needs']),
          'weight': isolated('${item['weight']}'),
        }),
        shownBy.isEmpty ? t('nothingShows') : t('shownWith', {'what': shownBy.join(' · ')}),
        [
          for (final step in rowsOf(item['steps']))
            t(
              switch ((step['is_shown'], step['is_inferred'])) {
                (null, _) => 'stepUntold',
                (true, true) => 'stepInferred',
                (true, _) => 'stepShown',
                _ => 'stepNot',
              },
              {'step': saidTitle(strings, step)},
            ),
        ].join(' · '),
        if (seen != null)
          t('seenBy', {
            'name': isolated('${mapOf(seen)['by']}'),
            'day': dayIn(context, mapOf(seen)['at']),
            'how': '${mapOf(seen)['how']}',
          }),
      ],
      children: [
        if (its != null && seen == null) ActBar(others: [_see(strings, its, item)], firm: false),
      ],
    );
  }

  PageAct _see(Strings strings, TechnologyRepository its, Json item) => askAct(
    techWord(strings, 'seenAct'),
    title: techWord(strings, 'seenTitle'),
    body: techWord(strings, 'seenMeans'),
    asks: () async =>
        (_) => [noteAsk('how', techWord(strings, 'how'), hint: techWord(strings, 'howHint'))],
    send: (answers) => its.saySeen(plan, item['id'] as Object, '${answers['how']}'.trim()),
    done: techWord(strings, 'seenSaid'),
  );

  PageAct _end(Strings strings, TechnologyRepository its, String name) => askAct(
    techWord(strings, 'end'),
    title: techWord(strings, 'endTitle'),
    record: name,
    body: techWord(strings, 'endPlanMeans'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => its.endPlan(plan),
    done: techWord(strings, 'ended'),
  );
}
