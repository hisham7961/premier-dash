/// Every request of this office and its companies, wherever it is decided: first what waits for whoever reads
/// it, then all others with the reason why somebody else decides them. A request of the law or of the strategy
/// opens where that center decides it; there is no second way to say yes to it here.
library;

import 'package:material_ui/material_ui.dart';

import '../../legal/act_sheet.dart' show formatsOf;
import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' show RowPanel, Signs, Space;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/asking.dart' show QuietLine;
import '../parts/faced_row.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';
import 'waiting_for_me.dart';

class OfficeApprovalsScreen extends StatelessWidget {
  const OfficeApprovalsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `status` and `of`, as a link named them.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.approvals',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, office) {
      final strings = Strings.of(context);
      final gov = GovRepository(office.desk);
      String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'approvals.$key', args);
      VoidCallback? open(Json one) => one['answered_here'] == true
          ? workforceLink(
              context,
              '/workforce/approvals/${one['id']}?office=${office.desk.office}',
              auth: auth,
              filters: filters,
            )
          : legalLink(context, one['to'] as String?, auth: auth, filters: filters);

      return [
        AsyncSection<Json>(
          called: t('mine'),
          rows: 5,
          panel: true,
          load: gov.mine,
          builder: (context, answer) => WaitingForMe(
            rowsOf(answer['data']),
            total: (mapOf(answer['meta'])['total'] as num?)?.toInt(),
            open: open,
          ),
        ),
        CenterList(
          title: t('others'),
          start: start,
          filters: [
            FormAsk.choice('status', t('status.label'), stateChoices(strings, StateOf.approval)),
            FormAsk.choice('of', t('of.label'), [
              for (final center in const ['workforce', 'law', 'strategy', 'enterprise', 'business'])
                (center, t('of.$center'), null),
            ]),
          ],
          ask: (narrowed, page) => _others(gov, narrowed, page),
          none: (narrowed, {required isNarrowed}) => t(isNarrowed ? 'noneOfThese' : 'othersNone'),
          row: (one) => RequestRow(one, onOpen: open(one)),
          leads: (context, rows, about) {
            final status = usualOf([for (final one in rows) one['status']]);
            final asker = usualOf([for (final one in rows) mapOf(one['asked_by'])['id']]);
            final who = Somebody.from(
              rows.where((one) => mapOf(one['asked_by'])['id'] == asker).firstOrNull?['asked_by'],
            );

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                // The server counts those that wait for the reader among them.
                about.line(isCounted: false),
                RowPanel(
                  foot: QuietLine(t('othersNote')),
                  children: [
                    if (status != null || asker != null)
                      Padding(
                        padding: const EdgeInsets.only(top: Space.three),
                        child: UsualLine([
                          if (status != null) stateWord(strings, StateOf.approval, status),
                          if (asker != null && who != null) isolated(who.name(strings)),
                        ]),
                      ),
                    for (final one in rows)
                      RequestRow(one, usualStatus: status, usualAsker: asker, onOpen: open(one)),
                  ],
                ),
              ],
            );
          },
        ),
      ];
    },
  );
}

/// A page of all requests without those that wait for the reader, which stand above already. Where a page holds nothing
/// else the next one is read, or the reader would be told that there is nothing.
Future<Json> _others(GovRepository gov, Map<String, String> narrowed, int page) async {
  for (var at = page; ; at++) {
    final answer = await gov.approvals(narrowed, at);
    final meta = mapOf(answer['meta']);
    final rows = [
      for (final one in rowsOf(answer['data']))
        if (one['waits_for_you'] != true) one,
    ];
    if (rows.isEmpty && at < (meta['last_page'] as num? ?? 1)) continue;

    return {
      ...answer,
      'data': rows,
      if (rows.isEmpty) 'meta': {...meta, 'total': 0},
    };
  }
}

/// One request in a list: what it is, what kind, who asked, until when, and why the reader does not decide it.
class RequestRow extends StatelessWidget {
  const RequestRow(
    this.request, {
    super.key,
    required this.onOpen,
    this.usualStatus,
    this.usualAsker,
    this.isOfItsKind = false,
  });

  final Json request;
  final VoidCallback? onOpen;

  /// How nearly all requests of this list stand. The list says it once.
  final Object? usualStatus;

  /// The id of whoever asked for nearly all of them.
  final Object? usualAsker;

  /// It stands under the name of what is asked and the center: what differs is who asked, and when.
  final bool isOfItsKind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final by = Somebody.from(request['asked_by']);
    final isUsual = usualAsker != null && mapOf(request['asked_by'])['id'] == usualAsker;
    String part(String key, Object? when) => strings('workforce.parts.approval.$key', {
      'when': formatsOf(context).momentInList(when as String?),
    });
    final waits = request['status'] == 'pending';

    return FacedRow(
      name: isOfItsKind
          ? request['asked_at'] == null
                ? strings('workforce.parts.nobody')
                : formatsOf(context).momentInList(request['asked_at'] as String?)
          : isolated(requestCalled(strings, request)),
      who: isUsual ? null : by,
      sign: isUsual ? null : Signs.checked,
      onTap: onOpen,
      states: [
        if (request['status'] != usualStatus) StateMark(StateOf.approval, request['status']),
        if (request['answered_here'] != true && !isOfItsKind)
          Text(
            govSay(strings, 'approvals.of.${request['of']}'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
      lines: [
        if (request['title'] != null) nameIn(strings, request['operation']),
        together(strings, [
          if (!isUsual) by == null ? strings('workforce.parts.nobody') : isolated(by.name(strings)),
          if (request['asked_at'] case final at? when !isOfItsKind) part('asked', at),
        ]),
        if (waits)
          if (request['expires_at'] case final at?) part('until', at),
        whyNotIn(strings, request),
      ],
    );
  }
}
