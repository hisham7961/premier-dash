/// Whose a cost is, and by what costs of several projects are divided: what waits for a second person, what holds,
/// and what held.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/technology_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show rowsAsk;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'tech_parts.dart';

class CostRulesScreen extends StatelessWidget {
  const CostRulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.cost_rules',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final its = TechnologyRepository(subject.desk);

      return [
        ProseText(techWord(strings, 'costsSubtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          load: its.costRules,
          builder: (context, told) {
            final rules = rowsOf(told['data']);
            final meta = mapOf(told['meta']);
            final acts = meta['may_propose'] == true ? _Acts(strings, its, meta) : null;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (acts != null && rowsOf(meta['projects']).isNotEmpty)
                  ActBar(first: acts.label(), others: [acts.driver()]),
                if (rules.isEmpty)
                  ProseText('${techWord(strings, 'noCosts')} ${techWord(strings, 'noCostsMeans')}'),
                ...inHeaps(strings, rules, (one) => _rule(context, one, acts)),
              ],
            );
          },
        ),
      ];
    },
  );

  static String _called(Strings strings, Json rule) => [
    saidTitle(strings, {'title': rule['about']}),
    if (rule['project'] != null) '${mapOf(rule['project'])['name']}',
  ].join(' · ');

  static Widget _rule(BuildContext context, Json rule, _Acts? acts) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);
    String day(String key) => dayIn(context, rule[key]);

    return RowTile(
      title: _called(strings, rule),
      chips: [stateChip(strings, rule)],
      lines: [
        if (rule['divided_by'] != null)
          [
            '${t('dividedBy')}: ${saidTitle(strings, rule['divided_by'])}',
            if (rule['measure'] != null) '${rule['measure']}',
          ].join(' · '),
        if (rowsOf(rule['shares']) case final shares when shares.isNotEmpty)
          [
            for (final one in shares)
              t('sharedAs', {'name': '${one['name']}', 'weight': isolated('${one['weight']}')}),
          ].join(' · '),
        if (rule['grows'] != null) saidTitle(strings, rule['grows']),
        '${rule['why']}',
        [
          t('sinceDay', {'day': day('from_day')}),
          if (rule['until_day'] != null) t('untilDay', {'day': day('until_day')}),
        ].join(' · '),
        ...signedBy(context, rule),
      ],
      quiet: !const {'holds', 'proposed'}.contains(stateOf(rule)),
      children: [
        if (acts != null && stateOf(rule) == 'holds') ActBar(others: [acts.end(rule)], firm: false),
      ],
    );
  }
}

class _Acts {
  const _Acts(this.strings, this.its, this.meta);

  final Strings strings;
  final TechnologyRepository its;
  final Json meta;

  String _t(String key) => techWord(strings, key);

  FormAsk _choice(String name, String label, String list, {String? hint, bool required = false}) =>
      FormAsk.choice(
        name,
        _t(label),
        choicesIn(strings, meta[list]),
        hint: hint,
        required: required,
      );

  bool _isSaid(Json answers, String key) => '${answers[key] ?? ''}'.isNotEmpty;

  PageAct label() => _propose(
    'label',
    (answers) => [
      _choice('project', 'project', 'projects', required: true),
      if (!_isSaid(answers, 'service'))
        _choice('label', 'markedAs', 'labels', hint: _t('markedHint')),
      if (!_isSaid(answers, 'label'))
        _choice('service', 'service', 'services', hint: _t('serviceHint')),
      _choice('grows', 'grows', 'grows', hint: _t('growsHint')),
    ],
  );

  PageAct driver() => _propose(
    'driver',
    (answers) => [
      if (!_isSaid(answers, 'service'))
        _choice('category', 'category', 'categories', hint: _t('categoryHint')),
      if (!_isSaid(answers, 'category'))
        _choice('service', 'service', 'services', hint: _t('serviceHint')),
      _choice('divided_by', 'dividedBy', 'divided_by', required: true),
      if (answers['divided_by'] == 'use') _choice('measure', 'measure', 'measures', required: true),
      if (answers['divided_by'] == 'named')
        rowsAsk(
          'shares',
          _t('shares'),
          add: _t('addShare'),
          required: true,
          of: (_) => [
            _choice('project', 'project', 'projects', required: true),
            FormAsk.words('weight', _t('shareWeight'), number: true, required: true),
          ],
          row: (answers) => {
            'project': int.parse('${answers['project']}'),
            'weight': '${answers['weight']}'.trim(),
          },
          held: (row) => {...row, 'project': '${row['project']}'},
          said: (row) => saidTitle(
            strings,
            rowsOf(
              meta['projects'],
            ).firstWhere((one) => '${one['value']}' == '${row['project']}', orElse: () => const {}),
          ),
          detail: (row) => isolated('${row['weight']}'),
        ),
    ],
  );

  PageAct _propose(String kind, List<FormAsk> Function(Json answers) of) => askAct(
    _t(kind),
    title: _t('${kind}Title'),
    body: _t('${kind}Means'),
    action: _t('propose'),
    asks: () async =>
        (answers) => [
          ...of(answers),
          FormAsk.day('from_day', _t('from'), required: true),
          noteAsk('why', _t('why'), hint: _t('whyHint')),
        ],
    // Only what is still asked for: a choice that went with another one is not sent.
    send: (answers) => its.proposeCostRule({
      'kind': kind,
      for (final ask in of(answers))
        if (answers[ask.name] case final said? when '$said'.isNotEmpty)
          ask.name: ask.name == 'project' ? int.parse('$said') : said,
      'from_day': answers['from_day'],
      'why': '${answers['why']}'.trim(),
    }),
    done: _t('asked'),
  );

  PageAct end(Json rule) => askAct(
    _t('end'),
    title: _t('endTitle'),
    record: CostRulesScreen._called(strings, rule),
    body: _t('endCostMeans'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => its.endCostRule(rule['id'] as Object),
    done: _t('ended'),
  );
}
