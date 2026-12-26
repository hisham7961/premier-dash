/// Calling a meeting, in two steps: what it is about and for, then who is asked in and what each AI employee has to
/// find out. Nothing is sent before the last, and nobody outside the office can be asked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart' show Folded, PageAct;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../studio/studio_parts.dart' show StepFields;
import '../work/work_words.dart' show isBlank, neededOf, workPhone;
import '../workforce_page.dart';
import 'meeting_acts.dart';
import 'meeting_screen.dart';
import 'talk_words.dart';

/// Opens the questions over [page], and reads that again once they are put away. The meeting opens when it was called.
Future<void> callMeeting(
  BuildContext page, {
  required AuthController auth,
  required FiltersController filters,
}) async {
  await Navigator.of(page).push(
    MaterialPageRoute<void>(
      builder: (_) => CallMeetingScreen(auth: auth, filters: filters),
    ),
  );
  if (page.mounted) await SectionedPage.refresh(page);
}

class CallMeetingScreen extends StatefulWidget {
  const CallMeetingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CallMeetingScreen> createState() => _CallMeetingScreenState();
}

class _CallMeetingScreenState extends State<CallMeetingScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    // Of its own address, so that it stays with the office it was begun in.
    page: 'workforce.meetings.one',
    title: talkSay(Strings.of(context), 'call.title'),
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final talk = TalkRepository(office.desk);

      return [
        AsyncSection<List<Json>>(
          rows: 6,
          panel: true,
          load: talk.work.whom,
          builder: (context, people) => _Questions(
            people,
            talk: talk,
            foot: _foot,
            onCalled: (meeting) => Navigator.of(context).pushReplacement(
              MaterialPageRoute<void>(
                builder: (_) => MeetingScreen(meeting, auth: widget.auth, filters: widget.filters),
              ),
            ),
          ),
        ),
      ];
    },
  );
}

class _Questions extends StatefulWidget {
  const _Questions(this.people, {required this.talk, required this.foot, required this.onCalled});

  final List<Json> people;
  final TalkRepository talk;
  final FootActs foot;
  final ValueChanged<int> onCalled;

  @override
  State<_Questions> createState() => _QuestionsState();
}

class _QuestionsState extends State<_Questions> {
  final _key = keyOfAPress();
  final _top = GlobalKey();
  final _said = <String, dynamic>{'when': 'now', 'kind': 'work'};
  Map<String, String> _errors = const {};
  bool _isTyped = false;
  bool _isWho = false;

  bool get _isLater => _said['when'] == 'later';

  void _say(String name, Object? answer) => setState(() {
    _said[name] = answer;
    _errors = {..._errors}..remove(name);
    _isTyped = true;
  });

  Future<void> _goTo({required bool who}) async {
    setState(() => _isWho = who);
    await WidgetsBinding.instance.endOfFrame;
    if (_top.currentContext case final top? when top.mounted) {
      await Scrollable.ensureVisible(top, alignment: 0.1);
    }
  }

  List<FormAsk> _what(Strings strings) {
    String t(String key) => talkSay(strings, 'call.$key');

    return [
      FormAsk.words('subject', t('subject'), required: true),
      FormAsk.words('aim', t('aim'), hint: t('aimHint'), required: true, lines: 3),
      FormAsk.choice('when', t('when'), [
        for (final when in const ['now', 'later']) (when, t('whens.$when'), null),
      ], required: true),
      if (_isLater) momentAsk('starts_at', t('startsAt'), required: true),
      FormAsk.yes('keeps_words', t('keeps'), hint: t('keepsHint')),
    ];
  }

  List<FormAsk> _more(Strings strings) {
    String t(String key) => talkSay(strings, 'call.$key');

    return [
      FormAsk.words('agenda', t('agenda'), hint: t('agendaHint'), lines: 3),
      FormAsk.choice('kind', t('kind'), [
        for (final kind in const ['work', 'review', 'planning'])
          (kind, talkSay(strings, 'meetingKinds.$kind'), null),
      ], required: true),
      pickAsk(
        'about',
        t('about'),
        hint: t('aboutHint'),
        search: recordsBy(strings, widget.talk, results: false),
      ),
      severalAsk(
        'evidence',
        t('evidence'),
        const [],
        hint: t('evidenceHint'),
        search: recordsBy(strings, widget.talk),
      ),
      FormAsk.words('minutes', t('minutes'), hint: t('minutesHint'), number: true),
      FormAsk.words('pages', t('pages'), number: true),
    ];
  }

  Json _meeting() {
    String words(String name) => '${_said[name] ?? ''}'.trim();
    int? number(String name) => int.tryParse(figureTyped(_said[name]));
    final about = pointed(_said['about']);
    final evidence = pointedAt(_said['evidence']);
    final (minutes, pages) = (number('minutes'), number('pages'));
    final limits = {
      if (minutes != null && minutes > 0) 'seconds': minutes * 60,
      if (pages != null && pages > 0) 'pages': pages,
    };

    return {
      'subject': words('subject'),
      'aim': words('aim'),
      'kind': _said['kind'],
      'key': _key,
      'keeps_words': _said['keeps_words'] == true,
      ...whoIsAsked(_said),
      'agenda': [
        for (final line in words('agenda').split('\n'))
          if (line.trim().isNotEmpty) line.trim(),
      ],
      'about': ?about,
      if (evidence.isNotEmpty) 'evidence': evidence,
      if (_isLater) 'starts_at': ?instantOf(OfficeTime.of(context), _said['starts_at']),
      if (limits.isNotEmpty) 'limits': limits,
    };
  }

  Future<void> _next(Strings strings) async {
    final asks = _isWho ? askWho(strings, widget.people, _said) : _what(strings);
    final errors = neededOf(strings, asks, _said);
    setState(() => _errors = errors);
    if (errors.isNotEmpty) return;
    if (!_isWho) return _goTo(who: true);

    final called = await widget.talk.call(_meeting());
    if (mounted && called['id'] is int) widget.onCalled(called['id'] as int);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'call.$key', args);
    Widget fields(List<FormAsk> asks, String at) =>
        StepFields(key: ValueKey(at), asks: asks, answers: _said, errors: _errors, onChanged: _say);

    return AsksBeforeLeaving(
      changed: _isTyped,
      child: SaysItsActs(
        widget.foot,
        acts: [
          PageAct.taking(
            t(
              !_isWho
                  ? 'next'
                  : _isLater
                  ? 'invite'
                  : 'begin',
            ),
            (_) => _next(strings),
          ),
          if (_isWho) PageAct.taking(t('back'), (_) => _goTo(who: false)),
        ],
        child: Column(
          key: _top,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: [
            QuietLine(
              workPhone(strings, 'give.step', {
                'n': countOf(context, _isWho ? 2 : 1),
                'of': countOf(context, 2),
              }),
            ),
            if (_isWho)
              SectionCard(
                title: t('titleWho', {'subject': isolated('${_said['subject']}'.trim())}),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 14,
                  children: [
                    fields(askWho(strings, widget.people, _said), 'who'),
                    if (isBlank(_said['who'])) QuietLine(talkPhone(strings, 'nobodyYet')),
                  ],
                ),
              )
            else ...[
              SectionCard(child: fields(_what(strings), 'what')),
              Card(
                clipBehavior: Clip.antiAlias,
                child: Folded(title: t('more'), children: [fields(_more(strings), 'more')]),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
