/// One room of papers for somebody outside: whether anybody has agreed to it going out, what is in
/// it, who holds a link to it, and what was done through each.
///
/// What a room cannot do stands above its links, and is said again before one is made.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart';
import 'approvals_screen.dart';
import 'compliance_pieces.dart';
import 'data_room_acts.dart';
import 'document_screen.dart';
import 'holds_along.dart' show Hold;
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
      HeldTogether(
        above: (grip) => _lead(context, grip),
        below: (grip) => _below(context, grip),
        // Above what is shared, so that it is met before a paper is put in or a link is made.
        beneath: [
          if (_live)
            if (saidIn(strings, _meta['limits']) case final limits?)
              StateLine([Caution(title: t('limits'), body: limits)]),
        ],
      ),
      _papers(context),
      if (!_linksGrip(context)) _links(context),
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
              row: (row) => _Log([row]),
              together: _Log.new,
            ),
          ],
        ),
      ]),
      _about(context),
    ];
  }

  int get _standing => [
    for (final link in rowsOf(room['links']))
      if (link['state'] == 'standing') link,
  ].length;

  /// The next step stands on lime unless somebody has a way in already: a further link is then only possible.
  RecordAct? _step(BuildContext context) =>
      _waiting != null || (_standing > 0 && notReleased(room).isEmpty) ? null : next(context);

  bool _linksGrip(BuildContext context) => _waiting == null && _step(context) == null;

  /// Its days and who may come in, or how it stands where nobody can.
  Widget _lead(BuildContext context, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        String t(String key, [Json? args]) => strings('legal.room.$key', args);
        String day(Object? on) => isolated(formats.date('${on ?? ''}'));
        final from = DateTime.tryParse('${room['from']}');
        final until = DateTime.tryParse('${room['until']}');
        final now = DateTime.tryParse('${_meta['today'] ?? ''}');
        final left = room['state'] != 'open' || now == null || until == null
            ? null
            : until.difference(now).inDays;
        final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

        final why = switch (room['state']) {
          'ended' => t('endedBy', {
            'who': room['ended_by'] == null
                ? strings('legal.frame.byItself')
                : named(room['ended_by']),
            'at': isolated(formats.dateTime('${room['ended_at'] ?? ''}')),
          }),
          'over' => t('lead.over', {'date': day(room['until'])}),
          'not_begun' => t('lead.notBegun', {'date': day(room['from'])}),
          'open' when _standing == 0 => t('lead.noLink', {'date': day(room['until'])}),
          'open' => strings.plural('legal.room.lead.open', _standing, {'date': day(room['until'])}),
          // Said where somebody can do something about it.
          _ => null,
        };

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: NameText('${room['name'] ?? ''}', style: context.type.titleLarge),
                ),
                ProseText(t('for', {'recipient': named(room['recipient'])}), style: small),
                // Its days say how long it is open, and this that it is.
                if (left != null && left >= 0)
                  NewsMark(nameOf(strings, room['state_label']) ?? '', news: News.good),
              ],
            ),
            Text(
              left == null || left < 0
                  ? nameOf(strings, room['state_label']) ?? ''
                  : left == 0
                  ? t('closesInZero')
                  : strings.plural('legal.room.closesIn', left),
              style: context.type.headlineLarge?.copyWith(height: 1.4),
            ),
            if (from != null && until != null && until.isAfter(from))
              InHue(
                (hues) => hues.sky,
                child: LifeLine(
                  from: from,
                  to: until,
                  on: now == null || now.isBefore(from) || now.isAfter(until) ? null : now,
                  starts: formats.date('${room['from']}'),
                  ends: formats.date('${room['until']}'),
                ),
              ),
            if (why != null) ProseText(why, style: context.type.bodyMedium),
            if (room['ended_reason'] case final reason?) QuoteText('$reason'),
            if ('${room['purpose'] ?? ''}' case final what when what.isNotEmpty)
              ProseText(isolated(what), style: small),
            if (grip != null) AboveGrip(grip),
          ],
        );
      },
    ),
  );

  /// Who has to agree, what comes next, or who came in.
  Widget _below(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.room.$key', args);
    final waiting = _waiting;
    final step = _step(context);
    if (waiting == null && step == null) return _links(context, grip);

    Json asked() => {
      'who': waiting?['asked_by'] == null
          ? strings('legal.frame.byItself')
          : named(waiting?['asked_by']),
      'at': isolated(formats.dateTime('${waiting?['asked_at'] ?? ''}')),
      'date': isolated(formats.date('${waiting?['until'] ?? ''}')),
    };
    final isEmpty = rowsOf(room['documents']).isEmpty;

    return HeldPart(
      grip: grip,
      // Whoever may decide can answer it now. For anybody else it waits for another person.
      rank: step != null || waiting?['may_decide'] == true ? Rank.signal : Rank.usual,
      title: waiting != null && !_released
          ? strings('legal.adviser.waitsForApproval')
          : strings(
              'legal.room.${waiting == null && _released && !isEmpty && notReleased(room).isEmpty ? 'links' : 'papers'}',
            ),
      children: [
        Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (waiting != null) ...[
                if (!_released)
                  ProseText(t('lead.waiting', asked()), style: context.type.bodyLarge),
                for (final more in _alsoAsked(waiting))
                  ProseText(t(more, asked()), style: context.type.bodyLarge),
              ] else
                ProseText(
                  isEmpty
                      ? t('lead.empty')
                      : !_released
                      ? t('lead.ready')
                      : notReleased(room).isNotEmpty
                      ? t('paper.someWait')
                      : t('link.none'),
                  style: context.type.bodyLarge,
                ),
              if (waiting?['approval_id'] case final request?)
                ActRow([
                  RecordAct(strings('legal.shared.openApprovals'), () async {
                    await openPage<void>(
                      context,
                      ApprovalsScreen(
                        auth: desk.auth,
                        filters: desk.filters,
                        request: idOf(request),
                      ),
                    );

                    return true;
                  }),
                ])
              else if (step != null)
                ActRow([step]),
            ],
          ),
        ),
      ],
    );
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

  /// Its days as they were set and who made it, with what can be changed about them.
  Widget _about(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.room.$key');
    String day(Object? on) => formats.date('${on ?? ''}');

    return RowPanel(
      title: t('one'),
      foot: !_live
          ? null
          : ActRow([
              if (!_released && _waiting?['approval_id'] == null)
                RecordAct.asking(t('change'), () => roomSheet(context, desk, _meta, room: room))
              else if (_released && _waiting?['approval_id'] == null)
                RecordAct.asking(
                  t('extend.title'),
                  () => releaseSheet(context, desk, room, longer: true),
                ),
              RecordAct.asking(
                t('end.title'),
                () => endRoomSheet(strings, desk, room),
                quiet: true,
              ),
            ]),
      children: [
        Pairs([
          (t('from'), day(room['from'])),
          (t('until'), [day(room['until']), clockOf(strings, room)].join('\n')),
          (t('madeBy'), byAndAt(context, room['made_by'], room['made_at'])),
        ]),
        if (_live)
          ProseText(
            t('end.note'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
          ),
      ],
    );
  }

  Widget _papers(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.room.paper.$key', args);
    final papers = rowsOf(room['documents']);
    // Said on lime where releasing them is the next step.
    final more = _released && _waiting != null && notReleased(room).isNotEmpty;

    return FirstFew(
      count: papers.length,
      most: 6,
      builder: (context, shown, rest) => RowPanel(
        title: strings('legal.room.papers'),
        about: papers.isEmpty
            ? t('none')
            : more
            ? t('someWait')
            : null,
        foot: !_live || papers.isEmpty
            ? null
            : ActRow([RecordAct.asking(t('putIn'), () => putInSheet(context, desk, room))]),
        children: [for (final paper in papers.take(shown)) _paper(context, paper), ...rest],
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

    return FoldRow(
      name: isolated(title ?? strings('legal.document.nameWithheld')),
      state: _live && paper['released'] != true
          ? NewsMark(t('notReleased'), news: News.watch)
          : null,
      about: [
        t('use', {
          'use': nameOf(strings, paper['allows_label']) ?? '',
          'version': version(paper['version']),
        }),
        if (paper['allows'] == 'download')
          t('copies', {'taken': count(paper['downloads']), 'of': count(paper['download_limit'])}),
        if (paper['is_redacted_copy'] == true) t('redacted'),
        if (mapOrNull(paper['newer']) case final newer?)
          t('newer', {'version': version(newer['version'])}),
      ].join('\n'),
      beneath: _inTheWay(strings, paper),
      within: within([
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
      ]),
    );
  }

  /// What keeps a paper or a link back, in sight while its row is closed.
  Widget? _inTheWay(Strings strings, Json one) {
    final why = [for (final each in rowsOf(one['in_the_way'])) ?saidIn(strings, each)];

    return why.isEmpty
        ? null
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final said in why) SaidText((text: said, tone: Urgency.danger))],
          );
  }

  Widget _links(BuildContext context, [Cuts? grip]) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.room.link.$key', args);
    final links = rowsOf(room['links']);

    return FirstFew(
      count: links.length,
      most: 5,
      builder: (context, shown, rest) => HeldPart(
        grip: grip,
        title: strings('legal.room.links'),
        about: links.isEmpty ? t(_released || !_live ? 'none' : 'notYet') : null,
        children: [
          for (final link in links.take(shown)) _link(context, link),
          ...rest,
          // Where it is the next step it stands on lime.
          if (_live &&
              _released &&
              _waiting == null &&
              (_standing > 0 || notReleased(room).isNotEmpty))
            ActRow([RecordAct(t('make'), () => makeRoomLink(context, desk, room))]),
        ],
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

    return FoldRow(
      name: isolated('${link['holder'] ?? ''}'),
      state: NewsMark(
        nameOf(strings, link['state_label']) ?? '',
        news: link['state'] == 'standing' ? News.good : News.calm,
        isQuiet: link['state'] != 'standing',
      ),
      about: [
        link['state'] == 'revoked'
            ? t('revoked', whoAndAt('revoked'))
            : t('untilAt', {'at': at(link['expires_at'])}),
        link['first_opened_at'] == null
            ? t(link['state'] == 'standing' ? 'notOpened' : 'neverOpened')
            : t('opened', {
                'first': at(link['first_opened_at']),
                'last': at(link['last_opened_at']),
              }),
      ].join('\n'),
      beneath: _inTheWay(strings, link),
      within: within([
        ProseText(t('issued', whoAndAt('issued')), style: theme.textTheme.bodySmall),
        if (link['state'] == 'standing')
          ActRow([
            RecordAct.asking(
              t('takeBack'),
              () => takeLinkBackSheet(strings, desk, room, link),
              quiet: true,
            ),
          ]),
      ]),
    );
  }

  /// What was done about the room or in it. A guest has no name here but the one their link was
  /// made out to.
}

/// What was done with the room, under the day it was done on. Whoever came with a link has a hue of their own, and the
/// papers somebody put in or opened in one go stand together.
class _Log extends StatelessWidget {
  const _Log(this.rows);

  final List<Json> rows;

  List<List<Json>> _runs() {
    Object said(Json row) => (
      '${row['at']}'.split(':').take(2).join(':'),
      row['action'],
      row['by'],
      row['through'],
      '${row['why']}',
    );
    final runs = <List<Json>>[];
    for (final row in rows) {
      runs.isNotEmpty && said(runs.last.first) == said(row) ? runs.last.add(row) : runs.add([row]);
    }

    return runs;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final runs = _runs();
    String who(Json row) => switch ((row['by'], row['through'])) {
      (final by?, _) => named(by),
      (_, final through?) => strings('legal.room.log.through', {'who': named(through)}),
      _ => strings('legal.room.log.nobody'),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, run) in runs.indexed) ...[
          if (at == 0 || Hold.day(runs[at - 1].first['at']) != Hold.day(run.first['at']))
            Padding(
              padding: EdgeInsets.only(top: at == 0 ? 0 : Space.three),
              child: Semantics(
                header: true,
                child: Text(
                  formats.dayInList('${run.first['at'] ?? ''}'),
                  style: context.type.titleSmall,
                ),
              ),
            ),
          EntryRow(
            lead: HueMark((hues) => run.first['by'] == null ? hues.orchid : hues.sky, size: 9),
            name: strings.or(
              'admin.audit.actions.${run.first['action']}',
              strings('legal.adviser.log.other'),
            ),
            about: [
              for (final row in run)
                if (mapOrNull(row['document']) case final paper?) _paperName(strings, paper),
              ?nameOf(strings, run.first['why']),
              together(strings, [
                who(run.first),
                isolated(formats.time('${run.first['at'] ?? ''}')),
              ]),
            ].join('\n'),
          ),
        ],
      ],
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
