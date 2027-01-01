/// Taking somebody in: whom to begin with, who it is, and where. Three questions, one at a time, each with an
/// answer already in it, and beneath them in words what this employee would do, see and cost.
///
/// Nobody is made before the last one is answered. Then there is a draft that everything else is changed in.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, FormStep;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/academy_words.dart' show Point, Quiet;
import '../memory/memory_words.dart' show anywhere;
import '../parts/amounts.dart' show levelTold;
import '../parts/foot.dart';
import '../parts/questions.dart' show AskHead;
import '../parts/who.dart';
import '../quality/advised.dart';
import '../skills/skill_drawings.dart' show BookShelf, BookStands;
import '../workforce_page.dart';
import 'begin_with.dart';
import 'step_asks.dart';
import 'studio_drawings.dart' show LevelSteps;
import 'studio_parts.dart';
import 'version_screen.dart';

/// What `?from=role:cfo` begins with, by the name the server has for it.
const _sentAs = {
  'role': 'role',
  'template': 'template_id',
  'copy': 'copy_of_deployment_id',
  'shared': 'shared_employee_id',
};

/// Of these, what is the same in every office.
const _ofEveryOffice = {'role', 'shared_employee_id', 'kind'};

/// Whom an address begins with, or null where it names nobody. `own` begins from nothing.
Json? beginsWith(String? from, {int? whose, String? kind}) {
  final [what, ...which] = (from ?? '').split(':');
  if (what == 'own') return const {};
  final (key, value) = (_sentAs[what], which.join(':'));
  final Object? told = what == 'role' ? value : int.tryParse(value);

  return key == null || told == null || told == ''
      ? null
      : {key: told, 'for_user_id': ?whose, if (kind == 'shared') 'kind': kind};
}

class NewEmployeeScreen extends StatefulWidget {
  const NewEmployeeScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.from,
    this.proposal,
    this.advice,
  });

  final AuthController auth;
  final FiltersController filters;

  /// What is begun with, where the page that led here has settled it.
  final Json? from;

  /// The proposal that led here. The server answers it once somebody was made out of it.
  final String? proposal;

  /// The advice that led here. What speaks for it stands over the questions.
  final String? advice;

  @override
  State<NewEmployeeScreen> createState() => _NewEmployeeScreenState();
}

class _NewEmployeeScreenState extends State<NewEmployeeScreen> with TakesAdvice {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.new',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      askAdvice(context, subject.desk, widget.advice);
      final advice = adviceIn(subject.desk);
      // Whom another page led here with is of the office that was left, unless every office knows them.
      final isStill =
          !subject.isAnother || (widget.from?.keys.every(_ofEveryOffice.contains) ?? true);

      return [
        if (advice != null) advice.reasons(Strings.of(context)),
        _Questions(
          StudioRepository(subject.desk),
          foot: _foot,
          tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
          from: isStill ? widget.from : null,
          proposal: subject.isAnother ? null : widget.proposal,
          onMade: (version) async {
            await advice?.done();
            if (!context.mounted) return;
            await Navigator.of(context).pushReplacement(
              MaterialPageRoute<void>(
                builder: (_) =>
                    VersionScreen(auth: widget.auth, filters: widget.filters, version: version),
              ),
            );
          },
        ),
      ];
    },
  );
}

typedef _Told = ({Json beginning, StudioWords words});

class _Questions extends StatefulWidget {
  const _Questions(
    this.studio, {
    required this.foot,
    required this.tap,
    required this.from,
    required this.proposal,
    required this.onMade,
  });

  /// The way to where something that is missing is given.
  final VoidCallback? Function(String? link) tap;

  final StudioRepository studio;
  final FootActs foot;
  final Json? from;
  final String? proposal;
  final ValueChanged<int> onMade;

  @override
  State<_Questions> createState() => _QuestionsState();
}

class _QuestionsState extends State<_Questions> {
  late Json? _from = widget.from;
  late String? _proposal = widget.proposal;
  late String _at = _first;

  /// What was answered so far, by question. It is sent at once with the last one.
  final _answers = <String, Json>{};
  var _errors = const <String, String>{};
  var _isTyped = false;
  final _top = GlobalKey();

  /// The name of a shared employee is given already.
  bool get _isShared => _from?.containsKey('shared_employee_id') ?? false;
  String get _first => _isShared ? 'where' : 'who';

  void _choose(Json? from) => setState(() {
    if (from != null && jsonEncode(from) != jsonEncode(_from)) {
      _answers.clear();
      _errors = const {};
      _isTyped = false;
      if (jsonEncode(from) != jsonEncode(widget.from)) _proposal = null;
    }
    _from = from;
    _at = _first;
  });

  void _back() => _at == _first ? setState(() => _from = null) : setState(() => _at = _first);

  void _say(String name, Object? answer) => setState(() {
    _answers[_at] = {...?_answers[_at], name: answer};
    _errors = {..._errors}..remove(name.replaceFirst(RegExp(r'_ar$'), ''));
    _errors.remove('${name.replaceFirst(RegExp(r'_ar$'), '')}_ar');
    _isTyped = true;
  });

  Json _step(_Told told, String key) =>
      rowsOf(told.beginning['steps']).firstWhere((one) => one['key'] == key);

  Json _answered(_Told told, String key) => _answers[key] ??= heldIn(_step(told, key));

  Future<void> _goOn(Strings strings, _Told told) async {
    final errors = stillNeeded(strings, 'who', _answered(told, 'who'));
    setState(() {
      _errors = errors;
      if (errors.isEmpty) _at = 'where';
    });
    await Scrollable.ensureVisible(_top.currentContext!, alignment: 0.1);
  }

  Future<void> _make(_Told told) async {
    StepSaid said(String key) => saidIn(
      key,
      _answered(told, key),
      office: StepOffice(told.words),
      held: mapOf(_step(told, key)['terms']),
    );
    final where = said('where');
    final made = await widget.studio.make({
      ...?_from,
      'proposal': ?_proposal,
      if (!_isShared) ...?said('who').words,
      'place': where.place,
      'terms': where.terms,
    });
    if (mounted) widget.onMade(idOf(mapOf(made['open_version'])['id']));
  }

  @override
  Widget build(BuildContext context) => _from == null
      ? AsksBeforeLeaving(
          changed: _isTyped,
          child: BeginWith(widget.studio, onChosen: _choose),
        )
      : PopScope<Object>(
          canPop: false,
          onPopInvokedWithResult: (didPop, _) {
            if (!didPop) _back();
          },
          child: AsyncSection<_Told>(
            key: ValueKey(jsonEncode(_from)),
            load: () async {
              final (beginning, words) = await (
                widget.studio.beginning(_from!),
                widget.studio.words(writes: true),
              ).wait;

              return (beginning: beginning, words: words);
            },
            rows: 6,
            panel: true,
            builder: _question,
          ),
        );

  Widget _question(BuildContext context, _Told told) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, key, args);
    final step = _step(told, _at);
    final answers = _answered(told, _at);
    // What the server found is about what it held. A name that was typed is judged when it is sent.
    final held = heldIn(step);
    final isSaid = _at == 'who' && ['name', 'name_ar'].any((one) => answers[one] != held[one]);
    final isUnnamed = ['name', 'name_ar'].every((one) => '${held[one] ?? ''}'.trim().isEmpty);
    final missing = [
      if (!isSaid)
        for (final one in rowsOf(_at == 'who' ? told.beginning['name'] : step['missing']))
          if (one['key'] != 'name_a_reviewer' || answers['reviewer'] == null)
            // The usual name of a role is not filled in where somebody here has it already, and is called so.
            ?one['code'] == 'name_is_taken' && isUnnamed
                ? word('new.usualTaken')
                : saysOf(strings, one),
    ];

    return SaysItsActs(
      widget.foot,
      acts: [
        PageAct.taking(
          word(_at == 'who' ? 'new.goOn' : 'new.make'),
          (_) => _at == 'who' ? _goOn(strings, told) : _make(told),
        ),
        PageAct.taking(word('new.back'), (_) async => _back()),
      ],
      child: Sides([
        AskHead(
          word('asks.$_at.ask'),
          key: _top,
          at: _at == 'who' ? 1 : 2,
          of: 3,
          where: word('new.of', {'n': _at == 'who' ? 2 : 3}),
          made: _Grows(told.beginning, who: _answered(told, 'who')),
        ),
        Aside(
          Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                ProseText(word('asks.$_at.why')),
                for (final line in missing)
                  Text(
                    line,
                    style: context.type.bodyMedium?.copyWith(color: context.hues.amber.ink),
                  ),
                StepFields(
                  key: ValueKey(_at),
                  asks: asksOf(
                    context,
                    _at,
                    StepOffice(told.words),
                    answers: answers,
                    terms: mapOf(step['terms']),
                    change: _say,
                    openDepartment: (key) async {
                      final id = await widget.studio.openDepartment(key);
                      if (context.mounted) await SectionedPage.refresh(context);

                      return id;
                    },
                  ),
                  answers: answers,
                  errors: _errors,
                  onChanged: _say,
                ),
              ],
            ),
          ),
        ),
        _BeforeItWorks(told.beginning, tap: widget.tap),
      ]),
    );
  }
}

/// The colleague as far as they were answered: the face, the name as it is typed, how far they may go by themselves
/// and a book for each skill.
class _Grows extends StatelessWidget {
  const _Grows(this.told, {required this.who});

  final Json told;

  /// What was answered to the question who it is.
  final Json who;

  static String? _typed(Strings strings, Json who, String part) {
    final words = inLanguage(strings, who[part], who['${part}_ar'])?.trim() ?? '';

    return words.isEmpty ? null : isolated(words);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'new.$key', args);
    final from = mapOf(told['begun_from']);
    final terms = {for (final step in rowsOf(told['steps'])) ...mapOf(step['terms'])};
    final skills = rowsOf(terms['skills']);
    final level = terms['level'] as int?;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        Row(
          spacing: Space.four,
          children: [
            WhoFace(
              Somebody.from({
                'being': 'ai',
                'look': who['look'],
                'name': who['name'],
                'name_ar': who['name_ar'],
              })!,
              size: 84,
              isMarked: false,
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(
                    _typed(strings, who, 'name') ?? word('noName'),
                    style: context.type.titleLarge,
                  ),
                  Text(_typed(strings, who, 'title') ?? word('noTitle')),
                  if (from['of'] != null)
                    Quiet(
                      word('from', {
                        'what': ownWords(strings, from['what']),
                        'name': isolated(ownWords(strings, from['of']) ?? ''),
                      }),
                    ),
                ],
              ),
            ),
          ],
        ),
        if (level != null || skills.isNotEmpty)
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.five,
            children: [
              if (level != null) LevelSteps(level, high: 40),
              if (skills.isNotEmpty)
                Expanded(
                  child: BookShelf([
                    for (final (at, _) in skills.indexed)
                      (stands: BookStands.held, tall: const [0.9, 0.6, 1.0, 0.75][at % 4]),
                  ], high: 40),
                ),
            ],
          ),
        if (level != null) Quiet(levelTold(strings, level)),
        if (skills.isNotEmpty)
          Quiet('${studioSay(strings, 'stand.skills')}: ${countOf(context, skills.length)}'),
      ],
    );
  }
}

/// What stands between them and their work, close over the act: what is needed here, what the draft asks for later,
/// who approves, and that nobody works before that.
class _BeforeItWorks extends StatelessWidget {
  const _BeforeItWorks(this.told, {required this.tap});

  final Json told;
  final VoidCallback? Function(String? link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, 'new.$key');
    final role = mapOf(told['role']);
    final later = [
      for (final step in rowsOf(told['steps']))
        if (!const {'who', 'where'}.contains(step['key']))
          for (final one in rowsOf(step['missing'])) ?saysOf(strings, one),
    ];
    final lacks =
        role['fits'] == false ||
        rowsOf(role['needs']).any((one) => one['there'] != true) ||
        rowsOf(mapOf(role['skills'])['not_ready']).isNotEmpty;

    return RowPanel(
      about: [
        word('notYet'),
        if (mapOrNull(told['approved_by']) case final by?) approvedByLine(strings, by),
      ].join(' '),
      children: [
        FoldRow(name: word('does'), within: (context) => SaysPart(told['says'])),
        if (role.isNotEmpty)
          FoldRow(
            name: word('needs'),
            isOpen: lacks,
            within: (context) => RoleStands(role, tap: tap),
          ),
        if (later.isNotEmpty)
          FoldRow(
            name: word('later'),
            figureText: countOf(context, later.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [for (final line in later) Point(line)],
            ),
          ),
      ],
    );
  }
}
