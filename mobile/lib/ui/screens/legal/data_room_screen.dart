/// One room of papers for somebody outside: whether anybody has agreed to it going out, what is in
/// it, who holds a link to it, and what was done through each.
///
/// What a room cannot do stands above its links, and is said again before one is made.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart';
import 'approvals_screen.dart';
import 'compliance_pieces.dart';
import 'data_room_acts.dart';
import 'document_screen.dart';
import 'paper_pieces.dart';

class DataRoomScreen extends StatelessWidget {
  const DataRoomScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.modules.dataRoom'),
      load: () => roomsOf(desk).one(id),
      // Everything it needs to be written in arrives with it.
      words: () async => const {},
      open: (id) => DataRoomScreen(desk: desk, id: id),
      notFound: (title: strings('legal.room.notFound'), body: strings('legal.room.notFoundBody')),
      next: (context, room, _) => _Room(desk, room).next(context),
      regions: (context, room, _) => _Room(desk, room).regions(context),
    );
  }
}

class _Room {
  const _Room(this.desk, this.room);

  final Desk desk;
  final Json room;

  int get _id => idOf(room['id']);
  Json get _meta => mapOf(room['meta']);
  Json? get _waiting => mapOrNull(room['waiting']);
  bool get _live => roomIsLive(room);
  bool get _released => room['released_at'] != null;

  /// A room is put together, then agreed to, then opened to somebody.
  RecordAct? next(BuildContext context) {
    final strings = Strings.of(context);
    if (!_live) return null;

    final papers = rowsOf(room['documents']);
    if (papers.isEmpty) {
      return RecordAct.asking(
        strings('legal.room.paper.putIn'),
        () => putInSheet(context, desk, room),
        primary: true,
      );
    }
    if (_waiting == null && notReleased(room).isNotEmpty) {
      return RecordAct.asking(
        strings('legal.room.${releaseOf(room)}'),
        () => releaseSheet(context, desk, room),
        primary: true,
      );
    }

    return _released
        ? RecordAct(
            strings('legal.room.link.make'),
            () => makeRoomLink(context, desk, room),
            primary: true,
          )
        : null;
  }

  List<Widget> regions(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.room.$key', args);

    return [
      RecordHead(
        title: '${room['name'] ?? ''}',
        lines: [
          t('for', {'recipient': named(room['recipient'])}),
          isolated('${room['purpose'] ?? ''}'),
        ],
      ),
      _standing(context),
      // Above what is shared, so that it was read before a paper is put in or a link is made.
      if (_live)
        NoteBox(
          tone: Urgency.warning,
          title: t('limits'),
          lines: [?saidIn(strings, _meta['limits'])],
        ),
      _papers(context),
      _links(context),
      FoldedParts([
        (
          title: t('proof.title'),
          said: t('proof.about'),
          children: [_Proof(desk: desk, room: _id)],
        ),
        (
          title: t('log.title'),
          said: null,
          children: [
            LogPart(
              load: (page) => roomsOf(desk).log(_id, page: page),
              row: (row) => _logged(context, row),
            ),
          ],
        ),
      ]),
      if (_live)
        Panel(
          title: t('end.title'),
          note: t('end.note'),
          foot: ActRow([RecordAct.asking(t('end.title'), () => endRoomSheet(strings, desk, room))]),
        ),
    ];
  }

  /// What was released stays open while more is asked for: more papers, a later day, or both.
  List<String> _alsoAsked(Json? waiting) {
    if (waiting == null || !_released) return const [];
    final later = waiting['until'] != null && waiting['until'] != room['until'];

    return [
      if (!later || notReleased(room).isNotEmpty) 'lead.waitingAgain',
      if (later) 'lead.waitingLater',
    ];
  }

  /// Where it stands in one sentence, and what can be changed about that.
  Widget _standing(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.room.$key', args);
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    Json whoAndAt(Object? who, Object? at) => {
      'who': who == null ? strings('legal.frame.byItself') : named(who),
      'at': isolated(formats.dateTime('${at ?? ''}')),
    };
    final waiting = _waiting;
    final open = [
      for (final link in rowsOf(room['links']))
        if (link['state'] == 'standing') link,
    ].length;

    final why = switch (room['state']) {
      'ended' => t('endedBy', whoAndAt(room['ended_by'], room['ended_at'])),
      'over' => t('lead.over', {'date': day(room['until'])}),
      'not_begun' => t('lead.notBegun', {'date': day(room['from'])}),
      'open' when open == 0 => t('lead.noLink', {'date': day(room['until'])}),
      'open' => strings.plural('legal.room.lead.open', open, {'date': day(room['until'])}),
      _ when waiting != null => t(
        'lead.waiting',
        whoAndAt(waiting['asked_by'], waiting['asked_at']),
      ),
      _ => t(rowsOf(room['documents']).isEmpty ? 'lead.empty' : 'lead.ready'),
    };

    return Panel(
      title: t('one'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: roomState(strings, room, waits: waiting != null),
            ),
            ProseText(why),
            for (final asked in _alsoAsked(waiting))
              ProseText(
                t(asked, {
                  ...whoAndAt(waiting?['asked_by'], waiting?['asked_at']),
                  'date': day(waiting?['until']),
                }),
              ),
            if (room['ended_reason'] case final reason?) QuoteText('$reason'),
          ],
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 6, 16, 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Fact(t('from'), day(room['from'])),
              Fact(t('until'), day(room['until']), note: clockOf(strings, room)),
              Fact(t('madeBy'), byAndAt(context, room['made_by'], room['made_at'])),
            ],
          ),
        ),
      ],
      foot: !_live
          ? null
          : ActRow([
              if (waiting?['approval_id'] case final request?)
                RecordAct(strings('legal.shared.openApprovals'), () async {
                  await openPage<void>(
                    context,
                    ApprovalsScreen(auth: desk.auth, filters: desk.filters, request: idOf(request)),
                  );

                  return true;
                })
              else if (!_released)
                RecordAct.asking(t('change'), () => roomSheet(context, desk, _meta, room: room))
              else
                RecordAct.asking(
                  t('extend.title'),
                  () => releaseSheet(context, desk, room, longer: true),
                ),
            ]),
    );
  }

  Widget _papers(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.room.paper.$key', args);
    final papers = rowsOf(room['documents']);
    final more = _released && notReleased(room).isNotEmpty;

    return FirstFew(
      count: papers.length,
      most: 6,
      builder: (context, shown, rest) => Panel(
        title: strings('legal.room.papers'),
        note: papers.isEmpty
            ? t('none')
            : more
            ? t('someWait')
            : null,
        rows: [
          for (final paper in papers.take(shown)) _paper(context, paper),
          if (rest.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rest),
            ),
        ],
        foot: !_live || papers.isEmpty
            ? null
            : ActRow([RecordAct.asking(t('putIn'), () => putInSheet(context, desk, room))]),
      ),
    );
  }

  /// A paper: what the guest may do with it, how much of that they have done, and what stands in the
  /// way of it going out while there is still something to do about it.
  Widget _paper(BuildContext context, Json paper) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    String t(String key, [Json? args]) => strings('legal.room.paper.$key', args);
    String version(Object? one) => isolated('$one');
    String count(Object? one) => isolated(formats.count((one as num?)?.toInt() ?? 0));
    final title = titleOf(strings, paper);

    return PanelRow(
      children: [
        ProseText(
          isolated(title ?? strings('legal.document.nameWithheld')),
          style: theme.textTheme.titleMedium?.copyWith(
            color: title == null ? theme.textTheme.bodySmall?.color : null,
          ),
        ),
        if (_live && paper['released'] != true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(t('notReleased'), Signal.warning),
          ),
        ProseText(
          t('use', {
            'use': nameOf(strings, paper['allows_label']) ?? '',
            'version': version(paper['version']),
          }),
        ),
        if (paper['allows'] == 'download')
          ProseText(
            t('copies', {'taken': count(paper['downloads']), 'of': count(paper['download_limit'])}),
          ),
        if (paper['is_redacted_copy'] == true) ProseText(t('redacted')),
        if (mapOrNull(paper['newer']) case final newer?)
          ProseText(t('newer', {'version': version(newer['version'])})),
        for (final one in rowsOf(paper['in_the_way']))
          if (saidIn(strings, one) case final why?) SaidText((text: why, tone: Urgency.danger)),
        ProseText(
          t('addedBy', {'who': byAndAt(context, paper['added_by'], paper['added_at'])}),
          style: theme.textTheme.bodySmall,
        ),
        ActRow([
          RecordAct(strings('legal.tower.paper'), () async {
            await openPage<void>(
              context,
              DocumentScreen(desk: desk, id: idOf(paper['document_id'])),
            );

            return true;
          }, quiet: true),
          if (_live)
            RecordAct.asking(
              t('takeOut'),
              () => takeOutSheet(strings, desk, room, paper),
              quiet: true,
            ),
        ]),
      ],
    );
  }

  Widget _links(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.room.link.$key', args);
    final links = rowsOf(room['links']);

    return FirstFew(
      count: links.length,
      most: 5,
      builder: (context, shown, rest) => Panel(
        title: strings('legal.room.links'),
        note: links.isEmpty ? t(_released || !_live ? 'none' : 'notYet') : null,
        rows: [
          for (final link in links.take(shown)) _link(context, link),
          if (rest.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rest),
            ),
        ],
        // While papers wait to be agreed to, that is what the foot of the page is for.
        foot: _live && _released && _waiting == null && notReleased(room).isNotEmpty
            ? ActRow([RecordAct(t('make'), () => makeRoomLink(context, desk, room))])
            : null,
      ),
    );
  }

  Widget _link(BuildContext context, Json link) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    String t(String key, [Json? args]) => strings('legal.room.link.$key', args);
    String at(Object? moment) => isolated(formats.dateTime('${moment ?? ''}'));
    Json whoAndAt(String what) => {
      'who': link['${what}_by'] == null
          ? strings('legal.frame.byItself')
          : named(link['${what}_by']),
      'at': at(link['${what}_at']),
    };

    return PanelRow(
      children: [
        ProseText(isolated('${link['holder'] ?? ''}'), style: theme.textTheme.titleMedium),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: stateOf(strings, link, linkSignals),
        ),
        ProseText(
          link['state'] == 'revoked'
              ? t('revoked', whoAndAt('revoked'))
              : t('untilAt', {'at': at(link['expires_at'])}),
        ),
        ProseText(
          link['first_opened_at'] == null
              ? t(link['state'] == 'standing' ? 'notOpened' : 'neverOpened')
              : t('opened', {
                  'first': at(link['first_opened_at']),
                  'last': at(link['last_opened_at']),
                }),
        ),
        for (final one in rowsOf(link['in_the_way']))
          if (saidIn(strings, one) case final why?) SaidText((text: why, tone: Urgency.danger)),
        ProseText(t('issued', whoAndAt('issued')), style: theme.textTheme.bodySmall),
        if (link['state'] == 'standing')
          ActRow([
            RecordAct.asking(
              t('takeBack'),
              () => takeLinkBackSheet(strings, desk, room, link),
              quiet: true,
            ),
          ]),
      ],
    );
  }

  /// What was done about the room or in it. A guest has no name here but the one their link was
  /// made out to.
  Widget _logged(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final paper = mapOrNull(row['document']);
    final through = row['through'];

    return LogTile(
      row,
      who: row['by'] != null
          ? null
          : through == null
          ? strings('legal.room.log.nobody')
          : strings('legal.room.log.through', {'who': named(through)}),
      more: [if (paper != null) _paperName(strings, paper), nameOf(strings, row['why'])],
    );
  }
}

/// A paper by its name and the version of it that is meant.
String _paperName(Strings strings, Json paper) {
  final title = isolated(titleOf(strings, paper) ?? strings('legal.document.nameWithheld'));

  return paper['version'] == null
      ? title
      : strings('legal.room.proof.version', {
          'title': title,
          'version': isolated('${paper['version']}'),
        });
}

/// Whether the papers on record are still those that were put in, and what a file somebody brings
/// back is to the room.
class _Proof extends StatefulWidget {
  const _Proof({required this.desk, required this.room});

  final Desk desk;
  final int room;

  @override
  State<_Proof> createState() => _ProofState();
}

class _ProofState extends State<_Proof> with Acts {
  static final _digest = RegExp(r'^[0-9a-fA-F]{64}$');

  final _typed = TextEditingController();
  Json? _answer;
  bool _wrong = false;

  @override
  void dispose() {
    _typed.dispose();
    super.dispose();
  }

  Future<void> _look() async {
    final digest = _typed.text.trim();
    setState(() {
      _wrong = !_digest.hasMatch(digest);
      _answer = null;
    });
    if (_wrong) return;

    await act(() async {
      final said = await roomsOf(widget.desk).proof(widget.room, digest: digest);
      if (mounted) setState(() => _answer = mapOf(said['asked_about']));
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.room.proof.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        AsyncSection<Json>(
          load: () => roomsOf(widget.desk).proof(widget.room),
          rows: 3,
          builder: (context, said) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              if (saidIn(strings, mapOf(said['meta'])['note']) case final note?) ProseText(note),
              for (final paper in rowsOf(said['documents'])) _paper(strings, paper),
            ],
          ),
        ),
        TextField(
          controller: _typed,
          autocorrect: false,
          enableSuggestions: false,
          textDirection: TextDirection.ltr,
          minLines: 1,
          maxLines: 3,
          decoration: InputDecoration(
            labelText: t('digest'),
            helperText: t('digestHint'),
            helperMaxLines: 4,
            errorText: _wrong ? t('notADigest') : null,
            errorMaxLines: 3,
          ),
        ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OutlinedButton(onPressed: busy ? null : _look, child: Text(t('look'))),
        ),
        RefusalNote(refusals),
        if (_answer case final answer?)
          Semantics(liveRegion: true, child: _said(context, strings, answer)),
      ],
    );
  }

  Widget _paper(Strings strings, Json paper) {
    final says = mapOf(paper['says']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(_paperName(strings, paper), style: Theme.of(context).textTheme.titleMedium),
        SaidText((
          text: saidIn(strings, says) ?? '',
          tone: switch (says['key']) {
            'kept' => null,
            'gone' => Urgency.warning,
            _ => Urgency.danger,
          },
        )),
        if (paper['sha256'] case final digest?)
          DigestFact(strings('legal.room.proof.digest'), '$digest'),
      ],
    );
  }

  Widget _said(BuildContext context, Strings strings, Json answer) {
    final says = mapOf(answer['says']);
    String t(String key) => strings('legal.room.proof.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        NoteBox(
          tone: says['key'] == 'unknown' ? Urgency.warning : Urgency.info,
          lines: [?saidIn(strings, says)],
        ),
        if (answer['through'] case final who?) Fact(t('through'), isolated('$who')),
        if (answer['at'] case final at?) ...[
          Fact(t('at'), isolated(formatsOf(context).dateTime('$at'))),
          Fact(t('how'), t(answer['taken_away'] == true ? 'saved' : 'read')),
        ],
        if (mapOrNull(answer['document']) case final paper?)
          Fact(t('paper'), _paperName(strings, paper)),
      ],
    );
  }
}
