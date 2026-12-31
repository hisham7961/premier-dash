/// What the pages about people from outside are drawn with, on both sides of the door: the terms
/// somebody is engaged on, what was asked and what was answered, the notes, what was done, and a
/// link that is said once.
library;

import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show periodName;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show Choice;
import 'compliance_pieces.dart';
import 'form_asks.dart' show today;
import 'paper_pieces.dart';
import 'searched_list.dart';

EngagementsRepository engagementsOf(Desk desk) => EngagementsRepository(desk.auth.api, desk.listed);
RoomsRepository roomsOf(Desk desk) => RoomsRepository(desk.auth.api, desk.listed);
PortalRepository portalOf(Desk desk) => PortalRepository(desk.auth.api, desk.entityId);

// ─── Words the server sends ───

/// A sentence the server sent in both languages, as `{text, text_ar}`.
String? saidIn(Strings strings, Object? said) {
  final both = mapOf(said);

  return inLanguage(strings, both['text'], both['text_ar']);
}

/// What the server offers to choose from, each `{key, name, name_ar}` and, where a name is not
/// enough, what it means.
List<Choice> offered(Strings strings, Object? choices, {bool Function(String key)? only}) => [
  for (final one in rowsOf(choices))
    if (only == null || only('${one['key']}'))
      (
        '${one['key']}',
        nameOf(strings, one) ?? '${one['key']}',
        inLanguage(strings, one['means'], one['means_ar']),
      ),
];

/// The names of the [keys] among what the server offers.
List<String> namesAmong(Strings strings, Object? choices, Object? keys) => [
  for (final (key, name, _) in offered(strings, choices))
    if (listOf(keys).contains(key)) name,
];

const engagementSignals = {'standing': Signal.positive, 'not_begun': Signal.info};
const invitationSignals = {'open': Signal.info, 'expired': Signal.warning, 'ended': Signal.warning};

/// A licence was shown to somebody here and confirmed by nobody, so none of them is an all-clear.
const licenceSignals = {'not_begun': Signal.info, 'ended': Signal.warning};
const verdictSignals = {'queried': Signal.warning, 'accepted': Signal.positive};
const roomSignals = {'preparing': Signal.info, 'not_begun': Signal.info, 'open': Signal.positive};
const linkSignals = {'standing': Signal.positive};

/// Where something stands, in the server's own words.
StateChip stateOf(Strings strings, Json row, Map<String, Signal> signals) =>
    StateChip(nameOf(strings, row['state_label']) ?? '', signals['${row['state']}'] ?? Signal.none);

/// Where a question to an adviser stands: what they said of it, or whom it waits for. [own] is how
/// the adviser reads that, as something for them to do.
StateChip reviewState(Strings strings, Json review, {bool own = false}) {
  if (nameOf(strings, review['verdict_label']) case final verdict?) {
    return StateChip(verdict, verdictSignals['${review['verdict']}'] ?? Signal.none);
  }

  return own && review['may_answer'] == true
      ? StateChip(strings('legal.portal.reviews.yours'), Signal.warning)
      : stateOf(strings, review, const {'open': Signal.info});
}

/// The day an answer is wanted by. One that passed while it is still awaited stands out.
SaidText wantedBy(BuildContext context, String key, Object day, {required bool waits}) => SaidText((
  text: Strings.of(context)(key, {'date': isolated(formatsOf(context).date('$day'))}),
  tone: waits && '$day'.compareTo(today()) < 0 ? Urgency.danger : null,
));

/// Where a room stands. One that nobody has agreed to yet, and somebody was asked about, waits: that
/// says more than that it is being put together.
StateChip roomState(Strings strings, Json room, {required bool waits}) =>
    waits && room['released_at'] == null
    ? StateChip(strings('legal.adviser.waitsForApproval'), Signal.warning)
    : stateOf(strings, room, roomSignals);

/// The clock a room closes by, as people call it: "Kuwait Time" and not "Asia/Kuwait".
String clockOf(Strings strings, Json from) =>
    isolated(nameOf(strings, from['zone_label']) ?? '${from['zone'] ?? ''}');

/// The field somebody is engaged for and its days, on one line.
String fieldAndDays(BuildContext context, Json row, {String? field}) =>
    together(Strings.of(context), [
      field ?? nameOf(Strings.of(context), row['discipline_label']),
      formatsOf(context).range('${row['from'] ?? ''}', '${row['until'] ?? ''}'),
    ]);

/// "From 1 March 2027 until 31 March 2027", where a line begins with it.
String daysOf(BuildContext context, Json row) {
  final formats = formatsOf(context);

  return Strings.of(context)('legal.adviser.between', {
    'from': isolated(formats.date('${row['from'] ?? ''}')),
    'until': isolated(formats.date('${row['until'] ?? ''}')),
  });
}

/// Who and when, for the foot of something somebody wrote.
String byAndAt(BuildContext context, Object? by, Object? at) => together(Strings.of(context), [
  if (by != null) named(by),
  if (at != null) isolated(formatsOf(context).dateTime('$at')),
]);

/// Whether they have come in, so that there is an account to say something of.
bool hasOpened(Json adviser) => switch (mapOrNull(adviser['invitation'])) {
  null => true,
  final invitation => invitation['state'] == 'accepted',
};

// ─── An engagement ───

/// What an engagement opens, beside what it leaves closed. Both are said: a list of what is open
/// says nothing about the rest. [choices] are the server's lists, for the names.
class TermsPanel extends StatelessWidget {
  const TermsPanel(
    this.terms, {
    super.key,
    required this.choices,
    this.forTheAdviser = false,
    this.isLed = false,
  });

  final Json terms;
  final Json choices;
  final bool forTheAdviser;

  /// The field and the days lead the page already.
  final bool isLed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.adviser.$key');

    List<String> parts({required bool opened}) => [
      for (final (list, given) in [('areas', 'areas'), ('categories', 'opens')])
        for (final (_, name, _) in offered(
          strings,
          choices[list],
          only: (key) => listOf(terms[given]).contains(key) == opened,
        ))
          name,
      if ((terms['copies'] == true) == opened) t('copies'),
    ];

    final isOver = const {'ended', 'revoked'}.contains(terms['state']);
    final opened = _Parts(
      t(isOver ? 'opened' : 'opens'),
      parts(opened: true),
      opened: true,
      isOver: isOver,
    );
    final closed = _Parts(
      t(isOver ? 'stayedClosed' : 'staysClosed'),
      parts(opened: false),
      opened: false,
      none: t('nothingClosed'),
    );

    return Tile(
      title: strings(
        forTheAdviser
            ? 'legal.portal.scope'
            : isOver
            ? 'legal.adviser.scopeWas'
            : 'legal.adviser.scope',
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (!isLed) ...[
            Fact(t('engage.field'), nameOf(strings, terms['discipline_label']) ?? ''),
            Fact(t('daysOf'), daysOf(context, terms)),
          ],
          // Beside each other while a name has room there, so that both sides of the door are seen at once.
          LayoutBuilder(
            builder: (context, room) =>
                room.maxWidth / MediaQuery.textScalerOf(context).scale(1) < 280
                ? Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.four,
                    children: [opened, closed],
                  )
                : Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.four,
                    children: [
                      Expanded(child: opened),
                      Expanded(child: closed),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

/// The parts on one side of the door: a whole mark for what may be assigned, an open one for what stays closed.
class _Parts extends StatelessWidget {
  const _Parts(this.label, this.names, {required this.opened, this.none, this.isOver = false});

  final String label;
  final List<String> names;
  final bool opened;

  /// What is said where there is no such part.
  final String? none;

  /// Nothing is open any more.
  final bool isOver;

  @override
  Widget build(BuildContext context) {
    final style = context.type.bodyMedium?.copyWith(color: opened ? null : context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(label, style: context.type.labelLarge),
        for (final name in names)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: SizedBox.square(
                  dimension: Space.three,
                  child: DecoratedBox(
                    decoration: opened && !isOver
                        ? bead(context, context.hues.orchid.hue)
                        : bead(context, null, edge: context.shades.text3, width: 1.5),
                  ),
                ),
              ),
              Expanded(child: ProseText(name, style: style)),
            ],
          ),
        if (names.isEmpty && none != null) ProseText(none!, style: style),
      ],
    );
  }
}

/// Said to the adviser over an engagement that is not one today: that it has not begun, that it is over, or that it was
/// ended early. Nothing where it stands.
class EngagementStanding extends StatelessWidget {
  const EngagementStanding(this.terms, {super.key});

  final Json terms;

  @override
  Widget build(BuildContext context) {
    if (terms['state'] == 'standing') return const SizedBox.shrink();
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, String date) => strings('legal.portal.closed.$key', {'date': date});
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));

    return NoteBox(
      tone: Urgency.info,
      title: strings('legal.portal.closed.title'),
      lines: switch (terms['state']) {
        'not_begun' => [t('notBegun', day(terms['from']))],
        'revoked' => [
          t('revoked', isolated(formats.dateTime('${terms['ended_at'] ?? ''}'))),
          strings('legal.portal.closed.kept'),
        ],
        _ => [t('ended', day(terms['until'])), strings('legal.portal.closed.kept')],
      },
    );
  }
}

// ─── What was asked and what was answered ───

/// What a question is about, by the name it goes by. One that is gone keeps no name of its own.
String subjectName(Strings strings, Object? subject) {
  final about = mapOf(subject);
  final kind = nameOf(strings, about['kind_label']) ?? strings('legal.shared.notRecorded');

  return inLanguage(strings, about['title'], about['title_ar']) ??
      (about['gone'] == true ? strings('legal.adviser.gone', {'kind': kind}) : kind);
}

/// Its kind, its time and its version, on one line; for a file, the moment it was made and its
/// format. A version keeps its number beside it where the line runs over.
String subjectLine(BuildContext context, Object? subject) =>
    lineAbout(Strings.of(context), formatsOf(context), subject);

/// The same for what arrives after the page asked for it.
String lineAbout(Strings strings, Formats formats, Object? subject) {
  final about = mapOf(subject);
  String? day(String name) => about[name] == null ? null : isolated(formats.date('${about[name]}'));

  return together(strings, [
    if (about['title'] != null) nameOf(strings, about['kind_label']),
    if (about['version'] case final version?)
      byItsNumber(strings('legal.adviser.version', {'version': isolated('$version')})),
    if (about['period'] case final period?)
      periodName(strings, period)
    else if (day('from') case final from?)
      day('until') == null
          ? strings('legal.adviser.startsOn', {'date': from})
          : formats.range('${about['from']}', '${about['until']}'),
    if (day('due_on') case final due?) strings('legal.adviser.due', {'date': due}),
    if (about['made_at'] case final at?) isolated(formats.dateTime('$at')),
    if (about['format'] case final format?) isolated('$format'.toUpperCase()),
  ]);
}

/// Who answered and when. Null for what nobody has answered. [own] is said to the one who did.
String? answeredBy(BuildContext context, Object? who, Object? at, {bool own = false}) => at == null
    ? null
    : Strings.of(context)(own ? 'legal.portal.reviews.answered' : 'legal.adviser.answeredBy', {
        'who': named(who),
        'date': isolated(formatsOf(context).dateTime('$at')),
      });

/// A question put to an adviser, as a line of a list.
class ReviewTile extends StatelessWidget {
  const ReviewTile(this.review, {super.key, required this.onTap, this.own = false});

  final Json review;
  final VoidCallback onTap;

  /// It is read by the adviser it was put to.
  final bool own;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final wanted = review['wanted_by'];

    return RowTile(
      title: isolated(subjectName(strings, review['subject'])),
      quiet: review['state'] == 'withdrawn',
      chips: [reviewState(strings, review, own: own)],
      lines: [
        subjectLine(context, review['subject']),
        ?answeredBy(context, mapOf(review['adviser'])['name'], review['answered_at'], own: own),
      ],
      onTap: onTap,
      children: [
        if (review['state'] == 'open' && wanted != null)
          wantedBy(context, 'legal.adviser.wantedBy', wanted as Object, waits: true),
      ],
    );
  }
}

/// Something an adviser asked the business for, as a line of a list. What waits on whoever reads
/// it is the one that wants attention.
class RequestTile extends StatelessWidget {
  const RequestTile(this.request, {super.key, required this.onTap, required this.waitsOn});

  final Json request;
  final VoidCallback onTap;

  /// The state in which it is the reader's turn: `open` for the business, `answered` for whoever
  /// asked.
  final String waitsOn;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final needed = request['needed_on'];

    return RowTile(
      title: written('${request['title'] ?? ''}'),
      quiet: const {'closed', 'withdrawn'}.contains(request['state']),
      chips: [
        stateOf(strings, request, {waitsOn: Signal.warning}),
      ],
      lines: [nameOf(strings, request['kind_label'])],
      onTap: onTap,
      children: [
        if (needed != null && request['state'] == 'open')
          wantedBy(context, 'legal.adviser.neededOn', needed as Object, waits: true),
      ],
    );
  }
}

/// A note as it was written, and who wrote it.
class NoteTile extends StatelessWidget {
  const NoteTile(this.note, {super.key, this.acts = const [], this.done});

  final Json note;
  final List<RecordAct> acts;

  /// As on [ActRow].
  final Future<void> Function(Object answer)? done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final body = '${note['body'] ?? ''}';

    return PanelRow(
      children: [
        // It runs over lines of its own, in the language it was written in.
        Text(
          isolateFiguresInProse(body),
          textDirection: directionOf(body),
          style: Theme.of(context).textTheme.bodyLarge,
        ),
        ProseText(
          strings(
            note['by_the_adviser'] == true
                ? 'legal.adviser.note.byAdviser'
                : 'legal.adviser.note.by',
            {
              'who': named(note['written_by']),
              'at': isolated(formatsOf(context).dateTime('${note['written_at'] ?? ''}')),
            },
          ),
          style: small,
        ),
        if (note['privileged'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(strings('legal.document.privileged.chip'), Signal.info),
          ),
        if (acts.isNotEmpty) ActRow(acts, done: done),
      ],
    );
  }
}

/// Rows that are read once in a while, behind the line that counts them.
class FoldedRows extends StatelessWidget {
  const FoldedRows({super.key, required this.title, required this.rows});

  final String title;
  final List<Widget> rows;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Folded(
      title: title,
      flush: true,
      children: [
        for (final row in rows) ...[const Divider(), row],
      ],
    ),
  );
}

// ─── What was done ───

/// A line of what was done: the act, who did it, and what is worth knowing beside.
class LogTile extends StatelessWidget {
  const LogTile(this.row, {super.key, this.more = const [], this.who});

  final Json row;

  /// What the act was about, or why something was refused.
  final List<String?> more;

  /// Who did it, where that is more than a name.
  final String? who;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 9),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          ProseText(
            strings.or('admin.audit.actions.${row['action']}', strings('legal.adviser.log.other')),
            style: theme.textTheme.bodyLarge,
          ),
          for (final line in more.nonNulls)
            if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodyMedium),
          ProseText(
            who == null
                ? byAndAt(context, row['by'] ?? strings('legal.frame.byItself'), row['at'])
                : together(strings, [who, byAndAt(context, null, row['at'])]),
            style: theme.textTheme.bodySmall,
          ),
        ],
      ),
    );
  }
}

/// A line of an adviser's log: which part of the center it was about, and what they were told where
/// they were turned away.
Widget adviserLogTile(Strings strings, Json row) => LogTile(
  row,
  more: [
    nameOf(strings, row['area_label']),
    if (row['why'] case final why?) strings.or('legal.adviser.log.why.$why', ''),
  ],
);

/// What was done, page after page. It is asked for once somebody opens it.
class LogPart extends StatelessWidget {
  const LogPart({super.key, required this.load, required this.row});

  final Future<Json> Function(int page) load;
  final Widget Function(Json row) row;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => load(1),
    rows: 4,
    builder: (context, first) => PagedRows(
      first: first,
      page: load,
      row: row,
      empty: StateBlock(
        state: LoadState.empty,
        body: Strings.of(context)('legal.adviser.log.none'),
      ),
    ),
  );
}

/// The digest of a version or a file, under what it is of. It is compared with another and never
/// read, so it can be selected.
class DigestFact extends StatelessWidget {
  const DigestFact(this.label, this.digest, {super.key});

  final String label;
  final String digest;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Text(label, style: theme.textTheme.bodyMedium),
          SelectableText(
            digest,
            textDirection: TextDirection.ltr,
            style: theme.textTheme.bodySmall,
          ),
        ],
      ),
    );
  }
}

// ─── A link that is said once ───

/// Shows a link nobody can be shown again, to be copied and passed on by whoever made it. It is put
/// away by its own button, so that a slip of the finger does not lose it.
Future<void> showLinkOnce(
  BuildContext context, {
  required String title,
  required String link,
  List<String> lines = const [],
  Widget? beside,
}) => openBareSheet<void>(
  context: context,
  isScrollControlled: true,
  isDismissible: false,
  enableDrag: false,
  useSafeArea: true,
  builder: (_) => LinkOnce(title: title, link: link, lines: lines, beside: beside),
);

class LinkOnce extends StatefulWidget {
  const LinkOnce({
    super.key,
    required this.title,
    required this.link,
    this.lines = const [],
    this.beside,
  });

  final String title;
  final String link;

  /// That nothing is sent, and what else has to be known before it is passed on.
  final List<String> lines;

  /// What is told once beside it.
  final Widget? beside;

  @override
  State<LinkOnce> createState() => _LinkOnceState();
}

class _LinkOnceState extends State<LinkOnce> {
  bool _copied = false;

  /// Said to whoever is about to lose it. The second time they are taken at their word.
  bool _warned = false;

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.link));
    if (mounted) setState(() => _copied = true);
  }

  void _leave() {
    if (_copied || _warned) return Navigator.of(context).pop();
    setState(() => _warned = true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // The cross of the head and the way back of the phone ask first as well.
    return PopScope(
      canPop: _copied || _warned,
      onPopInvokedWithResult: (hasLeft, _) {
        if (!hasLeft) setState(() => _warned = true);
      },
      child: SheetFrame(
        title: widget.title,
        isHeld: true,
        acts: [
          Act(
            strings(_warned && !_copied ? 'legal.link.closeAnyway' : 'app.close'),
            kind: ActKind.plain,
            harms: _warned && !_copied,
            onPressed: _leave,
          ),
        ],
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // The link is what the sheet is for, so it leads with the act that keeps it.
            Tile(
              rank: Rank.lead,
              child: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [
                    // An address reads left to right whichever way the page runs.
                    SelectableText(
                      widget.link,
                      textDirection: TextDirection.ltr,
                      style: context.type.titleMedium,
                    ),
                    Semantics(
                      liveRegion: _copied,
                      child: Act(
                        strings(_copied ? 'app.copied' : 'legal.link.copy'),
                        kind: ActKind.main,
                        sign: _copied ? Signs.check : Signs.copy,
                        isWide: true,
                        onPressed: _copy,
                      ),
                    ),
                  ],
                ),
              ),
            ),
            if (_warned && !_copied)
              Semantics(
                liveRegion: true,
                child: NewsMark(strings('legal.link.uncopied'), news: News.watch),
              ),
            ?widget.beside,
            for (final line in widget.lines) ProseText(line, style: context.type.bodyMedium),
          ],
        ),
      ),
    );
  }
}
