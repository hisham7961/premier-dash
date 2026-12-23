/// What the pages about people from outside are drawn with, on both sides of the door: the terms
/// somebody is engaged on, what was asked and what was answered, the notes, what was done, and a
/// link that is said once.
library;

import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show Choice;
import 'compliance_pieces.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';

EngagementsRepository engagementsOf(Desk desk) =>
    EngagementsRepository(desk.auth.api, desk.entityId);
RoomsRepository roomsOf(Desk desk) => RoomsRepository(desk.auth.api, desk.entityId);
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
const invitationSignals = {
  'open': Signal.info,
  'accepted': Signal.positive,
  'expired': Signal.warning,
};
const licenceSignals = {
  'current': Signal.positive,
  'not_begun': Signal.info,
  'ended': Signal.warning,
};
const reviewSignals = {'open': Signal.info, 'answered': Signal.positive};
const roomSignals = {'preparing': Signal.info, 'not_begun': Signal.info, 'open': Signal.positive};
const linkSignals = {'standing': Signal.positive};

/// Where something stands, in the server's own words.
StateChip stateOf(Strings strings, Json row, Map<String, Signal> signals) =>
    StateChip(nameOf(strings, row['state_label']) ?? '', signals['${row['state']}'] ?? Signal.none);

/// "From 1 March 2027 until 31 March 2027".
String daysOf(BuildContext context, Json row) {
  final formats = formatsOf(context);

  return Strings.of(context)('legal.adviser.days', {
    'from': isolated(formats.date('${row['from'] ?? ''}')),
    'until': isolated(formats.date('${row['until'] ?? ''}')),
  });
}

/// Who and when, for the foot of something somebody wrote.
String byAndAt(BuildContext context, Object? by, Object? at) => together(Strings.of(context), [
  if (by != null) named(by),
  if (at != null) isolated(formatsOf(context).dateTime('$at')),
]);

// ─── An engagement ───

/// What somebody is engaged for, what that opens to them and what stays shut. [choices] are the
/// server's lists, for the names; the adviser's own page is given them with the terms.
class TermsPanel extends StatelessWidget {
  const TermsPanel(this.terms, {super.key, required this.choices});

  final Json terms;
  final Json choices;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.adviser.terms.$key');

    final areas = namesAmong(strings, choices['areas'], terms['areas']);
    final open = namesAmong(strings, choices['categories'], terms['opens']);
    final shut = [
      for (final (_, name, _) in offered(
        strings,
        choices['categories'],
        only: (key) => !listOf(terms['opens']).contains(key),
      ))
        name,
    ];

    return Panel(
      title: t('title'),
      rows: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 6, 16, 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Fact(t('field'), nameOf(strings, terms['discipline_label']) ?? ''),
              Fact(t('days'), daysOf(context, terms)),
              Fact(t('parts'), formats.list(areas)),
              if (open.isNotEmpty) Fact(t('alsoOpen'), formats.list(open)),
              if (shut.isNotEmpty) Fact(t('shut'), formats.list(shut), quiet: true),
              Fact(t('copies'), t(terms['copies'] == true ? 'mayTake' : 'mayOnlyRead')),
            ],
          ),
        ),
      ],
    );
  }
}

/// Said over an engagement that is not one today: that it has not begun, that it is over, or that
/// it was ended early and why. Nothing where it stands.
class EngagementStanding extends StatelessWidget {
  const EngagementStanding(this.terms, {super.key, this.forTheAdviser = false});

  final Json terms;
  final bool forTheAdviser;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.adviser.standing.$key', args);
    final by = terms['ended_by'];

    return switch (terms['state']) {
      'standing' => const SizedBox.shrink(),
      'not_begun' => NoteBox(
        tone: Urgency.info,
        title: t('notBegun', {'on': isolated(formats.date('${terms['from'] ?? ''}'))}),
        lines: [t(forTheAdviser ? 'opensThen' : 'opensToThemThen')],
      ),
      final over => NoteBox(
        tone: forTheAdviser ? Urgency.warning : null,
        title: over == 'revoked'
            ? t('endedEarly', {'at': isolated(formats.dateTime('${terms['ended_at'] ?? ''}'))})
            : t('over', {'on': isolated(formats.date('${terms['until'] ?? ''}'))}),
        lines: [
          t(forTheAdviser ? 'opensNoLonger' : 'opensToThemNoLonger'),
          if (by != null) t('endedBy', {'by': named(by)}),
          if (terms['ended_because'] case final why?) isolated('$why'),
        ],
      ),
    };
  }
}

// ─── What was asked and what was answered ───

/// What a question is about, by the name it goes by. One that is gone keeps the name of its kind.
String subjectName(Strings strings, Object? subject) {
  final about = mapOf(subject);

  return inLanguage(strings, about['title'], about['title_ar']) ??
      nameOf(strings, about['kind_label']) ??
      strings('legal.shared.notRecorded');
}

/// Its kind, its time and its version, on one line.
String subjectLine(BuildContext context, Object? subject) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final about = mapOf(subject);
  String? day(String name) => about[name] == null ? null : isolated(formats.date('${about[name]}'));

  return together(strings, [
    if (about['title'] != null) nameOf(strings, about['kind_label']),
    if (about['period'] case final period?)
      isolated('$period')
    else if (day('from') case final from?)
      day('until') == null
          ? strings('legal.shared.starting', {'on': from})
          : daysOf(context, about),
    if (about['version'] case final version?)
      strings('legal.shared.version', {'v': isolated('$version')}),
    if (day('due_on') case final due?) strings('legal.adviser.review.dueOn', {'on': due}),
    if (about['gone'] == true) strings('legal.adviser.review.gone'),
  ]);
}

/// A question put to an adviser, as a line of a list.
class ReviewTile extends StatelessWidget {
  const ReviewTile(this.review, {super.key, required this.onTap});

  final Json review;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final wanted = review['wanted_by'];
    final verdict = nameOf(strings, review['verdict_label']);

    return RowTile(
      title: isolated(subjectName(strings, review['subject'])),
      quiet: review['state'] == 'withdrawn',
      chips: [
        verdict == null
            ? stateOf(strings, review, reviewSignals)
            : StateChip(verdict, review['verdict'] == 'queried' ? Signal.warning : Signal.positive),
      ],
      lines: [
        subjectLine(context, review['subject']),
        if (review['state'] == 'open' && wanted != null)
          strings('legal.adviser.review.wantedBy', {'on': isolated(formats.date('$wanted'))}),
        if (review['answered_at'] case final at?)
          strings('legal.adviser.review.answeredOn', {'at': isolated(formats.dateTime('$at'))}),
      ],
      onTap: onTap,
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
      lines: [
        nameOf(strings, request['kind_label']),
        if (needed != null && request['state'] == 'open')
          strings('legal.adviser.request.neededBy', {
            'on': isolated(formatsOf(context).date('$needed')),
          }),
      ],
      onTap: onTap,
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

    return PanelRow(
      children: [
        ProseText('${note['body'] ?? ''}', style: Theme.of(context).textTheme.bodyLarge),
        ProseText(byAndAt(context, note['written_by'], note['written_at']), style: small),
        if (note['privileged'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(strings('legal.adviser.note.privileged'), Signal.info),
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
            strings.or('admin.audit.actions.${row['action']}', '${row['action']}'),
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
Widget adviserLogTile(Strings strings, Json row) =>
    LogTile(row, more: [nameOf(strings, row['area_label']), saidIn(strings, row['why_text'])]);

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
}) => showModalBottomSheet<void>(
  context: context,
  isScrollControlled: true,
  isDismissible: false,
  enableDrag: false,
  useSafeArea: true,
  builder: (_) => LinkOnce(title: title, link: link, lines: lines),
);

class LinkOnce extends StatefulWidget {
  const LinkOnce({super.key, required this.title, required this.link, this.lines = const []});

  final String title;
  final String link;

  /// That nothing is sent, and what else has to be known before it is passed on.
  final List<String> lines;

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
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
        children: [
          Text(widget.title, style: theme.textTheme.titleLarge),
          for (final line in widget.lines) ...[
            const SizedBox(height: 6),
            ProseText(line, style: theme.textTheme.bodyMedium),
          ],
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: colors.muted.withValues(alpha: 0.08),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: colors.muted.withValues(alpha: 0.32)),
            ),
            // An address reads left to right whichever way the page runs.
            child: SelectableText(
              widget.link,
              textDirection: TextDirection.ltr,
              style: theme.textTheme.bodyMedium,
            ),
          ),
          const SizedBox(height: 14),
          if (_warned && !_copied) ...[
            Semantics(
              liveRegion: true,
              child: NoteBox(tone: Urgency.warning, lines: [strings('legal.link.uncopied')]),
            ),
            const SizedBox(height: 14),
          ],
          FilledButton.icon(
            onPressed: _copy,
            icon: Icon(_copied ? Icons.check_rounded : Icons.copy_rounded, size: 18),
            label: Semantics(
              liveRegion: _copied,
              child: Text(strings(_copied ? 'legal.link.copied' : 'legal.link.copy')),
            ),
          ),
          const SizedBox(height: 4),
          TextButton(
            onPressed: _leave,
            child: Text(strings(_warned && !_copied ? 'legal.link.closeAnyway' : 'app.close')),
          ),
        ],
      ),
    );
  }
}
