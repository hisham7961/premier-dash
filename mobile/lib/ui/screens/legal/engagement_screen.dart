/// One engagement: what the adviser waits for from us, what we asked of them and what they said, what
/// it opens to them, the notes and papers that passed between the two, and ending it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show timeLeft;
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide daysOf;
import '../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'advice_screens.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'adviser_screen.dart';
import 'area_pieces.dart' show gripped;
import 'assigned_pieces.dart';
import 'document_screen.dart';
import 'form_asks.dart' show today;
import 'holds_along.dart';
import 'paper_pieces.dart';

class EngagementScreen extends StatelessWidget {
  const EngagementScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.adviser.engagement'),
      load: () => engagementsOf(desk).one(id),
      // Everything it needs to be written in arrives with it.
      words: () async => const {},
      open: (id) => EngagementScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.adviser.engagementNotFound'),
        body: strings('legal.adviser.engagementNotFoundBody'),
      ),
      hasSides: true,
      regions: (context, one, _) => [Sides(_Engagement(desk, one).regions(context))],
    );
  }
}

/// What the file for an adviser is made of is open to whoever holds all of these.
const _packTakes = [
  'reports.view',
  'reports.export',
  'legal.view_sensitive_parties',
  'legal.view_financial_exposure',
  'finance.view_tax',
  'tax.view_exposure',
  'tax.export',
];

class _Engagement {
  const _Engagement(this.desk, this.one);

  final Desk desk;
  final Json one;

  bool get _stands => one['state'] == 'standing';
  Json get _meta => mapOf(one['meta']);
  bool _can(String permission) => desk.auth.user?.can(permission) ?? false;

  static bool _isOpen(Json row) => row['state'] == 'open';

  /// The day that comes first leads, and what has no day comes after those that have one.
  static List<Json> _byDay(List<Json> rows, String day) =>
      [...rows]..sort((a, b) => '${a[day] ?? '9'}'.compareTo('${b[day] ?? '9'}'));

  List<Widget> regions(BuildContext context) {
    final strings = Strings.of(context);
    final requests = rowsOf(one['requests']);
    final reviews = rowsOf(one['reviews']);
    final wanted = _byDay(requests.where(_isOpen).toList(), 'needed_on');
    final owed = _stands ? _byDay(reviews.where(_isOpen).toList(), 'wanted_by') : const <Json>[];
    final why = [for (final one in rowsOf(_meta['cannot_sign'])) ?saidIn(strings, one)];
    final first = _stands ? wanted.firstOrNull : null;

    // What waits for us grips into how long is left, and where nothing does what holds a signature up, or what they owe.
    final waits = [
      if (first != null) (Cuts? grip) => _first(context, first, grip),
      if (why.isNotEmpty) (Cuts? grip) => _cannotSign(context, why, grip),
      if (owed.isNotEmpty) (Cuts? grip) => _owed(context, owed, grip),
    ];
    final others = [
      for (final row in wanted)
        if (row != first) row,
      ...requests.where((row) => row['state'] == 'answered'),
    ];
    final closed = [
      for (final row in requests)
        if (!const {'open', 'answered'}.contains(row['state'])) row,
    ];

    return [
      ...gripped(context, above: (grip) => _lead(context, grip), below: waits.firstOrNull),
      for (final piece in waits.skip(1)) piece(null),
      if (others.isNotEmpty || closed.isNotEmpty)
        RowPanel(
          title: strings('legal.adviser.requests'),
          about: strings('legal.adviser.requestsBody'),
          children: [
            for (final row in others) _request(context, row),
            if (closed.isNotEmpty)
              FoldRow(
                name: strings.plural('legal.adviser.closedRequests', closed.length),
                within: (context) =>
                    Column(children: [for (final row in closed) _request(context, row)]),
              ),
          ],
        ),
      if (_isLive || reviews.isNotEmpty) _answers(context, reviews, owed, isQuiet: first != null),
      // The engagement opens nothing by itself, so this says what they can see at all.
      AssignedPart(desk: desk, engagement: one),
      Aside(TermsPanel(one, choices: mapOf(_meta['choices']), isLed: true)),
      if (_isLive || rowsOf(one['notes']).isNotEmpty) Aside(_notes(context)),
      if (rowsOf(one['documents']) case final papers when papers.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.adviser.papers'),
            children: [
              ShortList([
                for (final row in papers)
                  EntryRow(
                    name: isolated(titleOf(strings, row) ?? strings('legal.document.nameWithheld')),
                    about: nameOf(strings, row['classification_label']),
                    goesOn: true,
                    onTap: () => _open(context, DocumentScreen(desk: desk, id: idOf(row['id']))),
                  ),
              ], first: 4),
            ],
          ),
        ),
      if (_stands && _packTakes.every(_can)) Aside(_pack(context)),
      Aside(
        FoldedParts([
          (title: strings('legal.adviser.howGiven'), said: null, children: _record(context)),
          (
            title: strings('legal.adviser.log.title'),
            said: null,
            children: [
              LogPart(
                load: (page) => engagementsOf(desk).log(idOf(one['id']), page: page),
                row: (row) => adviserLogTile(strings, row),
              ),
            ],
          ),
          if (_isLive)
            (
              title: strings('legal.adviser.end.title'),
              said: null,
              children: [
                ProseText(strings('legal.adviser.end.note'), style: context.type.bodyMedium),
                ActRow([
                  RecordAct.asking(
                    strings('legal.adviser.end.title'),
                    () => endEngagementSheet(strings, desk, one),
                  ),
                ]),
              ],
            ),
        ]),
      ),
    ];
  }

  bool get _isLive => const {'standing', 'not_begun'}.contains(one['state']);

  // ─── What leads ───

  /// How long is left of it, or how it stands where that is no matter of days, over what went between the two sides.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final now = DateTime.parse(today());
    final from = Hold.day(one['from']);
    final until = Hold.day(one['ended_at']) ?? Hold.day(one['until']);
    final left = until?.difference(now).inDays;
    String day(Object? on) => isolated(formats.date('$on'));

    return Tile(
      title: isolated('${mapOf(one['adviser'])['name'] ?? ''}'),
      about: strings('legal.adviser.engagedAs', {
        'field': nameOf(strings, one['discipline_label']) ?? '',
        'entity': named(nameOf(strings, one['entity'])),
      }),
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.orchid,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Wrap(
                spacing: Space.three,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  ProseText(
                    !_stands || left == null
                        ? nameOf(strings, one['state_label']) ?? ''
                        : left > 0
                        ? strings.plural('legal.adviser.days', left)
                        : timeLeft(strings, left).text,
                    style: FigureSize.lead.words(context),
                  ),
                  if (_stands)
                    ProseText(strings('legal.adviser.left'), style: context.type.bodyMedium),
                ],
              ),
              ProseText(switch (one['state']) {
                'not_begun' => strings('legal.adviser.lead.notBegun', {'date': day(one['from'])}),
                'revoked' => strings('legal.adviser.endedBy', {
                  'who': one['ended_by'] == null
                      ? strings('legal.frame.byItself')
                      : named(one['ended_by']),
                  'at': isolated(formats.dateTime('${one['ended_at'] ?? ''}')),
                }),
                'ended' => strings('legal.adviser.ranOut', {'date': day(one['until'])}),
                _ => daysOf(context, one),
              }, style: context.type.bodyMedium),
              if (one['state'] == 'not_begun' || one['state'] == 'revoked')
                ProseText(daysOf(context, one), style: context.type.bodyMedium),
              for (final words in [one['ended_because'], one['purpose']])
                if (words != null) NameText('$words', style: context.type.titleSmall),
              if (from != null && until != null)
                _BetweenUs(one, from: from, until: until, now: now),
              if (grip != null) AboveGrip(grip),
            ],
          ),
        ),
      ),
    );
  }

  // ─── What waits ───

  /// What they wait for comes before anything we could ask them, and is answered where it is read.
  Widget _first(BuildContext context, Json request, Cuts? grip) {
    final strings = Strings.of(context);
    final about = mapOrNull(request['about']);
    final needed = request['needed_on'];
    final of = request['asked_of'];

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.adviser.askFirst'))),
            EntryRow(
              name: written('${request['title'] ?? ''}'),
              about: nameOf(strings, request['kind_label']),
              goesOn: true,
              onTap: () => _openRequest(context, request),
            ),
            if (needed != null)
              ProseText(
                strings('legal.adviser.neededOn', {
                  'date': isolated(formatsOf(context).date('$needed')),
                }),
                style: context.type.titleMedium,
              ),
            if (request['detail'] case final detail?) QuoteText('$detail'),
            if (about != null)
              ProseText(
                strings('legal.adviser.about', {
                  'what': named(subjectName(strings, about)),
                  'line': subjectLine(context, about),
                }),
              ),
            if (request['is_for_a_closing'] == true) ForClosing(request, desk: desk),
            ProseText(
              strings(of == null ? 'legal.adviser.askedBy' : 'legal.adviser.askedOf', {
                'who': named(request['asked_by']),
                'date': isolated(formatsOf(context).date('${request['asked_at'] ?? ''}')),
                'of': named(of),
              }),
              style: context.type.bodySmall,
            ),
            ActRow([
              RecordAct.asking(
                strings('legal.adviser.answer.title'),
                () => answerRequestSheet(context, desk, request),
                primary: true,
              ),
            ]),
          ],
        ),
      ),
    );
  }

  /// What a signature of theirs still waits for, and the page on which that is put right.
  Widget _cannotSign(BuildContext context, List<String> why, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.adviser.vouch.cannotSign'))),
            for (final line in why) ProseText(line, style: context.type.titleMedium),
            WordLink.on(
              strings('legal.adviser.vouch.open'),
              onPressed: () => _open(
                context,
                AdviserScreen(
                  auth: desk.auth,
                  filters: desk.filters,
                  id: idOf(mapOf(one['adviser'])['id']),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// What we asked and still wait for, the day that comes first on top.
  Widget _owed(BuildContext context, List<Json> owed, Cuts? grip) => Tile(
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(Strings.of(context)('legal.adviser.theyOwe'))),
          for (final row in owed) _review(context, row),
        ],
      ),
    ),
  );

  // ─── What was asked and answered ───

  void _openRequest(BuildContext context, Json row) =>
      _open(context, RequestScreen(desk: desk, id: idOf(row['id']), engagement: idOf(one['id'])));

  Widget _request(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final needed = row['needed_on'];
    final waits = _isOpen(row) && needed != null;
    final isLate = waits && '$needed'.compareTo(today()) < 0;

    return EntryRow(
      name: written('${row['title'] ?? ''}'),
      state: isLate
          ? NewsMark(nameOf(strings, row['state_label']) ?? '', news: News.critical)
          : null,
      about: together(strings, [
        if (!isLate) nameOf(strings, row['state_label']),
        if (nameOf(strings, row['kind_label']) case final kind?) isLate ? kind : amidLine(kind),
        if (waits)
          amidLine(
            strings('legal.adviser.neededOn', {
              'date': isolated(formatsOf(context).dayInList('$needed')),
            }),
          ),
      ]),
      goesOn: true,
      onTap: () => _openRequest(context, row),
    );
  }

  /// The answers are what this page is read for, so what they said of each stands under it.
  Widget _answers(
    BuildContext context,
    List<Json> reviews,
    List<Json> owed, {
    required bool isQuiet,
  }) {
    final strings = Strings.of(context);
    final said = [
      for (final row in reviews)
        if (!owed.contains(row) && row['state'] != 'withdrawn') row,
    ];
    final others = [...said.skip(4), ...reviews.where((row) => row['state'] == 'withdrawn')];
    final asks = _stands && askableKinds(one).isNotEmpty;

    return RowPanel(
      title: strings('legal.adviser.reviews'),
      about: saidIn(strings, _meta['verdicts']),
      foot: asks
          ? ActRow([
              RecordAct.asking(
                strings('legal.adviser.ask.title'),
                () => askReviewSheet(context, desk, one),
                primary: !isQuiet,
              ),
            ])
          : null,
      children: [
        if (reviews.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: ProseText(
              strings(asks || !_stands ? 'legal.adviser.ask.none' : 'legal.adviser.ask.nothing'),
            ),
          ),
        for (final row in said.take(4)) _review(context, row),
        if (others.isNotEmpty)
          FoldRow(
            name: strings.plural('legal.adviser.moreReviews', others.length),
            within: (context) =>
                Column(children: [for (final row in others) _review(context, row)]),
          ),
      ],
    );
  }

  Widget _review(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final wanted = row['wanted_by'];
    final verdict = nameOf(strings, row['verdict_label']);
    final isLate = _isOpen(row) && wanted != null && '$wanted'.compareTo(today()) < 0;
    final due = !_isOpen(row) || wanted == null
        ? null
        : strings('legal.adviser.wantedBy', {
            'date': isolated(formatsOf(context).dayInList('$wanted')),
          });

    return EntryRow(
      name: isolated(subjectName(strings, row['subject'])),
      state: isLate
          ? NewsMark(due!, news: News.critical)
          : row['verdict'] == 'queried'
          ? NewsMark(verdict ?? '', news: News.watch)
          : null,
      about: [
        together(strings, [
          if (row['verdict'] != 'queried') verdict,
          if (row['state'] == 'withdrawn' || (!_stands && _isOpen(row)))
            nameOf(strings, row['state_label']),
          if (!isLate) due,
          if (row['answered_at'] case final at?) isolated(formatsOf(context).dayInList('$at')),
        ]),
        subjectLine(context, row['subject']),
      ].where((line) => line.isNotEmpty).join('\n'),
      beneath: switch (row['remarks'] ?? (_isOpen(row) ? row['question'] : null)) {
        final words? => Text(
          '$words',
          textDirection: directionOf('$words'),
          textAlign: Directionality.of(context) == TextDirection.rtl
              ? TextAlign.right
              : TextAlign.left,
          maxLines: 6,
          overflow: TextOverflow.ellipsis,
          style: context.type.bodyMedium,
        ),
        _ => null,
      },
      goesOn: true,
      onTap: () => _open(
        context,
        ReviewScreen(desk: desk, id: idOf(row['id']), engagement: idOf(one['id'])),
      ),
    );
  }

  Future<void> _open(BuildContext context, Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await RecordPage.of(context).again();
  }

  Widget _notes(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(one['notes']);

    return Tile(
      title: strings('legal.adviser.notes'),
      about: strings('legal.adviser.notesBody'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (rows.isEmpty) ProseText(strings('legal.adviser.note.none')),
          if (rows.isNotEmpty) ShortList([for (final row in rows) _Note(row)], first: 3),
          if (_stands)
            ActRow([
              RecordAct.asking(
                strings('legal.adviser.note.write'),
                () => noteSheet(
                  strings,
                  mayMark: _can('legal.view_privileged'),
                  markMeans: saidIn(strings, _meta['privileged_notes']),
                  send: (body) => engagementsOf(desk).write(idOf(one['id']), body),
                ),
              ),
            ]),
        ],
      ),
    );
  }

  /// A file made for them and handed to whoever makes it, who passes it on.
  Widget _pack(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.adviser.pack.title'),
      about: strings('legal.adviser.pack.body'),
      child: ActRow([RecordAct(strings('legal.adviser.pack.act'), () => makePack(context, desk))]),
    );
  }

  /// Who engaged them, and on whose approval.
  List<Widget> _record(BuildContext context) {
    final strings = Strings.of(context);

    return [
      Fact(strings('legal.adviser.engagedBy'), byAndAt(context, one['given_by'], one['given_at'])),
      if (one['approval_id'] case final request?)
        Fact(
          strings('legal.adviser.approval'),
          strings('legal.shared.approved', {'n': isolated('$request')}),
        ),
    ];
  }
}

/// A note as it was written: a stem in the hue of the side that wrote it, and under it who and when.
class _Note extends StatelessWidget {
  const _Note(this.note);

  final Json note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isTheirs = note['by_the_adviser'] == true;
    final body = '${note['body'] ?? ''}';

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: HueMark(isTheirs ? (hues) => hues.sky : (hues) => hues.amber),
          ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  isolateFiguresInProse(body),
                  textDirection: directionOf(body),
                  style: context.type.bodyLarge,
                ),
                ProseText(
                  strings(isTheirs ? 'legal.adviser.note.byAdviser' : 'legal.adviser.note.by', {
                    'who': named(note['written_by']),
                    'at': isolated(formatsOf(context).dateTime('${note['written_at'] ?? ''}')),
                  }),
                  style: context.type.bodySmall,
                ),
                if (note['privileged'] == true)
                  NewsMark(strings('legal.document.privileged.chip'), sign: Signs.lock),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// What went between the business and its adviser, each thing along its own days.
class _BetweenUs extends StatelessWidget {
  const _BetweenUs(this.one, {required this.from, required this.until, required this.now});

  final Json one;
  final DateTime from;
  final DateTime until;
  final DateTime now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.adviser.between.$key');
    String day(Object? on) => isolated(formats.dayInList('$on'));

    AskedSide side(
      Object? rows,
      String name,
      HueStep Function(Spectrum hues) hue,
      String dueKey,
      String dueSays,
      String Function(Json row) nameOf,
    ) => (
      name: strings('legal.adviser.$name'),
      hue: hue,
      asked: [
        for (final row in rowsOf(rows))
          if (const {'open', 'answered', 'closed'}.contains(row['state']) &&
              row['asked_at'] != null)
            () {
              final due = Hold.day(row[dueKey]);
              final answered = row['answered_at'] ?? row['closed_at'];

              return WasAsked(
                nameOf(row),
                from: Hold.day(row['asked_at'])!,
                until: _Engagement._isOpen(row)
                    ? (due != null && due.isAfter(now) ? due : now)
                    : Hold.day(answered),
                how: !_Engagement._isOpen(row)
                    ? WasAnswered.done
                    : due != null && due.isBefore(now)
                    ? WasAnswered.late
                    : WasAnswered.open,
                says: together(strings, [
                  strings('legal.adviser.between.asked', {'date': day(row['asked_at'])}),
                  if (_Engagement._isOpen(row) && due != null)
                    amidLine(strings('legal.adviser.$dueSays', {'date': day(row[dueKey])})),
                  if (!_Engagement._isOpen(row) && row['answered_at'] != null)
                    strings('legal.adviser.between.answered', {'date': day(row['answered_at'])}),
                ]),
              );
            }(),
      ],
    );

    return Exchange(
      from: from,
      until: until,
      how: one['state'] == 'standing'
          ? Holding.stands
          : one['state'] == 'not_begun'
          ? Holding.ahead
          : Holding.over,
      today: now,
      above: side(
        one['requests'],
        'requests',
        (hues) => hues.amber,
        'needed_on',
        'neededOn',
        (row) => '${row['title'] ?? ''}',
      ),
      below: side(
        one['reviews'],
        'reviews',
        (hues) => hues.sky,
        'wanted_by',
        'wantedBy',
        (row) => subjectName(strings, row['subject']),
      ),
      says: daysOf(context, one),
      dayIn: (day) => formats.dayInList(day.toIso8601String().substring(0, 10)),
      names: (
        today: strings('legal.shared.today'),
        done: t('done'),
        open: t('open'),
        late: t('late'),
      ),
    );
  }
}
