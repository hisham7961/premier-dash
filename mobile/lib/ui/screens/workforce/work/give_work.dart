/// Giving work to an employee, a colleague or nobody yet, a question at a time: who, what, what that kind of work
/// needs before it begins, and by when. Any page opens it with somebody chosen already. The same work asked for
/// twice is one, and is said to be there.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show pickAsk, severalAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice;
import '../../legal/searched_list.dart' show SearchField;
import '../../strategy/parts/said.dart' show SaidLines;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart' show QuietLine, noteAsk, whoChoices;
import '../parts/foot.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../studio/studio_parts.dart' show StepFields;
import '../workforce_page.dart';
import 'order_screen.dart';
import 'work_words.dart';

/// Opens the questions over [page], and reads that again once they are put away. Work of its own is opened when it
/// was given; a part of something leads back to it.
Future<void> giveWork(
  BuildContext page, {
  required AuthController auth,
  required FiltersController filters,
  String? to,
  Json about = const {},
}) async {
  await Navigator.of(page).push(
    MaterialPageRoute<void>(
      builder: (_) => GiveWorkScreen(auth: auth, filters: filters, to: to, about: about),
    ),
  );
  if (page.mounted) await SectionedPage.refresh(page);
}

class GiveWorkScreen extends StatefulWidget {
  const GiveWorkScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.to,
    this.task,
    this.about = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// Who does it, `d12` or `u7`, where that is settled. It can be changed.
  final String? to;

  /// Work of another center that is given here. It stays the same task there.
  final int? task;

  /// What else goes with it: `{parent: 4}` for a part of other work.
  final Json about;

  @override
  State<GiveWorkScreen> createState() => _GiveWorkScreenState();
}

class _GiveWorkScreenState extends State<GiveWorkScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  void _given(BuildContext context, Json order) {
    final id = order['id'];
    if (widget.about.isNotEmpty || id is! int || !widget.auth.opensPage('workforce.work.item')) {
      Navigator.of(context).pop();

      return;
    }
    Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(
        builder: (_) => OrderScreen(id, auth: widget.auth, filters: widget.filters),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    // Of its own address, for a list is narrowed and a question is not.
    page: 'workforce.work.item',
    title: workSay(Strings.of(context), 'give.title'),
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final work = OrdersRepository(office.desk);

      return [
        AsyncSection<_Told>(
          rows: 6,
          panel: true,
          load: () async {
            final (people, departments) = await (work.whom(), work.departments()).wait;

            return (people: people, departments: departments);
          },
          builder: (context, told) => _Questions(
            told,
            work: work,
            foot: _foot,
            to: widget.to,
            task: widget.task,
            about: widget.about,
            companies: office.isGroup ? rowsOf(office.office['companies']) : const [],
            onGiven: (order) => _given(context, order),
            opens: (to) => anywhere(context, to, auth: widget.auth, filters: widget.filters),
          ),
        ),
      ];
    },
  );
}

typedef _Told = ({List<Json> people, List<Json> departments});

class _Questions extends StatefulWidget {
  const _Questions(
    this.told, {
    required this.work,
    required this.foot,
    required this.to,
    required this.task,
    required this.about,
    required this.companies,
    required this.onGiven,
    required this.opens,
  });

  final _Told told;
  final OrdersRepository work;
  final FootActs foot;
  final String? to;
  final int? task;
  final Json about;
  final List<Json> companies;
  final ValueChanged<Json> onGiven;

  /// Where a link leads for this reader, or null.
  final VoidCallback? Function(String? link) opens;

  @override
  State<_Questions> createState() => _QuestionsState();
}

class _QuestionsState extends State<_Questions> {
  /// One press sent twice, or once more after the connection broke, is one piece of work.
  final _key =
      'phone-${DateTime.now().microsecondsSinceEpoch.toRadixString(36)}-${Random().nextInt(1 << 32).toRadixString(36)}';
  final _top = GlobalKey();
  final _answers = <String, dynamic>{'priority': 'normal', 'risk': 'routine'};
  Map<String, String> _errors = const {};
  List<Json> _methods = const [];
  String _sought = '';
  bool _isTyped = false;

  late String? _who = widget.to;

  /// One who is not there, or cannot have work now, is not taken over in silence.
  late String _at = _chosen == null || _chosen!['held'] != null ? 'who' : 'what';

  Json? get _chosen => widget.told.people.where((one) => one['id'] == _who).firstOrNull;
  bool get _isPerson => _who?.startsWith('u') ?? false;
  Json? get _method {
    final chosen = (_answers['method'] as Choice?)?.$1 ?? '';

    return _isPerson ? null : _methods.where((one) => one['key'] == chosen).firstOrNull;
  }

  List<String> get _steps => [
    'who',
    'what',
    if (_method case final method?
        when rowsOf(method['fields']).isNotEmpty || method['is_ready'] != true)
      'needs',
    'when',
  ];

  void _say(String name, Object? answer) => setState(() {
    _answers[name] = answer;
    _errors = {..._errors}..remove(name);
    _isTyped = true;
  });

  Future<void> _goTo(String step) async {
    setState(() => _at = step);
    await WidgetsBinding.instance.endOfFrame;
    if (_top.currentContext case final top? when top.mounted) {
      await Scrollable.ensureVisible(top, alignment: 0.1);
    }
  }

  void _settle(String? who) {
    if (who != _who) {
      _answers.remove('method');
      _methods = const [];
    }
    _who = who;
    _goTo('what').ignore();
  }

  void _back() => _goTo(_steps[(_steps.indexOf(_at) - 1).clamp(0, _steps.length - 1)]).ignore();

  // ─── What is asked ───

  List<FormAsk> _asks(Strings strings, String step) {
    String t(String key) => workSay(strings, 'give.$key');
    List<(String, String, String?)> among(String of, List<String> names) => [
      for (final name in names) (name, workSay(strings, '$of.$name'), null),
    ];

    return switch (step) {
      'what' => [
        FormAsk.words('purpose', t('what'), hint: t('whatHint'), required: true, lines: 5),
      ],
      'needs' => fieldAsks(strings, rowsOf(_method?['fields'])),
      'when' => [
        FormAsk.day('due_on', t('due')),
        FormAsk.choice(
          'priority',
          t('priority'),
          among('priority', const ['low', 'normal', 'high', 'urgent']),
          required: true,
        ),
        if (_who == null && widget.told.departments.isNotEmpty)
          pickAsk(
            'department',
            t('department'),
            choices: [
              for (final one in widget.told.departments)
                ('${one['value']}', _named(strings, one), null),
            ],
          ),
      ],
      _ => const [],
    };
  }

  /// What can be said as well, and is right for most work without.
  List<FormAsk> _more(Strings strings) {
    String t(String key) => workSay(strings, 'give.$key');
    final colleagues = [
      for (final one in widget.told.people)
        if (one['being'] == 'human') one,
    ];

    return [
      if (widget.task == null) FormAsk.words('title', t('name'), hint: t('nameHint')),
      FormAsk.words('result', t('result'), hint: t('resultHint'), lines: 2),
      FormAsk.day('period_from', t('from')),
      FormAsk.day('period_to', t('to')),
      if (widget.companies.length > 1)
        severalAsk('companies', t('companies'), [
          for (final one in widget.companies) ('${one['id']}', _named(strings, one), null),
        ]),
      pickAsk(
        'responsible',
        t('responsible'),
        hint: t('responsibleHint'),
        choices: whoChoices(strings, colleagues),
      ),
      pickAsk(
        'reviewer',
        t('reviewer'),
        choices: whoChoices(
          strings,
          colleagues.where((one) => one['may_review'] == true && one['id'] != _who),
        ),
      ),
      FormAsk.choice('risk', t('risk'), [
        for (final name in const ['routine', 'moderate', 'sensitive'])
          (name, workSay(strings, 'risk.$name'), null),
      ], required: true),
      noteAsk('detail', t('detail'), required: false),
    ];
  }

  static String _named(Strings strings, Json one) =>
      isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');

  // ─── What is sent ───

  Json _order(Strings strings) {
    final said = <String, dynamic>{
      for (final MapEntry(:key, :value) in _answers.entries)
        if (!isBlank(value))
          key: switch (value) {
            final Choice chosen => chosen.$1,
            final String words => words.trim(),
            _ => value,
          },
    };
    final method = _method;
    final needs = method == null
        ? const <String, dynamic>{}
        : fieldAnswers(rowsOf(method['fields']), said);
    final period = {'from': ?said['period_from'], 'to': ?said['period_to']};
    final companies = [
      for (final one in (_answers['companies'] as List<Choice>? ?? const [])) int.parse(one.$1),
    ];
    final input = <String, dynamic>{
      if (method != null) 'method': method['key'],
      if (needs.isNotEmpty) 'skill': needs,
      if (period.isNotEmpty) 'period': period,
      if (companies.isNotEmpty && companies.length < widget.companies.length)
        'companies': companies,
    };
    final purpose = said['purpose'] as String;

    return {
      ...widget.about,
      if (widget.task case final task?)
        'task': task
      else
        'title': said['title'] ?? titleFrom(purpose),
      'purpose': purpose,
      'to': ?_who,
      if (_who == null && said['department'] != null)
        'department': int.parse('${said['department']}'),
      if (said['responsible'] case final String who) 'responsible': int.parse(who.substring(1)),
      for (final name in const ['detail', 'due_on', 'priority', 'risk', 'reviewer'])
        name: ?said[name],
      if (input.isNotEmpty) 'input': input,
      'expects': {'result': said['result'] ?? workSay(strings, 'give.resultMeant')},
      'key': _key,
    };
  }

  Future<void> _next(Strings strings) async {
    final asks = _asks(strings, _at);
    final errors = {
      ...neededOf(strings, asks, _answers),
      if (_at == 'what' && isBlank(_answers['purpose']))
        'purpose': workSay(strings, 'give.whatMissing'),
    };
    setState(() => _errors = errors);
    if (errors.isNotEmpty) return;
    if (_at != 'when') return _goTo(_steps[_steps.indexOf(_at) + 1]);

    final answer = await widget.work.give(_order(strings));
    if (!mounted) return;
    final stoodThere = mapOf(answer['meta'])['stood_there'] == true;
    sayDone(context, workSay(strings, 'give.${stoodThere ? 'stoodThere' : 'given'}'));
    widget.onGiven(mapOf(answer['data']));
  }

  // ─── How it looks ───

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final steps = _steps;
    final at = steps.indexOf(_at).clamp(0, steps.length - 1);

    return AsksBeforeLeaving(
      changed: _isTyped,
      child: SaysItsActs(
        widget.foot,
        acts: [
          if (_at != 'who') ...[
            PageAct.taking(
              workSay(strings, 'give.${_at == 'when' ? 'send' : 'next'}'),
              (_) => _next(strings),
            ),
            PageAct.taking(workPhone(strings, 'give.back'), (_) async => _back()),
          ],
        ],
        child: Column(
          key: _top,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            QuietLine(workPhone(strings, 'give.step', {'n': at + 1, 'of': steps.length})),
            if (_at == 'who') _whoCard(strings) else _asked(context, strings),
          ],
        ),
      ),
    );
  }

  Widget _whoCard(Strings strings) {
    String t(String key) => workSay(strings, 'give.$key');
    final sought = _sought.trim().toLowerCase();
    final found = [
      for (final one in widget.told.people)
        if (sought.isEmpty ||
            [
              one['name'],
              one['name_ar'],
              one['title'],
              one['title_ar'],
            ].any((words) => '${words ?? ''}'.toLowerCase().contains(sought)))
          one,
    ];

    return RowsCard(
      title: t('whoLegend'),
      most: 12,
      head: [
        if (widget.told.people.length > 8)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: SearchField(
              label: workPhone(strings, 'give.find'),
              hint: strings('app.search'),
              value: _sought,
              onChanged: (words) => setState(() => _sought = words),
            ),
          ),
      ],
      rows: [
        for (final one in found)
          _Whom(one, isChosen: one['id'] == _who, onTap: () => _settle('${one['id']}')),
      ],
      foot: [FootButton(t('later'), () => _settle(null))],
    );
  }

  Widget _asked(BuildContext context, Strings strings) {
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'give.$key', args);
    final method = _method;
    final chosen = _chosen;
    final asks = _asks(strings, _at);
    Widget fields(List<FormAsk> asks, String at) => StepFields(
      key: ValueKey(at),
      asks: asks,
      answers: _answers,
      errors: _errors,
      onChanged: _say,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        SectionCard(
          title: switch (_at) {
            'what' => t('what'),
            'needs' => workPhone(strings, 'give.needs'),
            _ => workPhone(strings, 'give.when'),
          },
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              if (_at == 'what') ...[
                if (chosen != null) WhoLine(chosen, size: 36) else QuietLine(t('nobodyYet')),
                if (widget.task != null) QuietLine(t('task')),
              ],
              if (_at == 'needs' && method != null) ...[
                ProseText(_kindSays(strings, method)),
                if (method['is_ready'] != true) ...[
                  SaidLines(method['why'], isInTheWay: true),
                  WaysOut(method['ways'], tap: widget.opens),
                ],
              ],
              fields(asks, _at),
              if (_at == 'what' && !_isPerson) _kinds(strings),
            ],
          ),
        ),
        if (_at == 'when') ...[
          Card(
            clipBehavior: Clip.antiAlias,
            child: Folded(
              title: t('more'),
              subtitle: QuietLine(t('moreSays')),
              children: [fields(_more(strings), 'more')],
            ),
          ),
          SectionCard(
            title: workPhone(strings, 'give.sum'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: [
                if (chosen != null) WhoLine(chosen, size: 32) else QuietLine(t('nobodyYet')),
                ProseText(isolated('${_answers['purpose'] ?? ''}'.trim())),
                if (method != null) FactRow(t('kind'), value: _named(strings, method)),
              ],
            ),
          ),
        ],
      ],
    );
  }

  static String _kindSays(Strings strings, Json method) =>
      inLanguage(strings, method['for'], method['for_ar']) ?? _named(strings, method);

  /// Which kind of work it is, out of what they can do. Without a choice the words decide.
  Widget _kinds(Strings strings) {
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'give.$key', args);

    return AsyncSection<List<Json>>(
      key: ValueKey('methods-$_who'),
      title: t('kind'),
      load: () => widget.work.methods(_who),
      builder: (context, methods) {
        if (_methods != methods) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) setState(() => _methods = methods);
          });
        }
        if (methods.isEmpty) return QuietLine(t('nothingFits'));
        final byWords = ('', t('byWords'), null as String?);

        return StepFields(
          asks: [
            pickAsk(
              'method',
              t('kind'),
              hint: t('kindHint'),
              otherwise: byWords,
              choices: [
                for (final one in methods)
                  (
                    '${one['key']}',
                    one['is_ready'] == true
                        ? _named(strings, one)
                        : t('notReady', {'name': _named(strings, one)}),
                    inLanguage(strings, one['for'], one['for_ar']),
                  ),
              ],
            ),
          ],
          answers: _answers,
          onChanged: _say,
        );
      },
    );
  }
}

/// Somebody who could do it. Whoever cannot have work now stands among them with the reason.
class _Whom extends StatelessWidget {
  const _Whom(this.who, {required this.isChosen, required this.onTap});

  final Json who;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final held = mapOrNull(who['held']);
    final line = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      child: Row(
        spacing: 8,
        children: [
          Expanded(
            child: WhoLine(
              who,
              size: 40,
              beneath: held == null
                  ? null
                  : QuietLine(inLanguage(strings, held['text'], held['text_ar']) ?? ''),
            ),
          ),
          if (isChosen) const Icon(Signs.check, size: 20),
        ],
      ),
    );

    return held != null
        ? Opacity(opacity: 0.7, child: line)
        : Semantics(
            button: true,
            selected: isChosen,
            child: InkWell(onTap: onTap, child: line),
          );
  }
}
