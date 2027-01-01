/// The meetings of an office: what runs now, what is asked for or planned, and what was held, with its minutes.
/// Strategic ones are held in their own center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/dates.dart' show weekdayOf;
import '../../../../models/papers.dart';
import '../../../../models/json.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/states.dart';
import '../../center/told_of_one.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../academy/led_list.dart' show LedPair;
import '../memory/memory_words.dart' show anywhere;
import '../ops/ops_words.dart' show asALine;
import '../parts/asking.dart' show QuietLine;
import '../parts/faced_row.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show Somebody;
import '../work/work_words.dart' show Tap;
import '../workforce_page.dart';
import 'call_meeting.dart';
import 'meeting_rows.dart';
import 'talk_words.dart';

class MeetingsScreen extends StatefulWidget {
  const MeetingsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `part` (`past`) and `q`, as a link named them.
  final Map<String, String> start;

  @override
  State<MeetingsScreen> createState() => _MeetingsScreenState();
}

class _MeetingsScreenState extends State<MeetingsScreen> with ToldOfOne {
  final _foot = FootActs();
  late bool _isPast = widget.start['part'] == 'past';
  bool _mayCall = false;

  @override
  void letGo() => _mayCall = false;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(BuildContext context, String link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.meetings',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      nowOf(office.desk);
      final strings = Strings.of(context);
      final talk = TalkRepository(office.desk);
      String t(String key) => talkSay(strings, 'meetings.$key');

      return [
        SaysItsActs(
          _foot,
          acts: [
            if (_mayCall)
              PageAct.taking(
                t('call'),
                (page) => callMeeting(page, auth: widget.auth, filters: widget.filters),
              ),
          ],
          child: CenterTabs(
            tabs: [('coming', t('coming')), ('past', t('past'))],
            value: _isPast ? 'past' : 'coming',
            onChanged: (part) => setState(() => _isPast = part == 'past'),
          ),
        ),
        CenterList(
          key: ValueKey(_isPast),
          title: '',
          search: t('find'),
          start: {'q': ?widget.start['q']},
          ask: (narrowed, page) async {
            final answer = await talk.meetings({
              ...narrowed,
              'state': _isPast ? 'past' : 'coming',
            }, page);
            final mayCall = listOf(mapOf(answer['meta'])['may']).contains('call');
            if (isStillOf(office.desk) && mayCall != _mayCall) setState(() => _mayCall = mayCall);

            return answer;
          },
          none: (_, {required isNarrowed}) => t(
            isNarrowed
                ? 'noneFits'
                : _isPast
                ? 'nonePast'
                : 'none',
          ),
          row: (_) => const SizedBox.shrink(),
          leads: (context, rows, about) {
            final isWhole = rows.length >= (about.meta['total'] as num? ?? 0);
            final way = (tap: (String? link) => _tap(context, '$link'), isPast: _isPast);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                WhileUnderWay(isOn: rows.any((one) => one['state'] == 'open')),
                if (about.filters.isEmpty)
                  ..._led(rows, way, about.line(isCounted: !isWhole))
                else ...[
                  about.line(isCounted: true),
                  _days(context, rows, way, title: t(_isPast ? 'past' : 'coming')),
                ],
              ],
            );
          },
        ),
        if (!_isPast) _runNow(talk),
        _Elsewhere([
          for (final (words, link) in const [
            ('warRoom', '/strategy/decisions'),
            ('morning', '/strategy/office'),
          ])
            if (_tap(context, link) case final open?) (t(words), open),
        ]),
      ];
    },
  );

  /// The one that is on, or the next, at its table; or the one that was held last. The others grip into it, the search
  /// stands under both.
  List<Widget> _led(List<Json> rows, _Way way, Widget line) {
    final first = _isPast
        ? rows.where((one) => one['state'] == 'ended').firstOrNull
        : ['open', 'planned', 'asked']
              .map((state) => rows.where((one) => one['state'] == state).firstOrNull)
              .nonNulls
              .firstOrNull;
    if (first == null) return [line, _days(context, rows, way)];
    final others = [
      for (final one in rows)
        if (one != first) one,
    ];
    final undated = [
      for (final one in others)
        if (one['state'] == 'asked' && one['starts_at'] == null) one,
    ];
    final dated = [
      for (final one in others)
        if (!undated.contains(one)) one,
    ];
    Widget lead(Cuts? grip) => _isPast
        ? _HeldLast(first, tap: way.tap, grip: grip)
        : _AtTheTable(first, tap: way.tap, grip: grip);

    return [
      if (others.isEmpty)
        lead(null)
      else
        LedPair(
          isBeside: true,
          above: lead,
          below: (grip) => undated.isEmpty
              ? _days(context, dated, way, grip: grip)
              : _WithoutTime(undated, tap: way.tap, grip: grip),
        ),
      line,
      if (undated.isNotEmpty && dated.isNotEmpty) _days(context, dated, way),
    ];
  }

  Widget _days(BuildContext context, List<Json> rows, _Way way, {Cuts? grip, String? title}) {
    final strings = Strings.of(context);
    title ??= way.isPast ? talkPhone(strings, 'others') : talkSay(strings, 'meetings.comingDays');

    return Tile(
      grip: grip,
      title: grip == null ? title : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (grip != null) BesideGrip(grip, child: Headline(title)),
          MeetingDays(rows, tap: way.tap, usualState: way.isPast ? 'ended' : 'planned'),
        ],
      ),
    );
  }

  /// Those that run and are not the reader's, with no more than that they run.
  Widget _runNow(TalkRepository talk) => AsyncSection<List<Json>>(
    title: talkSay(Strings.of(context), 'pages.meetings'),
    load: talk.now,
    builder: (context, now) {
      final closed = now.where((one) => one['is_yours_to_open'] != true).length;

      return closed == 0
          ? const SizedBox.shrink()
          : QuietLine(Strings.of(context).plural('workforce.talk.meetings.closed', closed));
    },
  );
}

typedef _Way = ({Tap tap, bool isPast});

void Function(BuildContext)? _opens(Tap tap, Json meeting) => switch (tap('${meeting['to']}')) {
  final open? => (_) => open(),
  null => null,
};

/// The meeting that is on, or the one that is next: what it is about, and its table with a seat for everybody asked in.
class _AtTheTable extends StatelessWidget {
  const _AtTheTable(this.meeting, {required this.tap, this.grip});

  final Json meeting;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (key, at) = whenOf(meeting);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      about: kindOfMeeting(strings, meeting),
      onOpen: _opens(tap, meeting),
      openSays: '${meeting['subject'] ?? ''}',
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            NameText('${meeting['subject'] ?? ''}', style: context.type.headlineSmall),
            TableOfSeats(
              meeting,
              child: Builder(
                builder: (context) => Column(
                  spacing: Space.three,
                  children: [
                    Text(
                      stateWord(strings, StateOf.meeting, meeting['state']),
                      style: FigureSize.high.style(context),
                      textAlign: TextAlign.center,
                    ),
                    Text(
                      at == null
                          ? talkSay(strings, 'meetings.noTime')
                          : talkSay(strings, 'meetings.$key', {'when': momentInRow(context, at)}),
                      style: context.type.bodyMedium,
                      textAlign: TextAlign.center,
                    ),
                  ],
                ),
              ),
            ),
            AboveGrip(grip, child: _WhoAndHowMany(meeting)),
          ],
        ),
      ),
    );
  }
}

/// Who called it, with their face, and how many were asked in.
class _WhoAndHowMany extends StatelessWidget {
  const _WhoAndHowMany(this.meeting);

  final Json meeting;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (calledBy(strings, meeting) case final by?) Text(by, style: context.type.bodySmall),
        Text(asALine(askedIn(strings, meeting)), style: quiet),
      ],
    );
  }
}

/// The one that was held last: its day, what it was about, and a seat for everybody who was asked in.
class _HeldLast extends StatelessWidget {
  const _HeldLast(this.meeting, {required this.tap, this.grip});

  final Json meeting;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final day = dayOfMeeting(context, meeting);
    final when = momentInRow(context, meeting['ended_at']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      about: talkPhone(strings, 'heldLast'),
      onOpen: _opens(tap, meeting),
      openSays: '${meeting['subject'] ?? ''}',
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              spacing: Space.four,
              children: [
                if (day != null)
                  ExcludeSemantics(
                    child: Text(
                      '${int.parse(day.substring(8))}',
                      style: FigureSize.hero.style(context),
                    ),
                  ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (day != null)
                        Text(
                          weekdayOf(day, strings.locale.languageCode),
                          style: context.type.titleSmall,
                        ),
                      Text(
                        talkSay(strings, 'meetings.ended', {'when': when}),
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            NameText('${meeting['subject'] ?? ''}', style: context.type.headlineSmall),
            Seats(meeting, size: 26),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(kindOfMeeting(strings, meeting), style: context.type.bodySmall),
                  _WhoAndHowMany(meeting),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Asked for, and nobody has named an hour yet: whoever asked, and what for.
class _WithoutTime extends StatelessWidget {
  const _WithoutTime(this.meetings, {required this.tap, this.grip});

  final List<Json> meetings;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final head = Headline(talkSay(strings, 'meetings.noTime'));

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            for (final one in meetings)
              FacedRow(
                who: Somebody.from(one['asked_by'] ?? one['called_by']),
                name: '${one['subject'] ?? ''}',
                lines: [
                  calledBy(strings, one),
                  together(strings, [kindOfMeeting(strings, one), askedIn(strings, one)]),
                ],
                onTap: tap('${one['to']}'),
              ),
          ],
        ),
      ),
    );
  }
}

/// Strategic meetings have their own place, one press away.
class _Elsewhere extends StatelessWidget {
  const _Elsewhere(this.ways);

  final List<(String, VoidCallback)> ways;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.quiet,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          talkSay(Strings.of(context), 'meetings.strategic'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        Wrap(
          spacing: Space.four,
          children: [for (final (words, open) in ways) WordLink.on(words, onPressed: open)],
        ),
      ],
    ),
  );
}
