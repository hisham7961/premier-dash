/// Setting a schedule or moving one: the sentence it becomes stands over the questions, and its words lead to them. One
/// question is open at a time, its next times are shown before anything is kept, and what stands here already is said at once.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show pickAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice;
import '../academy/led_list.dart' show LedPair;
import '../memory/memory_words.dart' show anywhere;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../studio/studio_parts.dart' show StepFields;
import '../work/work_words.dart' show neededOf, workPhone, workSay;
import '../workforce_page.dart';
import 'ops_parts.dart';
import 'ops_words.dart';
import 'schedule_acts.dart' show hourAsk;
import 'sentence_to_set.dart';

/// Opens the questions over [page] and reads that again once they are put away: for a new one, for a [fit] that is
/// taken over, or for a [schedule] that stands.
Future<void> setSchedule(
  BuildContext page, {
  required AuthController auth,
  required FiltersController filters,
  Json? fit,
  Json? schedule,
}) async {
  await openPage<void>(
    page,
    SetScheduleScreen(auth: auth, filters: filters, fit: fit, schedule: schedule),
  );
  if (page.mounted) await SectionedPage.refresh(page);
}

class SetScheduleScreen extends StatefulWidget {
  const SetScheduleScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.fit,
    this.schedule,
  });

  final AuthController auth;
  final FiltersController filters;

  /// A rhythm the office was offered: who and what are settled in it.
  final Json? fit;

  /// One that stands and is changed, as it was read last.
  final Json? schedule;

  @override
  State<SetScheduleScreen> createState() => _SetScheduleScreenState();
}

class _SetScheduleScreenState extends State<SetScheduleScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return WorkforcePage(
      // Of the page of one, for a list is narrowed and a question is not.
      page: 'workforce.schedules.item',
      title: switch (widget.schedule ?? widget.fit) {
        null => opsSay(strings, 'form.addTitle'),
        final one => opsSay(
          strings,
          widget.schedule == null ? 'fits.takeTitle' : 'form.changeTitle',
          {'name': scheduleCalled(strings, one)},
        ),
      },
      auth: widget.auth,
      filters: widget.filters,
      hasSides: true,
      foot: FootBar(_foot),
      regions: (context, office) {
        final ops = opsOf(office, widget.filters);

        return [
          AsyncSection<_Told>(
            rows: 6,
            panel: true,
            load: () async {
              final isNew = widget.schedule == null && widget.fit == null;
              final (all, people) = await (
                ops.everySchedule(),
                isNew ? ops.whom() : Future.value(const <String, Object?>{}),
              ).wait;

              return (
                clock: mapOf(all['meta'])['clock'],
                stands: rowsOf(all['data']),
                staff: rowsOf(people['data']),
                mayGive: !isNew || listOf(mapOf(people['meta'])['may']).contains('give'),
              );
            },
            builder: (context, told) => _Questions(
              told,
              ops: ops,
              foot: _foot,
              fit: widget.fit,
              schedule: widget.schedule,
              openOne: (id) => anywhere(
                context,
                '/workforce/schedules/$id?office=${office.desk.office}',
                auth: widget.auth,
                filters: widget.filters,
              ),
            ),
          ),
        ];
      },
    );
  }
}

/// By which clock the office lives, what comes again there already, and who can be given a schedule.
typedef _Told = ({Object? clock, List<Json> stands, List<Json> staff, bool mayGive});

class _Questions extends StatefulWidget {
  const _Questions(
    this.told, {
    required this.ops,
    required this.foot,
    required this.fit,
    required this.schedule,
    required this.openOne,
  });

  final _Told told;
  final OpsRepository ops;
  final FootActs foot;
  final Json? fit;
  final Json? schedule;
  final VoidCallback? Function(int id) openOne;

  @override
  State<_Questions> createState() => _QuestionsState();
}

class _QuestionsState extends State<_Questions> {
  final _top = GlobalKey();

  /// The one that is changed, as it stands now. Read again where somebody was quicker.
  late Json? _now = widget.schedule;
  late final Json _answers = {
    'does': 'work',
    'every': 'day',
    'at': '08:00',
    'priority': 'normal',
    ..._boxes(widget.schedule ?? widget.fit ?? const {}),
  };

  /// What the reader gave an answer to. Of one that is changed nothing else is sent.
  final _typed = <String>{};
  Map<String, String> _errors = const {};
  List<Json> _methods = const [];
  bool _wasChanged = false;

  /// What fits is looked over at once, and one that stands is mostly moved.
  late String _at = widget.fit != null
      ? 'look'
      : widget.schedule != null
      ? 'when'
      : 'what';

  bool get _isNew => widget.fit == null && _now == null;
  bool get _isWork => _answers['does'] != 'day_end';

  /// The Chief of Staff takes a request that several work on. Everybody else does one piece of work.
  bool get _mayPlan => _isNew && _isWork && _who?['plans'] == true;
  bool get _isProject =>
      _now != null ? _now!['does'] == 'project' : _mayPlan && _answers['comes_to'] == 'project';
  bool get _isOurs => _now?['of_the_terms'] != true && widget.fit == null;

  List<String> get _steps => [
    if (_isNew) ...[
      'what',
      if (_isWork) ...['who', 'kind'],
    ],
    'when',
    // What the terms say is changed there, and a summary is always the same.
    if (_now != null && _isOurs && _isWork) 'kind',
    'look',
  ];

  /// A schedule as the questions hold it.
  static Json _boxes(Json one) {
    if (one.isEmpty) return const {};
    final isWeek = one['every'] == 'week';
    final method = one['method'];

    return {
      'does': one['does'] ?? 'work',
      'every': one['every'],
      'at': one['at'],
      if (one['on_day'] != null) (isWeek ? 'on_week' : 'on_month'): '${one['on_day']}',
      if (one['priority'] != null) 'priority': one['priority'],
      if (one['from_on'] != null) 'from_on': one['from_on'],
      if (one['question'] != null) 'question': one['question'],
      if (mapOrNull(method)?['key'] case final String key) 'method': (key, '', null),
    };
  }

  void _say(String name, Object? answer) => setState(() {
    _answers[name] = answer;
    _errors = {..._errors}..remove(name);
    _typed.add(name);
    // Each employee can do other kinds of work.
    if (name == 'who') {
      _answers
        ..remove('method')
        ..remove('comes_to');
      _methods = const [];
    }
    // A summary comes each day or each working day.
    if (!_isWork && !const {'day', 'workday'}.contains(_answers['every'])) {
      _answers['every'] = 'day';
    }
  });

  Future<void> _goTo(String step) async {
    setState(() => _at = step);
    await WidgetsBinding.instance.endOfFrame;
    if (_top.currentContext case final top? when top.mounted) {
      // The sentence is seen again with each question under it.
      final page = Scrollable.of(top).position;
      if (MediaQuery.disableAnimationsOf(top)) {
        page.jumpTo(page.minScrollExtent);
      } else if (page.pixels > page.minScrollExtent) {
        await page.animateTo(page.minScrollExtent, duration: Time.quick, curve: spring);
      }
    }
  }

  // ─── What was said ───

  String? _chosen(String name) => switch (_answers[name]) {
    final Choice one when one.$1.isNotEmpty => one.$1,
    _ => null,
  };

  String? _words(String name) => switch ('${_answers[name] ?? ''}'.trim()) {
    '' => null,
    final words => words,
  };

  int? get _onDay => switch (_answers['every']) {
    'week' => int.tryParse('${_answers['on_week']}'),
    'month' || 'quarter' => int.tryParse('${_answers['on_month']}'),
    _ => null,
  };

  bool get _hasTimes =>
      _words('at') != null &&
      (const {'day', 'workday'}.contains(_answers['every']) ||
          (_onDay != null && _onDay! >= 1 && _onDay! <= 28));

  Json get _rhythm => {
    'every': _answers['every'],
    'at': _words('at'),
    'on_day': _onDay,
    'from_on': _answers['from_on'],
    'priority': _isWork ? _answers['priority'] : null,
    'schedule': _now?['id'],
  };

  Json? get _who => switch (_now ?? widget.fit) {
    final known? => mapOrNull(known['who']),
    null => widget.told.staff.where((one) => one['id'] == _answers['who']).firstOrNull,
  };

  Json? get _method => _methods.where((one) => one['key'] == _chosen('method')).firstOrNull;

  /// What it is called: the name it was given, its kind of work, or its own words.
  Object? get _called {
    final name = _words('name');
    if (name != null) return {'en': name, 'ar': name};
    final known = _now ?? widget.fit;
    final isAsBefore = !_typed.contains('method') && !_typed.contains('question');
    if (known != null && isAsBefore) return known['work'] ?? known['names'];
    if (_method case final method? when !_isProject) {
      return {'en': method['name'], 'ar': method['name_ar']};
    }
    final question = _words('question');

    return question == null ? null : {'en': question, 'ar': question};
  }

  /// It as it would stand, to be said as a sentence.
  Json get _asked => {
    ..._rhythm,
    'does': _isProject ? 'project' : _answers['does'],
    'clock': widget.told.clock,
    'who': _who,
    'for': _now?['for'],
    'work': _called,
  };

  /// The same with a question where a word was not said yet.
  Json _soFar(Strings strings) => {
    ..._asked,
    if (_who == null && _isNew) 'who': {'name': opsPhone(strings, 'ask.blankWho')},
    if (_called == null)
      'work': {
        for (final language in const ['en', 'ar']) language: opsPhone(strings, 'ask.blankWork'),
      },
  };

  /// One of the same that stands here: the same work of the same employee, or a summary.
  Json? get _standsAlready {
    if (_now != null) return null;
    final method = _isProject
        ? null
        : widget.fit == null
        ? _chosen('method')
        : widget.fit!['method'];
    final who = _who?['id'];

    return widget.told.stands
        .where(
          (one) => _isWork
              ? method != null &&
                    mapOf(one['who'])['id'] == who &&
                    mapOf(one['method'])['key'] == method
              : one['does'] == 'day_end',
        )
        .firstOrNull;
  }

  // ─── What is asked ───

  List<FormAsk> _asks(Strings strings, String step) {
    String t(String key) => opsSay(strings, 'form.$key');

    return switch (step) {
      'what' => [
        FormAsk.choice('does', t('does'), [
          ('work', t('doing.work'), opsPhone(strings, 'ask.workSays')),
          ('day_end', t('doing.day_end'), opsPhone(strings, 'ask.dayEndSays')),
        ], required: true),
      ],
      'kind' => [
        if (_mayPlan)
          FormAsk.choice('comes_to', t('comesTo'), hint: t('comesToHint'), [
            for (final to in const ['work', 'project']) (to, t('comesToA.$to'), null),
          ]),
        _isProject
            ? FormAsk.words(
                'question',
                t('request'),
                hint: t('requestHint'),
                lines: 3,
                required: true,
              )
            : FormAsk.words('question', t('question'), hint: t('questionHint'), lines: 3),
      ],
      'when' => [
        if (_isOurs)
          FormAsk.choice('every', t('every'), [
            for (final every in [
              'day',
              'workday',
              if (_isWork) ...['week', 'month', 'quarter'],
            ])
              (every, t('rhythm.$every'), null),
          ], required: true),
        if (_answers['every'] == 'week')
          FormAsk.choice('on_week', t('onWeek'), [
            for (var day = 1; day <= 7; day++) ('$day', opsSay(strings, 'every.names.$day'), null),
          ], required: true),
        if (const {'month', 'quarter'}.contains(_answers['every']))
          FormAsk.words(
            'on_month',
            t('onMonth'),
            hint: t('onMonthHint'),
            required: true,
            number: true,
          ),
        hourAsk('at', t('at'), hint: t('atHint'), required: true),
      ],
      _ => const [],
    };
  }

  List<FormAsk> _further(Strings strings) {
    String t(String key) => opsSay(strings, 'form.$key');

    return [
      if (_isOurs && _isWork) ...[
        FormAsk.words('name', t('name'), hint: _now == null ? t('nameHint') : null),
        FormAsk.choice('priority', t('priority'), [
          for (final priority in const ['low', 'normal', 'high', 'urgent'])
            (priority, workSay(strings, 'priority.$priority'), null),
        ], required: true),
      ],
      FormAsk.day('from_on', t('from')),
    ];
  }

  // ─── What is sent ───

  Json _new() => {
    'does': _isProject ? 'project' : _answers['does'],
    'every': _answers['every'],
    'at': _words('at'),
    'on_day': ?_onDay,
    'from_on': ?_answers['from_on'],
    if (_isWork)
      if (widget.fit case final fit?) ...{
        'deployment': fit['deployment'],
        'method': fit['method'],
      } else ...{
        'deployment': int.parse('${_answers['who']}'.substring(1)),
        if (!_isProject) 'method': ?_chosen('method'),
        'question': ?_words('question'),
        'name': ?_words('name'),
        'priority': _answers['priority'],
      },
  };

  /// Only what the reader made another of: who says what is done has it done for themselves from then on, and moving
  /// its hour says no such thing.
  Json _changed() {
    final now = _now!;
    final given = {
      'every': _answers['every'],
      'at': _words('at'),
      'on_day': _onDay,
      'from_on': _answers['from_on'],
      'method': _chosen('method'),
      'question': _words('question'),
      'priority': _answers['priority'],
    };
    final before = {...now, 'method': mapOrNull(now['method'])?['key']};
    bool wasAsked(String name) => name == 'on_day'
        ? _onDay != null && _typed.intersection(const {'on_week', 'on_month', 'every'}).isNotEmpty
        : _typed.contains(name);
    final changed = <String, dynamic>{
      for (final MapEntry(:key, :value) in given.entries)
        if (wasAsked(key) && value != before[key]) key: value,
      if (_typed.contains('name')) 'name': ?_words('name'),
    };

    return {
      ...changed,
      // What it did by a skill alone it does by the kind of work from now on: one of the two.
      if (now['skill'] != null && changed['method'] != null) 'skill': null,
    };
  }

  Map<String, String> _missing(Strings strings, String at) => {
    ...neededOf(strings, _asks(strings, at), _answers),
    // The kinds of work are those of one employee: without one there is nothing to ask for.
    if (at == 'who' && _who == null) 'who': strings('legal.frame.needed'),
    if (at == 'kind' &&
        !_isProject &&
        _chosen('method') == null &&
        _words('question') == null &&
        _now?['skill'] == null)
      'question': opsPhone(strings, 'ask.kindMissing'),
    if (at == 'when' && _words('on_month') != null && !_hasTimes)
      'on_month': opsPhone(strings, 'ask.dayMissing'),
  };

  /// A question can be gone to once all before it are answered.
  bool _isOpen(Strings strings, String step) => _steps
      .take(_steps.indexOf(step))
      .every((one) => _missing(strings, one).isEmpty);

  Future<void> _next(Strings strings) async {
    final errors = _missing(strings, _at);
    setState(() => _errors = errors);
    if (errors.isNotEmpty) return;
    if (_at != 'look') return _goTo(_steps[_steps.indexOf(_at) + 1]);
    if (_now == null) {
      await widget.ops.add(_new());
    } else {
      try {
        await widget.ops.change(_now!['id'] as int, {..._changed(), 'seen': _now!['seen']});
      } on ApiException catch (cause) {
        if (cause.status != 409) rethrow;
        await _readAgain();

        return;
      }
    }
    if (!mounted) return;
    sayDone(context, opsSay(strings, 'form.${_now == null ? 'added' : 'changed'}'));
    Navigator.of(context).pop();
  }

  /// Somebody was quicker. What the reader typed stays, all else is as it stands now, and it is looked over again.
  Future<void> _readAgain() async {
    final now = await widget.ops.schedule(_now!['id'] as int);
    if (!mounted) return;
    setState(() {
      _now = now;
      _wasChanged = true;
      for (final MapEntry(:key, :value) in _boxes(now).entries) {
        if (!_typed.contains(key)) _answers[key] = value;
      }
    });
  }

  // ─── How it looks ───

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final steps = _steps;
    final at = steps.indexOf(_at).clamp(0, steps.length - 1);
    final isLast = _at == 'look';
    final isIdle = isLast && _now != null && _changed().isEmpty;
    Widget asked(Cuts? grip) => isLast ? _lookedOver(strings, grip) : _question(strings, grip);
    final after = isLast
        ? _more(context, strings)
        : _at == 'when' && _hasTimes
        ? Tile(block: (hues) => hues.sky, child: _times(strings))
        : null;
    final mayGoOn = !(isNobody && _at == 'who') && !isIdle;

    return AsksBeforeLeaving(
      changed: _typed.isNotEmpty,
      child: SaysItsActs(
        widget.foot,
        acts: [
          if (mayGoOn)
            PageAct.taking(
              !isLast
                  ? workSay(strings, 'give.next')
                  : opsSay(
                      strings,
                      _now != null
                          ? 'form.save'
                          : widget.fit != null
                          ? 'fits.take'
                          : 'form.add',
                    ),
              (_) => _next(strings),
            ),
          if (at > 0)
            PageAct.taking(
              workPhone(strings, 'give.back'),
              (_) async => _goTo(steps[at - 1]).ignore(),
            ),
        ],
        says: isLast && _now == null ? opsSay(strings, 'form.addBody') : null,
        child: Column(
          key: _top,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (_wasChanged)
              NoteBox(tone: Urgency.warning, lines: [opsPhone(strings, 'ask.changed')]),
            if (MediaQuery.sizeOf(context).width >= Sides.window)
              Sides([_sentence(strings, null), Aside(asked(null)), ?after])
            else ...[
              LedPair(above: (grip) => _sentence(strings, grip), below: asked),
              ?after,
            ],
          ],
        ),
      ),
    );
  }

  bool get isNobody => _isNew && widget.told.staff.isEmpty;

  /// What it becomes, said as it will stand; of one that is changed also as it stands now.
  Widget _sentence(Strings strings, Cuts? grip) => Tile(
    rank: Rank.lead,
    title: opsSay(strings, 'schedule.what'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final isNow = _now == null
            ? null
            : _changed().isEmpty
            ? Text(opsPhone(strings, 'ask.nothing'), style: context.type.bodySmall)
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(opsPhone(strings, 'ask.isNow'), style: context.type.bodySmall),
                  ProseText(rhythmSaid(strings, _now!), style: context.type.bodySmall),
                ],
              );
        // Their name is in the sentence.
        final who = switch (Somebody.from(_who)) {
          final who? => Row(
            spacing: Space.two,
            children: [
              WhoFace(who, size: 36, isMarked: false),
              Expanded(child: ProseText(who.title(strings) ?? '', style: context.type.bodySmall)),
            ],
          ),
          null => null,
        };
        // A whole sentence goes over the corner that is taken out; only a short word stands beside it.
        final isLong = _now != null && _changed().isNotEmpty;
        final foot = isLong ? null : isNow ?? who;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            SentenceToSet(
              _soFar(strings),
              steps: _steps,
              at: _at,
              isOpen: (step) => _isOpen(strings, step),
              onGo: (step) => _goTo(step).ignore(),
            ),
            if (isNow != null) ?who,
            if (isLong) ?isNow,
            if (grip case final cut?) AboveGrip(cut, child: foot) else ?foot,
          ],
        );
      },
    ),
  );

  Widget _head(BuildContext context, Strings strings, Cuts? grip) {
    final steps = _steps;
    final head = Headline(
      opsPhone(strings, 'ask.$_at'),
      about: workPhone(strings, 'give.step', {
        'n': steps.indexOf(_at).clamp(0, steps.length - 1) + 1,
        'of': steps.length,
      }),
    );

    return grip == null ? head : BesideGrip(grip, child: head);
  }

  /// The one question that is open.
  Widget _question(Strings strings, Cuts? grip) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          _head(context, strings, grip),
          ...switch (_at) {
            'who' => [_people(context, strings)],
            'kind' => [
              for (final ask in _asks(strings, 'kind'))
                if (ask.name == 'comes_to') _field(strings, ask),
              if (!_isProject) _kinds(strings),
              ..._already(strings),
              for (final ask in _asks(strings, 'kind'))
                if (ask.name != 'comes_to') _field(strings, ask),
            ],
            _ => [
              for (final ask in _asks(strings, _at)) _field(strings, ask),
              if (_at == 'what' && !_isWork) ..._already(strings),
            ],
          },
          if (_now?['of_the_terms'] == true)
            Text(opsSay(strings, 'form.termsBody'), style: context.type.bodySmall)
          else if (_now != null)
            Text(opsSay(strings, 'form.changeBody'), style: context.type.bodySmall),
        ],
      ),
    ),
  );

  /// It is looked over by the days it would come.
  Widget _lookedOver(Strings strings, Cuts? grip) => Tile(
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [_head(context, strings, grip), if (_hasTimes) _times(strings)],
      ),
    ),
  );

  /// What stands here already, and what may be left as it is, with what it is set to.
  Widget _more(BuildContext context, Strings strings) => RowPanel(
    children: [
      ..._already(strings),
      FoldRow(
        name: opsPhone(strings, 'ask.more'),
        about: together(strings, [
          ?_words('name'),
          if (_isWork && _answers['priority'] != null)
            workSay(strings, 'priority.${_answers['priority']}'),
          if (_answers['from_on'] case final day?)
            '${opsSay(strings, 'form.from')} ${dayOf(context, day)}',
          amidLine(opsPhone(strings, 'ask.moreSays')),
        ]),
        isAboutKept: false,
        within: (context) => Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: StepFields(
            asks: _further(strings),
            answers: _answers,
            errors: _errors,
            onChanged: _say,
          ),
        ),
      ),
    ],
  );

  /// Few choices stand in sight; a text and an hour have their box.
  Widget _field(Strings strings, FormAsk ask) {
    void say(Object? answer) => _say(ask.name, answer);
    final (chosen, error) = ('${_answers[ask.name] ?? ''}', _errors[ask.name]);
    String t(String key) => opsSay(strings, 'form.$key');

    return switch (ask.name) {
      'does' => _choices(ask.name, [
        ('work', t('doing.work'), opsPhone(strings, 'ask.workSays')),
        ('day_end', t('doing.day_end'), opsPhone(strings, 'ask.dayEndSays')),
      ]),
      'comes_to' => _choices(
        ask.name,
        label: t('comesTo'),
        hint: t('comesToHint'),
        // Not chosen, it is one piece of work.
        chosen: _isProject ? 'project' : 'work',
        [
          for (final to in const ['work', 'project']) (to, t('comesToA.$to'), null),
        ],
      ),
      'every' => ChoiceKeys(
        [
          for (final every in [
            'day',
            'workday',
            if (_isWork) ...['week', 'month', 'quarter'],
          ])
            (every, t('rhythm.$every')),
        ],
        label: t('every'),
        chosen: chosen,
        onChoose: say,
        least: 128,
        error: error,
      ),
      'on_week' => ChoiceKeys(
        [
          // The week of the office begins on Sunday.
          for (final day in const [7, 1, 2, 3, 4, 5, 6])
            ('$day', opsSay(strings, 'every.names.$day')),
        ],
        label: t('onWeek'),
        chosen: chosen,
        onChoose: say,
        least: 74,
        error: error,
      ),
      'on_month' => ChoiceKeys(
        [for (var day = 1; day <= 28; day++) ('$day', isolated('$day'))],
        label: t('onMonth'),
        hint: t('onMonthHint'),
        chosen: chosen,
        onChoose: say,
        least: 36,
        error: error,
        isInOrder: true,
      ),
      _ => StepFields(
        key: ValueKey(ask.name),
        asks: [ask],
        answers: _answers,
        errors: _errors,
        onChanged: _say,
      ),
    };
  }

  Widget _choices(
    String name,
    List<(String, String, String?)> choices, {
    String? label,
    String? hint,
    String? chosen,
  }) => Builder(
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (label != null) Text(label, style: context.type.bodySmall),
        for (final (value, words, about) in choices)
          ChoiceRow(
            words,
            about: about,
            isRinged: true,
            isChosen: value == (chosen ?? _answers[name]),
            onTap: () => _say(name, value),
          ),
        if (hint != null) Text(hint, style: context.type.bodySmall),
      ],
    ),
  );

  Widget _times(Strings strings) => NextTimes(
    widget.ops,
    _rhythm,
    title: opsPhone(strings, 'times.wouldBe'),
    clock: widget.told.clock,
  );

  /// What stands here already, with the way to it: a second one of the same is somebody's choice and no accident.
  List<Widget> _already(Strings strings) => [
    if (_standsAlready case final one?)
      NoteBox(
        tone: Urgency.warning,
        lines: [
          opsPhone(strings, 'ask.stands', {'name': scheduleCalled(strings, one)}),
          rhythmSaid(strings, one),
        ],
        action: switch (widget.openOne(one['id'] as int)) {
          final open? => LinkLine(opsPhone(strings, 'ask.standsOpen'), open),
          null => null,
        },
      ),
  ];

  /// Whoever can be given it, under their department.
  Widget _people(BuildContext context, Strings strings) {
    if (widget.told.staff.isEmpty || !widget.told.mayGive) {
      return ProseText(opsSay(strings, widget.told.mayGive ? 'form.nobodyYet' : 'form.notToGive'));
    }
    final rooms = <String, List<(Json, Somebody)>>{};
    for (final one in widget.told.staff) {
      if (Somebody.from(one) case final who?) {
        (rooms[who.department(strings) ?? ''] ??= []).add((one, who));
      }
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_errors['who'] case final wrong?)
          Semantics(
            liveRegion: true,
            child: Text(
              wrong,
              style: context.type.bodySmall?.copyWith(color: context.shades.critical),
            ),
          ),
        for (final MapEntry(key: room, value: some) in rooms.entries) ...[
          if (room.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: Space.two, bottom: Space.one),
              child: Text(room, style: context.type.bodySmall),
            ),
          for (final (one, who) in some)
            ChoiceRow(
              isolated(who.name(strings)),
              about: who.title(strings),
              lead: WhoFace(who, isMarked: false),
              isChosen: one['id'] == _answers['who'],
              onTap: () {
                _say('who', one['id']);
                _goTo('kind').ignore();
              },
            ),
        ],
      ],
    );
  }

  /// The kinds of work they have the skills for. One that needs an answer each time cannot come by itself, and one
  /// that stands here already says so.
  Widget _kinds(Strings strings) {
    final who = _who?['id'];

    return AsyncSection<List<Json>>(
      key: ValueKey('methods-$who'),
      title: opsSay(strings, 'form.what'),
      load: () async => [
        for (final one in await widget.ops.work.methods('$who'))
          if (!rowsOf(one['fields']).any((field) => field['is_needed'] == true)) one,
      ],
      builder: (context, methods) {
        if (_methods != methods) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) setState(() => _methods = methods);
          });
        }
        final chosen = methods
            .where((one) => one['key'] == _chosen('method'))
            .map((one) => _choice(strings, one))
            .firstOrNull;

        return StepFields(
          asks: [
            pickAsk(
              'method',
              opsSay(strings, 'form.what'),
              hint: opsSay(strings, 'form.whatHint'),
              otherwise: ('', opsPhone(strings, 'ask.free'), null),
              choices: [for (final one in methods) _choice(strings, one)],
            ),
          ],
          answers: {'method': ?chosen},
          onChanged: _say,
        );
      },
    );
  }

  Choice _choice(Strings strings, Json one) {
    final (id, who) = (_now?['id'], _who?['id']);
    final stands = widget.told.stands.any(
      (other) =>
          other['id'] != id &&
          mapOf(other['who'])['id'] == who &&
          mapOf(other['method'])['key'] == one['key'],
    );

    return (
      '${one['key']}',
      isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
      stands ? opsPhone(strings, 'ask.standsMark') : inLanguage(strings, one['for'], one['for_ar']),
    );
  }
}
