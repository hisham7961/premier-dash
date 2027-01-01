/// Who could supply, make, distribute or sell with the company, and one of them with the ten points somebody
/// settles one by one. Nobody is written to from here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../kit/rows.dart' as kit show EntryRow;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/lights.dart' show quietly;
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/statement.dart' show AddressLine;
import '../parts/words.dart' show PartsBelow, beside;
import 'market_desk.dart';
import 'markets_screens.dart' show OnTheWeb, paperAsk, typed;
import 'partners_drawn.dart';

class PartnersScreen extends StatelessWidget {
  const PartnersScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `works_in` is the country in the address: the frame has a filter of its own by the name of `country`.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => MarketListsPage(
    page: 'strategy.partners',
    auth: auth,
    filters: filters,
    parts: (context, desk) {
      final research = desk.tap(context, '/strategy/research');

      return [
        CenterList(
          title: '',
          search: desk.t('partners.search'),
          start: start,
          filters: [
            FormAsk.choice('role', desk.t('form.role'), desk.options('roles')),
            FormAsk.choice('state', desk.t('entries.state'), desk.options('partner_states')),
            FormAsk.choice('works_in', desk.t('form.worksIn'), [
              for (final MapEntry(key: code, value: name) in countriesOf(desk.strings).entries)
                (code, name, null),
            ]),
          ],
          ask: desk.repository.partners,
          none: (_, {required isNarrowed}) =>
              nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: desk.t('partners.none')),
          firstStep: (context) => PartsBelow(spacing: Space.two, [
            if (research != null)
              Act(desk.t('partners.toResearch'), kind: ActKind.main, onPressed: research),
            if (desk.mayJudge) OnTheWeb(desk.t('phone.partnersOnTheWeb')),
          ]),
          stays: ({required isMissing}) => _search(desk, research),
          notes: (_) => [desk.t('partners.note')],
          row: (one) => PartnerRow(one, desk: desk),
          leads: (context, rows, about) => _pieces(
            context,
            desk,
            rows,
            about.line(),
            isWhole: about.meta['total'] == rows.length && about.filters.isEmpty,
            narrow: (role) => about.narrow({...about.filters, 'role': role}),
            research: research,
          ),
        ),
      ];
    },
  );

  /// Where others are found, for where no piece that leads says it.
  Widget? _search(MarketDesk desk, VoidCallback? research) => research == null && !desk.mayJudge
      ? null
      : Tile(
          padding: Tile.room,
          child: PartsBelow(spacing: Space.two, [
            if (research != null)
              kit.EntryRow(name: desk.t('partners.toResearch'), goesOn: true, onTap: research),
            if (desk.mayJudge) OnTheWeb(desk.t('phone.partnersOnTheWeb')),
          ]),
        );

  /// Who could take which place on the way leads, and the first that was only suggested waits beside it.
  Widget _pieces(
    BuildContext context,
    MarketDesk desk,
    List<Json> rows,
    Widget line, {
    required bool isWhole,
    required void Function(String role) narrow,
    required VoidCallback? research,
  }) {
    final meant = rows.where(isStillMeant).toList();
    final waiting = meant.where((one) => wordOf(one['state']) == 'suggested').firstOrNull;
    final groups = partnersByStanding(rows).entries.toList();

    // In two columns the list stands under whichever of the two ends higher.
    final list = [
      line,
      for (final (index, MapEntry(:key, value: some)) in groups.indexed)
        PartnersOfOneStanding(
          some,
          desk: desk,
          standing: key,
          foot: index == groups.length - 1 && desk.mayJudge && meant.isNotEmpty
              ? OnTheWeb(desk.t('phone.partnersOnTheWeb'))
              : null,
        ),
    ];
    if (meant.isEmpty) {
      return PartsBelow(spacing: Space.two, [...list, ?_search(desk, research)]);
    }

    return leading(
      context,
      (grip) => PartnersOnTheWay(
        meant,
        desk: desk,
        isWhole: isWhole,
        onRole: narrow,
        onSearch: research,
        grip: grip,
      ),
      waiting == null ? null : (grip) => FirstPartner(waiting, desk: desk, grip: grip),
      beneath: [PartsBelow(spacing: Space.two, list)],
    );
  }
}

class PartnerScreen extends StatelessWidget {
  const PartnerScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => MarketRecordPage(
    page: 'strategy.partner',
    auth: auth,
    filters: filters,
    load: (repository) => repository.partner(id),
    parts: (context, desk, one) {
      final next = isStillMeant(one) && wordOf(one['state']) != 'suggested'
          ? rowsOf(one['checks']).where((check) => !isSettled(check)).firstOrNull
          : null;

      return [
        Sides.led([
          leading(
            context,
            (grip) => PartnerLead(one, desk: desk, grip: grip),
            (grip) => PartnerNext(
              one,
              desk: desk,
              next: next,
              acts: desk.mayJudge ? _acts(desk, one, next) : null,
              grip: grip,
            ),
          ),
          PartnerPoints(
            one,
            desk: desk,
            settle: desk.mayJudge ? (check) => _settle(desk, one, check) : null,
          ),
          if (desk.mayJudge) PapersOfTheCompany(desk),
          if (mapOrNull(one['fit']) case final fit?)
            ScoreCard(
              title: desk.t('partner.fit'),
              score: fit,
              partName: (key) => desk.t('partner.parts.$key'),
              foot: [
                ProseText(desk.t('partner.fitNote'), style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          PartnerWhy(one, desk: desk),
          _contact(context, desk, one),
          _about(context, desk, one),
        ]),
      ];
    },
  );

  /// The step it waits for first, and what else may be decided about it behind one word.
  ActBar _acts(MarketDesk desk, Json one, Json? next) {
    final state = wordOf(one['state']);
    final name = {'name': named(desk.name(one))};
    PageAct decision(String key, String done, {String? body, bool danger = false}) => askingAct(
      desk.t('partner.$key'),
      title: desk.t('partner.${key}Title', name),
      body: body,
      said: desk.t('partner.$done'),
      reason: key != 'confirm',
      danger: danger,
      send: (answers) async {
        await desk.repository.decidePartner(id, key, because: answers['reason']);

        return null;
      },
    );

    return ActBar(
      firm: isStillMeant(one),
      first: state != 'confirmed'
          ? decision('confirm', 'isConfirmed', body: desk.t('partner.confirmBody'))
          : next == null
          ? null
          : _settle(desk, one, next),
      others: [
        if (state != 'rejected') decision('reject', 'isRejected'),
        if (state != 'excluded')
          decision('exclude', 'isExcluded', body: desk.t('partner.excludeBody'), danger: true),
      ],
    );
  }

  PageAct _settle(MarketDesk desk, Json one, Json check) {
    final needsPaper = check['needs_a_paper'] == true;

    return askingAct(
      desk.t('partner.settle'),
      title: desk.label(check),
      about: isolated(desk.name(one)),
      body: needsPaper ? desk.t('form.needsPaper') : null,
      action: desk.t('form.answerDo'),
      said: desk.t('form.answerDone'),
      held: {
        'answer': wordOf(check['answer']),
        'note': check['note'],
        'valid_until': check['valid_until'],
        'paper': check['paper'],
      },
      asks: (answers) => [
        FormAsk.choice('answer', desk.t('form.answer'), desk.options('answers'), required: true),
        if (answers['answer'] == 'yes') ...[
          paperAsk(desk, required: needsPaper),
          FormAsk.day(
            'valid_until',
            desk.t('form.validUntil'),
            hint: desk.t('form.validUntilHint'),
          ),
        ],
        FormAsk.words('note', desk.t('form.note'), lines: 3),
      ],
      send: (answers) async {
        final isYes = answers['answer'] == 'yes';
        await desk.repository.answerCheck(id, check['point'], {
          'answer': answers['answer'],
          'note': ?typed(answers['note']),
          if (isYes) 'valid_until': ?answers['valid_until'],
          if (isYes) 'evidence_id': ?mapOf(answers['paper'])['id'],
        });

        return null;
      },
    );
  }

  /// How it is reached, by what it publishes itself.
  Widget _contact(BuildContext context, MarketDesk desk, Json one) {
    final contact = mapOrNull(one['contact']);
    final small = context.type.bodySmall;

    return RowPanel(
      title: desk.t('partner.contact'),
      about: desk.t('partner.contactNote'),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: PartsBelow(spacing: Space.three, [
            if (one['address'] case final String address)
              PartsBelow(spacing: 0, [
                Text(desk.t('form.site'), style: small),
                AddressLine(address),
              ]),
            if (contact != null)
              PartsBelow(spacing: 0, [
                Text(desk.label(contact['kind']) ?? '', style: small),
                AddressLine('${contact['value']}'),
                ProseText(
                  desk.t('partner.contactSeen', {
                    'page': named(contact['page']),
                    'day': desk.day(contact['seen_on']),
                  }),
                  style: small,
                ),
              ])
            else
              ProseText(desk.t('partner.noContact')),
          ]),
        ),
      ],
    );
  }

  /// What is known of it, and once by name what nobody has written down.
  Widget _about(BuildContext context, MarketDesk desk, Json one) {
    final other = desk.strings.isArabic
        ? (one['name_ar'] == null ? null : one['name'])
        : one['name_ar'];
    final told = <(String, String?)>[
      (desk.t('form.worksIn'), desk.names(rowsOf(one['markets']))),
      (desk.t('form.handles'), desk.names(listOf(one['handles']))),
      (desk.t('form.channels'), desk.names(listOf(one['channels']))),
      (desk.t('form.capacity'), one['capacity'] == null ? null : named(one['capacity'])),
    ];
    final missing = [
      for (final (label, value) in told)
        if (value == null) label,
    ];
    final facts = <(String, String?)>[
      (desk.t('partner.otherName'), other == null ? null : named(other)),
      ...told,
      (desk.t('form.note'), one['note'] == null ? null : named(one['note'])),
      for (final other in rowsOf(one['also_said']))
        if (other['note'] ?? mapOf(other['contact'])['value'] ?? other['capacity']
            case final written?)
          (
            desk.t('partner.alsoWritten'),
            [
              named(written),
              desk.t('partner.answeredBy', {
                'name': named(other['by'] ?? desk.t('partner.somebody')),
                'day': desk.day(other['at']),
              }),
            ].join('\n'),
          ),
      if (isStillMeant(one)) ...[
        (desk.t('gap.decided'), desk.byAndAt(one['decided_by'], one['decided_at'])),
        (
          desk.strings('strategy.parts.decision.reason'),
          one['decided_because'] == null ? null : named(one['decided_because']),
        ),
      ],
    ];

    return RowPanel(
      title: desk.t('partner.about'),
      foot: desk.mayJudge ? OnTheWeb(desk.t('phone.partnerOnTheWeb')) : null,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: PartsBelow(spacing: Space.three, [
            Pairs([
              for (final (label, value) in facts)
                if (value != null) (label, value),
            ]),
            if (missing.isNotEmpty)
              ProseText(
                desk.says(desk.notKnown, amidEach(desk.strings, missing)),
                style: context.type.bodySmall,
              ),
          ]),
        ),
      ],
    );
  }
}

/// What somebody of the company brought and an answer about a partner can rest on. The text of a paper is read
/// where the profile is written, and a paper is brought there on the web.
class PapersOfTheCompany extends StatelessWidget {
  const PapersOfTheCompany(this.desk, {super.key});

  final MarketDesk desk;

  @override
  Widget build(BuildContext context) {
    String t(String key) => desk.strings('strategy.know.papers.$key');

    return RowPanel(
      children: [
        FoldRow(
          name: t('title'),
          about: desk.t('partner.papers'),
          within: (_) => CenterList(
            title: '',
            ask: (_, page) => desk.repository.brought(page),
            none: (_, {required isNarrowed}) => t('none'),
            row: (one) => kit.EntryRow(
              name: named(one['title'] ?? one['file_name']),
              about: beside(desk.strings, [
                t(one['has_been_read'] == true ? 'read' : 'notRead'),
                if (one['pages'] != null) '${t('pages')}: ${desk.count(one['pages'])}',
              ]),
              beneath: one['brought_at'] == null
                  ? null
                  : quietly(context, [
                      '${t('broughtAt')}: ${desk.formats.dateTime('${one['brought_at']}')}',
                    ]),
            ),
          ),
        ),
      ],
    );
  }
}
