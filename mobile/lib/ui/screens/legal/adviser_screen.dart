/// One person from outside: whether they have come in, the licences somebody here was shown, and
/// what they are and were engaged for.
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
import 'engagement_screen.dart';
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
        title: strings('legal.adviser.notHere'),
        body: strings('legal.adviser.notHereBody'),
      ),
      regions: (context, adviser, _) => [
        RecordHead(
          title: '${adviser['name'] ?? ''}',
          lines: [
            nameOf(strings, adviser['role']),
            strings('legal.adviser.signsInAs', {'name': named(adviser['signs_in_as'])}),
            if (adviser['active'] != true) strings('legal.adviser.shutBody'),
          ],
        ),
        if (mapOrNull(adviser['invitation']) case final invitation?)
          _invitation(context, adviser, invitation),
        _engagements(context, adviser),
        _licences(context, adviser),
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
            if (state == 'open' && invitation['expires_at'] != null)
              ProseText(t('until', {'at': moment(invitation['expires_at'])})),
            if (invitation['accepted_at'] case final at?)
              ProseText(t('acceptedAt', {'at': moment(at)})),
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
                  t('withdraw'),
                  () => withdrawInvitationSheet(strings, auth, adviser),
                  quiet: true,
                ),
            ]),
    );
  }

  Widget _engagements(BuildContext context, Json adviser) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings('legal.adviser.engagements.title'),
      note: strings('legal.adviser.engagements.body'),
      empty: strings('legal.adviser.engagements.none'),
      rows: [
        for (final row in rowsOf(adviser['engagements']))
          RowTile(
            title: isolated(nameOf(strings, row['entity']) ?? ''),
            quiet: const {'ended', 'revoked'}.contains(row['state']),
            chips: [stateOf(strings, row, engagementSignals)],
            lines: [
              together(strings, [nameOf(strings, row['discipline_label']), daysOf(context, row)]),
              isolated('${row['purpose'] ?? ''}'),
            ],
            onTap: () async {
              await openPage<void>(
                context,
                EngagementScreen(
                  desk: Desk(auth: auth, filters: filters, entity: mapOf(row['entity'])),
                  id: idOf(row['id']),
                ),
              );
              if (context.mounted) await RecordPage.of(context).again();
            },
          ),
      ],
    );
  }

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
                  t('numbered', {'number': isolated('${one['number'] ?? ''}')}),
                  nameOf(strings, one['place']),
                ]),
              ),
              ProseText(
                one['valid_until'] == null
                    ? strings('legal.shared.starting', {'on': day(one['valid_from'])})
                    : strings('legal.adviser.days', {
                        'from': day(one['valid_from']),
                        'until': day(one['valid_until']),
                      }),
              ),
              ProseText(
                t('seenBy', {'who': byAndAt(context, one['attested_by'], one['attested_at'])}),
                style: small,
              ),
              if (one['attested_on'] case final what?) QuoteText('$what'),
              if (one['withdrawn_because'] case final why?)
                ProseText(t('removedBecause', {'why': isolated('$why')}), style: small),
              if (one['state'] != 'withdrawn')
                ActRow([
                  RecordAct.asking(
                    t('remove'),
                    () => removeLicenceSheet(strings, auth, adviser, one),
                    quiet: true,
                  ),
                ]),
            ],
          ),
      ],
      foot: ActRow([
        RecordAct.asking(
          t('add'),
          () => licenceSheet(context, auth, adviser, mapOf(meta['choices'])),
        ),
      ]),
    );
  }
}
