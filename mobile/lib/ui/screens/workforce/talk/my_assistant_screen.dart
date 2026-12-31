/// The assistant of whoever reads: speaking with it, what waits for them, and in ticks what it may see and use, with
/// what each tick means. Nothing is allowed until it is ticked, and it approves nothing and speaks for nobody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/asked_acts.dart' show pressAct;
import '../academy/led_list.dart' show LedPair;
import '../memory/memory_words.dart' show anywhere;
import '../parts/foot.dart';
import '../workforce_page.dart';
import 'assistant_parts.dart';
import 'talk_with.dart';
import 'talk_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    talkSay(strings, 'assistant.$key', args);

class MyAssistantScreen extends StatefulWidget {
  const MyAssistantScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<MyAssistantScreen> createState() => _MyAssistantScreenState();
}

class _MyAssistantScreenState extends State<MyAssistantScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.assistant',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    foot: FootBar(_foot),
    regions: (context, office) {
      final talk = TalkRepository(office.desk);

      return [
        AsyncSection<Json>(
          title: talkSay(Strings.of(context), 'pages.assistant'),
          rows: 6,
          panel: true,
          load: talk.assistant,
          builder: (context, mine) => mine['assistant'] == null
              ? _none(context, talk, mine)
              : _Mine(mine, talk: talk, foot: _foot, office: office, its: widget),
        ),
      ];
    },
  );

  Widget _none(BuildContext context, TalkRepository talk, Json mine) {
    final strings = Strings.of(context);

    return SaysItsActs(
      _foot,
      isMain: true,
      says: _t(strings, 'noneThen'),
      acts: [
        if (mine['may_ask_for_one'] == true)
          pressAct(
            _t(strings, 'ask'),
            send: talk.askForAssistant,
            done: talkPhone(strings, 'done.ask'),
          ),
      ],
      child: NoAssistantYet(says: mine['may_ask_for_one'] != true),
    );
  }
}

class _Mine extends StatefulWidget {
  const _Mine(
    this.mine, {
    required this.talk,
    required this.foot,
    required this.office,
    required this.its,
  });

  final Json mine;
  final TalkRepository talk;
  final FootActs foot;
  final OfficeSubject office;
  final MyAssistantScreen its;

  @override
  State<_Mine> createState() => _MineState();
}

class _MineState extends State<_Mine> {
  late Set<String> _ticked;

  /// What was held when it was read last: what is ticked otherwise than this, the reader changed.
  late Set<String> _read;

  List<Json> get _offered => rowsOf(widget.mine['offered']);
  Set<String> get _held => {
    for (final one in _offered)
      if (one['allowed'] == true) '${one['permission']}',
  };

  @override
  void initState() {
    super.initState();
    _ticked = _read = _held;
  }

  /// Read again, it stands as it stands now, with what the reader changed and did not save laid over it.
  @override
  void didUpdateWidget(_Mine old) {
    super.didUpdateWidget(old);
    final held = _held;
    _ticked = {
      for (final one in _offered)
        if ('${one['permission']}' case final key
            when (_ticked.contains(key) == _read.contains(key) ? held : _ticked).contains(key))
          key,
    };
    _read = held;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mine = widget.mine;
    String named(Json one) => isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');
    final given = [
      for (final one in _offered)
        if (one['allowed'] != true && _ticked.contains(one['permission'])) one,
    ];
    final taken = [
      for (final one in _offered)
        if (one['allowed'] == true && !_ticked.contains(one['permission'])) one,
    ];
    final isChanged = given.isNotEmpty || taken.isNotEmpty;

    final assistant = mapOf(mine['assistant']);
    final about = mapOrNull(mine['context']);
    final (auth, filters) = (widget.its.auth, widget.its.filters);
    void speak({int? conversation, String? first}) => speakWith(
      context,
      who: assistant,
      about: about!,
      auth: auth,
      filters: filters,
      conversation: conversation,
      first: first,
    ).ignore();
    final waits = _waits();

    return AsksBeforeLeaving(
      changed: isChanged,
      child: SaysItsActs(
        widget.foot,
        isMain: isChanged,
        says: isChanged ? _follows(strings, given, taken, named) : null,
        acts: [
          if (isChanged) ...[
            pressAct(
              _t(strings, 'save'),
              send: () => widget.talk.allow([..._ticked]),
              done: _t(strings, 'saved'),
            ),
            PageAct.taking(_t(strings, 'undo'), (_) async => setState(() => _ticked = _held)),
          ],
        ],
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            LedPair(
              isBeside: true,
              above: (grip) => MyAssistant(
                assistant,
                isReady: about != null,
                speaksFreely: mine['speaks_freely'] == true,
                mayAsk: auth.user?.can('ai.use') ?? false,
                isMain: waits.isEmpty,
                speak: speak,
                grip: grip,
              ),
              below: (grip) => WaitsForMe(
                waits,
                open: (to) => anywhere(
                  context,
                  '$to${to.contains('?') ? '&' : '?'}office=${widget.talk.office}',
                  auth: auth,
                  filters: filters,
                ),
                grip: grip,
              ),
            ),
            if (about != null && (auth.user?.can('ai.use') ?? false))
              EarlierTalks(
                about: about,
                auth: auth,
                open: (one) => speak(conversation: one),
              ),
            Sides([
              MaySeeAndUse(
                _offered,
                ticked: _ticked,
                since: mine['allowed_at'],
                onTick: (permission, {required isOn}) => setState(() {
                  _ticked = isOn ? {..._ticked, permission} : ({..._ticked}..remove(permission));
                }),
              ),
              Aside(HoldsAlways(rowsOf(mine['limits']))),
            ]),
          ],
        ),
      ),
    );
  }

  /// What saving brings about. A piece of work that stands on two of them is cancelled once, so these are told one by
  /// one and never added up.
  String _follows(
    Strings strings,
    List<Json> given,
    List<Json> taken,
    String Function(Json) named,
  ) => [
    if (given.isNotEmpty)
      _t(strings, 'gives', {
        'names': together(strings, [for (final one in given) named(one)]),
      }),
    if (taken.isNotEmpty)
      _t(strings, 'takes', {
        'names': together(strings, [for (final one in taken) named(one)]),
      }),
    for (final one in taken)
      if (one['open_work'] case final num open when open > 0)
        strings.plural('workforce.talk.assistant.cancels', open.toInt(), {'name': named(one)}),
  ].join('\n');

  /// What waits, each kind with its way: those that are nought are left out.
  List<(String, String, num)> _waits() {
    final waits = mapOf(widget.mine['waits']);

    return [
      for (final (key, to, many) in [
        ('asks_you', '/workforce/work', waits['asks_you']),
        ('to_review', '/workforce/quality/reviews', waits['to_review']),
        ('yours', '/workforce/work', waits['yours']),
        ('stands_still', '/workforce/work', waits['stands_still']),
        ('messages', '/workforce/messages?box=unread', mapOf(widget.mine['messages'])['unread']),
        ('meetings', '/workforce/meetings', widget.mine['meetings']),
      ])
        if (many case final num n when n > 0) (key, to, n),
    ];
  }
}
