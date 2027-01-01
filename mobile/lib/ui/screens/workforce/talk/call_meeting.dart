/// Calling a meeting on one page: what it is about lies on the table, whoever is asked in sits down at it, and what each
/// AI employee has to find out stands beside who they are. Nothing is sent before the button under the thumb, and
/// nobody outside the office can be asked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart' show directionOf, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' as form;
import '../../legal/choosing.dart' show pickAsk, severalAsk;
import '../../legal/compliance_pieces.dart' show Folded, PageAct;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../studio/studio_parts.dart' show StepFields;
import '../work/give_parts.dart' show DuePick, FacesToChoose;
import '../work/work_words.dart' show neededOf;
import '../workforce_page.dart';
import 'meeting_acts.dart';
import 'meeting_screen.dart';
import 'meeting_table.dart';
import 'talk_words.dart';

/// Opens the questions over [page], and reads that again once they are put away. The meeting opens when it was called.
Future<void> callMeeting(
  BuildContext page, {
  required AuthController auth,
  required FiltersController filters,
}) async {
  await openPage<void>(page, CallMeetingScreen(auth: auth, filters: filters));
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
    // Of its own address, for a list is narrowed and a question is not.
    page: 'workforce.meetings.one',
    title: talkSay(Strings.of(context), 'call.title'),
    auth: widget.auth,
    filters: widget.filters,
    isAForm: true,
    hasSides: true,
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
  final _subject = TextEditingController();
  final _aim = TextEditingController();
  final _writesSubject = FocusNode();
  final _writesAim = FocusNode();
  final _when = GlobalKey();
  final _said = <String, dynamic>{'when': 'now', 'kind': 'work'};
  Map<String, String> _errors = const {};
  bool _isTyped = false;

  /// Whoever can be asked in. One who is held can work on nothing.
  late final _free = [
    for (final one in widget.people)
      if (one['held'] == null) one,
  ];

  bool get _isLater => _said['when'] == 'later';
  List<form.Choice> get _chosen => _said['who'] as List<form.Choice>? ?? const [];
  bool _sits(Json one) => _chosen.any((chosen) => chosen.$1 == '${one['id']}');

  @override
  void dispose() {
    _subject.dispose();
    _aim.dispose();
    _writesSubject.dispose();
    _writesAim.dispose();
    super.dispose();
  }

  void _say(String name, Object? answer) => setState(() {
    _said[name] = answer;
    _errors = {..._errors}..remove(name);
    _isTyped = true;
  });

  // ─── Who takes part ───

  void _seat(Strings strings, bool Function(Json one) sits) =>
      _say('who', switch (whoChoices(strings, _free.where(sits))) {
        [] => null,
        final all => all,
      });

  Future<void> _choose(Strings strings) async {
    final picked = await form.chooseSeveral(
      context,
      title: talkSay(strings, 'call.whoLegend'),
      choices: whoChoices(strings, _free),
      chosen: [for (final one in _chosen) one.$1],
    );
    if (picked != null && mounted) {
      _seat(strings, (one) => picked.any((chosen) => chosen.$1 == '${one['id']}'));
    }
  }

  // ─── What is asked ───

  List<FormAsk> _needed(Strings strings) {
    String t(String key) => talkSay(strings, 'call.$key');

    return [
      FormAsk.words('subject', t('subject'), required: true),
      FormAsk.words('aim', t('aim'), required: true),
      if (_isLater) momentAsk('starts_at', t('startsAt'), required: true),
      ...askWho(strings, widget.people, _said),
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

  Future<void> _send(Strings strings) async {
    final errors = neededOf(strings, _needed(strings), _said);
    setState(() => _errors = errors);
    if (errors.containsKey('subject')) return _writesSubject.requestFocus();
    if (errors.containsKey('aim')) return _writesAim.requestFocus();
    if (errors.isNotEmpty) {
      await WidgetsBinding.instance.endOfFrame;
      if (_when.currentContext case final at? when at.mounted) {
        await Scrollable.ensureVisible(at, alignment: 0.1);
      }

      return;
    }

    final called = await widget.talk.call(_meeting());
    if (mounted && called['id'] is int) widget.onCalled(called['id'] as int);
  }

  // ─── How it looks ───

  /// When it begins and who is asked in, over the button that sends it.
  String _follows(BuildContext context, Strings strings) {
    if (_chosen.isEmpty) return talkPhone(strings, 'nobodyYet');
    final employees = _chosen.where((one) => isAnEmployee(one.$1)).length;
    final who = together(strings, [
      for (final (many, key) in [(_chosen.length - employees, 'people'), (employees, 'employees')])
        if (many > 0) strings.plural('workforce.talk.meetings.$key', many),
    ]);
    if (!_isLater) return talkPhone(strings, 'beginsWith', {'who': who});
    final at = instantOf(OfficeTime.of(context), _said['starts_at']);

    return at == null
        ? '${talkSay(strings, 'call.whoLegend')}: $who'
        : talkPhone(strings, 'plannedWith', {
            'when': talkSay(strings, 'meetings.starts', {'when': momentOf(context, at)}),
            'who': who,
          });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => talkSay(strings, 'call.$key');
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    Widget lead([Cuts? grip]) => _table(strings, grip);
    final questions = [
      for (final ask in askWho(strings, widget.people, _said))
        if (ask.name != 'who') ask,
    ];
    Widget who([Cuts? grip]) => _who(strings, grip, isWide ? const [] : questions);
    final more = Tile(
      padding: const EdgeInsets.symmetric(vertical: Space.one),
      child: Folded(
        title: t('more'),
        subtitle: Builder(
          builder: (context) => Text(
            '${t('kind')}: ${talkSay(strings, 'meetingKinds.${_said['kind']}')}',
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        ),
        children: [_fields(_more(strings))],
      ),
    );

    return AsksBeforeLeaving(
      changed: _isTyped,
      child: SaysItsActs(
        widget.foot,
        isMain: true,
        says: _follows(context, strings),
        acts: [
          if (_chosen.isEmpty)
            PageAct.taking(t('next'), (_) => _choose(strings))
          else
            PageAct.taking(t(_isLater ? 'invite' : 'begin'), (_) => _send(strings)),
        ],
        child: Sides([
          if (!isWide && Gripping.isFor(context))
            Gripping(above: lead, below: who)
          else ...[
            lead(),
            // Each has a line to write in: they stand under the table where that is wide.
            if (isWide && questions.isNotEmpty) Tile(child: _fields(questions)),
            if (isWide) more,
            Aside(who()),
          ],
          Aside(_begins(context, strings)),
          if (!isWide) more,
        ]),
      ),
    );
  }

  Widget _fields(List<FormAsk> asks) =>
      StepFields(asks: asks, answers: _said, errors: _errors, onChanged: _say);

  Widget _table(Strings strings, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        MeetingTable(
          places: 6,
          leaves: true,
          onFree: () => _choose(strings),
          seats: [
            for (final one in _free)
              if (_sits(one))
                if (Somebody.from(one) case final who?)
                  (
                    who: who,
                    came: true,
                    did: null,
                    onTap: () =>
                        _seat(strings, (other) => _sits(other) && other['id'] != one['id']),
                  ),
          ],
          top: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              _OnTheTable(
                talkSay(strings, 'call.subject'),
                words: _subject,
                focus: _writesSubject,
                isLarge: true,
                wrong: _errors['subject'],
                onChanged: (words) => _say('subject', words),
              ),
              _OnTheTable(
                talkSay(strings, 'call.aim'),
                words: _aim,
                focus: _writesAim,
                wrong: _errors['aim'],
                onChanged: (words) => _say('aim', words),
              ),
            ],
          ),
        ),
        // The places before the table stay whole over the piece that grips in.
        if (grip != null) ...[const SizedBox(height: Space.three), AboveGrip(grip)],
      ],
    ),
  );

  /// The faces of whoever does not sit at the table yet, and what each AI employee at it has to find out.
  Widget _who(Strings strings, Cuts? grip, List<FormAsk> questions) {
    final head = Headline(talkSay(strings, 'call.whoLegend'));
    final left = [
      for (final one in _free)
        if (!_sits(one)) one,
    ];
    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (grip case final cut?) BesideGrip(cut, child: head) else head,
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (left.isNotEmpty)
                FacesToChoose(
                  left,
                  onChoose: (who) => _seat(strings, (one) => _sits(one) || '${one['id']}' == who),
                ),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink(talkPhone(strings, 'everybody'), onPressed: () => _choose(strings)),
              ),
            ],
          ),
          if (questions.isNotEmpty) _fields(questions),
        ],
      ),
    );
  }

  Widget _begins(BuildContext context, Strings strings) {
    String t(String key) => talkSay(strings, 'call.$key');

    return Tile(
      key: _when,
      title: t('when'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Segments(
            isWide: true,
            choices: [
              for (final when in const ['now', 'later']) (when, t('whens.$when')),
            ],
            chosen: '${_said['when']}',
            onChoose: (when) => _say('when', when),
          ),
          if (_isLater) ..._moment(context, strings),
          _fields([FormAsk.yes('keeps_words', t('keeps'), hint: t('keepsHint'))]),
        ],
      ),
    );
  }

  /// The day out of the next seven or the calendar, and the hour on the wall of the office.
  List<Widget> _moment(BuildContext context, Strings strings) {
    final here = OfficeTime.of(context).there(DateTime.now());
    final said = '${_said['starts_at'] ?? ''}'.split('T');
    final (day, hour) = said.length == 2 ? (said[0], said[1]) : (null, null);
    final wrong = _errors['starts_at'];
    // Today it cannot be earlier than the next hour; on any other day the morning is meant until another is named.
    String usual(String day) => day == here.toIso8601String().substring(0, 10) && here.hour >= 10
        ? (here.hour == 23 ? '23:59' : '${'${here.hour + 1}'.padLeft(2, '0')}:00')
        : '10:00';

    return [
      DuePick(
        label: talkSay(strings, 'call.startsAt'),
        today: here,
        day: day,
        onChanged: (day) => _say('starts_at', day == null ? null : '${day}T${hour ?? usual(day)}'),
      ),
      if (wrong != null)
        Text(wrong, style: context.type.bodySmall?.copyWith(color: context.shades.critical)),
      if (day != null && hour != null)
        NamedPick(
          label: talkPhone(strings, 'hour'),
          value: isolated(hour),
          onTap: () async {
            final [at, past] = [for (final part in hour.split(':')) int.parse(part)];
            final picked = await showTimePicker(
              context: this.context,
              initialTime: TimeOfDay(hour: at, minute: past),
            );
            if (picked == null || !mounted) return;
            String two(int n) => '$n'.padLeft(2, '0');
            _say('starts_at', '${day}T${two(picked.hour)}:${two(picked.minute)}');
          },
        ),
    ];
  }
}

/// Words written straight on the table. What they are goes over them as soon as something stands there.
class _OnTheTable extends StatelessWidget {
  const _OnTheTable(
    this.label, {
    required this.words,
    required this.focus,
    required this.onChanged,
    this.wrong,
    this.isLarge = false,
  });

  final String label;
  final TextEditingController words;
  final FocusNode focus;
  final ValueChanged<String> onChanged;
  final String? wrong;
  final bool isLarge;

  @override
  Widget build(BuildContext context) {
    final style = isLarge ? context.type.titleLarge : context.type.bodyLarge;

    return ValueListenableBuilder(
      valueListenable: words,
      builder: (context, written, _) => TextField(
        controller: words,
        focusNode: focus,
        onChanged: onChanged,
        minLines: 1,
        maxLines: isLarge ? 3 : 6,
        keyboardType: isLarge ? TextInputType.text : TextInputType.multiline,
        textInputAction: isLarge ? TextInputAction.next : null,
        textCapitalization: TextCapitalization.sentences,
        style: style,
        cursorColor: context.shades.text,
        textDirection: written.text.trim().isEmpty ? null : directionOf(written.text),
        decoration: InputDecoration(
          filled: false,
          contentPadding: EdgeInsets.zero,
          border: InputBorder.none,
          enabledBorder: InputBorder.none,
          focusedBorder: InputBorder.none,
          errorBorder: InputBorder.none,
          focusedErrorBorder: InputBorder.none,
          labelText: label,
          labelStyle: style?.copyWith(color: context.shades.text2),
          // It is drawn at three quarters of its size.
          floatingLabelStyle: context.type.bodyLarge?.copyWith(color: context.shades.text2),
          errorText: wrong,
          errorStyle: context.type.bodySmall?.copyWith(color: context.shades.text),
          errorMaxLines: 3,
        ),
      ),
    );
  }
}
