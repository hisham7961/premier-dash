/// Every request of this office and its companies, wherever it is decided: first what waits for whoever reads
/// it, then all others with the reason why somebody else decides them. A request of the law or of the strategy
/// opens where that center decides it; there is no second way to say yes to it here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' show RowSides, Signs;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show RowsCard;
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/listing.dart' show CenterList;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';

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
    regions: (context, office) {
      final strings = Strings.of(context);
      final gov = GovRepository(office.desk);
      String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'approvals.$key', args);
      Widget row(Json one) => RowSides(
        18,
        child: RequestRow(
          one,
          onOpen: one['answered_here'] == true
              ? workforceLink(
                  context,
                  '/workforce/approvals/${one['id']}?office=${office.desk.office}',
                  auth: auth,
                  filters: filters,
                )
              : legalLink(context, one['to'] as String?, auth: auth, filters: filters),
        ),
      );

      return [
        AsyncSection<Json>(
          rows: 3,
          load: gov.mine,
          builder: (context, answer) {
            final rows = rowsOf(answer['data']);
            final beyond = (mapOf(answer['meta'])['total'] as int? ?? rows.length) - rows.length;

            return RowsCard(
              title: t('mine'),
              empty: t('mineNone'),
              most: 10,
              rows: [for (final one in rows) row(one)],
              foot: [
                if (beyond > 0)
                  QuietLine(
                    beyond == 1 ? t('beyondOne') : t('beyond', {'n': countOf(context, beyond)}),
                  ),
              ],
            );
          },
        ),
        QuietLine(t('othersNote')),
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
          ask: (narrowed, page) async {
            final answer = await gov.approvals(narrowed, page);

            // What waits for the reader stands above already.
            return {
              ...answer,
              'data': [
                for (final one in rowsOf(answer['data']))
                  if (one['waits_for_you'] != true) one,
              ],
              'some': rowsOf(answer['data']).isNotEmpty,
            };
          },
          none: (narrowed, {required isNarrowed}) => t(isNarrowed ? 'noneOfThese' : 'othersNone'),
          row: row,
        ),
      ];
    },
  );
}

/// One request in a list: what it is, what kind, who asked, until when, and why the reader does not decide it.
class RequestRow extends StatelessWidget {
  const RequestRow(
    this.request, {
    super.key,
    required this.onOpen,
    this.usualStatus,
    this.usualAsker,
  });

  final Json request;
  final VoidCallback? onOpen;

  /// How nearly all requests of this list stand. The list says it once.
  final Object? usualStatus;

  /// The id of whoever asked for nearly all of them.
  final Object? usualAsker;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final by = Somebody.from(request['asked_by']);
    final isUsual = usualAsker != null && mapOf(request['asked_by'])['id'] == usualAsker;
    String part(String key, Object? when) =>
        strings('workforce.parts.approval.$key', {'when': momentOf(context, when)});
    final waits = request['status'] == 'pending';

    return FacedRow(
      name: isolated(requestCalled(strings, request)),
      who: isUsual ? null : by,
      sign: Signs.checked,
      onTap: onOpen,
      states: [
        if (request['status'] != usualStatus) StateMark(StateOf.approval, request['status']),
        if (request['answered_here'] != true)
          Text(
            govSay(strings, 'approvals.of.${request['of']}'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
      lines: [
        if (request['title'] != null) nameIn(strings, request['operation']),
        together(strings, [
          if (!isUsual) by == null ? strings('workforce.parts.nobody') : isolated(by.name(strings)),
          if (request['asked_at'] case final at?) part('asked', at),
        ]),
        if (waits)
          if (request['expires_at'] case final at?) part('until', at),
        whyNotIn(strings, request),
      ],
    );
  }
}
