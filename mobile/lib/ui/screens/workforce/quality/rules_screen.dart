/// How strictly results are looked at in an office: who looks by the kind of work and its risk, the numbers
/// behind it, the checks every result goes through, and who changed the rules.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show rowsAsk;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/few_rows.dart' show PanelOfFew;
import '../parts/foot.dart';
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'how_strict.dart';
import 'quality_words.dart';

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
    hasSides: true,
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
      folds: [
        for (final risk in risksOfWork)
          (
            name: Strings.of(context)('workforce.parts.risk.$risk'),
            asks: {'look_$risk', 'sample_$risk'},
          ),
        (name: t('numbers'), asks: _numbers.toSet()),
      ],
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
  for (final risk in risksOfWork) ...{
    'look_$risk': mapOf(rules['look'])[risk],
    'sample_$risk': '${mapOf(rules['sample'])[risk] ?? ''}',
  },
  for (final key in _numbers) key: '${rules[key] ?? ''}',
  'exceptions': [
    for (final where in const ['kinds', 'departments'])
      for (final MapEntry(:key, value: its) in mapOf(rules[where]).entries)
        for (final risk in risksOfWork)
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
    'look': {for (final risk in risksOfWork) risk: answers['look_$risk']},
    'sample': {for (final risk in risksOfWork) risk: number(answers['sample_$risk'])},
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
    for (final risk in risksOfWork) ...[
      // The fold around them carries the name of the risk.
      FormAsk.choice('look_$risk', t('look'), levels, required: true),
      FormAsk.words(
        'sample_$risk',
        t('sample'),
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
          for (final risk in risksOfWork) (risk, riskName(risk), null),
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
    final rules = mapOf(now['rules']);
    final levels = rowsOf(mapOf(now['choices'])['levels']);
    final departments = mapOf(rules['departments']);

    Widget who(Cuts? grip) => Tile(
      rank: Rank.lead,
      title: t('who'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            StrictStairs(strictnessOf(strings, rowsOf(now['holds'])), levels: levels),
            Text(t('whoHow'), style: context.type.bodySmall),
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
    Widget numbers(Cuts? grip) => _Numbers(rules, grip: grip);

    return Sides([
      if (MediaQuery.sizeOf(context).width < Sides.window && Gripping.isFor(context))
        Gripping(above: who, below: numbers)
      else ...[
        who(null),
        Aside(numbers(null)),
      ],
      if (departments.isNotEmpty)
        Tile(
          title: t('ofDepartments'),
          child: StrictStairs([
            for (final MapEntry(:key, value: its) in departments.entries)
              (
                names: [
                  switch (rowsOf(now['departments'])
                      .where((one) => one['key'] == key)
                      .firstOrNull) {
                    final row? => isolated(namedIn(strings, row)),
                    null => t('unnamed'),
                  },
                ],
                look: {
                  for (final risk in risksOfWork)
                    risk: levels
                        .where((one) => one['code'] == mapOf(mapOf(its)['look'])[risk])
                        .firstOrNull,
                },
                sample: {
                  for (final risk in risksOfWork) risk: mapOf(mapOf(its)['sample'])[risk] as num?,
                },
              ),
          ], levels: levels),
        ),
      _Checks(now),
      Aside(_Versions(rowsOf(now['versions']))),
    ]);
  }
}

/// From how many results a share is given, and how old the books and a page from outside may be.
class _Numbers extends StatelessWidget {
  const _Numbers(this.rules, {this.grip});

  final Json rules;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.teal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => qualitySay(strings, 'rules.$key');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('numbers'))),
            for (final (key, counts) in const [
              ('least_sample', 'results'),
              ('books_days', 'days'),
              ('public_days', 'days'),
            ])
              MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      strings.plural('workforce.quality.rules.$counts', rules[key] as int? ?? 0),
                      style: FigureSize.high.words(context),
                    ),
                    Text(t(key), style: context.type.bodySmall),
                  ],
                ),
              ),
          ],
        );
      },
    ),
  );
}

/// The checks every result goes through, by what a failure weighs: a line for each weight that names its checks and
/// opens to what each of them looks at.
class _Checks extends StatelessWidget {
  const _Checks(this.now);

  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'rules.$key');
    final checks = rowsOf(now['checks']);
    // The gravest first.
    final weights = [...rowsOf(mapOf(now['choices'])['severities']).reversed, null];
    final known = {for (final one in weights.nonNulls) one['code']};
    String aside(Json one) =>
        '${t('aside')}: ${amidLine(t(one['may_be_set_aside'] == true ? 'maySetAside' : 'neverSetAside'))}';

    return RowPanel(
      title: qualitySay(strings, 'checks.title'),
      about: t('checksHow'),
      children: [
        for (final weight in weights)
          if ([
                ...checks.where(
                  (one) => weight == null
                      ? !known.contains(one['severity'])
                      : one['severity'] == weight['code'],
                ),
              ]
              case final some when some.isNotEmpty)
            FoldRow(
              name: saidIn(strings, weight) ?? strings('strategy.parts.notKnown'),
              about: formatsOf(context).list([for (final one in some) namedIn(strings, one)]),
              figureText: countOf(context, some.length),
              isAboutKept: false,
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (some.map(aside).toSet().length == 1)
                    Text(aside(some.first), style: context.type.titleSmall),
                  for (final one in some)
                    EntryRow(
                      name: namedIn(strings, one),
                      about: howIn(strings, one),
                      beneath: some.map(aside).toSet().length == 1
                          ? null
                          : Text(aside(one), style: context.type.bodySmall),
                    ),
                ],
              ),
            ),
      ],
    );
  }
}

/// Who changed the rules, when and why, the last one first.
class _Versions extends StatelessWidget {
  const _Versions(this.versions);

  final List<Json> versions;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'rules.$key', args);

    return PanelOfFew(
      title: t('versions'),
      rows: [
        if (versions.isEmpty) Text(t('noVersions'), style: context.type.bodyMedium),
        for (final one in versions)
          EntryRow(
            name: t('version', {'n': countOf(context, one['number'])}),
            about: switch (Somebody.from(one['by'])) {
              final who? when !who.isAi => isolated(who.name(strings)),
              _ => nameOrNobody(strings, one['by']),
            },
            figureText: dayInRow(context, one['at']),
            under: isolated(formatsOf(context).time(one['at'] as String?)),
            beneath: switch (one['why']) {
              final String why when why.isNotEmpty => QuoteText(why),
              _ => null,
            },
          ),
      ],
    );
  }
}
