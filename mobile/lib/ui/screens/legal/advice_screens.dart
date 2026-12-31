/// One question put to an adviser, and one thing an adviser asked for. Both sides read the same
/// page: whoever is asked answers on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'document_screen.dart';
import 'duty_screen.dart';
import 'filing_screen.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'portal_acts.dart';
import 'rule_version_screen.dart';
import 'work_pieces.dart';

/// The one of [rows] with this number, as if it had been asked for by itself.
Json _oneOf(Object? rows, int id, {Object? meta}) {
  for (final row in rowsOf(rows)) {
    if (idOf(row['id']) == id) return {...row, 'meta': meta};
  }

  throw ApiException(status: 404, code: 'not_found', message: '');
}

/// The page of the record a question is about, or null where it has none, is gone, or is not open to
/// whoever reads this.
Widget? _pageOf(Desk desk, Json about) {
  if (about['gone'] == true) return null;

  final id = idOf(about['id']);
  bool opens(String page) => desk.auth.opensRecord(page, id);

  return switch (about['kind']) {
    'obligation' when opens('legal.duty') => DutyScreen(desk: desk, id: id),
    'filing' when opens('legal.filing') => FilingScreen(desk: desk, id: id),
    'rule_version' when opens('legal.rule') => RuleVersionScreen(desk: desk, id: id),
    _ => null,
  };
}

/// A question put to an adviser: what about, what they said, and on which version of it.
class ReviewScreen extends StatelessWidget {
  const ReviewScreen({super.key, required this.desk, required this.id, this.engagement});

  final Desk desk;
  final int id;

  /// The engagement it was asked under, for whoever works here. Null on the adviser's own page.
  final int? engagement;

  bool get _mine => engagement == null;

  Future<Json> _load() async {
    if (_mine) return portalOf(desk).review(id);

    final whole = await engagementsOf(desk).one(engagement!);

    return _oneOf(whole['reviews'], id, meta: whole['meta']);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings(_mine ? 'legal.portal.review.one' : 'legal.adviser.review.one'),
      load: _load,
      words: () async => const {},
      open: (id) => ReviewScreen(desk: desk, id: id, engagement: engagement),
      notFound: (
        title: strings(_mine ? 'legal.portal.review.notFound' : 'legal.adviser.review.notFound'),
        body: strings(
          _mine ? 'legal.portal.review.notFoundBody' : 'legal.adviser.recordNotFoundBody',
        ),
      ),
      next: (context, review, _) =>
          _mine && review['may_answer'] == true ? _answer(context, review) : null,
      regions: (context, review, _) => [
        RecordHead(
          title: subjectName(strings, review['subject']),
          lines: [subjectLine(context, review['subject'])],
        ),
        ?_moved(strings, review),
        ?_closed(strings, review),
        _asked(context, review),
        _said(context, review),
        FoldedParts([
          (
            title: strings('legal.adviser.review.versions'),
            said: strings('legal.adviser.review.versionsBody'),
            children: _versions(strings, mapOf(review['versions'])),
          ),
        ]),
      ],
    );
  }

  /// A signature where accepting it puts a name under it, and an opinion otherwise.
  RecordAct _answer(BuildContext context, Json review) {
    final strings = Strings.of(context);

    return maySign(review)
        ? RecordAct.asking(
            strings('legal.portal.review.sign.${mapOf(review['subject'])['kind']}'),
            () => signSheet(context, desk, review),
            primary: true,
          )
        : RecordAct.asking(
            strings('legal.portal.review.answer'),
            () => verdictSheet(context, desk, review),
            primary: true,
          );
  }

  /// What it is about changed after the question or after the answer, so one of them is about
  /// something that no longer reads that way.
  Widget? _moved(Strings strings, Json review) {
    final versions = mapOf(review['versions']);
    final signed = review['needs_a_signature'] == true;
    final said = switch (review['state']) {
      'open' when versions['moved_since_asked'] == true =>
        _mine
            ? (
                'legal.portal.review.movedAsked',
                signed
                    ? 'legal.portal.review.movedAskedSigned'
                    : 'legal.portal.review.movedAskedBody',
              )
            : ('legal.adviser.movedSinceAsked', signed ? 'legal.adviser.review.askAgain' : null),
      'answered' when versions['moved_since_answered'] == true =>
        _mine
            ? ('legal.portal.review.movedAnswered', 'legal.portal.review.movedAnsweredBody')
            : ('legal.adviser.movedSinceAnswered', null),
      _ => null,
    };
    if (said == null) return null;
    final (title, body) = said;

    return NoteBox(
      tone: Urgency.warning,
      title: strings(title),
      lines: [if (body != null) strings(body)],
    );
  }

  /// Why it is no longer theirs to answer: the engagement it was asked under is over, or the one they
  /// have now does not open what it is about.
  Widget? _closed(Strings strings, Json review) {
    final why = [for (final one in rowsOf(review['cannot_answer'])) ?saidIn(strings, one)];

    return why.isEmpty
        ? null
        : NoteBox(tone: Urgency.warning, title: strings('legal.portal.review.closed'), lines: why);
  }

  Widget _asked(BuildContext context, Json review) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.adviser.review.$key');
    final about = mapOf(review['subject']);
    final record = _pageOf(desk, about);
    final wanted = review['wanted_by'];

    return Panel(
      title: t('asked'),
      rows: [
        PanelRow(
          children: [
            if (review['question'] case final question?)
              QuoteText('$question')
            else
              ProseText(t('noQuestion')),
            ProseText(
              strings(_mine ? 'legal.adviser.askedBy' : 'legal.adviser.askedOf', {
                'who': named(review['asked_by']),
                'date': isolated(formats.date('${review['asked_at'] ?? ''}')),
                'of': named(mapOf(review['adviser'])['name']),
              }),
              style: Theme.of(context).textTheme.bodySmall,
            ),
            if (wanted != null)
              wantedBy(
                context,
                'legal.adviser.wantedBy',
                wanted as Object,
                waits: review['state'] == 'open',
              ),
          ],
        ),
      ],
      foot: ActRow([
        if (record != null)
          RecordAct(strings('legal.portal.review.read'), () async {
            await openPage<void>(context, record);

            // It may have been changed there, and the answer is about what it says now.
            return true;
          }),
        if (_mine && review['has_a_file'] == true && desk.auth.user?.engagement?['copies'] == true)
          RecordAct(
            strings('legal.portal.review.file'),
            () => shareFile(context, desk, portalOf(desk).reviewFile(id)),
          ),
        // What they miss is usually found out over the record they were asked about.
        if (_mine && review['may_answer'] == true && about['gone'] != true)
          RecordAct.asking(
            strings('legal.portal.ask.title'),
            () => askForSheet(context, desk, about: about),
            quiet: true,
          ),
        if (!_mine && review['state'] == 'open')
          RecordAct.asking(
            strings('legal.adviser.ask.takeBack'),
            () => FormSheet(
              title: strings('legal.adviser.ask.takeBack'),
              body: strings('legal.adviser.ask.takeBackBody'),
              action: strings('legal.adviser.ask.takeBack'),
              send: (_) async {
                await engagementsOf(desk).askNoLonger(engagement!, id);

                return true;
              },
            ),
            quiet: true,
          ),
      ]),
    );
  }

  /// What the adviser said, or that they have not.
  Widget _said(BuildContext context, Json review) {
    final strings = Strings.of(context);
    final meta = mapOf(review['meta']);
    final cannot = [for (final why in rowsOf(meta['cannot_sign'])) ?saidIn(strings, why)];
    final open = _mine && review['may_answer'] == true;

    return Panel(
      title: strings(_mine ? 'legal.portal.review.yourAnswer' : 'legal.adviser.review.answer'),
      note: saidIn(strings, meta['verdicts']),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: reviewState(strings, review, own: _mine),
            ),
            if (review['remarks'] case final remarks?) QuoteText('$remarks'),
            if (review['signed_as'] case final licence?)
              ProseText(strings('legal.adviser.signedAs', {'as': isolated('$licence')})),
            // Whose word the signature rests on that the account is the adviser's own.
            if (mapOrNull(review['vouched']) case final word?)
              ProseText(
                strings('legal.adviser.vouchedBy', {
                  'who': named(word['by']),
                  'date': isolated(formatsOf(context).date('${word['at'] ?? ''}')),
                }),
              ),
            if (answeredBy(
                  context,
                  mapOf(review['adviser'])['name'],
                  review['answered_at'],
                  own: _mine,
                )
                case final line?)
              ProseText(line, style: Theme.of(context).textTheme.bodySmall),
            // Why it was taken back, that nobody was asked then whose account it is, or that nothing
            // opened the record to them when they answered.
            for (final note in [
              review['taken_back_because'],
              review['signed_before_vouching'],
              review['given_outside'],
            ])
              if (saidIn(strings, note) case final said?) ProseText(said),
            if (open)
              for (final why in cannot) ProseText(why),
          ],
        ),
      ],
      // Signing is one way to answer. The other is to say what is in the way of it.
      foot: open && maySign(review)
          ? ActRow([
              RecordAct.asking(
                strings('legal.portal.review.withoutSigning'),
                () => verdictSheet(context, desk, review),
              ),
            ])
          : null,
    );
  }

  /// The digests an answer is bound to. They say that two versions differ, and not in what.
  List<Widget> _versions(Strings strings, Json versions) => [
    for (final name in const ['asked', 'answered', 'now'])
      if (versions[name] case final digest?)
        DigestFact(strings('legal.adviser.review.version.$name'), '$digest'),
  ];
}

/// Something an adviser asked the business for: work to be done, or a paper or a figure they miss.
class RequestScreen extends StatelessWidget {
  const RequestScreen({super.key, required this.desk, required this.id, this.engagement});

  final Desk desk;
  final int id;

  /// As on [ReviewScreen].
  final int? engagement;

  bool get _mine => engagement == null;

  Future<Json> _load() async {
    if (_mine) return _oneOf((await portalOf(desk).requests())['data'], id);

    return _oneOf((await engagementsOf(desk).one(engagement!))['requests'], id);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings(_mine ? 'legal.portal.requests.title' : 'legal.adviser.requests'),
      load: _load,
      words: () async => const {},
      open: (id) => RequestScreen(desk: desk, id: id, engagement: engagement),
      notFound: (
        title: strings('legal.adviser.request.notFound'),
        body: strings('legal.adviser.recordNotFoundBody'),
      ),
      next: (context, request, _) => switch (request['state']) {
        'open' when !_mine => RecordAct.asking(
          strings('legal.adviser.answer.title'),
          () => answerRequestSheet(context, desk, request),
          primary: true,
        ),
        _ when _mine && request['may_close'] == true => _close(strings, request),
        _ => null,
      },
      regions: (context, request, _) => [
        RecordHead(
          title: '${request['title'] ?? ''}',
          lines: [nameOf(strings, request['kind_label'])],
        ),
        _asked(context, request),
        // Who has to answer it. Whoever asked is told of the answer, and not of the work.
        if (mapOrNull(request['work']) case final work?) WorkOn([work], auth: desk.auth),
        _said(context, request),
      ],
    );
  }

  /// The adviser has what they asked for, or no longer needs it. Either way nobody waits any more.
  RecordAct _close(Strings strings, Json request) =>
      RecordAct(strings('legal.portal.requests.close'), () async {
        await portalOf(desk).close(id);

        return true;
      }, primary: request['state'] == 'answered');

  Widget _asked(BuildContext context, Json request) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final about = mapOrNull(request['about']);
    final needed = request['needed_on'];
    final of = request['asked_of'];

    return Panel(
      title: strings('legal.adviser.request.asked'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: stateOf(strings, request, {_mine ? 'answered' : 'open': Signal.warning}),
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
            if (needed != null)
              wantedBy(
                context,
                'legal.adviser.neededOn',
                needed as Object,
                waits: request['state'] == 'open',
              ),
            ProseText(
              // Whoever asked is not told that it was they.
              strings(
                switch ((_mine, of)) {
                  (true, null) => 'legal.portal.requests.askedOn',
                  (true, _) => 'legal.portal.requests.askedOf',
                  (false, null) => 'legal.adviser.askedBy',
                  (false, _) => 'legal.adviser.askedOf',
                },
                {
                  'who': named(request['asked_by']),
                  'date': isolated(formats.date('${request['asked_at'] ?? ''}')),
                  'of': named(of),
                },
              ),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
      ],
    );
  }

  Widget _said(BuildContext context, Json request) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.adviser.request.$key');
    final paper = mapOrNull(request['document']);
    final answered = request['answered_at'] != null;

    return Panel(
      title: t('answerIs'),
      note: answered ? null : saidIn(strings, request['taken_back_because']) ?? t('noAnswer'),
      rows: [
        if (answered)
          PanelRow(
            children: [
              if (request['answer'] case final answer?) QuoteText('$answer'),
              if (paper != null)
                ProseText(
                  isolated(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ProseText(
                answeredBy(context, request['answered_by'], request['answered_at']) ?? '',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
          ),
      ],
      foot: paper == null ? null : _paper(context, paper),
    );
  }

  /// The paper that was handed over: its page where that is open to the reader, and otherwise the
  /// file, where they may take a copy.
  Widget _paper(BuildContext context, Json paper) {
    final strings = Strings.of(context);
    final reader = desk.auth.user;
    final number = idOf(paper['id']);

    if (_mine && reader?.engagement?['copies'] == true) {
      return ActRow([
        RecordAct(
          strings('legal.portal.papers.take'),
          () => shareFile(context, desk, portalOf(desk).paperFile(number)),
        ),
      ]);
    }
    if (desk.auth.opensRecord('legal.document', number)) {
      return ActRow([
        RecordAct(strings('legal.tower.paper'), () async {
          await openPage<void>(context, DocumentScreen(desk: desk, id: number));

          return null;
        }),
      ]);
    }

    return ProseText(strings('legal.portal.papers.noCopies'));
  }
}

/// The closing of the books that waits for an answer, by name to whoever may open those.
class ForClosing extends StatelessWidget {
  const ForClosing(this.request, {super.key, required this.desk});

  final Json request;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = mapOrNull(request['closing']);
    if (one == null) return ProseText(strings('legal.adviser.forAClosing'));

    return LinkText(
      strings('legal.adviser.forClosing', {
        'what': together(strings, [
          saidOf(strings, one['name']),
          named(saidOf(strings, one['books'])),
        ]),
      }),
      onTap: legalLink(context, one['link'] as String?, auth: desk.auth, filters: desk.filters),
    );
  }
}
