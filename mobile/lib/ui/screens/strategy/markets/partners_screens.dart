/// Who could supply, make, distribute or sell with the company, and one of them with the ten points somebody
/// settles one by one. Nobody is written to from here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/statement.dart' show AddressLine;
import 'market_desk.dart';
import 'markets_screens.dart' show OnTheWeb, paperAsk, typed;

/// What it could be for us. That it competes with us is said apart.
List<Json> rolesOf(Json one) => [
  for (final role in rowsOf(one['roles']))
    if (role['value'] != 'competitor') role,
];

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
    parts: (context, desk) => [
      ProseText(desk.t('partners.subtitle')),
      if (desk.tap(context, '/strategy/research') case final research?)
        LinkLine(desk.t('partners.toResearch'), research),
      CenterList(
        title: desk.t('partners.title'),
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
        notes: (_) => [desk.t('partners.note')],
        row: (one) => _row(context, desk, one),
      ),
      if (desk.mayJudge) OnTheWeb(desk.t('phone.partnersOnTheWeb')),
    ],
  );

  Widget _row(BuildContext context, MarketDesk desk, Json one) {
    final fit = mapOf(one['fit']);
    final points = pointsText(desk.strings, fit['value']);
    final notKnown = desk.notKnown;

    return RowTile(
      title: isolated(desk.name(one)),
      figure: Text(
        points == null
            ? desk.t('ranking.noScore')
            : desk.strings('strategy.parts.score.of', {'value': named(points)}),
        style: Theme.of(context).textTheme.titleSmall,
      ),
      chips: [
        desk.state(one['state']),
        if (one['is_a_competitor_too'] == true)
          StateChip(desk.t('partners.competitorToo'), Signal.warning),
      ],
      lines: [
        desk.labels(rolesOf(one)),
        desk.says(desk.t('form.worksIn'), desk.names(rowsOf(one['markets'])) ?? notKnown),
        desk.says(desk.t('ranking.known'), shareText(fit['coverage']) ?? notKnown),
      ],
      onTap: desk.tap(context, '/strategy/partners/${one['id']}'),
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
    parts: (context, desk, one) => [
      _head(desk, one),
      if (mapOrNull(one['fit']) case final fit?)
        ScoreCard(
          title: desk.t('partner.fit'),
          score: fit,
          partName: (key) => desk.t('partner.parts.$key'),
        ),
      ProseText(desk.t('partner.fitNote'), style: Theme.of(context).textTheme.bodySmall),
      SectionCard(
        title: desk.t('partner.found'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            for (final role in rolesOf(one)) SaidLines(role['why'], title: desk.label(role)),
            if (listOf(one['risks']).isEmpty)
              ProseText(desk.t('partner.noRisks'))
            else
              SaidLines(one['risks'], title: desk.t('form.risks'), isInTheWay: true),
          ],
        ),
      ),
      _checks(desk, one),
      if (desk.mayJudge) PapersOfTheCompany(desk),
      _contact(context, desk, one),
      _about(desk, one),
      if (desk.mayJudge) OnTheWeb(desk.t('phone.partnerOnTheWeb')),
    ],
  );

  Widget _head(MarketDesk desk, Json one) {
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

    return SectionCard(
      title: isolated(desk.name(one)),
      subtitle: desk.labels(rolesOf(one)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              desk.state(one['state']),
              if (one['is_a_competitor_too'] == true)
                StateChip(desk.t('partners.competitorToo'), Signal.warning),
            ],
          ),
          if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
          if (desk.mayJudge)
            ActBar(
              first: state == 'confirmed'
                  ? null
                  : decision('confirm', 'isConfirmed', body: desk.t('partner.confirmBody')),
              others: [
                if (state != 'rejected') decision('reject', 'isRejected'),
                if (state != 'excluded')
                  decision(
                    'exclude',
                    'isExcluded',
                    body: desk.t('partner.excludeBody'),
                    danger: true,
                  ),
              ],
            ),
        ],
      ),
    );
  }

  Widget _checks(MarketDesk desk, Json one) {
    final checks = rowsOf(one['checks']);
    final settled = checks.where(
      (check) => wordOf(check['answer']) != 'unknown' && check['has_run_out'] != true,
    );

    return RowsCard(
      title: desk.t('partner.checks'),
      note: desk.t('partner.checksNote', {
        'n': desk.count(settled.length),
        'of': desk.count(checks.length),
      }),
      rows: [for (final check in checks) _check(desk, check)],
    );
  }

  Widget _check(MarketDesk desk, Json check) {
    // A yes whose paper has run out is no longer one, and is not shown as one.
    final hasRunOut = check['has_run_out'] == true;
    final answer = wordOf(check['answer']);
    final paper = mapOrNull(check['paper']);

    return RowTile(
      title: desk.label(check) ?? '',
      chips: [
        if (hasRunOut)
          StateChip(desk.t('partner.ranOut'), Signal.warning)
        else
          desk.state(check['answer']),
      ],
      lines: [
        if (check['needs_a_paper'] == true && answer != 'yes') desk.t('partner.takesPaper'),
        if (paper != null)
          desk.t('partner.restsOn', {'what': named(paperName(desk.strings, paper))}),
        if (check['valid_until'] != null)
          desk.t(hasRunOut ? 'partner.wasValid' : 'partner.isValid', {
            'day': desk.day(check['valid_until']),
          }),
        if (check['answered_by'] != null)
          desk.t('partner.answeredBy', {
            'name': named(check['answered_by']),
            'day': desk.day(check['answered_at']),
          }),
        // What was answered of one who turned out to be the same.
        for (final other in rowsOf(check['also_said']))
          desk.t('partner.alsoSaid', {
            'what': desk.label(other['answer']),
            'name': named(other['by'] ?? desk.t('partner.somebody')),
            'day': desk.day(other['at']),
            'why': other['note'] == null ? '' : named(other['note']),
          }).trim(),
      ],
      children: [
        if (check['note'] case final String note) QuoteText(note),
        if (desk.mayJudge) ActBar(firm: false, first: _settle(desk, check)),
      ],
    );
  }

  PageAct _settle(MarketDesk desk, Json check) {
    final needsPaper = check['needs_a_paper'] == true;

    return askingAct(
      desk.t('partner.settle'),
      title: desk.label(check),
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

  Widget _contact(BuildContext context, MarketDesk desk, Json one) {
    final contact = mapOrNull(one['contact']);
    final small = Theme.of(context).textTheme.bodySmall;

    return SectionCard(
      title: desk.t('partner.contact'),
      subtitle: desk.t('partner.contactNote'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          if (one['address'] case final String address) ...[
            Text(desk.t('form.site'), style: small),
            AddressLine(address),
          ],
          if (contact != null) ...[
            Text(desk.label(contact['kind']) ?? '', style: small),
            AddressLine('${contact['value']}'),
            ProseText(
              desk.t('partner.contactSeen', {
                'page': named(contact['page']),
                'day': desk.day(contact['seen_on']),
              }),
              style: small,
            ),
          ] else
            ProseText(desk.t('partner.noContact')),
        ],
      ),
    );
  }

  Widget _about(MarketDesk desk, Json one) {
    final notKnown = desk.notKnown;
    final other = desk.strings.isArabic
        ? (one['name_ar'] == null ? null : one['name'])
        : one['name_ar'];
    final facts = <(String, String?)>[
      (desk.t('partner.otherName'), other == null ? null : named(other)),
      (desk.t('form.worksIn'), desk.names(rowsOf(one['markets'])) ?? notKnown),
      (desk.t('form.handles'), desk.names(listOf(one['handles'])) ?? notKnown),
      (desk.t('form.channels'), desk.names(listOf(one['channels'])) ?? notKnown),
      (desk.t('form.capacity'), one['capacity'] == null ? notKnown : named(one['capacity'])),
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
      (desk.t('gap.decided'), desk.byAndAt(one['decided_by'], one['decided_at'])),
      (
        desk.strings('strategy.parts.decision.reason'),
        one['decided_because'] == null ? null : named(one['decided_because']),
      ),
    ];

    return SectionCard(
      title: desk.t('partner.about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (label, value) in facts)
            if (value != null) FactRow(label, value: value),
        ],
      ),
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        CenterList(
          title: t('title'),
          ask: (_, page) => desk.repository.brought(page),
          none: (_, {required isNarrowed}) => t('none'),
          row: (one) => RowTile(
            title: named(one['title'] ?? one['file_name']),
            chips: [
              if (one['has_been_read'] == true)
                StateChip(t('read'), Signal.positive)
              else
                StateChip(t('notRead'), Signal.none),
            ],
            lines: [
              if (one['pages'] != null) '${t('pages')}: ${desk.count(one['pages'])}',
              if (one['brought_at'] case final String at)
                '${t('broughtAt')}: ${desk.formats.dateTime(at)}',
            ],
          ),
        ),
        ProseText(desk.t('partner.papers'), style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }
}
