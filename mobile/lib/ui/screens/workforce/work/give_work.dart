/// Giving work to an employee, a colleague or nobody yet, on one page: the sentence that says what is to be done, whose
/// it is, what that kind of work needs before it begins, and by when. Any page opens it with somebody chosen already.
/// The same work asked for twice is one, and is said to be there.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show chooseOne, pickAsk, severalAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' as form show Choice;
import '../../strategy/parts/said.dart' show SaidLines;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart' show QuietLine, noteAsk, whoChoices;
import '../parts/foot.dart';
import '../parts/ways_out.dart';
import '../studio/studio_parts.dart' show StepFields;
import '../workforce_page.dart';
import 'give_parts.dart';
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
  await openPage<void>(page, GiveWorkScreen(auth: auth, filters: filters, to: to, about: about));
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
    title: workSay(
      Strings.of(context),
      widget.task != null
          ? 'give.titleTask'
          : widget.about.containsKey('parent')
          ? 'acts.add_part'
          : 'give.title',
    ),
    auth: widget.auth,
    filters: widget.filters,
    isAForm: true,
    hasSides: true,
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
  final _purpose = TextEditingController();
  final _writes = FocusNode();
  final _needs = GlobalKey();
  final _answers = <String, dynamic>{'priority': 'normal', 'risk': 'routine'};
  Map<String, String> _errors = const {};
  List<Json> _methods = const [];
  bool _isTyped = false;

  late String? _who = _refused == null && _named(widget.to) != null ? widget.to : null;

  /// Somebody was chosen, or it was left open on purpose. One who cannot have work now is not taken over in silence.
  late bool _isSettled = _who != null;

  /// Whom the page was opened with, where they cannot have work now.
  late final Json? _refused = switch (_named(widget.to)) {
    final one? when one['held'] != null => one,
    _ => null,
  };

  Json? _named(String? who) => widget.told.people.where((one) => one['id'] == who).firstOrNull;
  Json? get _chosen => _named(_who);
  bool get _isPerson => _who?.startsWith('u') ?? false;
  Json? get _method {
    final chosen = (_answers['method'] as form.Choice?)?.$1 ?? '';

    return _isPerson ? null : _methods.where((one) => one['key'] == chosen).firstOrNull;
  }

  @override
  void dispose() {
    _purpose.dispose();
    _writes.dispose();
    super.dispose();
  }

  void _say(String name, Object? answer) => setState(() {
    _answers[name] = answer;
    _errors = {..._errors}..remove(name);
    _isTyped = true;
  });

  void _settle(String? who) => setState(() {
    if (who != _who) {
      _answers.remove('method');
      _methods = const [];
    }
    if (who != null) _answers.remove('department');
    _who = who;
    _isSettled = true;
  });

  Future<void> _choose() async {
    final chosen = await chooseWhom(
      context,
      widget.told.people,
      chosen: _isSettled ? _who ?? '' : null,
    );
    if (chosen != null && mounted) _settle(chosen.isEmpty ? null : chosen);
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
          for (final one in widget.companies) ('${one['id']}', _called(strings, one), null),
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

  static String _called(Strings strings, Json one) =>
      isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');

  // ─── What is sent ───

  Json _order(Strings strings) {
    final said = <String, dynamic>{
      for (final MapEntry(:key, :value) in _answers.entries)
        if (!isBlank(value))
          key: switch (value) {
            final form.Choice chosen => chosen.$1,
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
      for (final one in (_answers['companies'] as List<form.Choice>? ?? const []))
        int.parse(one.$1),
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

  Future<void> _send(Strings strings) async {
    final asks = fieldAsks(strings, rowsOf(_method?['fields']));
    final needed = neededOf(strings, asks, _answers);
    final says = isBlank(_answers['purpose']);
    setState(
      () => _errors = {...needed, if (says) 'purpose': workSay(strings, 'give.whatMissing')},
    );
    if (says) return _writes.requestFocus();
    if (needed.isNotEmpty) {
      await WidgetsBinding.instance.endOfFrame;
      if (_needs.currentContext case final at? when at.mounted) {
        await Scrollable.ensureVisible(at, alignment: 0.1);
      }

      return;
    }

    final answer = await widget.work.give(_order(strings));
    if (!mounted) return;
    final stoodThere = mapOf(answer['meta'])['stood_there'] == true;
    toast(context, workSay(strings, 'give.${stoodThere ? 'stoodThere' : 'given'}'));
    widget.onGiven(mapOf(answer['data']));
  }

  // ─── How it looks ───

  /// Whose it becomes and by when, over the button that gives it.
  String _follows(BuildContext context, Strings strings) {
    final chosen = _chosen;
    if (chosen == null) return workSay(strings, 'give.nobodyYet');
    final due = _answers['due_on'] as String?;
    final priority = _answers['priority'];

    return [
      workPhone(strings, 'give.${due == null ? 'goesTo' : 'goesToBy'}', {
        'name': isolated(inLanguage(strings, chosen['name'], chosen['name_ar']) ?? ''),
        'day': isolated(Formats(strings.locale.languageCode).dayInList(due)),
      }),
      if (priority != 'normal')
        '${amidLine(workSay(strings, 'give.priority'))}: ${amidLine(workSay(strings, 'priority.$priority'))}',
    ].join(strings.isArabic ? '، ' : ', ');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final needs = _needsOf(context, strings);
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    // Beside the other pieces it has the height of them.
    Widget lead([Cuts? grip]) => _sentence(strings, grip, lines: isWide ? 8 : 3);
    Widget whom([Cuts? grip]) => WhomPiece(
      widget.told.people,
      chosen: _chosen,
      refused: _refused,
      isSettled: _isSettled,
      onSettle: _settle,
      onChoose: _choose,
      grip: grip,
    );

    final more = Tile(
      padding: const EdgeInsets.symmetric(vertical: Space.one),
      child: Folded(
        title: workSay(strings, 'give.more'),
        subtitle: QuietLine(workSay(strings, 'give.moreSays')),
        children: [_fields(_more(strings))],
      ),
    );

    return AsksBeforeLeaving(
      changed: _isTyped,
      child: SaysItsActs(
        widget.foot,
        isMain: true,
        says: _isSettled ? _follows(context, strings) : null,
        acts: [
          if (_isSettled)
            PageAct.taking(workSay(strings, 'give.send'), (_) => _send(strings))
          else
            PageAct.taking(workSay(strings, 'give.whoLegend'), (_) => _choose()),
        ],
        child: Sides([
          if (!isWide && Gripping.isFor(context)) ...[
            Gripping(above: lead, below: whom),
            ?needs,
          ] else ...[
            lead(),
            ?needs,
            if (isWide) more,
            Aside(whom()),
          ],
          Aside(_when(context, strings)),
          if (!isWide) more,
        ]),
      ),
    );
  }

  Widget _fields(List<FormAsk> asks) =>
      StepFields(asks: asks, answers: _answers, errors: _errors, onChanged: _say);

  /// What is to be done, in the reader's own words, and which kind of work that is.
  Widget _sentence(Strings strings, Cuts? grip, {required int lines}) => Tile(
    rank: Rank.lead,
    title: workSay(strings, 'give.what'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final kinds = _isPerson ? null : _kinds(strings);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            SentenceField(
              label: workSay(strings, 'give.what'),
              hint: workSay(strings, 'give.whatHint'),
              words: _purpose,
              focus: _writes,
              lines: lines,
              wrong: _errors['purpose'],
              onChanged: (words) => _say('purpose', words),
            ),
            if (widget.task != null)
              Text(
                workSay(strings, 'give.task'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            if (grip != null) AboveGrip(grip, child: kinds) else ?kinds,
          ],
        );
      },
    ),
  );

  /// Which kind of work it is, out of what they can do. Without a choice the words decide.
  Widget _kinds(Strings strings) {
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'give.$key', args);

    return AsyncSection<List<Json>>(
      key: ValueKey('methods-$_who'),
      rows: 1,
      load: () => widget.work.methods(_who),
      builder: (context, methods) {
        if (_methods != methods) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) setState(() => _methods = methods);
          });
        }
        if (methods.isEmpty) return QuietLine(t('nothingFits'));
        final chosen = _method;

        return NamedPick(
          label: t('kind'),
          value: chosen == null ? t('byWords') : _called(strings, chosen),
          onTap: () async {
            final picked = await chooseOne(
              this.context,
              title: t('kind'),
              chosen: '${chosen?['key'] ?? ''}',
              choices: [
                ('', t('byWords'), t('kindHint')),
                for (final one in methods)
                  (
                    '${one['key']}',
                    one['is_ready'] == true
                        ? _called(strings, one)
                        : t('notReady', {'name': _called(strings, one)}),
                    inLanguage(strings, one['for'], one['for_ar']),
                  ),
              ],
            );
            if (picked != null && mounted) _say('method', picked.$1.isEmpty ? null : picked);
          },
        );
      },
    );
  }

  /// What the chosen kind gives and asks for. Null while the words decide.
  Widget? _needsOf(BuildContext context, Strings strings) {
    final method = _method;
    if (method == null) return null;
    final asks = fieldAsks(strings, rowsOf(method['fields']));
    final isReady = method['is_ready'] == true;

    return Tile(
      key: _needs,
      title: asks.isEmpty && isReady ? _called(strings, method) : workPhone(strings, 'give.needs'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(
            inLanguage(strings, method['for'], method['for_ar']) ?? _called(strings, method),
          ),
          if (!isReady) ...[
            SaidLines(method['why'], isInTheWay: true),
            WaysOut(method['ways'], tap: widget.opens),
          ],
          if (asks.isNotEmpty) KeyedSubtree(key: ValueKey(method['key']), child: _fields(asks)),
        ],
      ),
    );
  }

  Widget _when(BuildContext context, Strings strings) => Tile(
    title: workPhone(strings, 'give.when'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        DuePick(
          label: workSay(strings, 'give.due'),
          today: OfficeTime.of(context).there(DateTime.now()),
          day: _answers['due_on'] as String?,
          onChanged: (day) => _say('due_on', day),
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(
              workSay(strings, 'give.priority'),
              style: context.type.labelLarge?.copyWith(color: context.shades.text2),
            ),
            Segments(
              isWide: true,
              choices: [
                for (final name in const ['low', 'normal', 'high', 'urgent'])
                  (name, workSay(strings, 'priority.$name')),
              ],
              chosen: '${_answers['priority']}',
              onChoose: (name) => _say('priority', name),
            ),
          ],
        ),
        if (_isSettled && _who == null && widget.told.departments.isNotEmpty)
          _fields([
            pickAsk(
              'department',
              workSay(strings, 'give.department'),
              choices: [
                for (final one in widget.told.departments)
                  ('${one['value']}', _called(strings, one), null),
              ],
            ),
          ]),
      ],
    ),
  );
}
