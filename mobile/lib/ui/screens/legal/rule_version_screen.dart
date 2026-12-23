/// One rule in one of its versions: what it asks and of what, what it gives where it applies, the
/// text it rests on, the cases it has to pass, and the way it still has to go.
///
/// It can be tried here on made-up facts, and answers with the way it came to its answer. It is
/// written at a computer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/country_names.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'change_screen.dart';
import 'company_words.dart' show countryIn;
import 'compliance_pieces.dart' show FactRow, LinkLine, RowTile, RowsCard;
import 'form_asks.dart' hide saidOf;
import 'law_pieces.dart';
import 'market_pieces.dart' show NothingYet;
import 'paper_pieces.dart';
import 'source_screen.dart';

class RuleVersionScreen extends StatelessWidget {
  const RuleVersionScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.trail.rule'),
      load: () async => mapOf((await desk.rules.rule(id))['data']),
      words: () async => true,
      open: (id) => RuleVersionScreen(desk: desk, id: id),
      notFound: (title: strings('legal.law.ruleNotHere'), body: strings('legal.place.notHereBody')),
      regions: (context, sheet, _) => _Rule(context, desk, sheet).parts,
    );
  }
}

class _Rule {
  _Rule(this.context, this.desk, this.sheet)
    : strings = Strings.of(context),
      rule = mapOf(sheet['rule']),
      version = mapOf(sheet['version']);

  final BuildContext context;
  final Desk desk;
  final Json sheet;
  final Json rule;
  final Json version;
  final Strings strings;

  TextTheme get _text => Theme.of(context).textTheme;
  PremierColors get _colors => PremierColors.of(context);
  String _w(String key, [Map<String, Object?>? args]) => strings('legal.law.$key', args);

  List<Widget> get parts {
    final pack = mapOf(sheet['pack']);
    final place = mapOf(sheet['place']);
    final path = mapOf(sheet['path']);
    final reads = rowsOf(sheet['reads']);
    final cases = rowsOf(mapOf(sheet['tried'])['cases']);
    final versions = rowsOf(sheet['versions']);
    final worded = mapOf(version['worded']);

    return [
      RecordHead(title: titleIn(strings, rule) ?? '', lines: [saidOf(strings, rule['kind'])]),
      LeadFigure(
        label: strings('legal.place.standing'),
        statement: saidOf(strings, worded['status']),
        answer: [
          if (pack['test_only'] == true) Caution(_w('invented'), _w('inventedMeans')),
          if (version['provenance'] == 'ai_proposed')
            Caution(
              _w('byModel', {'sure': '${sureness(version['confidence'])}%'}),
              _w('byModelMeans'),
              tone: _colors.warning,
            ),
        ],
        scope: [
          ProseText(versionLine(strings, version), style: _text.bodySmall),
          if (intoSubject(context, desk, pack['id'], version: mapOf(sheet['pack_version'])['id'])
              case final open?)
            LinkLine(isolated(titleIn(strings, pack) ?? ''), open)
          else
            ProseText(isolated(titleIn(strings, pack) ?? ''), style: _text.bodySmall),
          LinkLine(
            isolated(nameOf(strings, place) ?? ''),
            () => openPlace(context, desk, place['id']),
          ),
        ],
      ),
      // The one in force has nothing left to do, and its way there is only of interest to a few.
      if (sheet['live_version_id'] != version['id'] || path['next'] != null)
        PathCard(desk: desk, title: _w('path'), path: path),
      Panel(
        title: _w('asks'),
        rows: [
          PanelRow(children: [ConditionTree(mapOf(sheet['asks']))]),
        ],
      ),
      Panel(
        title: _w('gives'),
        rows: [
          if (rowsOf(sheet['gives']) case final gives when gives.isNotEmpty)
            PanelRow(children: [for (final one in gives) _given(one)])
          else
            NothingYet(_w('givesOnly')),
        ],
      ),
      if (reads.isNotEmpty)
        Panel(title: _w('reads'), rows: [for (final input in reads) _input(input)]),
      _texts(),
      Panel(
        title: _w('itsCases'),
        note: _w('itsCasesNote'),
        rows: [if (cases.isEmpty) NothingYet(_w('noCases')), for (final one in cases) CaseRow(one)],
      ),
      if (mapOrNull(sheet['changes']) case final changes?) _against(changes),
      // Trying it out is part of preparing it.
      if (!desk.fromOutside) _Try(desk: desk, sheet: sheet),
      if (versions.length > 1)
        RowsCard(
          title: strings.plural('legal.law.versionsOf', versions.length),
          rows: [for (final one in versions) _other(one)],
        ),
    ];
  }

  Widget _given(Json one) => Fact(
    saidOf(strings, one['label']) ?? '',
    isolated(saidOf(strings, one['value']) ?? ''),
    note: titleIn(strings, mapOrNull(one['rule'])) ?? saidOf(strings, one['note']),
  );

  /// One thing the rule needs to know: what kind of answer it takes, and where that is taken from.
  Widget _input(Json input) => PanelRow(
    children: [
      ProseText(saidOf(strings, input['label']) ?? '', style: _text.titleMedium),
      ProseText(
        together(strings, [
          saidOf(strings, input['type']),
          saidOf(strings, input['unit_name']),
          if (howManyRead(input) != 'one') saidOf(strings, input['reads']),
        ]),
        style: _text.bodySmall,
      ),
      ProseText(
        _w('pair', {'label': _w('takenFrom'), 'value': saidOf(strings, input['source'])}),
        style: _text.bodySmall,
      ),
      if (input['is_protected'] == true) ProseText(_w('protected'), style: _text.bodySmall),
    ],
  );

  /// The words a model said it took the rule from, where they stand in [source].
  Json? _taken(Json source) => switch (mapOrNull(sheet['stands_on'])) {
    final stands? when stands['source_version_id'] == source['version_id'] => stands,
    _ => null,
  };

  Widget _texts() {
    final sources = rowsOf(mapOf(sheet['trust'])['sources']);
    final invented = mapOf(sheet['pack'])['test_only'] == true;

    return RowsCard(
      title: _w('whereItSays'),
      empty: _w(invented ? 'inventedCitesNothing' : 'citesNothing'),
      rows: [
        for (final source in sources)
          RowTile(
            title: isolated(nameOf(strings, source) ?? ''),
            chips: [
              if (source['is_stale'] == true)
                StatusChip(saidOf(strings, source['health']) ?? '', tone: _colors.warning),
            ],
            lines: [
              together(strings, [
                named(source['version_label']),
                if (source['article'] != null) named(source['article']),
              ]),
              source['last_read_at'] == null
                  ? _w('neverRead')
                  : strings('legal.place.readOn', {
                      'date': isolated(formatsOf(context).date(source['last_read_at'] as String?)),
                    }),
              if (source['undecided_change_id'] != null) _w('textChanged'),
              if (_taken(source) case final taken?) ...[
                toCompare(strings, taken),
                strings('legal.drafting.took'),
              ],
            ],
            onTap: () => openPage<void>(
              context,
              source['undecided_change_id'] == null
                  ? SourceScreen(desk: desk, id: idOf(source['id']))
                  : ChangeScreen(desk: desk, id: idOf(source['undecided_change_id'])),
            ),
            children: [if (_taken(source) case final taken?) QuoteText('${taken['passage']}')],
          ),
      ],
    );
  }

  Widget _against(Json changes) => Panel(
    title: _w('against', {'name': named(mapOf(changes['from'])['version_label'])}),
    rows: [
      if (changes['is_replaced_by_it'] != true)
        PanelRow(
          children: [
            ProseText(
              _w('doesNotReplace'),
              style: _text.bodyMedium?.copyWith(color: _colors.warning),
            ),
          ],
        ),
      if (rowsOf(changes['differs']).isEmpty)
        NothingYet(_w('saysTheSame'))
      else
        PanelRow(children: [DifferenceLines(changes['differs'])]),
    ],
  );

  Widget _other(Json one) => RowTile(
    title: isolated('${one['version_label']}'),
    chips: [
      StatusChip(saidOf(strings, one['worded']) ?? '', tone: standingTone(context, one['status'])),
    ],
    lines: [
      if (mapOrNull(one['pack_version']) case final pack?)
        _w('inPackVersion', {'name': named(pack['version_label'])}),
      if (one['effective_from'] != null)
        daysCovered(strings, one['effective_from'], one['effective_to']),
    ],
    onTap: one['is_this'] == true ? null : () => openRule(context, desk, one['id']),
  );
}

/// Putting the rule to facts somebody types in, and the way it came to its answer.
///
/// Nothing is read from a company's records and nothing is kept. What is left empty is something
/// nobody knows, and the rule then says so and does not guess.
class _Try extends StatefulWidget {
  const _Try({required this.desk, required this.sheet});

  final Desk desk;
  final Json sheet;

  @override
  State<_Try> createState() => _TryState();
}

class _TryState extends State<_Try> {
  Json? _answer;
  Json _typed = const {};

  Future<void> _ask() async {
    final strings = Strings.of(context);
    final reads = rowsOf(widget.sheet['reads']);
    final answer = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('legal.law.tryIt'),
        body: strings('legal.law.tryItNote'),
        action: strings('legal.law.tryIt'),
        held: _typed,
        asks: (_) => evidenceAsks(strings, reads),
        send: (answers) {
          _typed = {...answers};

          return widget.desk.rules.tryIt(widget.sheet, evidenceOf(reads, answers));
        },
      ),
    );
    if (answer != null && mounted) setState(() => _answer = answer);
  }

  /// What the rule calls one of the things it asks about.
  String _called(Object? name) => named(
    saidOf(
          Strings.of(context),
          rowsOf(widget.sheet['reads']).where((one) => one['name'] == name).firstOrNull?['label'],
        ) ??
        name,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final answer = _answer;
    final missing = [for (final name in listOf(answer?['missing'])) _called(name)];

    return Panel(
      title: strings('legal.law.tryIt'),
      note: strings('legal.law.tryItNote'),
      rows: [
        if (answer != null)
          PanelRow(
            children: [
              Semantics(
                liveRegion: true,
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: StatusChip(
                    saidOf(strings, answer['worded']) ?? '',
                    tone: answerTone(context, answer['answer']),
                  ),
                ),
              ),
              if (missing.isNotEmpty)
                ProseText(
                  strings('legal.law.missing', {'what': formatsOf(context).list(missing)}),
                  style: theme.textTheme.bodyMedium,
                ),
              if (mapOrNull(answer['trace_in_words']) case final trace?) ConditionTree(trace),
              for (final one in rowsOf(answer['gives']))
                FactRow(
                  saidOf(strings, one['label']) ?? '',
                  value: isolated(saidOf(strings, one['value']) ?? ''),
                ),
            ],
          ),
      ],
      foot: Align(
        alignment: AlignmentDirectional.centerStart,
        child: OutlinedButton(onPressed: _ask, child: Text(strings('legal.law.tryIt'))),
      ),
    );
  }
}

/// A question for each thing a rule reads. None has to be answered.
List<FormAsk> evidenceAsks(Strings strings, List<Json> reads) => [
  for (final input in reads) ..._asked(strings, input),
];

List<FormAsk> _asked(Strings strings, Json input) {
  final name = '${input['name']}';
  final label = saidOf(strings, input['label']) ?? name;
  final unit = saidOf(strings, input['unit_name']);
  final choices = typeRead(input) == 'country_code'
      ? ([for (final code in countryNames.keys) (code, countryIn(strings, code), null as String?)]
          ..sort((a, b) => a.$2.compareTo(b.$2)))
      : <Choice>[
          for (final one in rowsOf(input['values']))
            ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
        ];
  // Asked only where the rule takes somebody's word for it.
  final whole = isWholeAsked(input)
      ? FormAsk.yes(
          wholeName(input),
          strings('legal.law.wholeList'),
          hint: strings('legal.law.wholeListHint'),
        )
      : null;

  return switch ((howManyRead(input), typeRead(input))) {
    ('ordered_set', _) => [
      rowsAsk(
        name,
        label,
        add: strings('legal.law.addOne'),
        of: (_) => [
          choices.isEmpty
              ? FormAsk.words('member', strings('legal.law.which'), required: true)
              : FormAsk.choice('member', strings('legal.law.which'), choices, required: true),
          FormAsk.words(
            'position',
            strings('legal.law.howLarge'),
            hint: saidOf(strings, input['order_unit_name']),
            number: true,
            required: true,
          ),
        ],
        said: (row) => together(strings, [
          choices.where((one) => one.$1 == '${row['member']}').firstOrNull?.$2 ??
              isolated('${row['member']}'),
          isolated('${row['position']}'),
        ]),
      ),
      ?whole,
    ],
    ('set', _) => [
      pickAsk(name, label, choices, other: choices.isEmpty ? orWritten(strings) : null),
      ?whole,
    ],
    (_, 'boolean') => [
      FormAsk.choice(name, label, [
        ('yes', strings('app.yes'), null),
        ('no', strings('app.no'), null),
      ]),
    ],
    (_, 'date') => [FormAsk.day(name, label)],
    (_, 'decimal' || 'integer') => [FormAsk.words(name, label, hint: unit, number: true)],
    _ when choices.isNotEmpty => [FormAsk.choice(name, label, choices)],
    _ => [FormAsk.words(name, label)],
  };
}
