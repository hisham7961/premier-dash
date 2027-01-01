/// One question put to an adviser, and one thing an adviser asked for. Both sides read the same
/// page: whoever is asked answers on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'asked_pieces.dart';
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
      hasSides: true,
      regions: (context, review, _) {
        final isSaid = review['state'] == 'answered';

        // What was said is what the page is opened for once it is there. Until then the question is.
        return askedAndSaid(
          context,
          first: (grip) =>
              isSaid ? _said(context, review, grip) : _asked(context, review, grip, isFirst: true),
          second: isSaid
              ? (grip) => _asked(context, review, grip, isFirst: false)
              : switch (review['state']) {
                  'open' when !_mine => (grip) => _waits(context, review, grip),
                  'open' when review['may_answer'] == true => (grip) => _yours(
                    context,
                    review,
                    grip,
                  ),
                  _ when _closed(strings, review).isNotEmpty => (grip) => _shut(
                    context,
                    review,
                    grip,
                  ),
                  _ => null,
                },
          under: [
            if (_versions(strings, mapOf(review['versions'])) case final rows when rows.isNotEmpty)
              FoldedParts([
                (
                  title: strings('legal.adviser.review.versions'),
                  said: null,
                  children: [
                    ProseText(
                      strings('legal.adviser.review.versionsBody'),
                      style: context.type.bodyMedium,
                    ),
                    ...rows,
                  ],
                ),
              ]),
          ],
        );
      },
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
  List<Widget> _moved(BuildContext context, Json review) {
    final strings = Strings.of(context);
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
    if (said == null) return const [];
    final (title, body) = said;

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.one,
        children: [
          NewsMark(strings(title), news: News.watch),
          if (body != null) ProseText(strings(body), style: context.type.bodyMedium),
        ],
      ),
    ];
  }

  /// Why it is no longer theirs to answer: the engagement it was asked under is over, or the one they
  /// have now does not open what it is about.
  static List<String> _closed(Strings strings, Json review) => [
    for (final one in rowsOf(review['cannot_answer'])) ?saidIn(strings, one),
  ];

  Widget _asked(BuildContext context, Json review, Cuts? grip, {required bool isFirst}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final about = mapOf(review['subject']);
    final record = _pageOf(desk, about);
    final state = review['state'];

    return AskedPiece(
      name: isolated(subjectName(strings, about)),
      about: subjectLine(context, about),
      words: '${review['question'] ?? strings('legal.adviser.review.noQuestion')}',
      asked: strings(_mine ? 'legal.adviser.askedBy' : 'legal.adviser.askedOf', {
        'who': named(review['asked_by']),
        'date': isolated(formats.date('${review['asked_at'] ?? ''}')),
        'of': named(mapOf(review['adviser'])['name']),
      }),
      askedOn: review['asked_at'],
      isOpen: state == 'open',
      wantedOn: review['wanted_by'],
      wanted: switch (review['wanted_by']) {
        final day? => strings('legal.adviser.wantedBy', {'date': isolated(formats.date('$day'))}),
        _ => null,
      },
      answeredOn: review['answered_at'],
      over: const {'open', 'answered'}.contains(state)
          ? null
          : nameOf(strings, review['state_label']),
      because: saidIn(strings, review['taken_back_because']),
      under: (context) => [
        if (state == 'open') ..._moved(context, review),
        if (_mine && review['has_a_file'] == true && desk.auth.user?.engagement?['copies'] == true)
          ActRow([
            RecordAct(
              strings('legal.portal.review.file'),
              () => shareFile(context, desk, portalOf(desk).reviewFile(id)),
            ),
          ]),
      ],
      foot: record == null
          ? null
          : WordLink.on(
              strings('legal.portal.review.read'),
              onPressed: () async {
                await openPage<void>(context, record);
                // It may have been changed there, and the answer is about what it says now.
                if (context.mounted) await RecordPage.of(context).again();
              },
            ),
      grip: grip,
      isFirst: isFirst,
    );
  }

  /// Answered here by the adviser, with their name under it where something lets it stand there.
  Widget _yours(BuildContext context, Json review, Cuts? grip) {
    final strings = Strings.of(context);
    final meta = mapOf(review['meta']);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.portal.reviews.yours'))),
            for (final why in rowsOf(meta['cannot_sign']))
              if (saidIn(strings, why) case final said?)
                ProseText(said, style: context.type.titleSmall),
            ActRow([
              _answer(context, review),
              // Signing is one way to answer. The other is to say what is in the way of it.
              if (maySign(review))
                RecordAct.asking(
                  strings('legal.portal.review.withoutSigning'),
                  () => verdictSheet(context, desk, review),
                ),
              // What they miss is usually found out over the record they were asked about.
              if (mapOf(review['subject'])['gone'] != true)
                RecordAct.asking(
                  strings('legal.portal.ask.title'),
                  () => askForSheet(context, desk, about: mapOf(review['subject'])),
                  quiet: true,
                ),
            ]),
            if (saidIn(strings, meta['verdicts']) case final said?)
              ProseText(said, style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// Why the adviser cannot answer it any more.
  Widget _shut(BuildContext context, Json review, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.portal.review.closed'))),
            for (final why in _closed(strings, review))
              ProseText(why, style: context.type.titleSmall),
          ],
        ),
      ),
    );
  }

  /// What the business can still do with a question nobody has answered yet.
  Widget _waits(BuildContext context, Json review, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(nameOf(strings, review['state_label']) ?? '')),
          if (saidIn(strings, mapOf(review['meta'])['verdicts']) case final said?)
            ProseText(said, style: context.type.bodyMedium),
          ActRow([
            RecordAct.asking(
              strings('legal.adviser.ask.takeBack'),
              () => FormSheet(
                title: strings('legal.adviser.ask.takeBack'),
                about: isolated(subjectName(strings, review['subject'])),
                body: strings('legal.adviser.ask.takeBackBody'),
                action: strings('legal.adviser.ask.takeBack'),
                send: (_) async {
                  await engagementsOf(desk).askNoLonger(engagement!, id);

                  return true;
                },
              ),
            ),
          ]),
        ],
      ),
    );
  }

  /// What the adviser said, on what it rests, and whether the record still reads that way.
  Widget _said(BuildContext context, Json review, Cuts? grip) {
    final strings = Strings.of(context);

    return SaidPiece(
      name: strings(_mine ? 'legal.portal.review.yourAnswer' : 'legal.adviser.review.answer'),
      word: nameOf(strings, review['verdict_label']) ?? nameOf(strings, review['state_label']),
      words: review['remarks'] as String?,
      isWary: review['verdict'] == 'queried',
      under: (context) => _moved(context, review),
      by: answeredBy(context, mapOf(review['adviser'])['name'], review['answered_at'], own: _mine),
      notes: [
        if (review['signed_as'] case final licence?)
          strings('legal.adviser.signedAs', {'as': isolated('$licence')}),
        // Whose word the signature rests on that the account is the adviser's own.
        if (mapOrNull(review['vouched']) case final word?)
          strings('legal.adviser.vouchedBy', {
            'who': named(word['by']),
            'date': isolated(formatsOf(context).date('${word['at'] ?? ''}')),
          }),
        // That nobody was asked then whose account it is, or that nothing opened the record to them when they answered.
        saidIn(strings, review['signed_before_vouching']),
        saidIn(strings, review['given_outside']),
        saidIn(strings, mapOf(review['meta'])['verdicts']),
      ],
      grip: grip,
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
      hasSides: true,
      regions: (context, request, _) {
        final isSaid = request['answered_at'] != null;

        return askedAndSaid(
          context,
          first: (grip) => isSaid
              ? _said(context, request, grip)
              : _asked(context, request, grip, isFirst: true),
          second: isSaid
              ? (grip) => _asked(context, request, grip, isFirst: false)
              : request['state'] == 'open'
              ? (grip) => _mine ? _waits(context, request, grip) : _yours(context, request, grip)
              : null,
          under: [
            // Who has to answer it. Whoever asked is told of the answer, and not of the work.
            // The reason and the day it was asked with stand above, and are said here only where the work has others.
            if (mapOrNull(request['work']) case final work?)
              WorkOn([
                {
                  ...work,
                  if (work['detail'] == request['detail']) 'detail': null,
                  if (work['target_on'] == request['needed_on']) 'target_on': null,
                },
              ], auth: desk.auth),
          ],
        );
      },
    );
  }

  /// The adviser has what they asked for, or no longer needs it. Either way nobody waits any more.
  RecordAct _close(Strings strings, Json request) =>
      RecordAct(strings('legal.portal.requests.close'), () async {
        await portalOf(desk).close(id);

        return true;
      }, primary: request['state'] == 'answered');

  /// What it is asked for: the words of whoever asked, the record it came up over, the closing that waits.
  List<Widget> _what(BuildContext context, Json request) {
    final strings = Strings.of(context);
    final about = mapOrNull(request['about']);

    return [
      if (request['detail'] case final detail?) NameText('$detail', style: context.type.bodyMedium),
      if (about != null)
        ProseText(
          strings('legal.adviser.about', {
            'what': named(subjectName(strings, about)),
            'line': subjectLine(context, about),
          }),
          style: context.type.bodyMedium,
        ),
      if (request['is_for_a_closing'] == true) ForClosing(request, desk: desk),
    ];
  }

  Widget _asked(BuildContext context, Json request, Cuts? grip, {required bool isFirst}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final of = request['asked_of'];
    final state = request['state'];
    final isYours = state == 'open' && !_mine;

    return AskedPiece(
      name: strings('legal.adviser.request.asked'),
      about: nameOf(strings, request['kind_label']),
      words: '${request['title'] ?? ''}',
      asked: strings(
        // Whoever asked is not told that it was they.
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
      askedOn: request['asked_at'],
      isOpen: state == 'open',
      wantedOn: request['needed_on'],
      wanted: switch (request['needed_on']) {
        final day? => strings('legal.adviser.neededOn', {'date': isolated(formats.date('$day'))}),
        _ => null,
      },
      answeredOn: request['answered_at'],
      over: state == 'open' || request['answered_at'] != null
          ? null
          : nameOf(strings, request['state_label']),
      because:
          saidIn(strings, request['taken_back_because']) ??
          (state == 'open' || request['answered_at'] != null
              ? null
              : strings('legal.adviser.request.noAnswer')),
      // What the answer rests on stands with the answer that is still to be given.
      under: isYours ? null : (context) => _what(context, request),
      grip: grip,
      isFirst: isFirst,
    );
  }

  /// Answered here by the business.
  Widget _yours(BuildContext context, Json request, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                nameOf(strings, request['state_label']) ?? strings('legal.adviser.answer.words'),
              ),
            ),
            ..._what(context, request),
            ActRow([
              RecordAct.asking(
                strings('legal.adviser.answer.title'),
                () => answerRequestSheet(context, desk, request),
                primary: true,
              ),
            ]),
            ProseText(strings('legal.adviser.requestsBody'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  /// Nobody has answered. Whoever asked may still say that they need it no longer.
  Widget _waits(BuildContext context, Json request, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(nameOf(strings, request['state_label']) ?? '')),
          ProseText(strings('legal.adviser.request.noAnswer'), style: context.type.bodyMedium),
          if (request['may_close'] == true) ActRow([_close(strings, request)]),
        ],
      ),
    );
  }

  Widget _said(BuildContext context, Json request, Cuts? grip) {
    final strings = Strings.of(context);
    final paper = mapOrNull(request['document']);
    final isClosing = _mine && request['may_close'] == true;

    return SaidPiece(
      name: strings('legal.adviser.request.answerIs'),
      about: request['state'] == 'answered' ? null : nameOf(strings, request['state_label']),
      words: request['answer'] as String?,
      waits: isClosing,
      under: (context) => [
        if (paper != null) _paper(context, paper),
        if (isClosing) ActRow([_close(strings, request)]),
      ],
      by: answeredBy(context, request['answered_by'], request['answered_at']),
      grip: grip,
    );
  }

  /// The paper that was handed over: its page where that is open to the reader, and otherwise the
  /// file, where they may take a copy.
  Widget _paper(BuildContext context, Json paper) {
    final strings = Strings.of(context);
    final number = idOf(paper['id']);
    final name = isolated(titleOf(strings, paper) ?? strings('legal.document.nameWithheld'));

    if (_mine && desk.auth.user?.engagement?['copies'] == true) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(name, style: context.type.titleMedium),
          ActRow([
            RecordAct(
              strings('legal.portal.papers.take'),
              () => shareFile(context, desk, portalOf(desk).paperFile(number)),
            ),
          ]),
        ],
      );
    }
    final isOpen = desk.auth.opensRecord('legal.document', number);

    return EntryRow(
      name: name,
      about: strings(isOpen ? 'legal.tower.paper' : 'legal.portal.papers.noCopies'),
      goesOn: isOpen,
      onTap: isOpen ? () => openPage<void>(context, DocumentScreen(desk: desk, id: number)) : null,
    );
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
