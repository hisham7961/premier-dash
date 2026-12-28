/// What each project is measured against: what waits for a second person, what holds, and what no longer does.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/technology_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show rowsAsk;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'tech_parts.dart';

class PlansScreen extends StatelessWidget {
  const PlansScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.project_plans',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final its = TechnologyRepository(subject.desk);
      final entity = subject.companies.single['id'];
      VoidCallback? link(String to) =>
          enterpriseLink(context, '$to?entity=$entity', auth: auth, filters: filters);

      return [
        ProseText(techWord(strings, 'plansSubtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          load: its.plans,
          builder: (context, told) {
            final plans = rowsOf(told['data']);
            final meta = mapOf(told['meta']);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (meta['may_propose'] == true && rowsOf(meta['projects']).isNotEmpty)
                  ActBar(first: _write(strings, its, meta)),
                if (plans.isEmpty)
                  ProseText('${techWord(strings, 'none')} ${techWord(strings, 'noneMeans')}'),
                ...inHeaps(
                  strings,
                  plans,
                  (one) => RowTile(
                    title: ['${mapOf(one['project'])['name']}', '${one['name']}'].join(' · '),
                    onTap: link('/enterprise/technology/plans/${one['id']}'),
                    figure: one['progress'] == null
                        ? null
                        : MetricText(Metric.from(one['progress'])),
                    chips: [stateChip(strings, one)],
                    lines: ['${one['why']}', ...signedBy(context, one)],
                    quiet: !const {'holds', 'proposed'}.contains(stateOf(one)),
                  ),
                ),
              ],
            );
          },
        ),
      ];
    },
  );
}

final _shows = RegExp(r'^(change|run|release|feature)[\s:]+(\S.*)$', caseSensitive: false);

/// `release v2.0` as the server keeps it. What names no kind goes as it was typed, and the server says so.
String shownAsKept(String typed) => switch (_shows.firstMatch(typed.trim())) {
  final match? => '${match[1]!.toLowerCase()}:${match[2]!.trim()}',
  _ => typed,
};

PageAct _write(Strings strings, TechnologyRepository its, Json meta) {
  String t(String key) => techWord(strings, key);

  return askAct(
    t('write'),
    title: t('writeTitle'),
    body: t('writeMeans'),
    action: t('propose'),
    asks: () async =>
        (_) => [
          FormAsk.choice(
            'project',
            t('project'),
            choicesIn(strings, meta['projects']),
            required: true,
          ),
          FormAsk.words('name', t('planName'), required: true),
          rowsAsk(
            'items',
            t('items'),
            add: t('addItem'),
            required: true,
            of: (_) => [
              FormAsk.words('code', t('code'), hint: t('codeHint'), required: true),
              FormAsk.words('title', t('item'), required: true),
              FormAsk.choice(
                'needs',
                t('needs'),
                choicesIn(strings, meta['needs']),
                required: true,
              ),
              FormAsk.words('weight', t('weight'), hint: t('weightHint'), number: true),
              wordsAsk('shown_by', t('shownBy'), hint: t('shownHint')),
            ],
            row: (answers) => {
              for (final key in const ['code', 'title', 'needs', 'weight'])
                if ('${answers[key] ?? ''}'.trim() case final said when said.isNotEmpty) key: said,
              'shown_by': [
                for (final one in answers['shown_by'] as List? ?? const []) shownAsKept('$one'),
              ],
            },
            said: (row) => '${row['code']} ${row['title']}',
          ),
          noteAsk('why', t('why'), hint: t('whyHint')),
        ],
    send: (answers) => its.proposePlan({
      'project': int.parse('${answers['project']}'),
      'name': '${answers['name']}'.trim(),
      'items': answers['items'],
      'why': '${answers['why']}'.trim(),
    }),
    done: t('asked'),
  );
}
