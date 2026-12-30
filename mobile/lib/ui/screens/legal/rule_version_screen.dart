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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart' show SectionedPage;
import 'act_sheet.dart';
import 'choosing.dart' show AskSheet;
import 'change_screen.dart';
import 'common_asks.dart' show Asking;
import 'law_drawings.dart';
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'rule_asks.dart';
import 'source_pieces.dart' show SourceRights;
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
  String _w(String key, [Map<String, Object?>? args]) => strings('legal.law.$key', args);

  List<Widget> get parts {
    final pack = mapOf(sheet['pack']);
    final place = mapOf(sheet['place']);
    final reads = rowsOf(sheet['reads']);
    final versions = rowsOf(sheet['versions']);
    final next = mapOrNull(_path['next']);
    final Widget Function([Cuts?]) beside = next != null
        ? ([grip]) => _next(next, grip)
        : _isLive
        ? _since
        : _replaced;
    final toPack = intoSubject(
      context,
      desk,
      pack['id'],
      version: mapOf(sheet['pack_version'])['id'],
    );
    final toPlace = intoPlace(context, desk, place['id']);

    return [
      if (Gripping.isFor(context))
        Gripping(above: _clause, below: beside)
      else ...[
        _clause(),
        beside(),
      ],
      if (mapOrNull(sheet['changes']) case final changes?) _against(changes),
      _texts(),
      _Proof(desk: desk, sheet: sheet),
      Tile(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (reads.isNotEmpty)
              PartOfPlace(
                name: _w('reads'),
                stands: together(strings, [for (final one in reads) saidOf(strings, one['label'])]),
                child: _inset([for (final input in reads) _input(input)]),
              ),
            // The one in force has nothing left to do, and who put it there stands with its day.
            if (!_isLive || next != null)
              PartOfPlace(
                name: _w('path'),
                stands: _stepsDone,
                child: _inset([StepsTaken(_steps)]),
              ),
            if (versions.length > 1)
              PartOfPlace(
                name: strings.plural('legal.law.versionsOf', versions.length),
                stands: together(strings, [
                  for (final one in versions) named(one['version_label']),
                ]),
                child: _inset([for (final one in versions) _other(one)]),
              ),
            _inset([
              EntryRow(
                name: isolated(titleIn(strings, pack) ?? ''),
                about: _w('pathOf', {'name': named(mapOf(sheet['pack_version'])['version_label'])}),
                goesOn: toPack != null,
                onTap: toPack,
              ),
              EntryRow(
                name: isolated(nameOf(strings, place) ?? ''),
                goesOn: toPlace != null,
                onTap: toPlace,
              ),
            ]),
          ],
        ),
      ),
    ];
  }

  Json get _path => mapOf(sheet['path']);
  List<Json> get _steps => rowsOf(_path['steps']);
  bool get _isLive => sheet['live_version_id'] == version['id'];
  String get _stepsDone => _w('stepsDone', {
    'n': '${_steps.where((one) => one['state'] == 'done').length}',
    'all': '${_steps.length}',
  });

  static Widget _inset(List<Widget> rows) => Padding(
    padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
  );

  /// The rule as a clause, with how far it has got under it.
  Widget _clause([Cuts? grip]) {
    final gives = rowsOf(sheet['gives']);
    final figure = _answerOf(gives);
    final asks = mapOf(sheet['asks']);
    final marks = [
      if (mapOf(sheet['pack'])['test_only'] == true)
        (NewsMark(_w('invented')), _w('inventedMeans')),
      if (version['provenance'] == 'ai_proposed')
        (
          NewsMark(
            _w('byModel', {'sure': '${sureness(version['confidence'])}%'}),
            news: News.watch,
          ),
          _w('byModelMeans'),
        ),
    ];

    return Tile(
      title: titleIn(strings, rule) ?? '',
      about: together(strings, [
        saidOf(strings, rule['kind']),
        nameOf(strings, mapOf(sheet['place'])),
      ]),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall;

          return InHue(
            (hues) => hues.sky,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                Clause(
                  falls: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(_w('asks'), style: small),
                      ConditionTree(asks, style: context.type.titleMedium),
                    ],
                  ),
                  gives: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(_w('gives'), style: small),
                      if (figure == null)
                        Text(_w('givesOnly'), style: context.type.titleMedium)
                      else ...[
                        _first(context, figure),
                        for (final one in gives)
                          if (one != figure) _given(context, one),
                      ],
                    ],
                  ),
                ),
                for (final (mark, means) in marks)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      mark,
                      ProseText(means, style: small),
                    ],
                  ),
                if (!_isLive || _path['next'] != null)
                  Semantics(
                    label: _stepsDone,
                    child: WayMarks([for (final step in _steps) '${step['state']}']),
                  ),
                FractionallySizedBox(
                  widthFactor: grip == null ? 1 : 0.46,
                  alignment: AlignmentDirectional.centerStart,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        saidOf(strings, mapOf(version['worded'])['status']) ?? '',
                        style: context.type.titleMedium,
                      ),
                      // The day it is in force from is the matter of the piece beside it.
                      ProseText(
                        _isLive && _path['next'] == null
                            ? named(version['version_label'])
                            : together(strings, [
                                named(version['version_label']),
                                version['effective_from'] == null
                                    ? _w('noDay')
                                    : daysCovered(
                                        strings,
                                        version['effective_from'],
                                        version['effective_to'],
                                      ),
                              ]),
                        style: small,
                      ),
                      if (version['status_note'] case final String note)
                        ProseText(isolated(note), style: small),
                    ],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  /// What a reader asks it for: a rate, a number of days, an amount. Where it has none, words before the code of a form.
  Json? _answerOf(List<Json> gives) {
    final code = RegExp(r'^[\w.-]*[A-Za-z][\w.-]*$');
    String value(Json one) => saidOf(strings, one['value']) ?? '';
    final said = gives.where((one) => value(one).contains(' ') || !code.hasMatch(value(one)));

    return said.where((one) => value(one).contains(RegExp(r'\d'))).firstOrNull ??
        said.firstOrNull ??
        gives.firstOrNull;
  }

  /// What leads of what it lays down, as large as its length allows.
  Widget _first(BuildContext context, Json one) {
    final value = saidOf(strings, one['value']) ?? '';
    final note = titleIn(strings, mapOrNull(one['rule'])) ?? saidOf(strings, one['note']);

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            isolated(value),
            style:
                (value.length <= 8
                        ? FigureSize.lead
                        : value.length <= 24
                        ? FigureSize.high
                        : FigureSize.head)
                    .style(context),
          ),
          Text(
            together(strings, [saidOf(strings, one['label']), note]),
            style: context.type.bodySmall,
          ),
        ],
      ),
    );
  }

  Widget _given(BuildContext context, Json one) {
    // Another rule is called by its title, and not by the name it has in the code.
    final other = titleIn(strings, mapOrNull(one['rule']));
    final note = other == null ? saidOf(strings, one['note']) : null;

    return Padding(
      padding: const EdgeInsets.only(top: Space.two),
      child: MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(saidOf(strings, one['label']) ?? '', style: context.type.bodySmall),
            Text(
              isolated(other ?? saidOf(strings, one['value']) ?? ''),
              style: context.type.titleSmall,
            ),
            if (note != null) Text(note, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// The step it stands at: on the signal for whoever takes it, and for everybody else whose it is.
  Widget _next(Json next, [Cuts? grip]) {
    final mine = desk.auth.user?.can('${next['permission']}') ?? false;
    final act = mine ? _acts()[next['step']] : null;
    final name = _steps.where((one) => one['step'] == next['step']).firstOrNull?['name'];
    final whose = whoseStep(strings, next, mine: mine);

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(_w('now'))),
            Text(saidOf(strings, name) ?? '', style: context.type.titleLarge),
            ProseText(saidOf(strings, next) ?? '', style: context.type.bodyMedium),
            if (whose != null) ProseText(whose, style: context.type.bodySmall),
            if (next['step'] == 'approved' && !desk.fromOutside)
              WordLink.on(
                strings('legal.shared.openApprovals'),
                onPressed: () async {
                  await openPage<void>(
                    context,
                    LegalModule.approvals.screen(desk.auth, desk.filters),
                  );
                  if (context.mounted) await SectionedPage.refresh(context);
                },
              ),
            ActRow([
              act,
              ..._others(saved: const {'tested', 'dated'}.contains(next['step'])),
            ]),
          ],
        ),
      ),
    );
  }

  /// It binds, and since when.
  Widget _since([Cuts? grip]) {
    final formats = formatsOf(context);
    final from = version['effective_from'] as String?;
    final until = version['effective_to'] as String?;
    final step = _steps
        .where((one) => one['step'] == 'in_force' && one['state'] == 'done')
        .firstOrNull;

    return Tile(
      block: (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(_w('inForceFrom'))),
            Text(
              from == null ? _w('noDay') : isolated(formats.date(from)),
              style: FigureSize.high.style(context),
            ),
            ProseText(
              together(strings, [
                if (until != null) daysCovered(strings, null, until),
                if (step?['by'] != null) named(step!['by']),
                if (step?['at'] case final String at) isolated(formats.dateTime(at)),
              ]),
              style: context.type.bodySmall,
            ),
            ActRow(_others()),
          ],
        ),
      ),
    );
  }

  /// It binds nobody any more, or not yet: the version that does.
  Widget _replaced([Cuts? grip]) {
    final live = rowsOf(sheet['versions'])
        .where((one) => one['id'] != null && one['id'] == sheet['live_version_id'])
        .firstOrNull;

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(_w('liveNow'))),
            if (live == null)
              ProseText(_w('noneLive'), style: context.type.titleMedium)
            else
              EntryRow(
                name: isolated('${live['version_label']}'),
                about: live['effective_from'] == null
                    ? null
                    : daysCovered(strings, live['effective_from'], live['effective_to']),
                goesOn: true,
                onTap: intoRule(context, desk, live['id']),
              ),
            ActRow(_others()),
          ],
        ),
      ),
    );
  }

  /// What else may be done about it, whatever step it is at. Writing it anew is [saved] where that is the step itself.
  List<RecordAct?> _others({bool saved = false}) => [
    if (_mayWrite) ...[
      if (!saved) RecordAct(strings('legal.source.correct'), _write, quiet: true),
      markAct(
        strings,
        version,
        sheet['marks'],
        (body) => desk.rules.actOnRule(sheet, 'status', body),
      ),
    ],
  ];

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
  Map<String, RecordAct> _acts() {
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
      if (mapOf(_path['approval'])['id'] case final approval?)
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

  /// One thing the rule needs to know: what kind of answer it takes, and where that is taken from.
  Widget _input(Json input) => EntryRow(
    name: saidOf(strings, input['label']) ?? '',
    about: together(strings, [
      saidOf(strings, input['type']),
      saidOf(strings, input['unit_name']),
      if (howManyRead(input) != 'one') saidOf(strings, input['reads']),
    ]).ifAny,
    beneath: ProseText(
      [
        _w('pair', {'label': _w('takenFrom'), 'value': saidOf(strings, input['source'])}),
        if (input['is_protected'] == true) _w('protected'),
      ].join('\n'),
      style: _text.bodySmall,
    ),
  );

  /// The words a model said it took the rule from, where they stand in [source].
  Json? _taken(Json source) => switch (mapOrNull(sheet['stands_on'])) {
    final stands? when stands['source_version_id'] == source['version_id'] => stands,
    _ => null,
  };

  /// The texts it rests on: the passage, whether somebody held it beside the original, and when it was last read there.
  Widget _texts() {
    final sources = rowsOf(mapOf(sheet['trust'])['sources']);
    final invented = mapOf(sheet['pack'])['test_only'] == true;

    return RowPanel(
      title: _w('whereItSays'),
      foot: _mayWrite ? ActRow([_cite()]) : null,
      children: [
        if (sources.isEmpty)
          Blank(room: Room.row, title: _w(invented ? 'inventedCitesNothing' : 'citesNothing')),
        for (final source in sources) ...[
          _source(source),
          if (_mayWrite) ActRow([_uncite(source)]),
        ],
      ],
    );
  }

  Widget _source(Json source) {
    final taken = _taken(source);
    final change = source['undecided_change_id'];

    return EntryRow(
      name: isolated(nameOf(strings, source) ?? ''),
      about: together(strings, [
        if (source['article'] != null) named(source['article']),
        named(source['version_label']),
      ]).ifAny,
      state: source['is_stale'] == true
          ? NewsMark(saidOf(strings, source['health']) ?? '', news: News.watch)
          : change != null
          ? NewsMark(_w('textChanged'), news: News.watch)
          : null,
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          ProseText(
            [
              ?_checked(source),
              source['last_read_at'] == null
                  ? _w('neverRead')
                  : strings('legal.place.readOn', {
                      'date': isolated(formatsOf(context).date(source['last_read_at'] as String?)),
                    }),
              if (source['is_stale'] == true && change != null) _w('textChanged'),
              if (taken != null) ...[
                ?toCompare(strings, taken),
                ...daysToSettle(strings, taken),
                strings('legal.drafting.took'),
              ],
            ].join('\n'),
            style: _text.bodySmall,
          ),
          if (taken != null) QuoteText('${taken['passage']}'),
        ],
      ),
      goesOn: true,
      onTap: change == null
          ? desk.intoRecord(
              'legal.source',
              source['id'],
              () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id']))),
            )
          : desk.intoRecord(
              'legal.change',
              change,
              () => openPage<void>(context, ChangeScreen(desk: desk, id: idOf(change))),
            ),
    );
  }

  /// What is different from the version that binds today.
  Widget _against(Json changes) => Tile(
    title: _w('against', {'name': named(mapOf(changes['from'])['version_label'])}),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (changes['is_replaced_by_it'] != true) NewsMark(_w('doesNotReplace'), news: News.watch),
        if (rowsOf(changes['differs']).isEmpty)
          Blank(room: Room.row, title: _w('saysTheSame'))
        else
          DifferenceLines(changes['differs']),
      ],
    ),
  );

  Widget _other(Json one) {
    final open = one['is_this'] == true ? null : intoRule(context, desk, one['id']);

    return EntryRow(
      name: isolated('${one['version_label']}'),
      about: together(strings, [
        saidOf(strings, one['worded']),
        if (mapOrNull(one['pack_version']) case final pack?)
          _w('inPackVersion', {'name': named(pack['version_label'])}),
        if (one['effective_from'] != null)
          daysCovered(strings, one['effective_from'], one['effective_to']),
      ]).ifAny,
      goesOn: open != null,
      onTap: open,
    );
  }
}

/// What shows that the rule says what its text says: the cases it has to pass, and facts somebody types in.
///
/// Nothing is read from a company's records and nothing is kept. What is left empty is something
/// nobody knows, and the rule then says so and does not guess.
class _Proof extends StatefulWidget {
  const _Proof({required this.desk, required this.sheet});

  final Desk desk;
  final Json sheet;

  @override
  State<_Proof> createState() => _ProofState();
}

class _ProofState extends State<_Proof> {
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
    final cases = rowsOf(mapOf(widget.sheet['tried'])['cases']);
    final areRight = cases.isNotEmpty && cases.every((one) => one['passed'] == true);
    final answer = _answer;
    final missing = [for (final name in listOf(answer?['missing'])) _called(name)];

    return RowPanel(
      title: strings('legal.law.itsCases'),
      about: strings('legal.law.itsCasesNote'),
      beside: areRight ? NewsMark(strings('legal.law.passed'), news: News.good) : null,
      // Trying it out is part of preparing it.
      foot: widget.desk.fromOutside
          ? null
          : Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(strings('legal.law.tryIt'), onPressed: _ask),
            ),
      children: [
        if (cases.isEmpty) Blank(room: Room.row, title: strings('legal.law.noCases')),
        for (final one in cases) CaseRow(one, isTold: !areRight),
        if (answer != null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Semantics(
                  liveRegion: true,
                  child: Text(
                    saidOf(strings, answer['worded']) ?? '',
                    style: context.type.titleLarge,
                  ),
                ),
                if (missing.isNotEmpty)
                  ProseText(
                    strings('legal.law.missing', {'what': formatsOf(context).list(missing)}),
                    style: context.type.bodyMedium,
                  ),
                if (mapOrNull(answer['trace_in_words']) case final trace?) ConditionTree(trace),
                Pairs([
                  for (final one in rowsOf(answer['gives']))
                    (
                      saidOf(strings, one['label']) ?? '',
                      isolated(saidOf(strings, one['value']) ?? ''),
                    ),
                ]),
              ],
            ),
          ),
      ],
    );
  }
}
