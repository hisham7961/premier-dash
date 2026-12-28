/// Asking the Chief of Staff: one field in one's own words, and at once the plan it becomes. Nothing is kept until
/// it is asked for. What somebody settled on the way goes with the request each time, and is forgotten with the
/// words it belonged to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/chief_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show pickAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice;
import '../../legal/rule_asks.dart' show everyCountry;
import '../../strategy/parts/said.dart' show SaidLines;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../studio/studio_parts.dart' show StepFields;
import '../work/work_words.dart' show isBlank, workSay;
import '../workforce_page.dart';
import 'plan_parts.dart';
import 'plan_words.dart';
import 'project_screen.dart';

class AskScreen extends StatefulWidget {
  const AskScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<AskScreen> createState() => _AskScreenState();
}

class _AskScreenState extends State<AskScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.ask',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final chief = ChiefRepository(office.desk);
      final work = OrdersRepository(office.desk);
      final gives = widget.auth.user?.can('workforce.assign') ?? false;

      return [
        AsyncSection<({Json ways, List<Json> people})>(
          rows: 6,
          panel: true,
          load: () async {
            final (ways, people) = await (
              chief.ways(),
              // Without the names nobody is asked for, and whoever asks answers for it.
              gives
                  ? work.whom().then((all) => all, onError: (Object _) => const <Json>[])
                  : Future.value(const <Json>[]),
            ).wait;

            return (ways: ways, people: people);
          },
          builder: (context, told) => _Asking(
            chief: chief,
            foot: _foot,
            ways: rowsOf(told.ways['data']),
            may: listOf(mapOf(told.ways['meta'])['may']).contains('ask'),
            people: [
              for (final one in told.people)
                if (one['being'] == 'human') one,
            ],
            auth: widget.auth,
            filters: widget.filters,
          ),
        ),
      ];
    },
  );
}

class _Asking extends StatefulWidget {
  const _Asking({
    required this.chief,
    required this.foot,
    required this.ways,
    required this.may,
    required this.people,
    required this.auth,
    required this.filters,
  });

  final ChiefRepository chief;
  final FootActs foot;
  final List<Json> ways;
  final bool may;

  /// Who could answer for it.
  final List<Json> people;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Asking> createState() => _AskingState();
}

class _AskingState extends State<_Asking> {
  String _words = '';
  String? _missing;

  /// The words the plan in view was made of, what was settled beside them, and the plan.
  String _asked = '';
  Json _known = const {};
  Json? _plan;

  /// What is said with the request once it is kept.
  final _keeps = <String, dynamic>{};
  final _answer = GlobalKey();

  bool get _isAnother => _plan != null && _words.trim() != _asked;
  Json get _understood => mapOf(_plan?['understood']);

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  /// Sends the words with all that was settled. A plan that was there stays in view until the new one comes. What
  /// goes along the next time is what the answer kept of it: a model that was asked once has answered.
  Future<void> _fetch(String words, Json known) async {
    final plan = await widget.chief.ask(words, known);
    if (!mounted) return;
    setState(() {
      _asked = words;
      _plan = plan;
      _known = mapOrNull(_understood['known']) ?? known;
    });
    await WidgetsBinding.instance.endOfFrame;
    if (_answer.currentContext case final answer? when answer.mounted) {
      await Scrollable.ensureVisible(answer, alignment: 0.05);
    }
  }

  Future<void> _send(Strings strings) async {
    final words = _words.trim();
    setState(() => _missing = words.length < 3 ? chiefSay(strings, 'ask.missing') : null);
    if (_missing == null) await _fetch(words, words == _asked ? _known : const {});
  }

  Future<void> _settle(Json more) => _fetch(_asked, andKnown(_known, more));

  Future<void> _begin(String words, [Json known = const {}]) {
    setState(() {
      _words = words;
      _missing = null;
    });

    return _fetch(words, known);
  }

  Future<void> _keep(Strings strings) async {
    final answer = await widget.chief.keep({
      'request': _asked,
      'known': _known,
      for (final MapEntry(:key, :value) in _keeps.entries)
        if (!isBlank(value) && value != false) key: value is Choice ? value.$1 : value,
    });
    if (!mounted) return;
    final stoodThere = mapOf(answer['meta'])['stood_there'] == true;
    sayDone(context, chiefSay(strings, 'keep.${stoodThere ? 'stoodThere' : 'kept'}'));
    if (mapOf(answer['data'])['id'] case final int id) {
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => ProjectScreen(id, auth: widget.auth, filters: widget.filters),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => chiefSay(strings, 'ask.$key');
    final plan = _plan;
    final canKeep = plan != null && !_isAnother && plan['can_begin'] == true;
    final question = mapOrNull(plan?['question']);

    return AsksBeforeLeaving(
      changed: _words.trim().isNotEmpty,
      child: SaysItsActs(
        widget.foot,
        // One question at a time: where one is open, it is answered in its place.
        isQuiet: question != null && !_isAnother,
        acts: [
          if (widget.may) ...[
            if (canKeep)
              PageAct.taking(chiefSay(strings, 'keep.send'), (_) => _keep(strings))
            else
              PageAct.taking(t(plan == null ? 'send' : 'again'), (_) => _send(strings)),
            if (plan != null && !_isAnother && _known.isNotEmpty)
              PageAct.taking(t('afresh'), (_) => _fetch(_asked, const {})),
          ],
        ],
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (widget.may) _field(strings) else SectionCard(child: ProseText(t('notYours'))),
            if (plan != null) ...[
              if (question != null)
                QuestionHere(
                  key: ValueKey('${question['key']}-${question['step']}-${question['field']}'),
                  question,
                  send: _settle,
                ),
              PlanShown(
                key: _answer,
                plan,
                tap: _tap,
                settle: _settle,
                correct: widget.ways.isEmpty ? null : _correct(strings),
              ),
              _model(strings),
              if (canKeep) _keepCard(strings),
            ],
            _ways(strings),
          ],
        ),
      ),
    );
  }

  Widget _field(Strings strings) {
    String t(String key) => chiefSay(strings, 'ask.$key');

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          ProseText(t('subtitle')),
          FormAsk.words('request', t('what'), hint: t('hint'), lines: 4).field(
            _words,
            (words) => setState(() {
              _words = words as String? ?? '';
              _missing = null;
            }),
            error: _missing,
          ),
          if (_isAnother) QuietLine(t('changed')),
          if (_plan == null) ...[
            QuietLine(t('examples')),
            for (final one in const ['launch', 'cash', 'order'])
              ActBar(
                firm: false,
                first: PageAct.taking(t('example.$one'), (_) => _begin(t('example.$one'))),
              ),
          ],
        ],
      ),
    );
  }

  /// A plan is made by rules. A model reads the request only when somebody presses for it.
  Widget _model(Strings strings) {
    if (_understood['model'] != null) return const SizedBox.shrink();
    if (_understood['why_no_model'] case final why?) return SaidLines(why, isQuiet: true);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          ProseText(chiefSay(strings, 'ask.modelSays')),
          ActBar(
            firm: false,
            first: PageAct.taking(
              chiefSay(strings, 'ask.model'),
              (_) => _settle(const {'model': true}),
            ),
          ),
        ],
      ),
    );
  }

  Widget _keepCard(Strings strings) {
    String t(String key) => chiefSay(strings, 'keep.$key');

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                Text(t('title'), style: Theme.of(context).textTheme.titleMedium),
                ProseText(t('says')),
              ],
            ),
          ),
          Folded(
            title: t('more'),
            subtitle: QuietLine(t('moreSays')),
            children: [
              StepFields(
                asks: [
                  FormAsk.words('title', t('name')),
                  FormAsk.day('due_on', t('due')),
                  FormAsk.day('look_on', t('look'), hint: t('lookHint')),
                  noteAsk('expected_outcome', t('expected'), required: false),
                  if (widget.people.isNotEmpty)
                    pickAsk(
                      'responsible',
                      t('responsible'),
                      hint: t('responsibleHint'),
                      choices: whoChoices(strings, widget.people),
                    ),
                  FormAsk.choice('priority', t('priority'), [
                    for (final one in const ['low', 'normal', 'high', 'urgent'])
                      (one, workSay(strings, 'priority.$one'), null),
                  ]),
                  FormAsk.yes('begins', t('begins')),
                ],
                answers: _keeps,
                onChanged: (name, answer) => setState(() => _keeps[name] = answer),
              ),
            ],
          ),
        ],
      ),
    );
  }

  /// What was understood wrongly is said here, and the plan is made again from it.
  PageAct _correct(Strings strings) {
    String t(String key) => chiefSay(strings, 'understood.$key');
    final period = mapOrNull(_understood['period']);
    Object? of(String key) =>
        rowsOf(_understood['inputs']).where((one) => one['key'] == key).firstOrNull?['value'];
    final way = widget.ways.where((one) => one['key'] == _understood['playbook']).firstOrNull;
    bool takes(String key) => rowsOf(way?['takes']).any((one) => one['key'] == key);
    final countries = everyCountry(strings);

    return askAct(
      t('correct'),
      title: t('correct'),
      body: t('correctBody'),
      action: chiefSay(strings, 'ask.again'),
      held: {
        'playbook': _understood['playbook'],
        'subject': of('subject'),
        'country': countries.where((one) => one.$1 == of('country')).firstOrNull,
        'from': period?['from'],
        'to': period?['to'],
      },
      asks: () async =>
          (_) => [
            FormAsk.choice('playbook', t('playbook'), [
              for (final one in widget.ways)
                ('${one['key']}', inLanguage(strings, one['name'], one['name_ar']) ?? '', null),
            ]),
            if (takes('subject')) FormAsk.words('subject', t('takes.subject')),
            if (takes('country')) pickAsk('country', t('takes.country'), choices: countries),
            if (period != null) ...[
              FormAsk.day('from', t('byPeriod.from')),
              FormAsk.day('to', t('byPeriod.to')),
            ],
          ],
      send: (said) => _settle({
        if (!isBlank(said['subject'])) 'subject': said['subject'],
        if (said['country'] case final Choice country) 'country': country.$1,
        if (said['playbook'] != null && said['playbook'] != _understood['playbook'])
          'playbook': said['playbook'],
        if (said['from'] != null || said['to'] != null)
          'period': {'from': said['from'], 'to': said['to']},
      }),
      done: chiefSay(strings, 'plan.title'),
    );
  }

  /// What can be asked for, those that do not fit what the companies do last.
  Widget _ways(Strings strings) {
    String t(String key) => chiefSay(strings, 'ask.$key');
    String own(Json one, String key) => inLanguage(strings, one[key], one['${key}_ar']) ?? '';
    final ways = [
      for (final fits in const [true, false])
        for (final one in widget.ways)
          if ((one['fits'] != false) == fits) one,
    ];
    if (ways.isEmpty) return const SizedBox.shrink();

    return RowsCard(
      title: t('ways'),
      note: t('waysSay'),
      most: _plan == null ? 6 : 1,
      rows: [
        for (final one in ways)
          Folded(
            title: own(one, 'name'),
            subtitle: QuietLine(one['fits'] == false ? t('doesNotFit') : own(one, 'purpose')),
            children: [
              if (one['fits'] == false) ProseText(own(one, 'purpose')),
              FactRow(t('endsIn'), value: own(one, 'result')),
              FactRow(
                chiefSay(strings, 'understood.decides'),
                value: saidOf(strings, one['decides']) ?? '',
              ),
              if ([
                    for (final need in rowsOf(one['takes']))
                      if (need['needed'] == true)
                        strings.or(
                          'workforce.chief.understood.takes.${need['key']}',
                          '${need['key']}',
                        ),
                  ]
                  case final needs when needs.isNotEmpty)
                FactRow(t('takes'), value: formatsOf(context).list(needs)),
              FactRow(
                strings.plural('workforce.chief.plan.parts', rowsOf(one['steps']).length),
                value: formatsOf(context)
                    .list([for (final step in rowsOf(one['steps'])) partTitle(strings, step)]),
              ),
              if (widget.may) ...[
                const SizedBox(height: 10),
                ActBar(
                  firm: false,
                  first: PageAct.taking(
                    t('use'),
                    (_) => _begin(own(one, 'name'), {'playbook': one['key']}),
                  ),
                ),
              ],
            ],
          ),
      ],
    );
  }
}
