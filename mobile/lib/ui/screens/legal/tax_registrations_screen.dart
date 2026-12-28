/// Every tax registration of a company, each for one tax in one place, and what does not agree with
/// what Odoo holds.
///
/// A registration is recorded on the company's own file. Here it is read as the tax pages read it.
/// The ones in force and the ones that are not stand apart, and what was recorded under either is
/// kept. Over every company at once the registrations are read and not compared with Odoo, because
/// each company is compared with its own books.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_part_screen.dart';
import 'company_pieces.dart' show CompanyDesk;
import 'compliance_pieces.dart' show StateChip;
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedList;
import 'tax_matters_screen.dart';
import 'tax_pieces.dart';
import 'tax_standing_screen.dart';

class TaxRegistrationsScreen extends StatelessWidget {
  const TaxRegistrationsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.taxRegistrations,
      title: strings('legal.taxRegister.title'),
      auth: auth,
      filters: filters,
      entity: true,
      several: true,
      follows: const {ViewPart.place, ViewPart.day, ViewPart.form},
      regions: (context, subject) {
        final desk = TaxDesk(auth, filters, subject);

        return [
          AsyncSection<Json>(
            rows: 5,
            panel: true,
            load: () => desk.api.registrations(subject.view),
            builder: (context, answer) =>
                subject.every ? _OfEvery(desk, answer) : _Registrations(desk, answer),
          ),
          WaysOn([
            (
              title: strings('legal.taxRegister.tabs.standing'),
              figure: null,
              signal: Signal.none,
              page: () => TaxStandingScreen(auth: auth, filters: filters),
            ),
            (
              title: strings('legal.taxRegister.tabs.matters'),
              figure: null,
              signal: Signal.none,
              page: () => TaxMattersScreen(auth: auth, filters: filters),
            ),
          ]),
        ];
      },
    );
  }
}

/// A part of the company's own file, where a thing these pages only read is recorded: its
/// `registrations`, its `tax` treatment, the books under its `identity`, or the entries of its own
/// under `money`.
Widget companyFilePart(BuildContext context, TaxDesk desk, String part) =>
    _filePart(context, CompanyDesk.of(desk.auth, desk.filters, desk.subject), part);

Widget _filePart(BuildContext context, CompanyDesk desk, String part) => CompanyPartScreen(
  desk: desk,
  part: part,
  title: Strings.of(context)(switch (part) {
    'tax' => 'legal.taxRegister.matters.us',
    'identity' => 'legal.record.companies.title',
    'money' => 'legal.onADay.sections.money',
    _ => 'legal.taxRegister.tabs.registered',
  }),
  // The page this one came from is asked again on the way back.
  onWritten: () async {},
);

/// Opens such a part.
class CompanyFileLink extends StatelessWidget {
  const CompanyFileLink(this.desk, this.part, {super.key});

  final TaxDesk desk;
  final String part;

  @override
  Widget build(BuildContext context) => LinkText(
    Strings.of(context)('legal.taxRegister.record'),
    onTap: () => openAndReturn(context, companyFilePart(context, desk, part)),
  );
}

/// Where every company the reader may open is registered: a line each, which opens that company's own
/// file. One company's answer holds more than the registrations, and none of the rest is here.
class _OfEvery extends StatelessWidget {
  const _OfEvery(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxRegister.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        EachCompany(
          mapOf(answer['meta']),
          desk: desk.desk,
          figures: [
            (label: said('stands.in_force'), count: (counts) => counts['standing'], tone: null),
            (
              label: said('uncheckedCount'),
              count: (counts) => counts['unverified'],
              tone: Urgency.warning,
            ),
            (label: said('list'), count: (counts) => counts['count'], tone: null),
          ],
        ),
        PagedList(
          title: said('list'),
          first: answer,
          page: (page) => desk.api.registrations({...desk.subject.view, 'page': page}),
          row: (row) => _Registration(
            row,
            company: companyOf(strings, row),
            onTap: () => desk.desk.openUnder(
              context,
              row,
              (desk) => _filePart(context, CompanyDesk.at(desk), 'registrations'),
              title: said('tabs.registered'),
            ),
          ),
          none: desk.subject.viewed ? strings('legal.view.nothing') : said('listNone'),
          notes: [said('findings.oneByOne')],
        ),
      ],
    );
  }
}

class _Registrations extends StatelessWidget {
  const _Registrations(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final rows = rowsOf(data['registrations']);
    bool isInactive(Json row) => mapOf(row['kind'])['key'] == 'inactive_registration';
    final listed = rows.where((row) => !isInactive(row)).toList();
    final inactive = rows.where(isInactive).toList();
    // What the tax settings of each company said before what they say now.
    final before = [
      for (final company in rowsOf(data['companies']))
        for (final one in rowsOf(company['before'])) (company: company['company'], one: one),
    ];
    final inForce = rows.where((row) => row['stands'] == 'in_force').toList();
    // Null where this reader may not see what Odoo recorded, which is not finding no difference.
    final compared = data['findings'] is List;
    final findings = rowsOf(data['findings']);
    final unsaid = rowsOf(data['companies']).where((one) => one['state'] == 'unknown').toList();
    final period = mapOrNull(meta['findings_period']);
    String said(String key, [Json? args]) => strings('legal.taxRegister.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: inForce.isEmpty
              ? said('none')
              : strings.plural('legal.taxRegister.some', inForce.length),
          signal: inForce.isEmpty ? Signal.none : Signal.positive,
          why: inForce.isEmpty && desk.subject.viewed
              ? strings('legal.view.nothing')
              : said(inForce.isEmpty ? 'noneWhy' : 'someWhy'),
          facts: [
            Fact(strings('legal.shared.asOf'), formats.date('${meta['as_of']}')),
            Fact(
              said('places'),
              formats.count({for (final row in inForce) mapOf(row['jurisdiction'])['id']}.length),
            ),
            Fact(
              said('differences'),
              compared ? formats.count(findings.length) : said('notCompared'),
              quiet: !compared,
            ),
          ],
        ),
        Panel(
          title: said('list'),
          rows: [
            if (listed.isEmpty)
              NothingYet(
                desk.subject.viewed
                    ? strings('legal.view.nothing')
                    : said(inactive.isEmpty ? 'listNone' : 'none'),
              ),
            for (final row in listed) _Registration(row),
          ],
          foot: desk.auth.fromOutside ? null : CompanyFileLink(desk, 'registrations'),
        ),
        if (inactive.isNotEmpty)
          Panel(
            title: said('inactive'),
            note: said('inactiveNote'),
            rows: [for (final row in inactive) _Registration(row)],
          ),
        if (before.isNotEmpty)
          Panel(
            title: said('before.title'),
            note: said('before.note'),
            rows: [
              for (final (:company, :one) in before) EarlierRegistration(one, company: company),
            ],
          ),
        Panel(
          title: said('findings.title'),
          note: compared
              ? [
                  if (period != null)
                    said('findings.note', {'from': day(period['from']), 'to': day(period['to'])}),
                  if (meta['reads_every_book'] == false) said('findings.partial'),
                ].join(' ')
              : null,
          rows: [
            for (final one in findings)
              RecordRow(
                title: titleOf(strings, one) ?? '',
                lines: [inLanguage(strings, one['detail'], one['detail_ar'])],
              ),
            // The reports ask the setting and not the register, so one nobody has answered is a gap
            // of its own.
            for (final one in unsaid)
              RecordRow(
                title: said('findings.unsaidName'),
                lines: [
                  said('findings.unsaid', {'company': named(one['company'])}),
                ],
                onTap: desk.auth.opens(LegalModule.tax)
                    ? () => openAndReturn(context, LegalModule.tax.screen(desk.auth, desk.filters))
                    : null,
              ),
            if (!compared)
              NothingYet(
                saidOf(strings, meta['recorded_withheld_because']) ?? said('findings.withheld'),
              )
            else if (findings.isEmpty && unsaid.isEmpty)
              NothingYet(
                desk.subject.viewed ? strings('legal.view.nothing') : said('findings.none'),
              ),
          ],
        ),
      ],
    );
  }
}

/// What the tax settings of one company said before. It may be a number that was put right and not a
/// registration that ended: nobody recorded which, and the note over these says both.
class EarlierRegistration extends StatelessWidget {
  const EarlierRegistration(this.one, {super.key, this.company});

  final Json one;

  /// Null on a page that is about that one company.
  final Object? company;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('legal.taxRegister.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));
    final (from, until) = (one['from'], one['until']);
    final number = one['number'] == null
        ? said('noNumber')
        : said('number', {'number': named(one['number'])});

    return RecordRow(
      title: company == null ? number : '$company',
      lines: [
        if (company != null) number,
        if (from != null && until != null)
          said('between', {'from': day(from), 'until': day(until)})
        else if (from != null)
          said('since', {'on': day(from)}),
        if (one['replaced_at'] case final at?)
          said(one['stated_by'] == null ? 'before.replaced' : 'before.by', {
            'name': named(one['stated_by']),
            'on': day(at),
          }),
      ],
    );
  }
}

/// One tax in one place: its number and who gave it, since when, and whether Odoo agrees.
class _Registration extends StatelessWidget {
  const _Registration(this.row, {this.company, this.onTap});

  final Json row;

  /// Whose it is, in a list of several companies, each of which opens its own file.
  final String? company;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    String said(String key, [Json? args]) => strings('legal.taxRegister.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));

    final from = row['effective_from'] ?? row['registered_on'];
    final until = row['effective_to'];
    final evidence = mapOf(row['evidence'])['state'];
    final authority = nameOf(strings, row['authority']);

    return RecordRow(
      title: together(strings, [
        inLanguage(strings, row['label'], row['label_ar']),
        nameOf(strings, row['jurisdiction']),
      ]),
      company: company,
      onTap: onTap,
      end: StateChip(said('stands.${row['stands']}'), switch (row['stands']) {
        'in_force' => Signal.positive,
        'not_active' => Signal.warning,
        _ => Signal.none,
      }),
      lines: [
        if (row['number'] == null)
          said('noNumber')
        else if (authority == null)
          said('number', {'number': named(row['number'])})
        else
          said('numberWith', {'number': named(row['number']), 'authority': named(authority)}),
        if (from != null && until != null)
          said('between', {'from': day(from), 'until': day(until)})
        else if (from != null)
          said(row['stands'] == 'not_yet' ? 'begins' : 'since', {'on': day(from)}),
        if (row['files_as_a_group'] == true) said('asAGroup'),
        if (row['verified'] != true) said('unchecked'),
      ],
      children: [
        // A missing number is said already, and is not one that Odoo disagrees with.
        if (evidence != null && evidence != 'no_number_recorded')
          ProseText(
            said('evidence.$evidence'),
            style: theme.textTheme.bodySmall?.copyWith(
              color: evidence == 'another_number_is_held'
                  ? PremierColors.of(context).negative
                  : null,
              fontWeight: evidence == 'another_number_is_held' ? FontWeight.w500 : null,
            ),
          ),
      ],
    );
  }
}
