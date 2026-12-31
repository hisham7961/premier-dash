/// A long form, one step after another on a page of its own: what was typed stays from step to step and over a
/// refusal, and what the server would not take stands at the box it is about, with that step opened again.
///
/// ```dart
/// await askInSteps<int>(page, QuestionsScreen(
///   page: 'workforce.material', title: …, auth: auth, filters: filters,
///   load: (context, office) async => (held: …, steps: …, boxes: (_) => const {…}, action: …, send: …),
///   onDone: (context, answer) => …,
/// ));
/// ```
/// It stays with the office it was begun in, whichever page it is given.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, FormStep;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../studio/studio_parts.dart' show StepFields;
import '../work/work_words.dart' show isBlank, neededOf;
import '../workforce_page.dart';
import 'foot.dart';

/// A few questions that belong together.
class QuestionStep {
  const QuestionStep(
    this.title,
    this.asks, {
    this.note,
    this.missing,
    this.reads,
    this.beneath = const [],
  });

  final String title;
  final String? note;
  final List<FormAsk> asks;

  /// What still has to be said although no single question asks for it, by the box it is said at.
  final Map<String, String> Function(Json answers)? missing;

  /// What an answer of this step already tells of a later one, by its name: a file has a name of its own. It stands
  /// there until somebody types over it.
  final Json Function(Json answers)? reads;

  /// What helps to answer them.
  final List<Widget> beneath;
}

typedef Questions = ({
  /// What is known already, by the name of the question. Read again, it takes the place of what was not typed.
  Json held,
  List<QuestionStep> Function(BuildContext context, Json answers) steps,

  /// Which box each problem of the server is about, and its name for a box that has another here.
  Map<String, String> Function(Json answers) boxes,

  /// The words of the last button.
  String action,
  Future<Object?> Function(Json answers) send,
});

/// Opens the questions over [page], and reads that again once they are put away.
Future<void> askInSteps(BuildContext page, Widget questions) async {
  await openPage<void>(page, questions);
  if (page.mounted) await SectionedPage.refresh(page);
}

class QuestionsScreen extends StatefulWidget {
  const QuestionsScreen({
    super.key,
    required this.page,
    required this.title,
    this.note,
    required this.auth,
    required this.filters,
    required this.load,
    required this.onDone,
    this.grows,
  });

  final String page;
  final String title;

  /// What becomes of it once it is sent.
  final String? note;
  final AuthController auth;
  final FiltersController filters;
  final Future<Questions> Function(BuildContext context, OfficeSubject office) load;

  /// What is being made, as far as it was answered: it stands on the black piece over the questions of every step.
  final Widget Function(BuildContext context, Json answers)? grows;

  /// Leaves the questions: with the record that was made, or back to where they were asked from.
  final void Function(BuildContext context, Object? answer) onDone;

  @override
  State<QuestionsScreen> createState() => _QuestionsScreenState();
}

class _QuestionsScreenState extends State<QuestionsScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: widget.page,
    title: widget.title,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    isAForm: true,
    regions: (context, office) => [
      AsyncSection<Questions>(
        rows: 6,
        panel: true,
        load: () => widget.load(context, office),
        builder: (context, questions) => _InSteps(
          questions,
          foot: _foot,
          note: widget.note,
          grows: widget.grows,
          onDone: widget.onDone,
        ),
      ),
    ],
  );
}

class _InSteps extends StatefulWidget {
  const _InSteps(this.questions, {required this.foot, required this.onDone, this.note, this.grows});

  final Questions questions;
  final FootActs foot;
  final void Function(BuildContext context, Object? answer) onDone;
  final String? note;
  final Widget Function(BuildContext context, Json answers)? grows;

  @override
  State<_InSteps> createState() => _InStepsState();
}

class _InStepsState extends State<_InSteps> {
  final _top = GlobalKey();
  final _typed = <String, dynamic>{};

  /// What an answer told of another question, as long as nobody typed over it.
  final _read = <String, dynamic>{};
  Map<String, String> _errors = const {};
  int _at = 0;
  bool _wasChanged = false;
  bool _isSent = false;

  Json get _answers => {...widget.questions.held, ..._read, ..._typed};

  /// The answers as they travel: only those to questions that are asked now, and a figure as the server reads it.
  Json _sent(List<QuestionStep> steps) {
    final answers = _answers;

    return {
      for (final step in steps)
        for (final ask in step.asks)
          if (!isBlank(answers[ask.name]))
            ask.name: switch (answers[ask.name]) {
              final String typed when ask.number => figureTyped(typed),
              final String typed => typed.trim(),
              final answer => answer,
            },
    };
  }

  void _say(QuestionStep step, String name, Object? answer) => setState(() {
    _typed[name] = answer;
    _read.addAll(step.reads?.call(_answers) ?? const {});
    _errors = {..._errors}..remove(name);
  });

  Future<void> _goTo(int step) async {
    setState(() => _at = step);
    await WidgetsBinding.instance.endOfFrame;
    if (_top.currentContext case final top? when top.mounted) {
      // From its first line, also where it is taller than the window.
      await Scrollable.ensureVisible(top);
    }
  }

  Map<String, String> _missing(QuestionStep step) => {
    ...neededOf(Strings.of(context), step.asks, _answers),
    ...?step.missing?.call(_answers),
  };

  Future<void> _next(List<QuestionStep> steps) async {
    final errors = _missing(steps[_at]);
    setState(() => _errors = errors);
    if (errors.isNotEmpty) return _goTo(_at);
    if (_at < steps.length - 1) return _goTo(_at + 1);

    final Object? answer;
    try {
      answer = await widget.questions.send(_sent(steps));
    } on ApiException catch (cause) {
      if (mounted) await _refused(steps, cause);
      rethrow;
    }
    if (!mounted) return;
    setState(() => _isSent = true);
    // Once this page knows that nothing is left to ask about.
    await WidgetsBinding.instance.endOfFrame;
    if (mounted) widget.onDone(context, answer);
  }

  /// Each reason at its box, with the first step that has one opened. Where somebody else wrote meanwhile the
  /// record is read again and what was typed stays over it.
  Future<void> _refused(List<QuestionStep> steps, ApiException cause) async {
    final refused = refusedAt(Strings.of(context), cause, widget.questions.boxes(_answers));
    final step = steps.indexWhere((one) => one.asks.any((ask) => refused.containsKey(ask.name)));
    setState(() {
      _errors = refused;
      _wasChanged = _wasChanged || cause.status == 409;
    });
    if (cause.status == 409) await SectionedPage.refresh(context);
    if (mounted && step >= 0) await _goTo(step);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final steps = widget.questions.steps(context, _answers);
    final step = steps[_at = _at.clamp(0, steps.length - 1)];
    final isLast = _at == steps.length - 1;

    return AsksBeforeLeaving(
      changed: _typed.isNotEmpty && !_isSent,
      child: SaysItsActs(
        widget.foot,
        isMain: true,
        // What the press brings: the next question by its name, or what becomes of it all.
        says: isLast
            ? widget.note
            : strings('workforce.phone.academy.step.then', {'step': steps[_at + 1].title}),
        acts: [
          PageAct.taking(
            isLast ? widget.questions.action : strings('workforce.academy.exercises.act.next'),
            (_) => _next(steps),
          ),
          if (_at > 0) PageAct.taking(strings('workforce.talk.call.back'), (_) => _goTo(_at - 1)),
        ],
        child: Column(
          key: _top,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (_wasChanged)
              NoteBox(tone: Urgency.warning, lines: [strings('workforce.phone.academy.changed')]),
            Sides([
              AskHead(
                step.title,
                at: _at,
                of: steps.length,
                names: [for (final one in steps) one.title],
                onStep: _goTo,
                // It takes its ink from the black piece it stands on, and not from the page.
                made: switch (widget.grows) {
                  final grows? => Builder(builder: (context) => grows(context, _answers)),
                  null => null,
                },
              ),
              Aside(
                Tile(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      if (step.note case final words?) ProseText(words),
                      StepFields(
                        key: ValueKey(_at),
                        asks: step.asks,
                        answers: _answers,
                        errors: _errors,
                        onChanged: (name, answer) => _say(step, name, answer),
                      ),
                    ],
                  ),
                ),
              ),
              ...step.beneath,
            ]),
          ],
        ),
      ),
    );
  }
}

/// How one of several questions stands: somebody answered it, it is as it began, or something is still missing in it.
enum AskStands { said, usual, missing }

/// Where somebody stands among the steps, what this one asks, what has come together so far, and what becomes of it.
class AskHead extends StatelessWidget {
  const AskHead(
    this.title, {
    super.key,
    required this.at,
    required this.of,
    this.where,
    this.note,
    this.made,
    this.grip,
    this.stands,
    this.names = const [],
    this.onStep,
  });

  final String title;
  final int at;
  final int of;

  /// Which of the questions this is, where a page has its own words for it.
  final String? where;

  /// Where the questions themselves grip into it.
  final Cuts? grip;
  final String? note;
  final Widget? made;

  /// How each of the questions stands, where they can be answered in any order: the pieces of the line then say it, and
  /// the one at hand is the thick one.
  final List<AskStands>? stands;

  /// What each of the steps asks, and the way back to one that was answered: its piece of the line is pressed.
  final List<String> names;
  final void Function(int step)? onStep;

  Color _piece(BuildContext context, int step) => switch (stands?[step]) {
    AskStands.said || AskStands.usual when step == at => context.shades.bone,
    AskStands.said => InHue.of(context).hue,
    AskStands.usual => InHue.of(context).hue.withValues(alpha: 0.45),
    AskStands.missing => context.hues.amber.hue,
    null => step <= at ? InHue.of(context).hue : context.hues.track,
  };

  Widget _pieceOf(BuildContext context, int step) {
    final line = ExcludeSemantics(
      child: Container(
        height: stands != null && step == at ? 14 : 6,
        decoration: BoxDecoration(
          color: _piece(context, step),
          borderRadius: BorderRadius.circular(Corner.mark),
        ),
      ),
    );
    final go = onStep;
    if (go == null) return line;
    final back = SizedBox(
      height: 44,
      child: Center(
        child: SizedBox(width: double.infinity, child: line),
      ),
    );
    if (step >= at) return back;

    return Semantics(
      button: true,
      label: names.elementAtOrNull(step),
      child: InkWell(
        onTap: () => go(step),
        borderRadius: BorderRadius.circular(Corner.small),
        child: back,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      matter: (hues) => hues.sky,
      child: Builder(
        builder: (context) {
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                // The pieces that can be pressed bring the room around them along.
                spacing: onStep == null ? Space.four : 0,
                children: [
                  if (of > 1)
                    Row(
                      spacing: Space.one,
                      children: [
                        for (var step = 0; step < of; step++)
                          Expanded(child: _pieceOf(context, step)),
                      ],
                    ),
                  MergeSemantics(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      // A headline of two lines in Arabic carries marks over its first letters: they stand clear of the small
                      // line, and each of the two is read alone.
                      spacing: Space.two,
                      children: [
                        if (of > 1)
                          Text(
                            where ??
                                strings('workforce.phone.academy.step.n', {
                                  'n': countOf(context, at + 1),
                                  'of': countOf(context, of),
                                }),
                            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                          ),
                        Text(title, style: context.type.headlineMedium),
                      ],
                    ),
                  ),
                ],
              ),
              ?made,
              if (note case final words?)
                ProseText(
                  words,
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                ),
            ],
          );
        },
      ),
    );
  }
}
