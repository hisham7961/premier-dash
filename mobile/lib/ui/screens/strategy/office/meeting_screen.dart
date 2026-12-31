/// The executive office: the morning meeting over a brief. The one that is open is shown, or the one a link
/// names, and otherwise the way to open one. A meeting is its holder's alone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/voice.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../assistant_screen.dart';
import '../../exports_screen.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asked_acts.dart';
import '../parts/asking.dart' show LinkStart;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_modules.dart' show numberIn;
import '../strategy_page.dart';
import 'brief_work.dart';
import 'meeting_answers.dart';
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
    hasSides: true,
    regions: (context, subject) => [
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
    shape: const LeadShape(),
    builder: (context, meetings) {
      final running = meetings.where((one) => one['ended_at'] == null).firstOrNull;
      final chosen = _chosen ?? shareOf(running?['id'])?.toInt();
      final earlier = meetings.where((one) => one['id'] != chosen).toList();
      final begins = running == null
          ? _Begin(desk: widget.desk, onOpened: _opened, isFirst: chosen == null)
          : null;
      final before = earlier.isEmpty ? null : _earlier(context, earlier);

      return chosen == null
          ? Sides([?begins, if (before != null) Aside(before)])
          : _Room(
              key: ValueKey('meeting $chosen'),
              id: chosen,
              desk: widget.desk,
              microphone: widget.microphone,
              onLeave: () => setState(() => _chosen = null),
              besides: [?begins, ?before],
            );
    },
  );

  Widget _earlier(BuildContext context, List<Json> earlier) => RowPanel(
    title: _t(context, 'earlier'),
    children: [
      ShortList(first: 3, [
        for (final one in earlier)
          EntryRow(
            name: sentence(context, mapOf(one['brief'])['title']) ?? '',
            about: _when(context, one),
            state: one['ended_at'] == null
                ? NewsMark(_t(context, 'running'), news: News.good)
                : null,
            goesOn: true,
            onTap: widget.desk.tap(
              context,
              '/strategy/office?meeting=${one['id']}&entity=${widget.desk.subject.company['id']}',
            ),
          ),
      ]),
    ],
  );
}

String _when(BuildContext context, Json meeting) => meeting['ended_at'] == null
    ? _t(context, 'opened', {'at': at(context, meeting['opened_at'])})
    : _t(context, 'ended', {'at': at(context, meeting['ended_at'])});

/// Opening one over the latest daily brief, or having that brief written first.
class _Begin extends StatefulWidget {
  const _Begin({required this.desk, required this.onOpened, required this.isFirst});

  final OfficeDesk desk;
  final Future<void> Function(Json meeting) onOpened;

  /// No meeting is in view, and beginning one is what the page is for.
  final bool isFirst;

  @override
  State<_Begin> createState() => _BeginState();
}

class _BeginState extends State<_Begin> with Acts {
  late String _language = Strings.of(context).locale.languageCode;

  Future<void> _open() =>
      act(() async => widget.onOpened(await widget.desk.repository.meet(_language)));

  @override
  Widget build(BuildContext context) => Tile(
    rank: widget.isFirst ? Rank.lead : Rank.usual,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (widget.isFirst) const QuestionsAhead(),
          Semantics(
            header: true,
            child: Text(
              _t(context, 'start'),
              style: widget.isFirst ? context.type.headlineSmall : context.type.titleSmall,
            ),
          ),
          ProseText(
            _t(context, 'startBody'),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
          Semantics(
            label: _t(context, 'language'),
            container: true,
            explicitChildNodes: true,
            child: Segments<String>(
              choices: [
                for (final one in const ['ar', 'en'])
                  (one, say(context, 'settings.languages.$one')),
              ],
              chosen: _language,
              isWide: true,
              onChoose: (language) => setState(() => _language = language),
            ),
          ),
          Act(
            _t(context, 'open'),
            kind: widget.isFirst ? ActKind.main : ActKind.usual,
            isUnderWay: busy,
            isWide: true,
            onPressed: _open,
          ),
          RefusalNote(refusals),
          if (refused?.problems.contains('no_brief_yet') ?? false)
            WriteBrief(desk: widget.desk, onWritten: _open),
        ],
      ),
    ),
  );
}

/// One meeting: the answers out of its brief, what waits gripping into them, asking on, and the reports beside it.
class _Room extends StatelessWidget {
  const _Room({
    super.key,
    required this.id,
    required this.desk,
    required this.microphone,
    required this.onLeave,
    required this.besides,
  });

  final int id;
  final OfficeDesk desk;
  final Microphone? microphone;
  final VoidCallback onLeave;

  /// Beginning another one, and the earlier ones.
  final List<Widget> besides;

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
    shape: const LeadShape(),
    builder: (context, meeting) => meeting == null
        ? Sides([
            Tile(
              child: Blank(
                sign: Signs.lock,
                title: _t(context, 'missing'),
                body: _t(context, 'missingBody'),
                act: Act(_t(context, 'toList'), onPressed: onLeave),
              ),
            ),
            for (final one in besides) Aside(one),
          ])
        : _whole(context, meeting),
  );

  Widget _whole(BuildContext context, Json meeting) {
    // It is an answer to one of the six, and what the reader has to do.
    final asked = rowsOf(meeting['answers'])
        .where(
          (one) =>
              howMany(one['waiting_count']) > 0 || howMany(one['parts_that_could_not_say']) > 0,
        )
        .firstOrNull;
    final waiting = {
      'first': asked?['waiting'],
      'count': asked?['waiting_count'],
      'has_more': asked?['waiting_has_more'],
      'parts_that_could_not_say': asked?['parts_that_could_not_say'],
    };
    final first = rowsOf(waiting['first']);
    final more = waiting['has_more'] == true;
    final much = '${countOf(context, howMany(waiting['count']))}${more ? '+' : ''}';
    Widget lead([Cuts? grip]) =>
        MeetingAnswers(meeting, desk: desk, over: _over(context, meeting), grip: grip);
    Widget foremost([Cuts? grip]) => Foremost(first.first, desk: desk, grip: grip, much: much);

    return Sides([
      if (first.isEmpty)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: foremost, share: 0.43)
      else ...[
        lead(),
        foremost(),
      ],
      if (asked != null && first.isEmpty) WaitingCard(waiting, desk: desk),
      Aside(_Talk(meeting, id: id, desk: desk, microphone: microphone)),
      if (first.length > 1)
        RowsCard(
          title: Strings.of(context)('strategy.phone.tower.after'),
          most: 3,
          foot: [
            SaidLines([
              sayMany(context, more ? 'waiting.allAndMore' : 'waiting.all', waiting['count'], {
                'shown': countOf(context, first.length),
              }),
              if (howMany(waiting['parts_that_could_not_say']) case final couldNot
                  when couldNot > 0)
                sayMany(context, 'waiting.couldNot', couldNot),
            ], isQuiet: true),
          ],
          rows: [for (final one in first.skip(1)) WaitingRow(one, desk: desk)],
        ),
      Aside(_Reports(meeting, id: id, desk: desk)),
      for (final one in besides) Aside(one),
      if (meeting['ended_at'] == null)
        Aside(_end(context, sentence(context, mapOf(meeting['brief'])['title']))),
    ]);
  }

  /// Whose brief it is over, with the way into it, and since when the meeting is open.
  Widget _over(BuildContext context, Json meeting) {
    final brief = mapOf(meeting['brief']);
    final isOpen = meeting['ended_at'] == null;

    return Builder(
      builder: (context) => Row(
        spacing: Space.two,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                ProseText(sentence(context, brief['title']) ?? '', style: context.type.labelLarge),
                ProseText(
                  _when(context, meeting),
                  style: context.type.bodySmall?.copyWith(
                    color: isOpen ? context.hues.teal.ink : context.shades.text2,
                  ),
                ),
              ],
            ),
          ),
          if (desk.tap(context, brief['link'] as String?) case final open?)
            RoundAct(Signs.paper, says: _t(context, 'inBrief'), onPressed: open),
        ],
      ),
    );
  }

  Widget _end(BuildContext context, String? over) => Tile(
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(_t(context, 'endBody'), style: context.type.bodySmall),
          ActBar(
            firm: false,
            first: askAct(
              _t(context, 'end'),
              // The page it was opened from lies under the sheet, so it says which meeting this is.
              body: [?over, _t(context, 'endBody')].join('\n'),
              asks: () async =>
                  (_) => const <FormAsk>[],
              send: (_) => desk.repository.end(id),
              done: _t(context, 'endedSaid'),
            ),
          ),
        ],
      ),
    ),
  );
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
    final voice = mapOf(widget.meeting['voice']);
    final asks = _mayAsk && _isReady;

    // It is a block of colour only while something can be asked there.
    return Tile(
      block: asks ? (hues) => hues.aqua : null,
      title: t('title'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (asks) ...[
              Act(
                t('placeholder'),
                kind: ActKind.bone,
                sign: Signs.sparkle,
                isWide: true,
                onPressed: () => _open(context),
              ),
              ProseText(t('note'), style: context.type.bodySmall),
            ] else
              ProseText(t(_mayAsk ? 'notReady' : 'closed'), style: context.type.bodyMedium),
            // What was asked and answered before can be read all the same.
            if (_mayAsk && !_isReady && _conversation != null)
              Act(Strings.of(context)('ask.openFull'), onPressed: () => _open(context)),
            if (asks && voice['hears'] != true)
              ProseText(t('noVoice'), style: context.type.bodySmall)
            else if (_mayAsk && voice['hears'] == true && voice['may_speak'] != true)
              ProseText(t('mayNotSpeak'), style: context.type.bodySmall),
          ],
        ),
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

    return RowPanel(
      title: _t(context, 'reports'),
      children: [
        if (reports.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: ProseText(_t(context, 'noReports'), style: context.type.bodySmall),
          )
        else
          for (final one in reports)
            EntryRow(
              name: isolated(nameOf(strings, one) ?? ''),
              about: beside(strings, [
                at(context, one['made_at']),
                '${one['format'] ?? ''}'.toUpperCase(),
              ]),
              lead: const SignMark(Signs.paper),
            ),
        if (gone > 0)
          ProseText(sayMany(context, 'office.reportsGone', gone), style: context.type.bodySmall),
        const SizedBox(height: Space.three),
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
        if (opensFiles && reports.isNotEmpty)
          EntryRow(
            name: _t(context, 'toReports'),
            goesOn: true,
            onTap: () =>
                openPage<void>(context, ExportsScreen(auth: desk.auth, filters: desk.filters)),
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

    final sent = await openSheet<bool>(
      page,
      title: _t(page, 'addReport'),
      about: _t(page, 'whichReport'),
      fits: true,
      builder: (_) => _Finished([
        for (final one in finished)
          (
            id: one.id,
            name: isolated(inLanguage(strings, one.name ?? one.report, one.nameAr) ?? one.report),
            format: one.format.toUpperCase(),
          ),
      ], lay: (report) => doneOrReadAgain(page, () => desk.repository.layBeside(id, report))),
    );
    if (sent == true && page.mounted) await settledOn(page, _t(page, 'added'));
  }
}

/// The finished reports of the reader. A press on one lays it beside the meeting.
class _Finished extends StatefulWidget {
  const _Finished(this.all, {required this.lay});

  final List<({int id, String name, String format})> all;
  final Future<void> Function(int report) lay;

  @override
  State<_Finished> createState() => _FinishedState();
}

class _FinishedState extends State<_Finished> with Acts {
  Future<void> _lay(int report) async {
    if (await act(() => widget.lay(report)) && mounted) Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    mainAxisSize: MainAxisSize.min,
    children: [
      RefusalNote(refusals),
      for (final one in widget.all)
        EntryRow(
          name: one.name,
          about: one.format,
          lead: const SignMark(Signs.paper),
          way: Signs.add,
          onTap: busy ? null : () => _lay(one.id),
        ),
    ],
  );
}
