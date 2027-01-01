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
import '../../../kit/kit.dart' hide Choice, openPage;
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
import 'ways_to_ask.dart';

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
    hasSides: true,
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

class _AskingState extends State<_Asking> with Acts {
  final _field = TextEditingController();
  String? _missing;

  /// A plan was asked for and is not here yet.
  bool _isComing = false;

  /// The words the plan in view was made of, what was settled beside them, and the plan.
  String _asked = '';
  Json _known = const {};
  Json? _plan;

  /// What is said with the request once it is kept.
  final _keeps = <String, dynamic>{};
  final _answer = GlobalKey();

  String get _words => _field.text;
  bool get _isAnother => _plan != null && _words.trim() != _asked;

  /// The page itself asks for what the plan waits for: an answer, or somebody for a part.
  bool get _isAnsweredHere =>
      _plan != null && (_plan!['question'] != null || heldParts(_plan!).isNotEmpty);
  Json get _understood => mapOf(_plan?['understood']);

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  /// Sends the words with all that was settled. A plan that was there stays in view until the new one comes. What
  /// goes along the next time is what the answer kept of it: a model that was asked once has answered.
  Future<void> _fetch(String words, Json known) async {
    setState(() => _isComing = true);
    final Json plan;
    try {
      plan = await widget.chief.ask(words, known);
    } finally {
      if (mounted) setState(() => _isComing = false);
    }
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

  /// Asks in words that stand ready. Why it was refused is said under them, where the press was.
  void _begin(String words, [Json known = const {}]) {
    if (_isComing) return;
    setState(() {
      _field.text = words;
      _missing = null;
    });
    act(() => _fetch(words, known));
  }

  void _use(Json way) => _begin(
    inLanguage(Strings.of(context), way['name'], way['name_ar']) ?? '',
    {'playbook': way['key']},
  );

  @override
  void dispose() {
    _field.dispose();
    super.dispose();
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
        isQuiet: _isAnsweredHere && !_isAnother,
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
        says: !widget.may
            ? null
            : canKeep
            ? chiefSay(strings, 'keep.says')
            : plan == null
            ? t('subtitle')
            : null,
        isMain: canKeep || plan == null || _isAnother,
        child: Sides([
          ..._first(strings, question),
          if (plan != null) ...[
            Aside(
              Opacity(
                opacity: _isAnother || _isComing ? 0.55 : 1,
                child: PlanShown(plan, tap: _tap, settle: _settle, isReadAbove: true),
              ),
            ),
            if (canKeep) _keepRow(strings),
          ],
          if (widget.ways.isNotEmpty) _ways(strings),
        ]),
      ),
    );
  }

  /// The words, and what grips into them: the one question that is open, else what can be asked with one press.
  List<Widget> _first(Strings strings, Json? question) {
    if (!widget.may) {
      return [
        Tile(
          rank: Rank.lead,
          child: Builder(
            builder: (context) =>
                Text(chiefSay(strings, 'ask.notYours'), style: context.type.titleLarge),
          ),
        ),
      ];
    }
    final ready = waysAtOnce(widget.ways);
    final below = _plan == null
        ? _isComing
              ? (Cuts? grip) => _Coming(grip: grip)
              : ready.isEmpty
              ? null
              : (Cuts? grip) => WaysAtOnce(ready, use: _use, grip: grip)
        : question == null
        ? heldParts(_plan!).isEmpty
              ? null
              : (Cuts? grip) => PlanWaits(_plan!, settle: _settle, tap: _tap, grip: grip)
        : (Cuts? grip) => QuestionHere(
            key: ValueKey('${question['key']}-${question['step']}-${question['field']}'),
            question,
            send: _settle,
            grip: grip,
          );
    if (below == null) return [KeyedSubtree(key: _answer, child: _request(strings, null))];

    return Gripping.isFor(context)
        ? [
            KeyedSubtree(
              key: _answer,
              child: Gripping(above: (grip) => _request(strings, grip), below: below),
            ),
          ]
        : [KeyedSubtree(key: _answer, child: _request(strings, null)), below(null)];
  }

  /// The request itself, in the size of a sentence. It leads until a plan with parts answers it.
  Widget _request(Strings strings, Cuts? grip) {
    String t(String key) => chiefSay(strings, 'ask.$key');
    final hasParts = rowsOf(_plan?['steps']).isNotEmpty;

    return Tile(
      title: t('what'),
      rank: hasParts ? Rank.usual : Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final large = hasParts ? context.type.titleMedium : context.type.headlineSmall;
          final typed = _words.trim();
          final line = UnderlineInputBorder(borderSide: BorderSide(color: context.shades.text3));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Semantics(
                label: t('what'),
                child: TextField(
                  controller: _field,
                  minLines: hasParts ? 1 : 2,
                  maxLines: 8,
                  style: large,
                  cursorColor: context.shades.text,
                  textDirection: typed.isEmpty ? null : directionOf(typed),
                  onChanged: (_) => setState(() => _missing = null),
                  decoration: InputDecoration(
                    hintText: t('hint'),
                    hintMaxLines: 3,
                    hintStyle: large?.copyWith(
                      color: context.shades.text3,
                      fontWeight: FontWeight.w400,
                    ),
                    errorText: _missing,
                    border: line,
                    enabledBorder: line,
                    focusedBorder: UnderlineInputBorder(
                      borderSide: BorderSide(color: context.shades.text, width: 2),
                    ),
                    filled: false,
                    contentPadding: const EdgeInsets.only(bottom: Space.three),
                  ),
                ),
              ),
              if (_isAnother) QuietLine(t('changed')),
              if (_plan case final plan?) _read(strings, plan),
              if (refusals.isNotEmpty) RefusalNote(refusals),
              if (_plan == null) ...[
                QuietLine(t('examples')),
                for (final one in examples.keys)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: _Example(
                      t('example.$one'),
                      onTap: _isComing ? null : () => _begin(t('example.$one')),
                    ),
                  ),
              ],
              if (grip case final cut?) AboveGrip(cut, child: const SizedBox.shrink()),
            ],
          );
        },
      ),
    );
  }

  /// How the request was read, in one line with the way to put it right; where each of it is known from lies under it.
  Widget _read(Strings strings, Json plan) {
    final short = understoodInShort(strings, plan);
    final hasMore = short != null || listOf(_understood['outside']).isNotEmpty;
    final model = _model(strings);
    if (!hasMore) return model ?? const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FoldRow(
          name: chiefSay(strings, 'understood.title'),
          about: short,
          isAboutKept: false,
          beneath: notDone(strings, plan),
          within: (_) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [Understood(plan), ?model],
          ),
        ),
        if (widget.ways.isNotEmpty) ActBar(first: _correct(strings), firm: false),
      ],
    );
  }

  /// A plan is made by rules. A model reads the request only when somebody presses for it.
  Widget? _model(Strings strings) {
    if (_understood['model'] != null) return null;
    if (_understood['why_no_model'] case final why?) return SaidLines(why, isQuiet: true);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        QuietLine(chiefSay(strings, 'ask.modelSays')),
        ActBar(
          firm: false,
          first: PageAct.taking(
            chiefSay(strings, 'ask.model'),
            (_) => _settle(const {'model': true}),
          ),
        ),
      ],
    );
  }

  /// What may be said besides with the request that is about to be kept.
  Widget _keepRow(Strings strings) {
    String t(String key) => chiefSay(strings, 'keep.$key');

    return RowPanel(
      title: t('title'),
      children: [
        FoldRow(
          name: t('more'),
          about: t('moreSays'),
          within: (_) => StepFields(
            asks: [
              FormAsk.words('title', t('name')),
              FormAsk.day('due_on', t('due')),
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
              noteAsk('expected_outcome', t('expected'), required: false),
              FormAsk.day('look_on', t('look'), hint: t('lookHint')),
              FormAsk.yes('begins', t('begins')),
            ],
            answers: _keeps,
            onChanged: (name, answer) => setState(() => _keeps[name] = answer),
          ),
        ),
      ],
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

  /// All that can be asked for. Once a plan stands it lies behind one line.
  Widget _ways(Strings strings) {
    String t(String key) => chiefSay(strings, 'ask.$key');
    final use = widget.may ? _use : null;

    return _plan == null
        ? RowPanel(
            title: t('ways'),
            about: t('waysSay'),
            children: matterRows(context, widget.ways, use: use),
          )
        : RowPanel(
            children: [
              FoldRow(
                name: t('ways'),
                about: t('waysSay'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: matterRows(context, widget.ways, use: use),
                ),
              ),
            ],
          );
  }
}

/// A request in whole words that can be taken as it is.
class _Example extends StatelessWidget {
  const _Example(this.words, {required this.onTap});

  final String words;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Material(
    color: Ground.raised(context),
    borderRadius: BorderRadius.circular(Corner.inner),
    clipBehavior: Clip.antiAlias,
    child: InkWell(
      onTap: onTap,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 44),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.three),
          child: Text(words, style: context.type.bodyMedium),
        ),
      ),
    ),
  );
}

/// The plan on its way, in the shape of its thread.
class _Coming extends StatelessWidget {
  const _Coming({this.grip});

  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    label: Strings.of(context)('app.loading'),
    child: Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.five,
        children: [
          if (grip case final cut?)
            BesideGrip(cut, child: Headline(chiefSay(Strings.of(context), 'plan.title')))
          else
            Headline(chiefSay(Strings.of(context), 'plan.title')),
          for (final wide in const [160.0, 200.0, 140.0])
            Row(
              spacing: Space.three,
              children: [
                const Shape(height: 40, width: 40, radius: Corner.small),
                Shape(width: wide),
              ],
            ),
        ],
      ),
    ),
  );
}
