/// The executive office: the morning meeting over a brief. The one that is open is shown, or the one a link
/// names, and otherwise the way to open one. A meeting is its holder's alone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/voice.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../assistant_screen.dart';
import '../../exports_screen.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asked_acts.dart';
import '../parts/asking.dart' show LinkStart;
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow;
import '../strategy_modules.dart' show numberIn;
import '../strategy_page.dart';
import 'brief_work.dart';
import 'office_parts.dart';
import 'write_brief.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'office.$key', args);

class OfficeScreen extends StatefulWidget {
  const OfficeScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.at = const {},
    this.microphone,
  });

  final AuthController auth;
  final FiltersController filters;

  /// `{'meeting': '3'}` where a link names one.
  final Map<String, String> at;

  /// Null means the phone's own.
  final Microphone? microphone;

  @override
  State<OfficeScreen> createState() => _OfficeScreenState();
}

class _OfficeScreenState extends State<OfficeScreen> {
  late final _start = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.office',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) => [
      ProseText(_t(context, 'subtitle'), style: Theme.of(context).textTheme.bodySmall),
      _Office(
        desk: OfficeDesk(auth: widget.auth, filters: widget.filters, subject: subject),
        named: numberIn(_start.of(subject), 'meeting'),
        microphone: widget.microphone,
      ),
    ],
  );
}

class _Office extends StatefulWidget {
  const _Office({required this.desk, required this.named, required this.microphone});

  final OfficeDesk desk;
  final int? named;
  final Microphone? microphone;

  @override
  State<_Office> createState() => _OfficeState();
}

class _OfficeState extends State<_Office> {
  /// The one a link named or that was opened here. Otherwise the one that is still open.
  late int? _chosen = widget.named;

  Future<void> _opened(Json meeting) async {
    if (!mounted) return;
    setState(() => _chosen = shareOf(meeting['id'])?.toInt());
    await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    load: widget.desk.repository.meetings,
    rows: 6,
    builder: (context, meetings) {
      final running = meetings.where((one) => one['ended_at'] == null).firstOrNull;
      final chosen = _chosen ?? shareOf(running?['id'])?.toInt();
      final earlier = meetings.where((one) => one['id'] != chosen).toList();

      return PartsBelow([
        if (chosen != null)
          _Room(
            key: ValueKey('meeting $chosen'),
            id: chosen,
            desk: widget.desk,
            microphone: widget.microphone,
            onLeave: () => setState(() => _chosen = null),
          ),
        if (running == null) _Begin(desk: widget.desk, onOpened: _opened),
        if (earlier.isNotEmpty)
          RowsCard(
            title: _t(context, 'earlier'),
            most: 5,
            rows: [
              for (final one in earlier)
                RowTile(
                  title: sentence(context, mapOf(one['brief'])['title']) ?? '',
                  chips: [
                    if (one['ended_at'] == null) StateChip(_t(context, 'running'), Signal.positive),
                  ],
                  lines: [_when(context, one)],
                  onTap: widget.desk.tap(
                    context,
                    '/strategy/office?meeting=${one['id']}'
                    '&entity=${widget.desk.subject.company['id']}',
                  ),
                ),
            ],
          ),
      ]);
    },
  );
}

String _when(BuildContext context, Json meeting) => meeting['ended_at'] == null
    ? _t(context, 'opened', {'at': at(context, meeting['opened_at'])})
    : _t(context, 'ended', {'at': at(context, meeting['ended_at'])});

/// Opening one over the latest daily brief, or having that brief written first.
class _Begin extends StatefulWidget {
  const _Begin({required this.desk, required this.onOpened});

  final OfficeDesk desk;
  final Future<void> Function(Json meeting) onOpened;

  @override
  State<_Begin> createState() => _BeginState();
}

class _BeginState extends State<_Begin> with Acts {
  late String _language = Strings.of(context).locale.languageCode;

  Future<void> _open() =>
      act(() async => widget.onOpened(await widget.desk.repository.meet(_language)));

  @override
  Widget build(BuildContext context) => SectionCard(
    title: _t(context, 'start'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(_t(context, 'startBody'), style: Theme.of(context).textTheme.bodySmall),
        ChoiceField(
          label: _t(context, 'language'),
          value: _language,
          required: true,
          choices: [
            for (final one in const ['ar', 'en'])
              (one, say(context, 'settings.languages.$one'), null),
          ],
          onChanged: (language) => setState(() => _language = language ?? _language),
        ),
        FilledButton(onPressed: busy ? null : _open, child: Text(_t(context, 'open'))),
        RefusalNote(refusals),
        if (refused?.problems.contains('no_brief_yet') ?? false)
          WriteBrief(desk: widget.desk, onWritten: _open),
      ],
    ),
  );
}

/// One meeting: whose brief it is over, asking on, the answers out of the brief, and the reports beside it.
class _Room extends StatelessWidget {
  const _Room({
    super.key,
    required this.id,
    required this.desk,
    required this.microphone,
    required this.onLeave,
  });

  final int id;
  final OfficeDesk desk;
  final Microphone? microphone;
  final VoidCallback onLeave;

  Future<Json?> _load() async {
    try {
      return await desk.repository.meeting(id);
    } on ApiException catch (cause) {
      if (cause.status == 404) return null;
      rethrow;
    }
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json?>(
    load: _load,
    rows: 6,
    panel: true,
    builder: (context, meeting) => meeting == null
        ? NoteBox(
            title: _t(context, 'missing'),
            lines: [_t(context, 'missingBody')],
            action: LinkLine(_t(context, 'toList'), onLeave),
          )
        : PartsBelow([
            _head(context, meeting),
            _Talk(meeting, id: id, desk: desk, microphone: microphone),
            for (final one in rowsOf(meeting['answers'])) ..._answer(context, one, meeting),
            _Reports(meeting, id: id, desk: desk),
          ]),
  );

  Widget _head(BuildContext context, Json meeting) {
    final brief = mapOf(meeting['brief']);
    final isOpen = meeting['ended_at'] == null;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            header: true,
            child: ProseText(
              sentence(context, brief['title']) ?? '',
              style: Theme.of(context).textTheme.titleLarge,
            ),
          ),
          if (isOpen)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateChip(_t(context, 'running'), Signal.positive),
            ),
          ProseText(_when(context, meeting), style: Theme.of(context).textTheme.bodySmall),
          if (desk.tap(context, brief['link'] as String?) case final open?)
            LinkLine(_t(context, 'inBrief'), open),
          if (isOpen)
            ActBar(
              firm: false,
              first: askAct(
                _t(context, 'end'),
                body: _t(context, 'endBody'),
                asks: () async =>
                    (_) => const <FormAsk>[],
                send: (_) => desk.repository.end(id),
                done: _t(context, 'endedSaid'),
              ),
            ),
        ],
      ),
    );
  }

  /// One of the six, answered out of the brief under the name of whoever looks after it. No model is
  /// needed for it.
  List<Widget> _answer(BuildContext context, Json one, Json meeting) {
    final brief = mapOf(meeting['brief']);
    final more = howMany(one['more']);
    final said = sentence(context, one['said']);
    final waiting = {
      'first': one['waiting'],
      'count': one['waiting_count'],
      'has_more': one['waiting_has_more'],
      'parts_that_could_not_say': one['parts_that_could_not_say'],
    };

    return [
      RowsCard(
        title: sentence(context, one['question']) ?? '',
        note: sentence(context, one['voice_name']),
        head: [
          if (said != null) ProseText(said),
          if (mapOrNull(one['not_known']) case final open?) NotKnownNote(open),
        ],
        rows: pointsOf(context, brief, rowsOf(one['facts']), desk),
        foot: [if (more > 0) ProseText(sayMany(context, 'office.more', more))],
      ),
      if (howMany(one['waiting_count']) > 0 || howMany(one['parts_that_could_not_say']) > 0)
        WaitingCard(waiting, desk: desk),
    ];
  }
}

/// Asking on, typed or spoken, in a conversation of the reader's own with the one assistant, about this
/// company and the days of the brief. The meeting keeps only which conversation that is. Where it cannot be
/// asked, or not by voice, it says why.
class _Talk extends StatefulWidget {
  const _Talk(this.meeting, {required this.id, required this.desk, required this.microphone});

  final Json meeting;
  final int id;
  final OfficeDesk desk;
  final Microphone? microphone;

  @override
  State<_Talk> createState() => _TalkState();
}

class _TalkState extends State<_Talk> {
  /// Whether the assistant can answer at all. Nothing is closed on a guess.
  bool _isReady = true;

  /// The conversation the meeting took last, by the meeting. An answer can come after the reader went back and
  /// the meeting was read again, and the next question still goes on in it.
  (int, int)? _taken;

  int? get _conversation => switch (_taken) {
    (final meeting, final taken) when meeting == widget.id => taken,
    _ => shareOf(widget.meeting['conversation_id'])?.toInt(),
  };

  Json get _asks => mapOf(widget.meeting['asks']);
  bool get _mayAsk => _asks['may_ask'] == true;

  @override
  void initState() {
    super.initState();
    if (_mayAsk) _askWhetherReady();
  }

  Future<void> _askWhetherReady() async {
    try {
      final status = await widget.desk.auth.assistant.status();
      if (mounted) setState(() => _isReady = status.ready);
    } on ApiException {
      // It is said where a question is asked, if it still holds then.
    }
  }

  Future<void> _open(BuildContext page) async {
    final desk = widget.desk;
    final meeting = widget.id;
    final brief = mapOf(widget.meeting['brief']);
    final messenger = ScaffoldMessenger.of(page);
    final notKept = say(page, 'talk.notKept');

    await openPage<void>(
      page,
      ConversationScreen(
        auth: desk.auth,
        filters: desk.filters,
        conversation: _conversation,
        microphone: widget.microphone,
        about: ConversationAbout(
          context: {
            ...mapOf(_asks['context']),
            'range': {'preset': 'custom', 'start': brief['from'], 'end': brief['to']},
          },
          title: say(page, 'talk.title'),
          opener: say(page, 'talk.start'),
          goneTitle: say(page, 'talk.gone'),
          goneBody: say(page, 'talk.goneBody'),
          mayListen: mapOf(widget.meeting['voice'])['may_speak'] == true,
          keep: (conversation) async {
            try {
              await desk.repository.keepConversation(meeting, conversation);
              if (mounted) setState(() => _taken = (meeting, conversation));

              return true;
            } on ApiException {
              if (messenger.mounted) messenger.showSnackBar(SnackBar(content: Text(notKept)));

              return false;
            }
          },
        ),
      ),
    );
    if (page.mounted) await SectionedPage.refresh(page);
  }

  @override
  Widget build(BuildContext context) {
    String t(String key) => say(context, 'talk.$key');
    final small = Theme.of(context).textTheme.bodySmall;
    final voice = mapOf(widget.meeting['voice']);

    return SectionCard(
      title: t('title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          if (!_mayAsk)
            ProseText(t('closed'), style: small)
          else ...[
            ProseText(t('note'), style: small),
            if (_isReady)
              FilledButton(onPressed: () => _open(context), child: Text(t('placeholder')))
            else ...[
              NoteBox(tone: Urgency.warning, lines: [t('notReady')]),
              // What was asked and answered before can be read all the same.
              if (_conversation != null)
                OutlinedButton(
                  onPressed: () => _open(context),
                  child: Text(Strings.of(context)('ask.openFull')),
                ),
            ],
            if (voice['hears'] != true)
              ProseText(t('noVoice'), style: small)
            else if (voice['may_speak'] != true)
              ProseText(t('mayNotSpeak'), style: small),
          ],
        ],
      ),
    );
  }
}

/// Reports of the reader's own that lie beside the meeting: finished ones, and the brief itself as a file.
class _Reports extends StatelessWidget {
  const _Reports(this.meeting, {required this.id, required this.desk});

  final Json meeting;
  final int id;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final reports = rowsOf(meeting['reports']);
    final gone = howMany(meeting['reports_gone']);
    final opensFiles = desk.auth.opensPage('exports');
    final acts = [
      if (opensFiles) PageAct.asking(_t(context, 'addReport'), _add),
      if (desk.mayTakeAlong)
        PageAct.taking(_t(context, 'makeFile'), (page) async {
          // At once beside the meeting it was made in.
          final later = await takeAlong(
            page,
            mapOf(meeting['brief']),
            desk,
            'pdf',
            made: (report) => desk.repository.layBeside(id, howMany(report)),
          );
          if (!page.mounted) return null;
          if (later != null) sayDone(page, later);
          await SectionedPage.refresh(page);

          return null;
        }),
    ];

    return RowsCard(
      title: _t(context, 'reports'),
      empty: _t(context, 'noReports'),
      rows: [
        for (final one in reports)
          RowTile(
            title: isolated(nameOf(strings, one) ?? ''),
            lines: [
              [
                at(context, one['made_at']),
                '${one['format'] ?? ''}'.toUpperCase(),
              ].join(strings.isArabic ? '، ' : ', '),
            ],
          ),
      ],
      foot: [
        if (gone > 0)
          ProseText(
            sayMany(context, 'office.reportsGone', gone),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
        if (opensFiles && reports.isNotEmpty)
          LinkLine(
            _t(context, 'toReports'),
            () => openPage<void>(context, ExportsScreen(auth: desk.auth, filters: desk.filters)),
          ),
      ],
    );
  }

  Future<void> _add(BuildContext page) async {
    final strings = Strings.of(page);
    final there = {for (final one in rowsOf(meeting['reports'])) one['id']};
    final finished = [
      for (final one in (await desk.auth.exports.catalogue()).recent)
        if (one.status == 'completed' && one.revoked == null && !there.contains(one.id)) one,
    ];
    if (!page.mounted) return;
    if (finished.isEmpty) return sayDone(page, _t(page, 'noneFinished'));

    final sent = await showSheet<bool>(
      page,
      FormSheet(
        title: _t(page, 'addReport'),
        action: _t(page, 'addReport'),
        asks: (_) => [
          FormAsk.choice('export_id', _t(page, 'whichReport'), required: true, [
            for (final one in finished)
              (
                '${one.id}',
                isolated(inLanguage(strings, one.name ?? one.report, one.nameAr) ?? one.report),
                one.format.toUpperCase(),
              ),
          ]),
        ],
        send: (answers) async {
          await doneOrReadAgain(
            page,
            () => desk.repository.layBeside(id, int.parse('${answers['export_id']}')),
          );

          return true;
        },
      ),
    );
    if (sent == true && page.mounted) await settledOn(page, _t(page, 'added'));
  }
}
