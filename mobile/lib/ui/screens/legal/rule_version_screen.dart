/// One rule in one of its versions: what it asks and of what, what it gives where it applies, the
/// text it rests on, the cases it has to pass, and the way it still has to go.
///
/// It can be tried here on made-up facts, and answers with the way it came to its answer. A rule that a
/// model wrote stays a proposal until a person answers for it.
library;

import 'package:material_ui/material_ui.dart';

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
import 'choosing.dart' show AskSheet;
import 'change_screen.dart';
import 'common_asks.dart' show Asking;
import 'compliance_pieces.dart' show FactRow, LinkLine, RowTile, RowsCard;
import 'law_pieces.dart';
import 'market_pieces.dart' show NothingYet;
import 'paper_pieces.dart';
import 'rule_asks.dart';
import 'source_pieces.dart' show SourceRights, UnderRow;
import 'source_screen.dart';
import 'version_acts.dart';
import 'write_rule_screen.dart';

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
          if (version['status_note'] case final String note)
            ProseText(isolated(note), style: _text.bodySmall),
          if (intoSubject(context, desk, pack['id'], version: mapOf(sheet['pack_version'])['id'])
              case final open?)
            LinkLine(isolated(titleIn(strings, pack) ?? ''), open)
          else
            ProseText(isolated(titleIn(strings, pack) ?? ''), style: _text.bodySmall),
          if (intoPlace(context, desk, place['id']) case final open?)
            LinkLine(isolated(nameOf(strings, place) ?? ''), open)
          else
            ProseText(isolated(nameOf(strings, place) ?? ''), style: _text.bodySmall),
        ],
      ),
      // The one in force has nothing left to do, and its way there is only of interest to a few.
      if (sheet['live_version_id'] != version['id'] || path['next'] != null)
        PathCard(
          desk: desk,
          title: _w('path'),
          path: path,
          acts: _steps(path),
          others: [
            if (_mayWrite) ...[
              RecordAct(strings('legal.source.correct'), _write, quiet: true),
              markAct(
                strings,
                version,
                sheet['marks'],
                (body) => desk.rules.actOnRule(sheet, 'status', body),
              ),
            ],
          ],
        ),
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

  bool get _mayWrite => desk.keepsSources && version['may_still_change'] == true;

  /// True where it was written anew, and null where somebody only looked.
  Future<Object?> _write() async {
    final written = await openPage<int>(
      context,
      WriteRuleScreen(
        desk: desk,
        pack: idOf(mapOf(sheet['pack'])['id']),
        into: idOf(mapOf(sheet['pack_version'])['id']),
        correct: idOf(version['id']),
      ),
    );

    return written == null ? null : true;
  }

  Future<Object?> _step(String step, [Json body = const {}]) =>
      desk.rules.actOnRule(sheet, step, body).then((_) => true);

  /// What each step of its way to force takes.
  Map<String, RecordAct> _steps(Json path) {
    final uncompared = [
      for (final source in rowsOf(mapOf(sheet['trust'])['sources']))
        if (source['verification_state'] != 'human_verified') source,
    ].firstOrNull;

    return {
      'claimed': RecordAct.asking(
        _w('answerFor'),
        () => AskSheet(
          title: _w('answerFor'),
          body: _w('answerForBody'),
          action: _w('answerFor'),
          asks: (_) => [FormAsk.words('note', _w('whatYouRead'), required: true, lines: 3)],
          send: (body) => _step('responsibility', body),
        ),
        primary: true,
      ),
      'cited': _cite(primary: true),
      // A text is held beside its original on the page of its source.
      if (uncompared != null && desk.auth.opensPage('legal.source'))
        'compared': RecordAct(strings('legal.source.openSource'), () async {
          await openPage<void>(context, SourceScreen(desk: desk, id: idOf(uncompared['id'])));

          return true;
        }, primary: true),
      'dated': RecordAct(_w('setDays'), _write, primary: true),
      'tested': RecordAct(_w('putRight'), _write, primary: true),
      'reviewed': RecordAct(
        _w('markChecked'),
        () => _step('status', {'status': 'reviewed'}),
        primary: true,
      ),
      'asked': RecordAct(
        strings('legal.shared.askApproval'),
        () => _step('activation'),
        primary: true,
      ),
      if (mapOf(path['approval'])['id'] case final approval?)
        'in_force': RecordAct(
          _w('putInForce'),
          () => _step('activate', {'approval_id': approval}),
          primary: true,
        ),
      'published': RecordAct(_w('openPack'), () async {
        await openSubject(
          context,
          desk,
          mapOf(sheet['pack'])['id'],
          version: mapOf(sheet['pack_version'])['id'],
        );

        return true;
      }, primary: true),
    };
  }

  RecordAct _cite({bool primary = false}) => RecordAct.asking(_w('cite'), () {
    final asking = Asking(context, desk.auth);

    return AskSheet(
      title: _w('cite'),
      action: _w('cite'),
      asks: (_) => [
        asking.acceptedText('legal_source_version_id', required: true),
        FormAsk.words('article_note', _w('passage'), hint: _w('passageHint')),
      ],
      send: (body) => _step('citations', body),
    );
  }, primary: primary);

  RecordAct _uncite(Json source) => RecordAct.asking(
    strings('legal.place.remove'),
    () => FormSheet(
      title: _w('unciteOf', {'name': named(nameOf(strings, source))}),
      action: strings('legal.place.remove'),
      danger: true,
      send: (_) => desk.rules.uncite(sheet, idOf(source['version_id'])).then((_) => true),
    ),
    quiet: true,
  );

  /// Whether somebody held a text beside the original. One nobody has cannot carry a rule into force.
  String? _checked(Json source) =>
      source['verification_state'] != 'human_verified' || source['compared_on'] == null
      ? saidOf(strings, source['verification'])
      : strings(
          source['compared_with'] == null
              ? 'legal.source.comparedThenItself'
              : 'legal.source.comparedThen',
          {
            'what': named(source['compared_with']),
            'date': isolated(formatsOf(context).date(source['compared_on'] as String?)),
          },
        );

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
        for (final source in sources) ...[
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
              _checked(source),
              source['last_read_at'] == null
                  ? _w('neverRead')
                  : strings('legal.place.readOn', {
                      'date': isolated(formatsOf(context).date(source['last_read_at'] as String?)),
                    }),
              if (source['undecided_change_id'] != null) _w('textChanged'),
              if (_taken(source) case final taken?) ...[
                toCompare(strings, taken),
                ...daysToSettle(strings, taken),
                strings('legal.drafting.took'),
              ],
            ],
            onTap: source['undecided_change_id'] == null
                ? desk.intoRecord(
                    'legal.source',
                    source['id'],
                    () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id']))),
                  )
                : desk.intoRecord(
                    'legal.change',
                    source['undecided_change_id'],
                    () => openPage<void>(
                      context,
                      ChangeScreen(desk: desk, id: idOf(source['undecided_change_id'])),
                    ),
                  ),
            children: [if (_taken(source) case final taken?) QuoteText('${taken['passage']}')],
          ),
          if (_mayWrite) UnderRow(child: ActRow([_uncite(source)])),
        ],
      ],
      foot: [
        if (_mayWrite) ActRow([_cite()]),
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
    onTap: one['is_this'] == true ? null : intoRule(context, desk, one['id']),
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
