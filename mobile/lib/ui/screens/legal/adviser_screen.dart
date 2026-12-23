/// One person from outside: whether they have come in, the licences somebody here was shown, who
/// says that the account is theirs, and what they are and were engaged for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'compliance_pieces.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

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
      regions: (context, adviser, _) => [
        RecordHead(
          title: '${adviser['name'] ?? ''}',
          lines: [
            nameOf(strings, adviser['role']),
            strings('legal.adviser.signsInWith', {'name': named(adviser['signs_in_as'])}),
            if (adviser['active'] != true) strings('legal.adviser.blockedBody'),
          ],
        ),
        if (mapOrNull(adviser['invitation']) case final invitation?)
          _invitation(context, adviser, invitation),
        _engagements(context, adviser),
        _licences(context, adviser),
        if (hasOpened(adviser)) _vouching(context, adviser),
      ],
    );
  }

  /// Whether they have come in, and a new link where the old one was lost or ran out.
  Widget _invitation(BuildContext context, Json adviser, Json invitation) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.adviser.invite.$key', args);
    final state = invitation['state'];
    String moment(Object? at) => isolated(formats.dateTime('$at'));

    return Panel(
      title: t('panel'),
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: stateOf(strings, invitation, invitationSignals),
            ),
            ProseText(
              t('invitedBy', {
                'who': byAndAt(context, invitation['invited_by'], invitation['invited_at']),
              }),
            ),
            if (invitation['accepted_at'] case final at?)
              ProseText(t('acceptedAt', {'at': moment(at)}))
            else if (const {'open', 'expired', 'withdrawn', 'ended'}.contains(state))
              ProseText(t('$state', {'at': moment(invitation['expires_at'])})),
          ],
        ),
      ],
      foot: state == 'accepted' || adviser['active'] != true
          ? null
          : ActRow([
              RecordAct(t('again'), () async {
                final made = await _api.renew(id);
                if (context.mounted) await showInvitationLink(context, made);

                return true;
              }, primary: state != 'open'),
              if (state == 'open')
                RecordAct.asking(
                  t('takeBack'),
                  () => withdrawInvitationSheet(strings, auth, adviser),
                  quiet: true,
                ),
            ]),
    );
  }

  Widget _engagements(BuildContext context, Json adviser) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings('legal.adviser.tabs.engagements'),
      note: strings('legal.adviser.engagementsNote'),
      empty: strings('legal.adviser.engagementsNone'),
      rows: [
        for (final row in rowsOf(adviser['engagements']))
          RowTile(
            title: isolated(nameOf(strings, row['entity']) ?? ''),
            quiet: const {'ended', 'revoked'}.contains(row['state']),
            chips: [stateOf(strings, row, engagementSignals)],
            lines: [fieldAndDays(context, row), isolated('${row['purpose'] ?? ''}')],
            onTap: switch (_engagement(context, row)) {
              final open? => () async {
                await open();
                if (context.mounted) await RecordPage.of(context).again();
              },
              null => null,
            },
          ),
      ],
    );
  }

  /// Every entity that engaged them is on this page, those behind companies that are not on show
  /// too, and a link brings the company of the one it leads to into view.
  Future<void> Function()? _engagement(BuildContext context, Json row) => legalLink(
    context,
    '/legal/advisors/${idOf(mapOf(row['entity'])['id'])}/engagements/${idOf(row['id'])}',
    auth: auth,
    filters: filters,
  );

  /// What somebody here was shown. No register is asked, so none of it is a confirmation.
  Widget _licences(BuildContext context, Json adviser) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Json? args]) => strings('legal.adviser.licence.$key', args);
    final meta = mapOf(adviser['meta']);
    final small = Theme.of(context).textTheme.bodySmall;
    String day(Object? on) => isolated(formats.date('$on'));

    return Panel(
      title: t('title'),
      note: saidIn(strings, meta['standing_note']),
      rows: [
        if (rowsOf(adviser['standings']).isEmpty) PanelRow(children: [ProseText(t('none'))]),
        for (final one in rowsOf(adviser['standings']))
          PanelRow(
            children: [
              ProseText(
                isolated(inLanguage(strings, one['body'], one['body_ar']) ?? ''),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: stateOf(strings, one, licenceSignals),
              ),
              ProseText(
                together(strings, [
                  nameOf(strings, one['discipline_label']),
                  t('number', {'number': isolated('${one['number'] ?? ''}')}),
                  nameOf(strings, one['place']),
                ]),
              ),
              ProseText(
                one['valid_until'] == null
                    ? t('noEnd', {'date': day(one['valid_from'])})
                    : strings('legal.adviser.between', {
                        'from': day(one['valid_from']),
                        'until': day(one['valid_until']),
                      }),
              ),
              ProseText(
                t('shown', {
                  'who': named(one['attested_by']),
                  'date': day(one['attested_at']),
                  'what': isolated('${one['attested_on'] ?? ''}'),
                }),
                style: small,
              ),
              if (one['withdrawn_because'] case final why?)
                ProseText(t('offBecause', {'why': isolated('$why')}), style: small),
              if (one['state'] != 'withdrawn')
                ActRow([
                  RecordAct.asking(
                    t('takeOff'),
                    () => removeLicenceSheet(strings, auth, adviser, one),
                    quiet: true,
                  ),
                ]),
            ],
          ),
      ],
      foot: ActRow([
        RecordAct.asking(
          t('record'),
          () => licenceSheet(context, auth, adviser, mapOf(meta['choices'])),
        ),
      ]),
    );
  }

  /// Who says that the account is the adviser's own, or else what ended the last word there was.
  Widget _vouching(BuildContext context, Json adviser) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.adviser.vouch.$key', args);
    final meta = mapOf(adviser['meta']);
    final vouching = mapOf(adviser['vouching']);
    final given = rowsOf(vouching['given']);
    final ended = mapOrNull(vouching['ended']);
    final against = rowsOf(meta['cannot_vouch']);

    PanelRow said(String words, {Object? by, Object? at, Object? quote}) => PanelRow(
      children: [
        ProseText(words),
        if (quote != null) QuoteText('$quote'),
        ProseText(byAndAt(context, by, at), style: Theme.of(context).textTheme.bodySmall),
      ],
    );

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

    return Panel(
      title: t('title'),
      note: saidIn(strings, meta['vouching_note']),
      rows: [
        if (given.isEmpty && ended == null) PanelRow(children: [ProseText(t('none'))]),
        for (final one in given)
          said(t('by', {'who': named(one['by'])}), at: one['at'], quote: one['how']),
        if (ended != null)
          said(saidIn(strings, ended) ?? '', by: ended['by'], at: ended['at'], quote: ended['why']),
        if (besides.isNotEmpty) PanelRow(children: [for (final line in besides) ProseText(line)]),
      ],
      foot: ActRow([
        if (against.isEmpty) RecordAct.asking(t('act'), () => vouchSheet(strings, auth, adviser)),
        if (given.isNotEmpty)
          RecordAct.asking(
            t('takeBack'),
            () => takeVouchingBackSheet(strings, auth, adviser),
            quiet: true,
          ),
      ]),
    );
  }
}
