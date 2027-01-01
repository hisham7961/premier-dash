/// One person from outside: whether anything they sign counts for us today, what it still wants where
/// it does not, and how long their engagements and the standings somebody here was shown go on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'area_pieces.dart';
import 'form_asks.dart' show today;
import 'holds_along.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'product_case_lead.dart' show CaseWay;

class AdviserScreen extends StatelessWidget {
  const AdviserScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  AdvisersRepository get _api => AdvisersRepository(auth.api);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.modules.advisors'),
      load: () => _api.one(id),
      // Everything it needs to be written in arrives with it.
      words: () async => const {},
      open: (id) => AdviserScreen(auth: auth, filters: filters, id: id),
      notFound: (
        title: strings('legal.adviser.notFound'),
        body: strings('legal.adviser.notFoundBody'),
      ),
      hasSides: true,
      regions: (context, adviser, _) {
        final next = _missingIn(adviser);
        final below = _next(context, adviser, next);

        // Two pieces lead where something is missing: what the adviser works on then stands beside them, not under.
        final along = _along(context, adviser, recordsHere: next != _Step.licence);

        return [
          Sides([
            ...gripped(
              context,
              above: (grip) => _signs(context, adviser, next, grip),
              below: below,
            ),
            below == null ? along : Aside(along),
            if (hasOpened(adviser) && next != _Step.confirmed)
              if (_confirmation(context, adviser, null, isNext: false) case final confirmed)
                below == null ? Aside(confirmed) : confirmed,
            Aside(_account(context, adviser)),
          ]),
        ];
      },
    );
  }

  /// The first thing a signature of theirs still wants. Null where nothing is missing, or where the account is blocked.
  static _Step? _missingIn(Json adviser) => adviser['active'] != true
      ? null
      : !hasOpened(adviser)
      ? _Step.opened
      : adviser['vouched'] != true
      ? _Step.confirmed
      : rowsOf(adviser['standings']).every((one) => one['state'] != 'current')
      ? _Step.licence
      : null;

  // ─── What leads ───

  /// The field a signature of theirs counts in today, over what it rests on.
  Widget _signs(BuildContext context, Json adviser, _Step? next, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.adviser.$key');
    final signs = listOf(adviser['may_sign_in']);
    final fields = {
      ...namesAmong(strings, mapOf(mapOf(adviser['meta'])['choices'])['disciplines'], signs),
    }.toList();
    final invitation = mapOf(adviser['invitation']);
    final given = rowsOf(mapOf(adviser['vouching'])['given']);
    final licence = rowsOf(adviser['standings']).where((one) => one['state'] == 'current');
    final isBlocked = adviser['active'] != true;

    return Tile(
      title: isolated('${adviser['name'] ?? ''}'),
      about: nameOf(strings, adviser['role']),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(t('signs.label'), style: context.type.bodyMedium),
            ProseText(
              fields.isEmpty ? t('signs.nothing') : together(strings, fields),
              style: (fields.length > 1 ? FigureSize.high : FigureSize.lead).words(context),
            ),
            if (isBlocked)
              NewsMark(t('blockedBody'), news: News.critical)
            else
              CaseWay(
                [
                  (name: t('signs.invited'), on: invitation['invited_at']),
                  (name: t('signs.opened'), on: invitation['accepted_at']),
                  (name: t('signs.confirmed'), on: given.firstOrNull?['at']),
                  (name: t('signs.licence'), on: licence.firstOrNull?['valid_from']),
                ],
                // They were invited, or there would be no page.
                at: 1 + (next ?? _Step.licence).index,
                isOver: next == null,
              ),
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// The one step that is missing, with its act where this reader takes it.
  Widget Function(Cuts? grip)? _next(BuildContext context, Json adviser, _Step? next) =>
      switch (next) {
        _Step.opened => (grip) => _invitation(context, adviser, grip),
        _Step.confirmed => (grip) => _confirmation(context, adviser, grip, isNext: true),
        _Step.licence => (grip) => _noLicence(context, adviser, grip),
        _ => null,
      };

  /// What became of a link that was not followed.
  static String? _linkSays(BuildContext context, Json invitation) => switch (invitation['state']) {
    'open' || 'expired' || 'withdrawn' || 'ended' => Strings.of(context)(
      'legal.adviser.invite.${invitation['state']}',
      {'at': isolated(formatsOf(context).dateTime('${invitation['expires_at']}'))},
    ),
    _ => null,
  };

  /// Whether they have come in, and a new link where the old one was lost or ran out.
  Widget _invitation(BuildContext context, Json adviser, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.adviser.invite.$key', args);
    final invitation = mapOf(adviser['invitation']);
    final state = invitation['state'];

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(nameOf(strings, invitation['state_label']) ?? '')),
            if (_linkSays(context, invitation) case final says?)
              ProseText(says, style: context.type.titleMedium),
            ActRow([
              RecordAct(t('again'), () async {
                final made = await _api.renew(id);
                if (context.mounted) await showInvitationLink(context, made);

                return true;
              }, primary: true),
              if (state == 'open')
                RecordAct.asking(
                  t('takeBack'),
                  () => withdrawInvitationSheet(strings, auth, adviser),
                  quiet: true,
                ),
            ]),
          ],
        ),
      ),
    );
  }

  Widget _noLicence(BuildContext context, Json adviser, Cuts? grip) {
    final strings = Strings.of(context);
    final standings = rowsOf(adviser['standings']);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.adviser.signs.licence'))),
            // One that ran out or has not begun is on record all the same, and says itself why it does not hold.
            if (standings.isEmpty)
              ProseText(strings('legal.adviser.licence.none'), style: context.type.titleMedium),
            for (final one in standings)
              ProseText(
                together(strings, [
                  isolated(inLanguage(strings, one['body'], one['body_ar']) ?? ''),
                  nameOf(strings, one['state_label']),
                ]),
                style: context.type.titleMedium,
              ),
            ActRow([_record(context, adviser, primary: true)]),
          ],
        ),
      ),
    );
  }

  RecordAct _record(BuildContext context, Json adviser, {bool primary = false}) => RecordAct.asking(
    Strings.of(context)('legal.adviser.licence.record'),
    () => licenceSheet(context, auth, adviser, mapOf(mapOf(adviser['meta'])['choices'])),
    primary: primary,
  );

  /// Who says that the account is the adviser's own, or else what ended the last word there was. It is on the signal
  /// while it is what is missing and this reader may say it.
  Widget _confirmation(BuildContext context, Json adviser, Cuts? grip, {required bool isNext}) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.adviser.vouch.$key', args);
    final meta = mapOf(adviser['meta']);
    final vouching = mapOf(adviser['vouching']);
    final given = rowsOf(vouching['given']);
    final ended = mapOrNull(vouching['ended']);
    final against = rowsOf(meta['cannot_vouch']);

    // What to ask the adviser about besides, and why it is somebody else who confirms it. That the
    // reader did so already stands in the list.
    final besides = [
      for (final one in [
        ...rowsOf(vouching['linked']),
        for (final why in against)
          if (why['key'] != 'you_vouch_already') why,
      ])
        ?saidIn(strings, one),
    ];

    return Tile(
      rank: isNext && against.isEmpty ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          Widget said(String words, {Object? by, Object? at, Object? quote}) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              ProseText(words, style: context.type.titleMedium),
              if (quote != null) QuoteText('$quote'),
              ProseText(byAndAt(context, by, at), style: context.type.bodySmall),
            ],
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(t('title'))),
              if (given.isEmpty && ended == null)
                ProseText(t('none'), style: context.type.titleMedium),
              for (final one in given)
                said(t('by', {'who': named(one['by'])}), at: one['at'], quote: one['how']),
              if (ended != null)
                said(
                  saidIn(strings, ended) ?? '',
                  by: ended['by'],
                  at: ended['at'],
                  quote: ended['why'],
                ),
              for (final line in besides) ProseText(line, style: context.type.bodyMedium),
              if (against.isEmpty || given.isNotEmpty)
                ActRow([
                  if (against.isEmpty)
                    RecordAct.asking(
                      t('act'),
                      () => vouchSheet(strings, auth, adviser),
                      primary: isNext,
                    ),
                  if (given.isNotEmpty)
                    RecordAct.asking(
                      t('takeBack'),
                      () => takeVouchingBackSheet(strings, auth, adviser),
                      quiet: true,
                    ),
                ]),
              if (saidIn(strings, meta['vouching_note']) case final note?)
                ProseText(note, style: context.type.bodySmall),
            ],
          );
        },
      ),
    );
  }

  // ─── How long it goes on ───

  /// What they are and were engaged for and what somebody here was shown, on one measure of days: a standing that ends
  /// before the work does is seen there.
  Widget _along(BuildContext context, Json adviser, {required bool recordsHere}) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.adviser.$key');
    final engagements = rowsOf(adviser['engagements']);
    final standings = rowsOf(adviser['standings']);
    final small = context.type.bodySmall;

    return Tile(
      title: t('signs.along'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            HoldsAlong([
              for (final (index, row) in engagements.indexed)
                _engagement(context, row, group: index == 0 ? t('tabs.engagements') : null),
              for (final (index, one) in standings.indexed)
                _standing(context, adviser, one, group: index == 0 ? t('licence.title') : null),
            ], today: DateTime.parse(today())),
            if (engagements.isEmpty)
              ProseText(t('engagementsNone'), style: context.type.bodyMedium),
            if (standings.isEmpty && recordsHere)
              ProseText(t('licence.none'), style: context.type.bodyMedium),
            if (recordsHere) ActRow([_record(context, adviser)]),
            // It counts most where none is listed: one may be there that this reader cannot open.
            ProseText(t('engagementsNote'), style: small),
            // No register is asked, so none of it is a confirmation.
            if (saidIn(strings, mapOf(adviser['meta'])['standing_note']) case final note?)
              ProseText(note, style: small),
          ],
        ),
      ),
    );
  }

  /// Every entity that engaged them is on this page, those behind companies that are not on show
  /// too, and a link brings the company of the one it leads to into view.
  Hold _engagement(BuildContext context, Json row, {String? group}) {
    final strings = Strings.of(context);
    final isOver = const {'ended', 'revoked'}.contains(row['state']);
    final open = legalLink(
      context,
      '/legal/advisors/${idOf(mapOf(row['entity'])['id'])}/engagements/${idOf(row['id'])}',
      auth: auth,
      filters: filters,
    );

    return Hold(
      isolated(nameOf(strings, row['entity']) ?? ''),
      group: group,
      hue: (hues) => hues.orchid,
      from: Hold.day(row['from']),
      until: (isOver ? Hold.day(row['ended_at']) : null) ?? Hold.day(row['until']),
      how: isOver
          ? Holding.over
          : row['state'] == 'not_begun'
          ? Holding.ahead
          : Holding.stands,
      says: row['state'] == 'standing' ? null : nameOf(strings, row['state_label']),
      about: fieldAndDays(context, row),
      note: '${row['purpose'] ?? ''}',
      onOpen: open == null
          ? null
          : () async {
              await open();
              if (context.mounted) await RecordPage.of(context).again();
            },
    );
  }

  /// What somebody here was shown, and who that was.
  Hold _standing(BuildContext context, Json adviser, Json one, {String? group}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.adviser.licence.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));
    final state = one['state'];

    return Hold(
      isolated(inLanguage(strings, one['body'], one['body_ar']) ?? ''),
      group: group,
      hue: (hues) => hues.teal,
      from: Hold.day(one['valid_from']),
      until: Hold.day(one['valid_until']),
      how: state == 'not_begun'
          ? Holding.ahead
          : state == 'current'
          ? Holding.stands
          : Holding.over,
      says: state == 'current' ? null : nameOf(strings, one['state_label']),
      about: together(strings, [
        nameOf(strings, one['discipline_label']),
        t('number', {'number': isolated('${one['number'] ?? ''}')}),
        nameOf(strings, one['place']),
        one['valid_until'] == null
            ? amidLine(t('noEnd', {'date': day(one['valid_from'])}))
            : formats.range('${one['valid_from'] ?? ''}', '${one['valid_until']}'),
      ]),
      note: [
        t('shown', {
          'who': named(one['attested_by']),
          'date': day(one['attested_at']),
          'what': isolated('${one['attested_on'] ?? ''}'),
        }),
        if (one['withdrawn_because'] case final why?) t('offBecause', {'why': isolated('$why')}),
      ].join('\n'),
      beneath: state == 'withdrawn'
          ? null
          : ActRow([
              RecordAct.asking(
                t('takeOff'),
                () => removeLicenceSheet(strings, auth, adviser, one),
                quiet: true,
              ),
            ]),
    );
  }

  /// How they come in, and who let them.
  Widget _account(BuildContext context, Json adviser) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.adviser.$key', args);
    final invitation = mapOrNull(adviser['invitation']);
    String on(Object? at) => isolated(formatsOf(context).dateTime('$at'));
    // Of a blocked account no step waits, so whether its link was ever followed is said here.
    final link = invitation == null || adviser['active'] == true
        ? null
        : _linkSays(context, invitation);

    return Tile(
      title: t('account'),
      child: Pairs([
        (t('signsInAs'), isolated('${adviser['signs_in_as'] ?? ''}')),
        if (invitation != null)
          (
            t('invitedBy'),
            invitation['invited_by'] == null
                ? on(invitation['invited_at'])
                : t('byOn', {
                    'who': named(invitation['invited_by']),
                    'at': on(invitation['invited_at']),
                  }),
          ),
        if (invitation?['accepted_at'] case final at?) (t('openedOn'), on(at)),
        if (link != null) (t('signs.link'), link),
      ]),
    );
  }
}

/// What a signature rests on, one after the other.
enum _Step { opened, confirmed, licence }
