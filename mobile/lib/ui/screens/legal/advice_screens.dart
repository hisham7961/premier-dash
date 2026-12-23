/// One question put to an adviser, and one thing an adviser asked for. Both sides read the same
/// page: whoever is asked answers on it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'compliance_pieces.dart';
import 'document_screen.dart';
import 'duty_screen.dart';
import 'filing_screen.dart';
import 'paper_pieces.dart';
import 'portal_acts.dart';
import 'rule_version_screen.dart';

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
  bool opens(String area) => desk.auth.user?.engagedIn(area) ?? false;

  return switch (about['kind']) {
    'obligation' when opens('obligations') => DutyScreen(desk: desk, id: id),
    'filing' when opens('filings') => FilingScreen(desk: desk, id: id),
    'rule_version' when opens('rules') => RuleVersionScreen(desk: desk, id: id),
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
      title: strings(_mine ? 'legal.portal.tabs.reviews' : 'legal.adviser.reviews'),
      load: _load,
      words: () async => const {},
      open: (id) => ReviewScreen(desk: desk, id: id, engagement: engagement),
      notFound: (
        title: strings('legal.adviser.review.notHere'),
        body: strings('legal.adviser.review.notHereBody'),
      ),
      next: (context, review, _) =>
          _mine && review['may_answer'] == true ? _answer(context, review) : null,
      regions: (context, review, _) => [
        RecordHead(
          title: subjectName(strings, review['subject']),
          lines: [subjectLine(context, review['subject'])],
        ),
        ?_moved(strings, review),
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
            strings('legal.portal.sign.${mapOf(review['subject'])['kind']}'),
            () => signSheet(context, desk, review),
            primary: true,
          )
        : RecordAct.asking(
            strings('legal.portal.verdict.title'),
            () => verdictSheet(context, desk, review),
            primary: true,
          );
  }

  /// What it is about changed after the question or after the answer, so one of them is about
  /// something that no longer reads that way.
  Widget? _moved(Strings strings, Json review) {
    final versions = mapOf(review['versions']);
    final key = switch (review['state']) {
      'open' when versions['moved_since_asked'] == true => switch (review['needs_a_signature']) {
        true => _mine ? 'movedCannotSign' : 'movedAskAgain',
        _ => _mine ? 'movedForYou' : 'movedSinceAsked',
      },
      'answered' when versions['moved_since_answered'] == true => 'movedSinceAnswered',
      _ => null,
    };

    return key == null
        ? null
        : NoteBox(tone: Urgency.warning, lines: [strings('legal.adviser.review.$key')]);
  }

  Widget _asked(BuildContext context, Json review) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.adviser.review.$key', args);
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
              byAndAt(context, review['asked_by'], review['asked_at']),
              style: Theme.of(context).textTheme.bodySmall,
            ),
            if (!_mine) ProseText(t('askedOf', {'name': named(mapOf(review['adviser'])['name'])})),
            if (wanted != null) ProseText(t('wantedBy', {'on': isolated(formats.date('$wanted'))})),
          ],
        ),
      ],
      foot: ActRow([
        if (record != null)
          RecordAct(t('open.${about['kind']}'), () async {
            await openPage<void>(context, record);

            // It may have been changed there, and the answer is about what it says now.
            return true;
          }),
        if (_mine && review['has_a_file'] == true)
          RecordAct(
            t('open.report'),
            () => shareFile(context, desk, portalOf(desk).reviewFile(id)),
          ),
        // What they miss is usually found out over the record they were asked about.
        if (_mine && review['may_answer'] == true && about['gone'] != true)
          RecordAct.asking(
            strings('legal.portal.request.overThis'),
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
    String t(String key, [Json? args]) => strings('legal.adviser.review.$key', args);
    final meta = mapOf(review['meta']);
    final verdict = nameOf(strings, review['verdict_label']);
    final cannot = [for (final why in rowsOf(meta['cannot_sign'])) ?saidIn(strings, why)];
    final open = _mine && review['may_answer'] == true;

    return Panel(
      title: t('answer'),
      note: saidIn(strings, meta['verdicts']),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: verdict == null
                  ? stateOf(strings, review, reviewSignals)
                  : StateChip(
                      verdict,
                      review['verdict'] == 'queried' ? Signal.warning : Signal.positive,
                    ),
            ),
            if (review['remarks'] case final remarks?) QuoteText('$remarks'),
            if (review['signed_as'] case final licence?)
              ProseText(t('signedAs', {'licence': isolated('$licence')})),
            if (review['answered_at'] != null)
              ProseText(
                byAndAt(context, mapOf(review['adviser'])['name'], review['answered_at']),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            if (open)
              for (final why in cannot) ProseText(why),
          ],
        ),
      ],
      // Signing is one way to answer. The other is to say what is in the way of it.
      foot: open && maySign(review)
          ? ActRow([
              RecordAct.asking(
                strings('legal.portal.verdict.without'),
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
      title: strings(_mine ? 'legal.portal.tabs.requests' : 'legal.adviser.requests'),
      load: _load,
      words: () async => const {},
      open: (id) => RequestScreen(desk: desk, id: id, engagement: engagement),
      notFound: (
        title: strings('legal.adviser.request.notHere'),
        body: strings('legal.adviser.review.notHereBody'),
      ),
      next: (context, request, _) => switch (request['state']) {
        'open' when !_mine => RecordAct.asking(
          strings('legal.adviser.request.answerTitle'),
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
        _said(context, request),
      ],
    );
  }

  /// The adviser has what they asked for, or no longer needs it. Either way nobody waits any more.
  RecordAct _close(Strings strings, Json request) {
    final answered = request['state'] == 'answered';

    return RecordAct(
      strings(answered ? 'legal.portal.request.enough' : 'legal.portal.request.drop'),
      () async {
        await portalOf(desk).close(id);

        return true;
      },
      primary: answered,
    );
  }

  Widget _asked(BuildContext context, Json request) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.adviser.request.$key', args);
    final about = mapOrNull(request['about']);
    final needed = request['needed_on'];
    final of = request['asked_of'];

    return Panel(
      title: t('asked'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: stateOf(strings, request, {_mine ? 'answered' : 'open': Signal.warning}),
            ),
            if (request['detail'] case final detail?) QuoteText('$detail'),
            if (about != null)
              ProseText(t('about', {'record': named(subjectName(strings, about))})),
            if (needed != null)
              ProseText(t('neededBy', {'on': isolated(formatsOf(context).date('$needed'))})),
            if (of != null) ProseText(t('askedOf', {'name': named(of)})),
            ProseText(
              byAndAt(context, request['asked_by'], request['asked_at']),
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
      note: answered ? null : t('noAnswer'),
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
                byAndAt(context, request['answered_by'], request['answered_at']),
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
          strings('legal.portal.paper.take'),
          () => shareFile(context, desk, portalOf(desk).paperFile(number)),
        ),
      ]);
    }
    if (reader?.engagedIn('documents') ?? false) {
      return ActRow([
        RecordAct(strings('legal.adviser.request.openPaper'), () async {
          await openPage<void>(context, DocumentScreen(desk: desk, id: number));

          return null;
        }),
      ]);
    }

    return ProseText(strings('legal.portal.paper.readOnly'));
  }
}
