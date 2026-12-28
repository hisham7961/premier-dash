/// Writing a rule, or putting a draft of one right, a step at a time: what it decides, what it looks
/// at, whom it reaches, what it gives, the days it covers and the cases it has to pass.
///
/// It is built from the server's grammar, choice by choice. Nothing is sent before the last step, and
/// what is saved then is a draft that applies to nobody. The text it rests on is named on its own page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/rule_writing.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../kit/panes.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show RowTile, RowsCard;
import 'condition_editor.dart';
import 'law_pieces.dart';
import 'market_pieces.dart' show NothingYet;
import 'paper_pieces.dart';
import 'rule_asks.dart';

enum _Step {
  decides('legal.law.whatDecides'),
  looksAt('legal.law.reads'),
  reaches('legal.law.asks'),
  gives('legal.law.gives'),
  days('legal.law.whichDays'),
  cases('legal.law.itsCases'),
  check('legal.law.checkAll');

  const _Step(this.title);

  final String title;
}

/// Closes with the number of the version that was written.
class WriteRuleScreen extends StatefulWidget {
  const WriteRuleScreen({
    super.key,
    required this.desk,
    required this.pack,
    required this.into,
    this.correct,
  });

  final Desk desk;
  final int pack;

  /// The version of the pack it is written into.
  final int into;

  /// A draft of a rule to put right. Null for a new rule.
  final int? correct;

  @override
  State<WriteRuleScreen> createState() => _WriteRuleScreenState();
}

class _WriteRuleScreenState extends State<WriteRuleScreen> with Acts {
  RuleDraft? _draft;
  _Step _step = _Step.decides;
  bool _changed = false;

  /// The steps somebody has left. What is missing on one is said from then on, and not before.
  final Set<_Step> _seen = {};

  RuleAsks get _asks => RuleAsks(Strings.of(context), formatsOf(context), _draft!.offers);

  Future<void> _load() async {
    final rules = widget.desk.rules;
    final correct = widget.correct;
    final [grammar, into, sheet] = await Future.wait<Json?>([
      rules.grammar(),
      rules.version(widget.pack, widget.into),
      correct == null ? Future.value() : rules.rule(correct),
    ]);
    if (!mounted) return;

    setState(() {
      _draft = RuleDraft.opened(
        grammar!,
        mapOf(into!['data']),
        sheet == null ? null : mapOf(sheet['data']),
      );
    });
  }

  /// Something of the draft was changed by [how].
  void _change(VoidCallback how) => setState(() {
    how();
    _changed = true;
    refusals = const [];
  });

  void _go(_Step step) => setState(() {
    _seen.add(_step);
    _step = step;
  });

  // ─── What it says so far ───

  List<FormAsk> _about(Json _) => _asks.about(known: _draft!.rule != null);
  List<FormAsk> _days(Json _) => _asks.days();
  List<FormAsk> _gives(Json answers) => switch (_draft!.kind) {
    final kind? => _asks.gives(kind, _draft!.siblings, answers),
    null => const [],
  };

  Json get _given => switch (_draft!.kind) {
    final kind? => outcomeOf(kind, saidBy(_gives, _draft!.outcome), _draft!.offers),
    null => const {},
  };

  List<String> _lacking(_Step step) => switch (step) {
    _Step.decides => unanswered(_about, _draft!.about),
    _Step.reaches => {
      for (final part in _draft!.root.conditions)
        ...unanswered((answers) => _asks.condition(_draft!.reads, answers), part.said),
    }.toList(),
    _Step.gives => unanswered(_gives, _draft!.outcome),
    _Step.days => unanswered(_days, _draft!.days),
    _ => const [],
  };

  Future<void> _save() async {
    final strings = Strings.of(context);
    final draft = _draft!;
    final missing = {for (final step in _Step.values) ..._lacking(step)};
    if (missing.isNotEmpty) {
      setState(() {
        _seen.addAll(_Step.values);
        refusals = [
          strings('legal.form.needed', {'fields': formatsOf(context).list(missing.toList())}),
        ];
      });

      return;
    }

    final about = saidBy(_about, draft.about, held: mapOf(draft.held['about']));
    final body = draft.body(saidBy(_days, draft.days, held: mapOf(draft.held['days'])), _given);

    int? written;
    final done = await act(() async {
      final rules = widget.desk.rules;
      if (draft.rule case final rule?) {
        await rules.correctRule(widget.pack, rule, about);
      } else {
        draft.rule = await rules.addRule(widget.pack, about);
      }

      written = await rules.writeRule(widget.pack, draft.rule!, {
        ...body,
        if (draft.version == null) 'country_pack_version_id': widget.into,
      }, version: draft.version);
    });
    if (done && mounted) Navigator.of(context).pop(written);
  }

  // ─── The page ───

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final draft = _draft;
    final title = widget.correct == null
        ? strings('legal.law.writeRule')
        : strings('legal.law.putRight');

    if (draft == null) {
      return Scaffold(
        appBar: HeadBar(title: ScreenTitle(title)),
        body: SingleChildScrollView(
          padding: pageRoom(context),
          child: AsyncSection<void>(
            load: _load,
            rows: 6,
            builder: (_, _) => const SizedBox.shrink(),
          ),
        ),
      );
    }

    return AsksBeforeLeaving(
      changed: _changed,
      child: Scaffold(
        appBar: HeadBar(title: ScreenTitle(title)),
        bottomNavigationBar: ReachBar(child: _bar(strings)),
        body: SingleChildScrollView(
          // Each step is read from its top.
          key: ValueKey(_step),
          padding: pageRoom(context),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(
                strings('legal.law.stepOf', {
                  'n': isolated('${_step.index + 1}'),
                  'm': isolated('${_Step.values.length}'),
                }),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              ..._parts(strings, draft),
            ],
          ),
        ),
      ),
    );
  }

  Widget _bar(Strings strings) {
    final last = _step == _Step.check;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (refusals.isNotEmpty) RefusalNote(refusals),
        Row(
          spacing: 12,
          children: [
            if (_step.index > 0)
              OutlinedButton(
                style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
                onPressed: busy ? null : () => _go(_Step.values[_step.index - 1]),
                child: Text(strings('legal.law.stepBack')),
              ),
            Expanded(
              child: FilledButton(
                style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                onPressed: busy
                    ? null
                    : last
                    ? _save
                    : () => _go(_Step.values[_step.index + 1]),
                child: Text(
                  strings(last ? 'legal.law.saveDraft' : 'legal.law.stepNext'),
                  textAlign: TextAlign.center,
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }

  List<Widget> _parts(Strings strings, RuleDraft draft) => switch (_step) {
    _Step.decides => [
      _heading(
        strings,
        note: strings('legal.law.writtenInto', {
          'name': named(mapOf(draft.into['version'])['version_label']),
        }),
      ),
      if (draft.rule != null) Fact(strings('legal.law.decides'), saidOf(strings, draft.kind) ?? ''),
      ..._fields(_about, draft.about, onChanged: _decided),
    ],
    _Step.looksAt => [_looks(strings, draft)],
    _Step.reaches => [
      _heading(strings, note: strings('legal.law.asksNote')),
      if (draft.inputs.isEmpty) ProseText(strings('legal.law.looksAtNothing')),
      ConditionEditor(
        group: draft.root,
        reads: draft.reads,
        asks: _asks,
        onChanged: () => _change(() {}),
      ),
    ],
    _Step.gives => [
      _heading(strings),
      if (draft.kind == null)
        ProseText(strings('legal.law.chooseKind'))
      else if (_gives({...draft.outcome}).isEmpty)
        ProseText(strings('legal.law.givesOnly'))
      else
        ..._fields(_gives, draft.outcome, onChanged: (_) => keepOffered(_gives, draft.outcome)),
    ],
    _Step.days => [_heading(strings), ..._fields(_days, draft.days)],
    _Step.cases => [_cases(strings, draft)],
    _Step.check => _check(strings, draft),
  };

  Widget _heading(Strings strings, {String? note}) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 4,
    children: [
      Semantics(
        header: true,
        child: Text(strings(_step.title), style: Theme.of(context).textTheme.titleLarge),
      ),
      if (note != null) ProseText(note, style: Theme.of(context).textTheme.bodyMedium),
    ],
  );

  /// The questions of one step, in the page itself. [onChanged] follows an answer up in the others.
  List<Widget> _fields(Asks asks, Json answers, {void Function(String name)? onChanged}) => [
    for (final ask in asks(answers))
      ask.field(
        answers[ask.name],
        (answer) => _change(() {
          answers[ask.name] = answer;
          onChanged?.call(ask.name);
        }),
        error: _seen.contains(_step) && ask.required && '${answers[ask.name] ?? ''}'.trim().isEmpty
            ? Strings.of(context)('legal.frame.needed')
            : null,
      ),
  ];

  /// Another kind of rule gives other things, and so do its cases.
  void _decided(String name) {
    if (name != 'kind') return;
    _draft!
      ..outcome = {}
      ..cases = [
        for (final one in _draft!.cases) {...one}..remove('gives'),
      ];
  }

  // ─── What it looks at ───

  Widget _looks(Strings strings, RuleDraft draft) => RowsCard(
    title: strings(_step.title),
    note: strings('legal.law.readsNote'),
    empty: strings('legal.law.looksAtNothing'),
    rows: [
      for (final read in draft.reads)
        RowTile(
          title: saidOf(strings, read['label']) ?? '',
          lines: [
            together(strings, [
              saidOf(strings, read['source']),
              saidOf(strings, read['type']),
              saidOf(strings, read['unit_name']),
              if (howManyRead(read) != 'one') saidOf(strings, read['reads']),
            ]),
            if (!draft.used.contains(read['name'])) strings('legal.law.notUsed'),
          ],
          children: [
            Wrap(
              spacing: 16,
              children: [
                TextButton(
                  onPressed: () => _look('${read['name']}'),
                  child: Text(strings('legal.source.correct')),
                ),
                if (!draft.used.contains(read['name']))
                  TextButton(
                    onPressed: () => _change(() => draft.inputs.remove(read['name'])),
                    child: Text(strings('legal.place.remove')),
                  ),
              ],
            ),
          ],
        ),
    ],
    foot: [
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: OutlinedButton(onPressed: _look, child: Text(strings('legal.law.addLook'))),
      ),
    ],
  );

  Future<void> _look([String? name]) async {
    final strings = Strings.of(context);
    final draft = _draft!;
    final asks = _asks;
    final input = await showSheet<Json>(
      context,
      FormSheet(
        title: strings(name == null ? 'legal.law.addLook' : 'legal.law.reads'),
        action: strings('legal.law.keepLook'),
        held: name == null ? const {} : inputHeld(draft.inputs[name]!),
        asks: asks.looksAt,
        settle: (_, answers) => asks.settleLook(answers),
        send: (answers) async => inputOf(draft.offers, saidBy(asks.looksAt, answers)),
      ),
    );
    if (input == null) return;

    _change(() {
      draft.inputs[name ?? nameFor(input, draft.inputs.keys)] = input;
      // A condition on it can be holding an answer of the kind it gave before.
      for (final part in draft.root.conditions) {
        if (part.said['input'] == name) {
          part.said = saidBy((answers) => asks.condition(draft.reads, answers), part.said);
        }
      }
    });
  }

  // ─── Its cases ───

  Widget _cases(Strings strings, RuleDraft draft) => RowsCard(
    title: strings(_step.title),
    note: strings('legal.law.itsCasesNote'),
    empty: strings(draft.kind == null ? 'legal.law.chooseKind' : 'legal.law.noCases'),
    rows: [
      for (final (at, one) in draft.cases.indexed)
        RowTile(
          title: isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
          lines: [strings('legal.law.expects.${one['expects']}')],
          children: [
            Wrap(
              spacing: 16,
              children: [
                TextButton(
                  onPressed: () => _case(at),
                  child: Text(strings('legal.source.correct')),
                ),
                TextButton(
                  onPressed: () => _change(() => draft.cases = [...draft.cases]..removeAt(at)),
                  child: Text(strings('legal.place.remove')),
                ),
              ],
            ),
          ],
        ),
    ],
    foot: [
      if (draft.kind != null)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OutlinedButton(onPressed: _case, child: Text(strings('legal.law.addCase'))),
        ),
    ],
  );

  Future<void> _case([int? at]) async {
    final strings = Strings.of(context);
    final draft = _draft!;
    final (asks, reads, given) = (_asks, draft.usedReads, _given);
    List<FormAsk> of(Json answers) => asks.oneCase(draft.kind!, given, reads, answers);

    final one = await showSheet<Json>(
      context,
      FormSheet(
        title: strings(at == null ? 'legal.law.caseOf' : 'legal.law.correctCase'),
        body: strings('legal.law.caseBody'),
        action: strings('legal.law.keepCase'),
        held: at == null ? const {} : caseHeld(draft.cases[at], reads),
        asks: of,
        send: (answers) async => caseOf(saidBy(of, answers), evidenceOf(reads, answers)),
      ),
    );
    if (one == null) return;

    _change(() {
      draft.cases = [
        for (final (index, held) in draft.cases.indexed) index == at ? one : held,
        if (at == null) one,
      ];
    });
  }

  // ─── Reading it through ───

  List<Widget> _check(Strings strings, RuleDraft draft) {
    final colors = PremierColors.of(context);
    final reads = draft.reads;
    final conditions = [for (final part in draft.root.conditions) _asks.inWords(part.said, reads)];
    final said = <_Step, List<String?>>{
      _Step.decides: [titleIn(strings, draft.about), saidOf(strings, draft.kind)],
      _Step.looksAt: [
        if (draft.usedReads.isEmpty) strings('legal.law.looksAtNothing'),
        for (final read in draft.usedReads) saidOf(strings, read['label']),
      ],
      _Step.reaches: [if (conditions.isEmpty) strings('legal.law.everybody'), ...conditions],
      _Step.gives: _giveLines(strings, draft),
      _Step.days: [
        named(draft.days['version_label']),
        if (draft.days['effective_from'] == null)
          strings('legal.law.noDay')
        else
          daysCovered(strings, draft.days['effective_from'], draft.days['effective_to']),
      ],
      _Step.cases: [
        draft.cases.isEmpty
            ? strings('legal.law.noCases')
            : strings.plural('legal.law.cases', draft.cases.length),
      ],
    };

    return [
      _heading(strings, note: strings('legal.law.saveDraftNote')),
      Panel(
        title: strings('legal.law.rule'),
        rows: [
          for (final MapEntry(key: step, value: lines) in said.entries)
            PanelRow(
              onTap: () => _go(step),
              children: [
                Text(strings(step.title), style: Theme.of(context).textTheme.titleMedium),
                for (final line in lines.nonNulls)
                  ProseText(line, style: Theme.of(context).textTheme.bodyMedium),
                if (_lacking(step) case final missing when missing.isNotEmpty)
                  ProseText(
                    strings('legal.form.needed', {'fields': formatsOf(context).list(missing)}),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.negative),
                  ),
              ],
            ),
          if (draft.about['notes'] case final String notes when notes.trim().isNotEmpty)
            NothingYet(isolated(notes)),
        ],
      ),
    ];
  }

  /// What it gives, answer by answer, as the boxes say it.
  List<String> _giveLines(Strings strings, RuleDraft draft) {
    if (draft.kind == null) return [strings('legal.law.chooseKind')];
    final asks = _gives({...draft.outcome});
    if (asks.isEmpty) return [strings('legal.law.givesOnly')];

    String? inWords(FormAsk ask) => switch (draft.outcome[ask.name]) {
      null || '' => null,
      true => strings('app.yes'),
      false => strings('app.no'),
      final given =>
        ask.isChoice
            ? ask.choices.where((one) => one.$1 == '$given').firstOrNull?.$2 ?? '$given'
            : '$given',
    };

    return [
      for (final ask in asks)
        if (inWords(ask) case final words?)
          strings('legal.law.pair', {'label': ask.label, 'value': isolated(words)}),
    ];
  }
}
