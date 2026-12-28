/// The assistant of whoever reads: speaking with it, what waits for them, and in ticks what it may see and use, with
/// what each tick means. Nothing is allowed until it is ticked, and it approves nothing and speaks for nobody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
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
      acts: [
        if (mine['may_ask_for_one'] == true)
          pressAct(
            _t(strings, 'ask'),
            send: talk.askForAssistant,
            done: talkPhone(strings, 'done.ask'),
          ),
      ],
      child: SectionCard(
        title: _t(strings, 'none'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [ProseText(_t(strings, 'noneBody')), ProseText(_t(strings, 'noneThen'))],
        ),
      ),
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

    return AsksBeforeLeaving(
      changed: isChanged,
      child: SaysItsActs(
        widget.foot,
        isQuiet: !isChanged,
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
            ..._speaking(context, strings),
            _waits(context, strings),
            _ticks(context, strings, named),
            if (isChanged)
              Semantics(
                liveRegion: true,
                child: NoteBox(
                  tone: taken.isEmpty ? null : Urgency.warning,
                  lines: [
                    if (given.isNotEmpty)
                      _t(strings, 'gives', {
                        'names': together(strings, [for (final one in given) named(one)]),
                      }),
                    if (taken.isNotEmpty)
                      _t(strings, 'takes', {
                        'names': together(strings, [for (final one in taken) named(one)]),
                      }),
                    // A piece of work that stands on two of them is cancelled once, so these are told one by one.
                    for (final one in taken)
                      if (one['open_work'] case final num open when open > 0)
                        strings.plural('workforce.talk.assistant.cancels', open.toInt(), {
                          'name': named(one),
                        }),
                  ],
                ),
              ),
            if (mine['allowed_at'] != null)
              QuietLine(_t(strings, 'since', {'when': momentOf(context, mine['allowed_at'])})),
            SectionCard(
              title: _t(strings, 'limits'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 6,
                children: [
                  for (final one in rowsOf(mine['limits']))
                    if (saidOf(strings, one) case final line?) ProseText('• $line'),
                  ProseText('• ${talkPhone(strings, 'voiceless')}'),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Speaking with it, once it is at work. It says when it answers out of records and nothing else.
  List<Widget> _speaking(BuildContext context, Strings strings) {
    final assistant = mapOf(widget.mine['assistant']);

    return widget.mine['context'] == null
        ? [
            SectionCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: [
                  WhoLine(assistant, size: 44),
                  if (assistant['state'] != null) StateMark(StateOf.deployment, assistant['state']),
                  ProseText(_t(strings, 'notReady')),
                ],
              ),
            ),
          ]
        : [
            if (widget.mine['speaks_freely'] != true) NoteBox(lines: [_t(strings, 'records')]),
            TalkWith(
              numberOf(assistant['id']),
              office: widget.office,
              auth: widget.its.auth,
              filters: widget.its.filters,
              alone: true,
            ),
          ];
  }

  Widget _waits(BuildContext context, Strings strings) {
    final waits = mapOf(widget.mine['waits']);
    final all = [
      ('asks_you', '/workforce/work', waits['asks_you']),
      ('to_review', '/workforce/quality/reviews', waits['to_review']),
      ('yours', '/workforce/work', waits['yours']),
      ('stands_still', '/workforce/work', waits['stands_still']),
      ('messages', '/workforce/messages?box=unread', mapOf(widget.mine['messages'])['unread']),
      ('meetings', '/workforce/meetings', widget.mine['meetings']),
    ];

    return RowsCard(
      title: _t(strings, 'waits.title'),
      empty: _t(strings, 'waits.none'),
      rows: [
        for (final (key, to, many) in all)
          if (many case final num n when n > 0)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
              child: Row(
                spacing: 12,
                children: [
                  Expanded(
                    child: LinkText(
                      _t(strings, 'waits.$key'),
                      onTap: anywhere(
                        context,
                        '$to${to.contains('?') ? '&' : '?'}office=${widget.talk.office}',
                        auth: widget.its.auth,
                        filters: widget.its.filters,
                      ),
                    ),
                  ),
                  Text(countOf(context, n), style: Theme.of(context).textTheme.titleSmall),
                ],
              ),
            ),
      ],
    );
  }

  Widget _ticks(BuildContext context, Strings strings, String Function(Json) named) => RowsCard(
    title: _t(strings, 'allows'),
    note: _t(strings, 'allowsNote'),
    empty: _t(strings, 'nothingToAllow'),
    rows: [
      for (final one in _offered)
        CheckboxListTile(
          value: _ticked.contains(one['permission']),
          controlAffinity: ListTileControlAffinity.leading,
          isThreeLine: true,
          title: ProseText(named(one)),
          subtitle: ProseText(
            [
              ?inLanguage(strings, one['says'], one['says_ar']),
              switch ([for (final its in rowsOf(one['opens'])) ?saidOf(strings, its)]) {
                [] => _t(strings, 'readsOnly'),
                final skills => _t(strings, 'usedFor', {'skills': together(strings, skills)}),
              },
            ].join(' '),
            style: Theme.of(context).textTheme.bodySmall,
          ),
          onChanged: (isOn) => setState(() {
            final permission = '${one['permission']}';
            _ticked = isOn == true ? {..._ticked, permission} : ({..._ticked}..remove(permission));
          }),
        ),
    ],
  );
}
