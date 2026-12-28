/// How strictly results are looked at in an office: who looks by the kind of work and its risk, the numbers
/// behind it, the checks every result goes through, and who changed the rules.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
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
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'quality_words.dart';

const _risks = ['routine', 'moderate', 'sensitive'];
const _numbers = ['least_sample', 'books_days', 'public_days'];

class QualityRulesScreen extends StatefulWidget {
  const QualityRulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<QualityRulesScreen> createState() => _QualityRulesScreenState();
}

class _QualityRulesScreenState extends State<QualityRulesScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.quality.rules',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final quality = QualityRepository(office.desk);

      return [
        AsyncSection<Json>(
          rows: 8,
          panel: true,
          load: quality.rules,
          builder: (context, now) => SaysItsActs(
            _foot,
            acts: [if (listOfActs(now).contains('change')) _change(context, quality, now)],
            child: _Rules(now),
          ),
        ),
        FurtherPages(
          const ['workforce.quality', 'workforce.quality.reviews'],
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      ];
    },
  );

  PageAct _change(BuildContext context, QualityRepository quality, Json now) {
    String t(String key) => qualitySay(Strings.of(context), 'rules.$key');

    return askAct(
      t('change'),
      title: t('changeTitle'),
      body: t('changeBody'),
      action: t('changeAct'),
      held: rulesHeld(mapOf(now['rules'])),
      asks: () async =>
          (_) => ruleAsks(context, now),
      send: (answers) =>
          quality.change(rulesSaid(answers), why: '${answers['why']}'.trim(), seen: now['number']),
      done: t('changed'),
    );
  }
}

/// The rules of an office as a form holds them: what holds for all work, and a line for each exception.
Json rulesHeld(Json rules) => {
  for (final risk in _risks) ...{
    'look_$risk': mapOf(rules['look'])[risk],
    'sample_$risk': '${mapOf(rules['sample'])[risk] ?? ''}',
  },
  for (final key in _numbers) key: '${rules[key] ?? ''}',
  'exceptions': [
    for (final where in const ['kinds', 'departments'])
      for (final MapEntry(:key, value: its) in mapOf(rules[where]).entries)
        for (final risk in _risks)
          if (mapOf(mapOf(its)['look'])[risk] != null || mapOf(mapOf(its)['sample'])[risk] != null)
            {
              'of': '$where:$key',
              'risk': risk,
              'look': mapOf(mapOf(its)['look'])[risk],
              'sample': mapOf(mapOf(its)['sample'])[risk]?.toString(),
            },
  ],
};

/// The answers as the rules the server takes.
Json rulesSaid(Json answers) {
  int? number(Object? typed) => int.tryParse('${typed ?? ''}'.trim());
  final of = <String, Map<String, Json>>{'kinds': {}, 'departments': {}};
  for (final one in rowsOf(answers['exceptions'])) {
    final where = '${one['of']}'.split(':').first;
    final key = '${one['of']}'.substring(where.length + 1);
    final its = of[where]!.putIfAbsent(key, () => <String, dynamic>{});
    if ('${one['look'] ?? ''}'.isNotEmpty) {
      its['look'] = {...mapOf(its['look']), '${one['risk']}': one['look']};
    }
    if (number(one['sample']) case final many?) {
      its['sample'] = {...mapOf(its['sample']), '${one['risk']}': many};
    }
  }

  return {
    'look': {for (final risk in _risks) risk: answers['look_$risk']},
    'sample': {for (final risk in _risks) risk: number(answers['sample_$risk'])},
    ...of,
    for (final key in _numbers) key: number(answers[key]),
  };
}

List<FormAsk> ruleAsks(BuildContext context, Json now) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'rules.$key', args);
  String riskName(String risk) => strings('workforce.parts.risk.$risk');
  final (bounds, least) = (mapOf(now['bounds']), mapOf(now['least_drawn']));
  final levels = [
    for (final one in rowsOf(mapOf(now['choices'])['levels']))
      ('${one['code']}', saidIn(strings, one) ?? '', null as String?),
  ];
  final works = [
    for (final one in rowsOf(now['holds']))
      ('kinds:${one['code']}', saidIn(strings, one) ?? '', null as String?),
    for (final one in rowsOf(now['departments']))
      (
        'departments:${one['key']}',
        t('department', {'name': isolated(namedIn(strings, one))}),
        null as String?,
      ),
  ];
  String called(List<(String, String, String?)> all, Object? value) =>
      all.where((one) => one.$1 == value).firstOrNull?.$2 ?? '';

  return [
    for (final risk in _risks) ...[
      FormAsk.choice('look_$risk', t('lookAt', {'risk': riskName(risk)}), levels, required: true),
      FormAsk.words(
        'sample_$risk',
        t('sampleOf', {'risk': riskName(risk)}),
        hint: t('atLeast', {'n': countOf(context, least[risk])}),
        required: true,
        number: true,
      ),
    ],
    for (final key in _numbers)
      FormAsk.words(
        key,
        t(key),
        hint: switch (listOf(bounds[key])) {
          [final from, final to] => t('between', {
            'from': countOf(context, from),
            'to': countOf(context, to),
          }),
          _ => null,
        },
        required: true,
        number: true,
      ),
    rowsAsk(
      'exceptions',
      t('exceptions'),
      hint: t('exceptionsHint'),
      add: t('addException'),
      of: (_) => [
        FormAsk.choice('of', t('exceptionFor'), works, required: true),
        FormAsk.choice('risk', t('risk'), [
          for (final risk in _risks) (risk, riskName(risk), null),
        ], required: true),
        FormAsk.choice('look', t('look'), levels),
        FormAsk.words('sample', t('sample'), number: true),
      ],
      said: (row) => called(works, row['of']),
      detail: (row) => together(strings, [
        riskName('${row['risk']}'),
        called(levels, row['look']),
        if ('${row['sample'] ?? ''}'.isNotEmpty) t('drawn', {'n': isolated('${row['sample']}')}),
      ]),
    ),
    noteAsk('why', t('why'), hint: t('whyHint')),
  ];
}

class _Rules extends StatelessWidget {
  const _Rules(this.now);

  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'rules.$key', args);
    String many(String key, Object? n) =>
        strings.plural('workforce.quality.rules.$key', n as int? ?? 0);
    final rules = mapOf(now['rules']);
    final choices = mapOf(now['choices']);
    String? word(String of, Object? code) =>
        saidIn(strings, rowsOf(choices[of]).where((one) => one['code'] == code).firstOrNull);
    String looks(String risk, String? level, Object? sample) => together(strings, [
      '${strings('workforce.parts.risk.$risk')}: ${level ?? t('drawn', {'n': countOf(context, sample)})}',
      if (level != null && sample != null) t('drawn', {'n': countOf(context, sample)}),
    ]);
    final departments = mapOf(rules['departments']);
    final versions = rowsOf(now['versions']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: t('who'),
          note: t('whoHow'),
          rows: [
            for (final one in rowsOf(now['holds']))
              RowTile(
                title: saidIn(strings, one) ?? '',
                lines: [
                  for (final risk in _risks)
                    looks(
                      risk,
                      saidIn(strings, mapOf(one['look'])[risk]),
                      mapOf(one['sample'])[risk],
                    ),
                ],
              ),
          ],
        ),
        if (departments.isNotEmpty)
          RowsCard(
            title: t('ofDepartments'),
            rows: [
              for (final MapEntry(:key, value: its) in departments.entries)
                RowTile(
                  title: switch (rowsOf(now['departments'])
                      .where((one) => one['key'] == key)
                      .firstOrNull) {
                    final row? => isolated(namedIn(strings, row)),
                    null => t('unnamed'),
                  },
                  lines: [
                    for (final risk in _risks)
                      if (mapOf(mapOf(its)['look'])[risk] != null ||
                          mapOf(mapOf(its)['sample'])[risk] != null)
                        looks(
                          risk,
                          word('levels', mapOf(mapOf(its)['look'])[risk]),
                          mapOf(mapOf(its)['sample'])[risk],
                        ),
                  ],
                ),
            ],
          ),
        SectionCard(
          title: t('numbers'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(t('least_sample'), value: many('results', rules['least_sample'])),
              FactRow(t('books_days'), value: many('days', rules['books_days'])),
              FactRow(t('public_days'), value: many('days', rules['public_days'])),
            ],
          ),
        ),
        RowsCard(
          title: qualitySay(strings, 'checks.title'),
          note: t('checksHow'),
          most: 5,
          rows: [
            for (final one in rowsOf(now['checks']))
              RowTile(
                title: namedIn(strings, one),
                lines: [
                  howIn(strings, one),
                  if (word('severities', one['severity']) case final weight?)
                    '${t('ifNot')}: $weight',
                  '${t('aside')}: ${t(one['may_be_set_aside'] == true ? 'maySetAside' : 'neverSetAside')}',
                ],
              ),
          ],
        ),
        RowsCard(
          title: t('versions'),
          empty: t('noVersions'),
          most: 5,
          rows: [
            for (final one in versions)
              RowTile(
                title: t('version', {'n': countOf(context, one['number'])}),
                lines: [
                  together(strings, [
                    nameOrNobody(strings, one['by']),
                    momentOf(context, one['at']),
                  ]),
                ],
                children: [
                  if (one['why'] case final String why when why.isNotEmpty) QuoteText(why),
                ],
              ),
          ],
        ),
      ],
    );
  }
}
