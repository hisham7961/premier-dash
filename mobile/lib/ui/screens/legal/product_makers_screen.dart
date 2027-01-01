/// Who makes our products and who answers for them, each once, with their sites and the
/// certificates of each site. Which product each one is for is said in that product's market file.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadCount, SmallWords, gripped;
import 'choosing.dart';
import 'common_asks.dart';
import 'law_pieces.dart' show IfAny;
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'product_pieces.dart';

const _kinds = [
  'good_manufacturing_practice',
  'quality_management',
  'factory_licence',
  'halal_site',
  'other',
];

class ProductMakersScreen extends StatelessWidget {
  const ProductMakersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  Widget _add(BuildContext context) {
    final strings = Strings.of(context);
    final asking = Asking(context, auth);

    return ReadySheet<List<Choice>>(
      load: asking.holders,
      builder: (context, holders) => AskSheet(
        title: strings('legal.products.parties.add'),
        body: strings('legal.products.parties.addIntro'),
        action: strings('app.save'),
        held: Asking.onlyHolder(holders),
        asks: (_) => [
          asking.holder(holders),
          FormAsk.words('name', strings('legal.products.file.party'), required: true),
          asking.country('country_code'),
          FormAsk.words('registration_number', strings('legal.products.parties.registration')),
        ],
        send: (body) {
          final held = heldBy(body);

          return ProductFilesRepository(auth.api)
              .recordParty(idOf(held['legal_entity_id']), {...held}..remove('legal_entity_id'));
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // The server does not look in names this reader may not see, and nor is there a box for it.
    final mayFind = auth.may('legal.view_sensitive_parties');

    return PlainPage(
      title: strings('legal.products.tabs.parties'),
      about: strings('legal.products.parties.subtitle'),
      hasSides: true,
      adding: !auth.may('legal.manage_documents')
          ? null
          : (label: strings('legal.products.parties.add'), sheet: () => _add(context), then: null),
      regions: (context) => [
        FindList(
          hasSides: true,
          title: strings('legal.products.parties.listed'),
          hint: mayFind ? strings('legal.products.parties.search') : null,
          ask: ProductFilesRepository(auth.api).parties,
          none: (narrowed) =>
              strings('legal.products.parties.${narrowed.isEmpty ? 'none' : 'noneFound'}'),
          notes: (meta) => [
            if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
          ],
          lead: (context, parties, meta) =>
              _lead(context, parties, isAll: ((meta['last_page'] as num?) ?? 1) <= 1),
          row: (party, _) => _Party(party, auth: auth),
        ),
      ],
    );
  }

  /// The certificates along the days they end on, and into them what has to be done: the sites nothing in force speaks
  /// for, or where the sites are while every one of them has its certificate.
  List<Widget> _lead(BuildContext context, List<Json> parties, {required bool isAll}) {
    final sites = [
      for (final party in parties)
        for (final site in rowsOf(party['sites'])) (party: party, site: site),
    ];
    if (sites.isEmpty) return const [];
    final bare = [
      for (final at in sites)
        if (!_certificates(at.site).any((row) => row['in_force'] == true)) at,
    ];

    return [
      ...gripped(
        context,
        above: (grip) => _InForce(sites, isAll: isAll, grip: grip),
        below: (grip) => bare.isEmpty
            ? _WhereSites(sites, grip: grip)
            : _BareSites(bare, auth: auth, grip: grip),
      ),
      if (bare.isNotEmpty) _WhereSites(sites),
    ];
  }
}

/// A site with whoever it belongs to.
typedef _Placed = ({Json party, Json site});

List<Json> _certificates(Json site) => rowsOf(site['certificates']);

/// Where it is. That much is open to somebody its name is withheld from, and stands in its place.
String? _where(Strings strings, Json thing) => countryName(strings, thing['country_code']);

String _partyName(Strings strings, Json party) => party['withheld'] == true
    ? _where(strings, party) ?? strings('legal.shared.withheld')
    : isolated('${party['name']}');

String _siteName(Strings strings, Json site) {
  if (site['withheld'] != true) return isolated('${site['name']}');

  return switch (_where(strings, site)) {
    final where? => strings('legal.products.parties.siteIn', {'country': where}),
    null => strings('legal.shared.withheld'),
  };
}

String _certificateName(Strings strings, Json row) => row['standard_reference'] == null
    ? strings('legal.products.parties.kind.${row['kind']}')
    : isolated('${row['standard_reference']}');

Widget _addSite(BuildContext context, AuthController auth, Json party) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);

  return AskSheet(
    title: strings('legal.products.parties.addSite'),
    action: strings('app.save'),
    held: {'country_code': asking.countryHeld(party['country_code'])},
    asks: (_) => [
      FormAsk.words('name', strings('legal.products.parties.siteName'), required: true),
      asking.country('country_code'),
      FormAsk.words('address', strings('legal.products.parties.address'), lines: 2),
    ],
    send: (body) => ProductFilesRepository(auth.api).recordSite(idOf(party['id']), body),
  );
}

Widget _addCertificate(BuildContext context, AuthController auth, _Placed at) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);
  String said(String key) => strings('legal.products.parties.$key');

  return AskSheet(
    title: said('addCertificate'),
    about: _siteName(strings, at.site),
    action: strings('app.save'),
    asks: (_) => [
      pickAsk(
        'kind',
        strings('legal.shared.kind'),
        choices: asking.named(_kinds, 'legal.products.parties.kind'),
        required: true,
      ),
      FormAsk.words('standard_reference', strings('legal.products.file.standard'), required: true),
      FormAsk.words('number', strings('legal.products.file.number'), required: true),
      FormAsk.words('issued_by', said('issuedBy'), required: true),
      FormAsk.day('issued_on', said('issuedOn')),
      FormAsk.day('expires_on', strings('legal.products.file.expiresOn')),
      FormAsk.words('scope', said('scope'), lines: 2),
      asking.paper(idOf(at.party['legal_entity_id'])),
    ],
    send: (body) => ProductFilesRepository(auth.api).recordCertificate(idOf(at.site['id']), body),
  );
}

Widget _withdraw(Strings strings, AuthController auth, Json row) {
  String said(String key) => strings('legal.products.parties.$key');

  return AskSheet(
    title: said('withdrawTitle'),
    about: _certificateName(strings, row),
    body: said('withdrawIntro'),
    action: said('withdraw'),
    danger: true,
    held: {'withdrawn_on': today},
    asks: (_) => [FormAsk.day('withdrawn_on', said('withdrawnOn'), required: true)],
    send: (body) => ProductFilesRepository(auth.api).withdrawCertificate(idOf(row['id']), body),
  );
}

/// How many certificates are in force, and each that ends on its day.
class _InForce extends StatelessWidget {
  const _InForce(this.sites, {required this.isAll, this.grip});

  final List<_Placed> sites;

  /// These are all the parties there are, and not the first page of them.
  final bool isAll;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final each = [
      for (final at in sites)
        for (final row in _certificates(at.site)) (at: at, row: row),
    ];
    final inForce = each.where((one) => one.row['in_force'] == true).length;
    final now = DateTime.parse(today);
    final ends = [
      for (final (:at, :row) in each)
        if (row['expires_on'] case final String on when row['withdrawn_on'] == null)
          (
            name: _certificateName(strings, row),
            under: together(strings, [
              _siteName(strings, at.site),
              if (at.party['withheld'] != true) _partyName(strings, at.party),
            ]),
            days: DateTime.parse(on).difference(now).inDays,
            on: on,
            onOpen: null,
          ),
    ]..sort((a, b) => a.days.compareTo(b.days));
    final foot = isAll ? null : strings('legal.products.parties.ofPage');

    return Tile(
      title: strings('legal.products.parties.certificates'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Wrap(
              spacing: Space.six,
              runSpacing: Space.two,
              crossAxisAlignment: WrapCrossAlignment.end,
              children: [
                LeadCount(inForce),
                if (each.length > inForce)
                  BesideAnswers([
                    (
                      words: strings('legal.products.parties.notInForce'),
                      figure: formats.count(each.length - inForce),
                      news: News.critical,
                    ),
                  ]),
              ],
            ),
            if (ends.isNotEmpty)
              PapersAlong(
                ends,
                says: strings('legal.products.parties.certificates'),
                grip: grip,
                foot: foot,
              )
            else
              AboveGrip(grip, child: foot == null ? null : SmallWords([foot])),
          ],
        ),
      ),
    );
  }
}

/// The sites with nothing in force, each with the act that puts it right for whoever may.
class _BareSites extends StatelessWidget {
  const _BareSites(this.bare, {required this.auth, this.grip});

  final List<_Placed> bare;
  final AuthController auth;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayWrite = auth.may('legal.manage_documents');

    return Tile(
      rank: mayWrite ? Rank.signal : Rank.usual,
      block: mayWrite ? null : (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.products.parties.bare'))),
            for (final (index, at) in bare.indexed)
              EntryRow(
                name: _siteName(strings, at.site),
                about: at.party['withheld'] == true ? null : _partyName(strings, at.party),
                beneath: mayWrite
                    ? ActRow([
                        RecordAct.asking(
                          strings('legal.products.parties.addCertificate'),
                          () => _addCertificate(context, auth, at),
                          primary: index == 0,
                        ),
                      ], done: (_) => SectionedPage.refresh(context))
                    : null,
              ),
          ],
        ),
      ),
    );
  }
}

/// The countries the sites stand in, the most first, a dot for each site.
class _WhereSites extends StatelessWidget {
  const _WhereSites(this.sites, {this.grip});

  final List<_Placed> sites;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final held = <String, int>{};
    for (final at in sites) {
      final name = _where(strings, at.site) ?? strings('legal.shared.notRecorded');
      held[name] = (held[name] ?? 0) + 1;
    }
    final places = held.entries.toList()..sort((a, b) => b.value.compareTo(a.value));

    return Tile(
      block: (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.products.parties.whereSites'))),
            for (final MapEntry(key: name, value: count) in places)
              EntryRow(
                name: name,
                figure: Text(isolated(formats.count(count)), style: FigureSize.head.style(context)),
              ),
          ],
        ),
      ),
    );
  }
}

/// One of them: who it is, and under it the sites with what each of them is certified for.
class _Party extends StatelessWidget {
  const _Party(this.party, {required this.auth});

  final Json party;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sites = rowsOf(party['sites']);

    return FoldRow(
      name: _partyName(strings, party),
      about: [
        if (party['withheld'] != true)
          ?together(strings, [?_where(strings, party), named(party['registration_number'])]).ifAny,
        if (sites.isEmpty) strings('legal.products.parties.noSites'),
      ].join('\n').ifAny,
      figureText: sites.isEmpty
          ? null
          : strings.plural('legal.products.parties.sites', sites.length),
      within: (_) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (final site in sites) _Site((party: party, site: site), auth: auth),
          if (auth.may('legal.manage_documents'))
            ActRow([
              RecordAct.asking(
                strings('legal.products.parties.addSite'),
                () => _addSite(context, auth, party),
              ),
            ], done: (_) => SectionedPage.refresh(context)),
        ],
      ),
    );
  }
}

class _Site extends StatelessWidget {
  const _Site(this.at, {required this.auth});

  final _Placed at;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final site = at.site;
    final certificates = _certificates(site);
    // The country is said where it is another one than that of whoever it belongs to.
    final isElsewhere = site['country_code'] != at.party['country_code'];
    final place = site['withheld'] == true
        ? ''
        : together(strings, [if (isElsewhere) ?_where(strings, site), named(site['address'])]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            NameText(_siteName(strings, site), style: context.type.titleSmall),
            if (place.isNotEmpty) SmallWords([place]),
            if (certificates.isEmpty)
              SmallWords([strings('legal.products.parties.noCertificates')]),
          ],
        ),
        for (final row in certificates) _Certificate(row, auth: auth),
        if (auth.may('legal.manage_documents'))
          ActRow([
            RecordAct.asking(
              strings('legal.products.parties.addCertificate'),
              () => _addCertificate(context, auth, at),
              quiet: true,
            ),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }
}

/// A certificate on a ground of its own inside the opened row: whether it holds, and what is written on it.
class _Certificate extends StatelessWidget {
  const _Certificate(this.row, {required this.auth});

  final Json row;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final valid = row['in_force'] == true;
    String said(String key) => strings('legal.products.parties.$key');
    String? day(String name) => row[name] == null ? null : formats.date('${row[name]}');
    String? words(String name) => row[name] == null ? null : isolated('${row[name]}');

    return DecoratedBox(
      decoration: BoxDecoration(
        color: context.shades.up,
        borderRadius: BorderRadius.circular(Corner.inner),
      ),
      child: Padding(
        padding: const EdgeInsets.all(Space.four),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              spacing: Space.three,
              children: [
                NameText(_certificateName(strings, row), style: context.type.titleSmall),
                NewsMark(
                  said(valid ? 'inForce' : 'notInForce'),
                  news: valid ? News.good : News.critical,
                ),
              ],
            ),
            Pairs([
              for (final (name, value) in [
                (strings('legal.products.file.number'), words('number')),
                (said('issuedBy'), words('issued_by')),
                (said('scope'), words('scope')),
                (said('issuedOn'), day('issued_on')),
                (strings('legal.products.file.expiresOn'), day('expires_on')),
                (said('withdrawnOn'), day('withdrawn_on')),
              ])
                if (value != null) (name, value),
            ]),
            if (auth.may('legal.manage_documents') && row['withdrawn_on'] == null)
              ActRow([
                RecordAct.asking(
                  said('withdraw'),
                  () => _withdraw(strings, auth, row),
                  quiet: true,
                ),
              ], done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );
  }
}
