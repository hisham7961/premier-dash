/// An employee or a template in its steps: all of them in words, and one of them as a question on a page of its
/// own, saved by itself and followed by the next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../academy/academy_words.dart' show Point, Quiet;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../parts/foot.dart';
import '../parts/questions.dart' show AskHead, AskStands;
import '../workforce_page.dart';
import 'step_asks.dart';
import 'step_drawings.dart';
import 'studio_drawings.dart' show FullOrEmpty, LevelSteps;
import 'studio_parts.dart';

/// Whatever is written in steps, as it was read last.
typedef InSteps = ({
  /// The record itself, with the number it is saved under.
  Json told,
  List<Json> steps,
  StepOffice office,
  bool writes,
});

/// All the terms of a record together: a step may ask what another one holds.
Json termsOf(InSteps record) => {for (final step in record.steps) ...mapOf(step['terms'])};

/// All steps, each by what it says first and by the figure that tells most of it. Whoever writes here goes on into the
/// step; for anybody else it opens under its name with all that is said in it.
class StepsCard extends StatelessWidget {
  const StepsCard(
    this.record, {
    super.key,
    this.onOpen,
    this.about,
    this.isOpen = false,
    this.isSaid = const {},
  });

  final InSteps record;

  /// Null where nobody writes here.
  final ValueChanged<String>? onOpen;

  /// What holds for all of them.
  final String? about;

  /// All that is said stands open: whoever approves has to read it first.
  final bool isOpen;

  /// The codes of what is missing that the page says over the steps already.
  final Set<String> isSaid;

  static bool _isAsBegan(Json step) =>
      rowsOf(step['missing']).isEmpty && const {'as_it_began', 'as_usual'}.contains(step['state']);

  /// A template has no beginning to differ from: there a step is empty where nothing is said in it.
  bool _isEmpty(BuildContext context, Json step) =>
      _isAsBegan(step) || (step['state'] == null && toldIn(context, step, record.office).isEmpty);

  /// How many there are, or how far they may go.
  (Widget?, String?) _figure(BuildContext context, Json step) {
    final terms = mapOf(step['terms']);
    int many(String key) => listOf(terms[key]).length;

    return switch (step['key']) {
      'duties' when many('duties') > 0 => (null, countOf(context, many('duties'))),
      'skills' when many('skills') > 0 => (null, countOf(context, many('skills'))),
      'results' when many('results') > 0 => (null, countOf(context, many('results'))),
      'rhythm' when many('schedules') + many('triggers') > 0 => (
        null,
        countOf(context, many('schedules') + many('triggers')),
      ),
      'level' when terms['level'] is num => (LevelSteps(idOf(terms['level']), high: 26), null),
      _ => (null, null),
    };
  }

  Widget _dot(BuildContext context, Json step) {
    final strings = Strings.of(context);
    final isMissing = rowsOf(step['missing']).isNotEmpty;

    return Semantics(
      label: isMissing
          ? strings.plural('workforce.studio.build.missing', rowsOf(step['missing']).length)
          : _isAsBegan(step)
          ? studioSay(strings, 'build.${step['state'] == 'as_usual' ? 'asUsual' : 'asItBegan'}')
          : null,
      child: isMissing
          ? UprightIcon(Signs.alert, size: 18, color: context.hues.amber.ink)
          : Padding(
              padding: const EdgeInsets.all(2),
              child: FullOrEmpty(isFull: !_isEmpty(context, step)),
            ),
    );
  }

  Widget _row(BuildContext context, Json step) {
    final strings = Strings.of(context);
    final told = toldIn(context, step, record.office);
    final (missing, thoughts) = (rowsOf(step['missing']), rowsOf(step['thoughts']));
    final (figure, figureText) = _figure(context, step);
    final name = ownWords(strings, step) ?? '';
    final about =
        told.firstOrNull ?? (missing.isEmpty ? studioSay(strings, 'build.nothingSaid') : null);
    final unsaid = [
      for (final one in missing)
        if (!isSaid.contains(one['key'])) one,
    ];
    // Whoever writes reads it in the step itself.
    final isUsual = onOpen == null && missing.isEmpty && step['state'] == 'as_usual';
    final notes = unsaid.isEmpty && thoughts.isEmpty && !isUsual
        ? null
        : Padding(
            // Under the name, and not under the dot before it.
            padding: const EdgeInsetsDirectional.only(start: 18 + Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in unsaid)
                  ProseText(
                    saysOf(strings, one) ?? '',
                    style: context.type.bodyMedium?.copyWith(color: context.hues.amber.ink),
                  ),
                if (isUsual) Quiet(studioSay(strings, 'build.asUsual')),
                for (final one in thoughts) Quiet(saysOf(strings, one) ?? ''),
              ],
            ),
          );

    return onOpen != null || told.length < 2
        ? EntryRow(
            name: name,
            about: about,
            lead: _dot(context, step),
            figure: figure,
            figureText: figureText,
            beneath: notes,
            goesOn: onOpen != null,
            onTap: onOpen == null ? null : () => onOpen!('${step['key']}'),
          )
        : FoldRow(
            name: name,
            about: isOpen ? null : about,
            lead: _dot(context, step),
            figure: figure,
            figureText: figureText,
            beneath: notes,
            isOpen: isOpen,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [for (final line in told) ProseText(line)],
            ),
          );
  }

  @override
  Widget build(BuildContext context) => InHue(
    (hues) => hues.sky,
    child: Builder(
      builder: (context) => RowPanel(
        title: studioSay(Strings.of(context), 'build.steps'),
        // Whoever only reads, and may have to approve, is told what the dots mean as well.
        about: switch ([
          ?about,
          if (record.steps.any(_isAsBegan)) Strings.of(context)('workforce.phone.studio.dots'),
        ]) {
          [] => null,
          final said => said.join(' '),
        },
        children: [for (final step in record.steps) _row(context, step)],
      ),
    ),
  );
}

/// One step after another, each a question with its answer in it. What somebody else saved meanwhile is shown
/// over what stands here, and what was typed stays until it is saved or left.
class StepScreen extends StatefulWidget {
  const StepScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.page,
    required this.title,
    required this.first,
    required this.load,
    required this.save,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The page of the center this belongs to.
  final String page;
  final String title;

  /// The step it opens at.
  final String first;
  final Future<InSteps> Function(StudioRepository studio) load;
  final Future<void> Function(StudioRepository studio, InSteps record, StepSaid said) save;

  @override
  State<StepScreen> createState() => _StepScreenState();
}

class _StepScreenState extends State<StepScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: widget.page,
    auth: widget.auth,
    filters: widget.filters,
    title: widget.title,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);

      return [
        AsyncSection<InSteps>(
          load: () => widget.load(studio),
          rows: 7,
          panel: true,
          builder: (context, record) => _Step(
            record,
            first: widget.first,
            foot: _foot,
            studio: studio,
            save: (record, said) => widget.save(studio, record, said),
          ),
        ),
      ];
    },
  );
}

class _Step extends StatefulWidget {
  const _Step(
    this.record, {
    required this.first,
    required this.foot,
    required this.studio,
    required this.save,
  });

  final InSteps record;
  final String first;
  final FootActs foot;
  final StudioRepository studio;
  final Future<void> Function(InSteps record, StepSaid said) save;

  @override
  State<_Step> createState() => _StepState();
}

class _StepState extends State<_Step> {
  late String _key = widget.first;

  /// What was typed over what the step held, by the question. Null where nobody typed.
  Json? _typed;
  var _errors = const <String, String>{};

  /// Somebody else saved it while this was being written.
  var _isTheirs = false;

  /// How often it was put back: the fields then take what they hold from the step again.
  var _round = 0;
  final _top = GlobalKey();
  final _theirs = GlobalKey();

  List<Json> get _steps => widget.record.steps;
  int get _at => _steps.indexWhere((one) => one['key'] == _key);
  Json get _answers => {...heldIn(_steps[_at]), ...?_typed};

  void _say(String name, Object? answer) => setState(() {
    _typed = {...?_typed, name: answer};
    final base = name.replaceFirst(RegExp(r'_ar$'), '');
    _errors = {
      for (final MapEntry(:key, :value) in _errors.entries)
        if (key != base && key != '${base}_ar') key: value,
    };
  });

  /// As the role says it, to be saved like any other answer.
  void _reset() {
    final step = _steps[_at];
    setState(() {
      _typed = heldIn({
        ...step,
        'terms': {...mapOf(step['terms']), ...mapOf(step['began_with'])},
      });
      _round++;
    });
  }

  Future<void> _save(BuildContext context) async {
    final strings = Strings.of(context);
    final errors = stillNeeded(strings, _key, _answers);
    if (errors.isNotEmpty) {
      setState(() => _errors = errors);

      return Scrollable.ensureVisible(_top.currentContext!, alignment: 0.1);
    }
    try {
      await widget.save(
        widget.record,
        saidIn(
          _key,
          _answers,
          office: widget.record.office,
          held: mapOf(mapOf(_steps[_at]['terms'])['model']),
        ),
      );
    } on ApiException catch (cause) {
      if (cause.status == 409) {
        if (context.mounted) await SectionedPage.refresh(context);
        if (mounted) {
          setState(() => _isTheirs = cause.problems.contains('changed_meanwhile'));
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (_theirs.currentContext case final said?) Scrollable.ensureVisible(said);
          });
        }
      }
      rethrow;
    }
    if (!context.mounted) return;
    if (_at == _steps.length - 1) {
      setState(() => _typed = null);
      sayDone(context, strings('app.saved'));
      // Once this page knows that nothing is left to ask about.
      await WidgetsBinding.instance.endOfFrame;
      if (context.mounted) Navigator.of(context).pop();

      return;
    }
    await SectionedPage.refresh(context);
    if (mounted) _open('${_steps[_at + 1]['key']}');
  }

  void _open(String key) {
    setState(() {
      _key = key;
      _typed = null;
      _errors = const {};
      _isTheirs = false;
      _round++;
    });
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_top.currentContext case final top?) Scrollable.ensureVisible(top, alignment: 0.1);
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'build.$key', args);
    final record = widget.record;
    if (_at < 0 || !record.writes) {
      return Tile(
        child: Blank(title: word('closed.other'), sign: Signs.lock),
      );
    }
    final step = _steps[_at];
    final (answers, told) = (_answers, toldIn(context, step, record.office));
    final began = mapOf(step['began_with']);
    final isLast = _at == _steps.length - 1;
    final isAsItBegan = const ['as_it_began', 'as_usual'].contains(step['state']) && _typed == null;
    final folded = foldedOf(context, _key, record.office, answers);
    final asks = asksOf(
      context,
      _key,
      record.office,
      answers: answers,
      terms: termsOf(record),
      change: _say,
      openDepartment: (key) async {
        final id = await widget.studio.openDepartment(key);
        if (context.mounted) await SectionedPage.refresh(context);

        return id;
      },
    );
    Widget fields(bool Function(FormAsk ask) are) => StepFields(
      key: ValueKey('$_key $_round'),
      asks: asks.where(are).toList(),
      answers: answers,
      errors: _errors,
      onChanged: _say,
    );

    return AsksBeforeLeaving(
      changed: _typed != null,
      child: SaysItsActs(
        widget.foot,
        acts: [PageAct.taking(word(isLast ? 'saveLast' : 'save'), _save)],
        child: Column(
          key: _top,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            LedPair(
              above: (grip) => AskHead(
                studioSay(strings, 'asks.$_key.ask'),
                at: _at,
                of: _steps.length,
                stands: [for (final (at, one) in _steps.indexed) _standsOf(one, isHere: at == _at)],
                where: [
                  word('of', {'n': _at + 1, 'all': _steps.length}),
                  if (isAsItBegan) word(step['state'] == 'as_usual' ? 'asUsual' : 'asItBegan'),
                ].join('. '),
                grip: grip,
                made: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.five,
                  children: [
                    AnswerDrawn(_key, answers, office: record.office),
                    InFoot(
                      grip,
                      child: Quiet(
                        isLast
                            ? strings('workforce.phone.studio.last')
                            : strings('workforce.phone.studio.then', {
                                'step': ownWords(strings, _steps[_at + 1]),
                              }),
                      ),
                    ),
                  ],
                ),
              ),
              below: (grip) => Tile(
                grip: grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [
                    BesideGrip(grip, child: Quiet(studioSay(strings, 'asks.$_key.why'))),
                    if (rowsOf(step['missing']) case final missing when missing.isNotEmpty)
                      InHue(
                        (hues) => hues.amber,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: Space.two,
                          children: [for (final one in missing) Point(saysOf(strings, one) ?? '')],
                        ),
                      ),
                    fields((ask) => !(folded?.asks.contains(ask.name) ?? false)),
                    // What stops nobody, and is better known before somebody else reads it.
                    for (final one in rowsOf(step['thoughts'])) Quiet(saysOf(strings, one) ?? ''),
                    if (began.isNotEmpty && !isAsItBegan)
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: WordLink(word('reset'), onPressed: _reset),
                      ),
                  ],
                ),
              ),
            ),
            if (folded != null)
              RowPanel(
                children: [
                  FoldRow(
                    key: ValueKey('folded $_key'),
                    name: folded.name,
                    about: folded.about,
                    within: (context) => fields((ask) => folded.asks.contains(ask.name)),
                  ),
                ],
              ),
            // Close over the act that would take its place.
            if (_isTheirs)
              Tile(
                key: _theirs,
                block: (hues) => hues.amber,
                title: word('theirs'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    if (told.isEmpty) Text(word('nothingSaid')),
                    for (final line in told) ProseText(line),
                    ProseText(word('mineOver')),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// The step at hand counts as answered from the first letter that is typed in it.
  AskStands _standsOf(Json step, {required bool isHere}) => switch (step['state']) {
    _ when isHere && _typed != null => AskStands.said,
    'missing' => AskStands.missing,
    'as_it_began' || 'as_usual' => AskStands.usual,
    _ => AskStands.said,
  };
}
