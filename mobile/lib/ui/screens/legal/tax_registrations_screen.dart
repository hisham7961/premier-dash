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
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'company_part_screen.dart';
import 'company_pieces.dart' show CompanyDesk;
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
      hasSides: true,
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
          RowPanel(
            children: [
              for (final (tab, page) in [
                ('standing', () => TaxStandingScreen(auth: auth, filters: filters)),
                ('matters', () => TaxMattersScreen(auth: auth, filters: filters)),
              ])
                EntryRow(
                  name: strings('legal.taxRegister.tabs.$tab'),
                  goesOn: true,
                  onTap: () => openAndReturn(context, page()),
                ),
            ],
          ),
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
          row: (row) => Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.four),
            child: _Registration(
              row,
              company: companyOf(strings, row),
              onTap: () => desk.desk.openUnder(
                context,
                row,
                (desk) => _filePart(context, CompanyDesk.at(desk), 'registrations'),
                title: said('tabs.registered'),
              ),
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

    final others = [
      for (final row in listed)
        if (row['stands'] != 'in_force') row,
    ];
    final mayRecord = !desk.auth.fromOutside;
    final settings = desk.auth.opens(LegalModule.tax)
        ? () => openAndReturn(context, LegalModule.tax.screen(desk.auth, desk.filters))
        : null;
    void record() => openAndReturn(context, companyFilePart(context, desk, 'registrations'));
    final differs = findings.isNotEmpty || unsaid.isNotEmpty;
    final whatWasCompared = [
      if (compared && period != null)
        said('findings.note', {'from': day(period['from']), 'to': day(period['to'])}),
      if (compared && meta['reads_every_book'] == false) said('findings.partial'),
    ];

    return Sides([
      ...gripped(
        context,
        above: (grip) => PartLead(
          title: said('lead'),
          grip: grip,
          answer: Builder(
            builder: (context) => Text(
              inForce.isEmpty
                  ? said('none')
                  : strings.plural('legal.taxRegister.some', inForce.length),
              style: FigureSize.head.words(context),
            ),
          ),
          beneath: [
            for (final row in inForce) RegistrationPlate(row),
            SmallWords([
              if (inForce.isNotEmpty)
                said('someWhy')
              else
                desk.subject.viewed
                    ? strings('legal.view.nothing')
                    : differs || !mayRecord
                    ? said('noneWhy')
                    : null,
              if (!compared)
                saidOf(strings, meta['recorded_withheld_because']) ?? said('findings.withheld')
              else if (!differs)
                said('findings.none'),
              if (!differs) ...whatWasCompared,
            ]),
            // With nothing in force and nothing that differs it is the one act, and stands on the signal.
            if (mayRecord && (inForce.isNotEmpty || differs)) LeadsOn(said('record'), record),
          ],
          foot: '${strings('legal.shared.asOf')} ${formats.date('${meta['as_of']}')}',
        ),
        below: differs
            ? (grip) => Tile(
                rank: mayRecord || settings != null ? Rank.signal : Rank.usual,
                grip: grip,
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      BesideGrip(
                        grip,
                        child: Text(said('findings.title'), style: context.type.titleMedium),
                      ),
                      // The reports ask the setting and not the register, so one nobody has answered is a gap
                      // of its own.
                      for (final one in unsaid)
                        _Differs(
                          said('findings.unsaidName'),
                          why: said('findings.unsaid', {'company': named(one['company'])}),
                          act: settings == null
                              ? null
                              : Act(
                                  strings('legal.modules.tax'),
                                  kind: ActKind.main,
                                  onPressed: settings,
                                ),
                        ),
                      for (final one in findings)
                        _Differs(
                          titleOf(strings, one) ?? '',
                          why: inLanguage(strings, one['detail'], one['detail_ar']),
                        ),
                      SmallWords(whatWasCompared),
                    ],
                  ),
                ),
              )
            : inForce.isEmpty && mayRecord
            ? (grip) => Tile(
                rank: Rank.signal,
                grip: grip,
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.three,
                    children: [
                      BesideGrip(
                        grip,
                        child: ProseText(said('noneWhy'), style: context.type.bodyLarge),
                      ),
                      Act(said('record'), kind: ActKind.main, onPressed: record),
                    ],
                  ),
                ),
              )
            : null,
      ),
      if (others.isNotEmpty || inactive.isNotEmpty || before.isNotEmpty)
        Aside(
          RowPanel(
            title: said('list'),
            children: [
              for (final row in others) _Registration(row),
              if (inactive.isNotEmpty)
                FoldRow(
                  name: said('inactive'),
                  about: said('inactiveNote'),
                  figureText: formats.count(inactive.length),
                  within: (_) => Column(children: [for (final row in inactive) _Registration(row)]),
                ),
              if (before.isNotEmpty)
                FoldRow(
                  name: said('before.title'),
                  about: said('before.note'),
                  figureText: formats.count(before.length),
                  within: (_) => Column(
                    children: [
                      for (final (:company, :one) in before)
                        EarlierRegistration(one, company: company),
                    ],
                  ),
                ),
            ],
          ),
        ),
    ]);
  }
}

/// One thing that does not agree, and where it is put right.
class _Differs extends StatelessWidget {
  const _Differs(this.what, {this.why, this.act});

  final String what;
  final String? why;
  final Widget? act;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.two,
    children: [
      Text(what, style: context.type.titleMedium),
      if (why case final words?) ProseText(words, style: context.type.bodyMedium),
      ?act,
    ],
  );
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

    return EntryRow(
      name: company == null ? number : '$company',
      about: [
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
      ].join('\n'),
    );
  }
}

/// Since when or for how long, whether it files for a group, and whether anybody held it against its certificate.
List<String> _tellsOf(BuildContext context, Json row) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  String said(String key, [Json? args]) => strings('legal.taxRegister.$key', args);
  String day(Object? on) => isolated(formats.date('$on'));
  final from = row['effective_from'] ?? row['registered_on'];
  final until = row['effective_to'];

  return [
    if (from != null && until != null)
      said('between', {'from': day(from), 'until': day(until)})
    else if (from != null)
      said(row['stands'] == 'not_yet' ? 'begins' : 'since', {'on': day(from)}),
    if (row['files_as_a_group'] == true) said('asAGroup'),
    if (row['verified'] != true) said('unchecked'),
  ];
}

/// What Odoo holds beside it. A missing number is said already, and is not one that Odoo disagrees with.
String? _inOdoo(Strings strings, Json row) => switch (mapOf(row['evidence'])['state']) {
  null || 'no_number_recorded' => null,
  final state => strings('legal.taxRegister.evidence.$state'),
};

/// A registration in force as the plate it is: the tax and the place over its number, whole once somebody held it
/// against its certificate and hatched before.
class RegistrationPlate extends StatelessWidget {
  const RegistrationPlate(this.row, {super.key});

  final Json row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hue = context.hues.sky;
    final radius = BorderRadius.circular(Corner.small);
    final isChecked = row['verified'] == true;
    final ink = isChecked ? hue.on : context.shades.text;
    final small = context.type.bodySmall?.copyWith(color: ink);
    final authority = nameOf(strings, row['authority']);
    final isAnother = mapOf(row['evidence'])['state'] == 'another_number_is_held';

    return Container(
      decoration: isChecked
          ? bead(context, hue.hue, corner: Corner.small)
          : bead(context, null, corner: Corner.small, edge: hue.hue, width: 2),
      child: Stack(
        children: [
          if (!isChecked)
            Positioned.fill(
              child: Hatched(radius: radius, color: hue.hue.withValues(alpha: 0.2)),
            ),
          Padding(
            padding: const EdgeInsets.all(Space.four),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                NameText(
                  together(strings, [
                    inLanguage(strings, row['label'], row['label_ar']),
                    nameOf(strings, row['jurisdiction']),
                  ]),
                  style: context.type.titleMedium?.copyWith(color: ink),
                ),
                Text(
                  row['number'] == null
                      ? strings('legal.taxRegister.noNumber')
                      : isolated('${row['number']}'),
                  style:
                      (row['number'] == null
                              ? context.type.titleMedium
                              : FigureSize.head.style(context))
                          ?.copyWith(color: ink),
                ),
                if (authority != null) NameText(authority, style: small),
                for (final words in _tellsOf(context, row)) ProseText(words, style: small),
                if (_inOdoo(strings, row) case final words?)
                  isAnother ? NewsMark(words, news: News.critical) : ProseText(words, style: small),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// One tax in one place as a row: its number and who gave it, since when, and whether Odoo agrees.
class _Registration extends StatelessWidget {
  const _Registration(this.row, {this.company, this.onTap});

  final Json row;

  /// Whose it is, in a list of several companies, each of which opens its own file.
  final String? company;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('legal.taxRegister.$key', args);
    final authority = nameOf(strings, row['authority']);
    final isAnother = mapOf(row['evidence'])['state'] == 'another_number_is_held';

    return EntryRow(
      name: together(strings, [
        inLanguage(strings, row['label'], row['label_ar']),
        nameOf(strings, row['jurisdiction']),
      ]),
      onTap: onTap,
      goesOn: onTap != null,
      // In force is the usual and has no word.
      state: isAnother
          ? NewsMark(_inOdoo(strings, row)!, news: News.critical)
          : row['stands'] == 'in_force'
          ? null
          : NewsMark(
              said('stands.${row['stands']}'),
              news: row['stands'] == 'not_active' ? News.watch : News.calm,
            ),
      about: [
        ?company,
        if (row['number'] == null)
          said('noNumber')
        else if (authority == null)
          said('number', {'number': named(row['number'])})
        else
          said('numberWith', {'number': named(row['number']), 'authority': named(authority)}),
        ..._tellsOf(context, row),
        if (isAnother && row['stands'] != 'in_force')
          said('stands.${row['stands']}')
        else if (!isAnother)
          ?_inOdoo(strings, row),
      ].join('\n'),
    );
  }
}
