/// Writing a rule, or putting a draft of one right, a step at a time: what it decides, whom it reaches by what it looks
/// at, what it gives, the days it covers and the cases it has to pass. Over every step stands the rule as it reads so
/// far, and a press on a part of it leads to its questions. One that is put right opens where it is read through.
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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'condition_editor.dart';
import 'law_drawings.dart';
import 'law_pieces.dart';
import 'paper_pieces.dart';
import 'rule_asks.dart';
import 'rule_so_far.dart';

enum _Step {
  decides('legal.law.whatDecides'),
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
  late _Step _step = widget.correct == null ? _Step.decides : _Step.check;

  /// It has been read through once, so whoever puts a part of it right goes back there and not on to the next part.
  late bool _isRead = widget.correct != null;

  /// The questions of a step that stand open: the ones that have to be answered, and those that were when it was opened.
  Set<String> _open = {};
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
    _isRead = _isRead || step == _Step.check;
    _open = {
      for (final MapEntry(:key, :value) in _answersOf(step).entries)
        if ('${value ?? ''}'.trim().isNotEmpty) key,
    };
  });

  Json _answersOf(_Step step) => switch (step) {
    _Step.decides => _draft!.about,
    _Step.gives => _draft!.outcome,
    _Step.days => _draft!.days,
    _ => const {},
  };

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

    final foot = _foot(strings);

    return AsksBeforeLeaving(
      changed: _changed,
      child: Scaffold(
        appBar: HeadBar(title: ScreenTitle(title)),
        bottomNavigationBar: ReachBar(child: _bar(strings)),
        body: SingleChildScrollView(
          // Each step is read from its top.
          key: ValueKey(_step),
          padding: pageRoom(context),
          child: LayoutBuilder(
            builder: (context, room) => room.maxWidth >= _twoColumns
                ? Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.two,
                    children: [
                      Expanded(child: _soFar(draft, foot)),
                      Expanded(child: _asked(strings, draft)),
                    ],
                  )
                : Gripping.isFor(context)
                ? Gripping(
                    above: (grip) => _soFar(draft, foot, grip),
                    below: (grip) => _asked(strings, draft, grip),
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [_soFar(draft, foot), _asked(strings, draft)],
                  ),
          ),
        ),
      ),
    );
  }

  /// From this much room on the rule stands beside its questions, and not over them.
  static const double _twoColumns = 680;

  /// Leads to [step], where the reader does not stand on it already.
  VoidCallback? _to(_Step step) => busy || _step == step ? null : () => _go(step);

  Widget _soFar(RuleDraft draft, Widget foot, [Cuts? grip]) => RuleSoFar(
    draft: draft,
    asks: _asks,
    given: _givenInWords(draft),
    isWhole: _step == _Step.check,
    isFallsSaid: _isRead || _seen.contains(_Step.reaches),
    onName: _to(_Step.decides),
    onFalls: _to(_Step.reaches),
    onGives: _to(_Step.gives),
    grip: grip,
    foot: grip == null
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [if (!_isRead) _way, foot],
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (!_isRead) _way,
              FractionallySizedBox(
                widthFactor: 0.46,
                alignment: AlignmentDirectional.centerStart,
                child: foot,
              ),
            ],
          ),
  );

  Widget get _way => ExcludeSemantics(
    child: WayMarks([
      for (final step in _Step.values)
        step.index < _step.index ? 'done' : (step == _step ? 'now' : 'open'),
    ]),
  );

  String? _daysInWords(Strings strings, RuleDraft draft) => draft.days['effective_from'] == null
      ? null
      : daysCovered(strings, draft.days['effective_from'], draft.days['effective_to']);

  /// How far it has come, or the days it covers once it was read through, and what it is written into.
  Widget _foot(Strings strings) => Builder(
    builder: (context) {
      final into = named(mapOf(_draft!.into['version'])['version_label']);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (!_isRead)
            ProseText(
              strings('legal.law.stepOf', {
                'n': isolated('${_step.index + 1}'),
                'm': isolated('${_Step.values.length}'),
              }),
              style: context.type.titleMedium,
            )
          else
            ProseText(
              _daysInWords(strings, _draft!) ?? strings('legal.law.noDay'),
              style: context.type.titleMedium,
            ),
          ProseText(
            strings('legal.law.writtenInto', {'name': into}),
            style: context.type.bodySmall,
          ),
        ],
      );
    },
  );

  Widget _bar(Strings strings) {
    final last = _step == _Step.check;
    final back = !_isRead && _step.index > 0 ? _Step.values[_step.index - 1] : null;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (refusals.isNotEmpty) RefusalNote(refusals),
        Row(
          spacing: Space.three,
          children: [
            if (back != null) Act(strings('legal.law.stepBack'), onPressed: _to(back)),
            Expanded(
              child: Act(
                strings(
                  last
                      ? 'legal.law.saveDraft'
                      : _isRead
                      ? 'legal.law.toTheWhole'
                      : 'legal.law.stepNext',
                ),
                kind: ActKind.main,
                isWide: true,
                isUnderWay: last && busy,
                onPressed: last
                    ? (busy ? null : _save)
                    : _to(_isRead ? _Step.check : _Step.values[_step.index + 1]),
              ),
            ),
          ],
        ),
      ],
    );
  }

  /// What is asked in this step, gripping into the rule it changes.
  Widget _asked(Strings strings, RuleDraft draft, [Cuts? grip]) => Tile(
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        BesideGrip(grip, child: Semantics(header: true, child: Headline(strings(_step.title)))),
        ..._parts(strings, draft),
      ],
    ),
  );

  Widget _quiet(String words) =>
      Builder(builder: (context) => ProseText(words, style: context.type.bodySmall));

  List<Widget> _parts(Strings strings, RuleDraft draft) => switch (_step) {
    _Step.decides => _fields(_about, draft.about, onChanged: _decided),
    _Step.reaches => _reaches(strings, draft),
    _Step.gives => [
      if (draft.kind == null)
        ProseText(strings('legal.law.chooseKind'))
      else if (_gives({...draft.outcome}).isEmpty)
        ProseText(strings('legal.law.givesOnly'))
      else
        ..._fields(_gives, draft.outcome, onChanged: (_) => keepOffered(_gives, draft.outcome)),
    ],
    _Step.days => _fields(_days, draft.days),
    _Step.cases => _cases(strings, draft),
    _Step.check => _check(strings, draft),
  };

  /// The questions of one step, in the page itself: the ones that decide, and behind one line that names them those that
  /// may stay open. [onChanged] follows an answer up in the others.
  List<Widget> _fields(Asks asks, Json answers, {void Function(String name)? onChanged}) {
    final strings = Strings.of(context);
    final all = asks(answers);
    final first = [
      for (final ask in all)
        if (ask.required || _open.contains(ask.name)) ask,
    ];
    final rest = [
      for (final ask in all)
        if (!first.contains(ask)) ask,
    ];
    Widget field(FormAsk ask) => ask.field(
      answers[ask.name],
      (answer) => _change(() {
        answers[ask.name] = answer;
        onChanged?.call(ask.name);
      }),
      error: _seen.contains(_step) && ask.required && '${answers[ask.name] ?? ''}'.trim().isEmpty
          ? strings('legal.frame.needed')
          : null,
    );
    if (first.isEmpty || rest.length < 3) return [for (final ask in all) field(ask)];

    return [
      for (final ask in first) field(ask),
      FoldRow(
        key: ValueKey(_step),
        name: strings('legal.law.alsoGives'),
        about: formatsOf(context).list([for (final ask in rest) ask.label]),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [for (final ask in rest) field(ask)],
        ),
      ),
    ];
  }

  /// Another kind of rule gives other things, and so do its cases.
  void _decided(String name) {
    if (name != 'kind') return;
    _draft!
      ..outcome = {}
      ..cases = [
        for (final one in _draft!.cases) {...one}..remove('gives'),
      ];
  }

  // ─── Whom it reaches, and by what ───

  /// Something that was put together here: pressed it is put right, and beside it stands what takes it away.
  Widget _row(
    String name, {
    String? about,
    required VoidCallback onOpen,
    required String removes,
    VoidCallback? onRemove,
  }) => Row(
    spacing: Space.two,
    children: [
      Expanded(
        child: EntryRow(name: name, about: about, way: Signs.pencil, onTap: onOpen),
      ),
      if (onRemove != null) RoundAct(Signs.close, says: '$removes: $name', onPressed: onRemove),
    ],
  );

  Widget _add(String words, VoidCallback onPressed) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: Act(words, sign: Signs.add, onPressed: onPressed),
  );

  List<Widget> _reaches(Strings strings, RuleDraft draft) {
    final add = _add(strings('legal.law.addLook'), _look);
    if (draft.inputs.isEmpty) {
      return [
        ProseText(strings('legal.law.asksNote')),
        _quiet(strings('legal.law.readsNote')),
        add,
      ];
    }

    return [
      if (draft.root.parts.isEmpty) ProseText(strings('legal.law.asksNote')),
      ConditionEditor(
        group: draft.root,
        reads: draft.reads,
        asks: _asks,
        onChanged: () => _change(() {}),
      ),
      const SizedBox(height: Space.two),
      Semantics(
        header: true,
        child: Headline(strings('legal.law.reads'), about: strings('legal.law.readsNote')),
      ),
      for (final read in draft.reads)
        _row(
          saidOf(strings, read['label']) ?? '',
          about: [
            together(strings, [
              saidOf(strings, read['source']),
              saidOf(strings, read['type']),
              saidOf(strings, read['unit_name']),
              if (howManyRead(read) != 'one') saidOf(strings, read['reads']),
            ]),
            if (!draft.used.contains(read['name'])) strings('legal.law.notUsed'),
          ].join('\n'),
          onOpen: () => _look('${read['name']}'),
          removes: strings('legal.place.remove'),
          onRemove: draft.used.contains(read['name'])
              ? null
              : () => _change(() => draft.inputs.remove(read['name'])),
        ),
      add,
    ];
  }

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

  List<Widget> _cases(Strings strings, RuleDraft draft) => [
    if (draft.kind == null)
      ProseText(strings('legal.law.chooseKind'))
    else ...[
      if (draft.cases.isEmpty) ProseText(strings('legal.law.noCases')),
      _quiet(strings('legal.law.itsCasesNote')),
      for (final (at, one) in draft.cases.indexed)
        _row(
          isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
          about: strings('legal.law.expects.${one['expects']}'),
          onOpen: () => _case(at),
          removes: strings('legal.place.remove'),
          onRemove: () => _change(() => draft.cases = [...draft.cases]..removeAt(at)),
        ),
      _add(strings('legal.law.addCase'), _case),
    ],
  ];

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

  /// The parts by their names, with what the clause over them does not say, and what is still missing.
  List<Widget> _check(Strings strings, RuleDraft draft) {
    final looks = [for (final read in draft.usedReads) ?saidOf(strings, read['label'])];
    final about = <_Step, String?>{
      _Step.reaches: looks.isEmpty
          ? null
          : strings('legal.law.pair', {
              'label': strings('legal.law.reads'),
              'value': formatsOf(context).list(looks),
            }),
      _Step.days: named(draft.days['version_label']),
      _Step.cases: draft.cases.isEmpty
          ? strings('legal.law.noCases')
          : strings.plural('legal.law.cases', draft.cases.length),
    };

    return [
      for (final step in _Step.values)
        if (step != _Step.check)
          EntryRow(
            name: strings(step.title),
            about: about[step],
            beneath: switch (_lacking(step)) {
              [] => null,
              final missing => Align(
                alignment: AlignmentDirectional.centerStart,
                child: NewsMark(
                  strings('legal.form.needed', {'fields': formatsOf(context).list(missing)}),
                  news: News.critical,
                ),
              ),
            },
            goesOn: true,
            onTap: _to(step),
          ),
      if (draft.about['notes'] case final String notes when notes.trim().isNotEmpty)
        ProseText(isolated(notes)),
      _quiet(strings('legal.law.saveDraftNote')),
    ];
  }

  /// What it gives, answer by answer, as the boxes say it.
  List<Given> _givenInWords(RuleDraft draft) {
    final strings = Strings.of(context);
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
      for (final ask in _gives({...draft.outcome}))
        if (inWords(ask) case final words?) (label: ask.label, value: words),
    ];
  }
}
