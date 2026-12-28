/// Every tax matter there is to keep an eye on, and what the approved rules say of each: covered,
/// not covered, or waiting for a record nobody keeps.
///
/// Not covered is not "nothing is required", and the page says so before it counts.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_industries.dart' show appliesSignal;
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'period_words.dart';
import 'presence_screen.dart';
import 'tax_alternatives_screen.dart';
import 'tax_pieces.dart';
import 'tax_register_screen.dart';
import 'tax_registrations_screen.dart' show CompanyFileLink;
import 'tax_standing_screen.dart';
import 'tax_withholding_screen.dart';
import 'treaties_screen.dart';

class TaxMattersScreen extends StatelessWidget {
  const TaxMattersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxRegistrations,
    page: 'legal.taxMatters',
    title: Strings.of(context)('legal.taxRegister.tabs.matters'),
    auth: auth,
    filters: filters,
    entity: true,
    follows: const {ViewPart.day},
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          rows: 8,
          panel: true,
          load: () => desk.api.registrations(subject.view),
          builder: (context, answer) => _Matters(desk, answer),
        ),
      ];
    },
  );
}

/// Where a matter is read or worked on. One that has no page of its own, or whose page this reader
/// may not open, has none here.
Widget? pageOfMatter(TaxDesk desk, Object? matter) {
  final TaxDesk(:auth, :filters) = desk;
  // One of the leading pages, or one behind it by its own id.
  Widget? behind(LegalModule module, [(String, Widget Function())? page]) =>
      auth.opensPage(page?.$1 ?? module.page) ? page?.$2() ?? module.screen(auth, filters) : null;
  Widget? register(TaxRegister register) => behind(LegalModule.taxLedger, (
    'legal.taxLedger.register',
    () => TaxRegisterScreen(auth: auth, filters: filters, register: register),
  ));

  return switch (matter) {
    'vat' || 'gst' || 'sales_tax' => behind(LegalModule.taxPosition),
    'corporate_income' ||
    'digital_services' ||
    'customs' ||
    'payroll' => behind(LegalModule.otherTaxes),
    'withholding' => behind(LegalModule.otherTaxes, (
      'legal.withholding',
      () => TaxWithholdingScreen(auth: auth, filters: filters),
    )),
    'residency' || 'economic_nexus' => behind(LegalModule.taxRegistrations, (
      'legal.taxStanding',
      () => TaxStandingScreen(auth: auth, filters: filters),
    )),
    // Two that are read in another part of the center than the taxes.
    'treaties' when auth.opensPage(auth.fromOutside ? 'legal.rules' : 'legal.treaties') =>
      TreatiesScreen(auth: auth, filters: filters),
    'permanent_establishment'
        when auth.opensPage(auth.fromOutside ? 'legal.entities' : 'legal.presence') =>
      PresenceScreen(auth: auth, filters: filters),
    'registration_monitoring' => behind(LegalModule.thresholds),
    'filing' => behind(LegalModule.filings),
    'payments' || 'refunds' || 'penalties' => behind(LegalModule.taxLedger),
    'optimization' => behind(LegalModule.taxPosition, (
      'legal.taxAlternatives',
      () => TaxAlternativesScreen(auth: auth, filters: filters),
    )),
    'credits' => register(TaxRegister.credits),
    'losses' => register(TaxRegister.results),
    'provisions' => register(TaxRegister.provisions),
    _ => null,
  };
}

class _Matters extends StatelessWidget {
  const _Matters(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  static const _groups = ['taxes', 'levels', 'reliefs', 'standing', 'afterwards'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final matters = rowsOf(data['domains']);
    final forms = rowsOf(data['forms']);
    String said(String key, [Json? args]) => strings('legal.taxRegister.matters.$key', args);
    String count(String state) =>
        formats.count(matters.where((one) => one['state'] == state).length);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: said('some', {
            'n': isolated(count('rule_in_force')),
            'all': isolated(formats.count(matters.length)),
          }),
          why: inLanguage(strings, meta['coverage_note'], meta['coverage_note_ar']),
          facts: [
            Fact(strings('legal.shared.asOf'), formats.date('${meta['as_of']}')),
            for (final state in const ['not_covered', 'no_source'])
              Fact(said('state.$state'), count(state)),
          ],
        ),
        if (meta['asks_us_classification'] == true)
          Panel(
            title: said('us'),
            rows: [_American(mapOrNull(data['us_classification']), viewed: desk.subject.viewed)],
            foot: desk.auth.fromOutside ? null : CompanyFileLink(desk, 'tax'),
          ),
        for (final group in _groups)
          if (matters.where((one) => one['group'] == group).toList() case final rows
              when rows.isNotEmpty)
            Panel(
              title: said('group.$group'),
              rows: [for (final matter in rows) _Matter(desk, matter)],
            ),
        Panel(
          title: said('forms'),
          rows: [
            if (forms.isEmpty)
              NothingYet(desk.subject.viewed ? strings('legal.view.nothing') : said('formsNone')),
            for (final form in forms) _Form(form),
          ],
        ),
      ],
    );
  }
}

class _Matter extends StatelessWidget {
  const _Matter(this.desk, this.matter);

  final TaxDesk desk;
  final Json matter;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final rules = rowsOf(matter['rules']);
    final page = pageOfMatter(desk, matter['domain']);

    return RecordRow(
      title: inLanguage(strings, matter['label'], matter['label_ar']) ?? '',
      end: StateChip(
        strings('legal.taxRegister.matters.state.${matter['state']}'),
        switch (matter['state']) {
          'rule_in_force' || 'on_record' => Signal.positive,
          'no_source' => Signal.warning,
          _ => Signal.none,
        },
      ),
      lines: [inLanguage(strings, matter['why'], matter['why_ar'])],
      onTap: page == null ? null : () => openAndReturn(context, page),
      children: [
        if (rules.isNotEmpty)
          ExpansionTile(
            dense: true,
            shape: const Border(),
            collapsedShape: const Border(),
            tilePadding: EdgeInsets.zero,
            childrenPadding: const EdgeInsets.only(bottom: 6),
            expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
            title: Text(
              strings.plural('legal.taxRegister.matters.rules', rules.length),
              style: small?.copyWith(fontWeight: FontWeight.w500),
            ),
            children: [
              // Two countries may have a rule of one name, so each says where it is from.
              for (final rule in rules)
                ProseText(
                  together(strings, [
                    strings('legal.taxRegister.matters.rule', {
                      'title': named(titleOf(strings, rule)),
                      'place': inLanguage(strings, rule['place'], rule['place_ar']),
                    }),
                    if (rule['contested'] == true) strings('legal.taxRegister.matters.contested'),
                  ]),
                  style: small,
                ),
            ],
          ),
      ],
    );
  }
}

/// A form an approved rule asks for, and whether it asks this company for it.
class _Form extends StatelessWidget {
  const _Form(this.form);

  final Json form;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final needs = [
      for (final gap in rowsOf(form['needs'])) ?inLanguage(strings, gap['label'], gap['label_ar']),
    ];
    String said(String key, [Json? args]) => strings('legal.taxRegister.matters.$key', args);

    return RecordRow(
      title: titleOf(strings, form) ?? named(form['form']),
      end: StateChip(said('applies.${form['applies']}'), appliesSignal(form['applies'])),
      lines: [
        said('form', {
          'form': named(form['form']),
          'place': inLanguage(strings, form['place'], form['place_ar']),
          'frequency': oftenText(strings, form['frequency']),
        }),
      ],
      children: [
        if (needs.isNotEmpty)
          ProseText(
            said('waitsFor', {'what': formatsOf(context).list(needs)}),
            style: Theme.of(context).textTheme.bodySmall
                ?.copyWith(color: PremierColors.of(context).negative),
          ),
      ],
    );
  }
}

/// How the United States classifies the company, which its legal form does not say.
class _American extends StatelessWidget {
  const _American(this.classification, {required this.viewed});

  final Json? classification;
  final bool viewed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('legal.taxRegister.matters.$key', args);
    final held = classification;

    return held == null
        ? RecordRow(
            title: strings('legal.shared.notRecorded'),
            lines: [viewed ? strings('legal.view.nothing') : said('usNone')],
            quiet: true,
          )
        : RecordRow(
            title: inLanguage(strings, held['label'], held['label_ar']) ?? '',
            lines: [
              said('usSince', {'on': isolated(formatsOf(context).date('${held['since']}'))}),
              if (held['verified'] != true) said('usUnchecked'),
            ],
            children: [if (held['basis'] case final basis?) QuoteText('$basis')],
          );
  }
}
