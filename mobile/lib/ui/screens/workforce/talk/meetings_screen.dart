/// The meetings of an office: what runs now, what is asked for or planned, and what was held, with its minutes.
/// Strategic ones are held in their own center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show calledWho;
import '../workforce_page.dart';
import 'call_meeting.dart';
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

class _MeetingsScreenState extends State<MeetingsScreen> {
  final _foot = FootActs();
  late bool _isPast = widget.start['part'] == 'past';
  bool _mayCall = false;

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
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final strings = Strings.of(context);
      final talk = TalkRepository(office.desk);
      String t(String key) => talkSay(strings, 'meetings.$key');
      final elsewhere = [
        for (final (words, link) in const [
          ('warRoom', '/strategy/decisions'),
          ('morning', '/strategy/office'),
        ])
          if (_tap(context, link) case final open?) LinkLine(t(words), open),
      ];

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
          title: t(_isPast ? 'past' : 'coming'),
          search: t('find'),
          start: {'q': ?widget.start['q']},
          ask: (narrowed, page) async {
            final answer = await talk.meetings({
              ...narrowed,
              'state': _isPast ? 'past' : 'coming',
            }, page);
            final mayCall = listOf(mapOf(answer['meta'])['may']).contains('call');
            if (mounted && mayCall != _mayCall) setState(() => _mayCall = mayCall);

            return answer;
          },
          none: (_, {required isNarrowed}) => t(
            isNarrowed
                ? 'noneFits'
                : _isPast
                ? 'nonePast'
                : 'none',
          ),
          head: (rows, _) => WhileUnderWay(isOn: rows.any((one) => one['state'] == 'open')),
          row: (row) => _MeetingRow(row, onTap: _tap(context, '${row['to']}')),
        ),
        if (!_isPast) _runNow(talk),
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [ProseText(t('strategic')), ...elsewhere],
          ),
        ),
      ];
    },
  );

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

/// One meeting in a line: what it is about, where it stands, when, who called or asked for it, and how many are
/// asked in.
class _MeetingRow extends StatelessWidget {
  const _MeetingRow(this.meeting, {required this.onTap});

  final Json meeting;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'meetings.$key', args);
    final state = meeting['state'];
    final (key, at) = switch (state) {
      'open' => ('since', meeting['opened_at']),
      'ended' => ('ended', meeting['ended_at']),
      'called_off' || 'declined' => ('closedAt', meeting['ended_at']),
      _ => ('starts', meeting['starts_at']),
    };
    final (asked, called) = (mapOrNull(meeting['asked_by']), mapOrNull(meeting['called_by']));
    final many = [
      for (final (count, key) in [
        (meeting['persons'], 'people'),
        (meeting['employees'], 'employees'),
      ])
        if (count case final num n when n > 0)
          strings.plural('workforce.talk.meetings.$key', n.toInt()),
    ];

    return RowTile(
      title: isolated('${meeting['subject'] ?? ''}'),
      onTap: onTap,
      quiet: const {'called_off', 'declined'}.contains(state),
      chips: [
        StateMark(StateOf.meeting, state),
        Text(
          talkSay(strings, 'meetingKinds.${meeting['kind']}'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
      lines: [
        if (at != null)
          t(key, {'when': momentOf(context, at)})
        else if (state == 'asked')
          t('noTime'),
        if (asked != null)
          t('askedBy', {'name': calledWho(strings, asked)})
        else if (called != null)
          t('calledBy', {'name': calledWho(strings, called)}),
        // It begins a line here, and not only the rest of a sentence.
        if (together(strings, many) case final line when line.isNotEmpty)
          line.replaceFirstMapped(RegExp('^[a-z]'), (first) => first[0]!.toUpperCase()),
      ],
    );
  }
}
