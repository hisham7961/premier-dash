/// Who makes our products and who answers for them, each once, with their sites and the
/// certificates of each site. Which product each one is for is said in that product's market file.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'compliance_pieces.dart' show FactRow, StateChip;
import 'market_pieces.dart';
import 'paper_pieces.dart';

const _certificates = [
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
      adding: !auth.may('legal.manage_documents')
          ? null
          : (label: strings('legal.products.parties.add'), sheet: () => _add(context), then: null),
      regions: (context) => [
        FindList(
          note: strings('legal.products.parties.subtitle'),
          hint: mayFind ? strings('legal.products.parties.search') : null,
          ask: ProductFilesRepository(auth.api).parties,
          none: (narrowed) =>
              strings('legal.products.parties.${narrowed.isEmpty ? 'none' : 'noneFound'}'),
          notes: (meta) => [
            if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
          ],
          row: (party, _) => _Party(party, auth: auth),
        ),
      ],
    );
  }
}

/// Where it is. That much is open to somebody its name is withheld from, and stands in its place.
String? _where(Strings strings, Json thing) => countryName(strings, thing['country_code']);

class _Party extends StatelessWidget {
  const _Party(this.party, {required this.auth});

  final Json party;
  final AuthController auth;

  Widget _addSite(BuildContext context) {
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final where = _where(strings, party);
    final withheld = party['withheld'] == true;
    final sites = rowsOf(party['sites']);

    return FoldedPart(
      title: withheld ? where ?? strings('legal.shared.withheld') : isolated('${party['name']}'),
      said: [
        if (!withheld) together(strings, [?where, named(party['registration_number'])]),
        sites.isEmpty
            ? strings('legal.products.parties.noSites')
            : strings.plural('legal.products.parties.sites', sites.length),
      ].where((line) => line.isNotEmpty).join('\n'),
      children: [
        for (final site in sites) _Site(site, party: party, auth: auth),
        if (auth.may('legal.manage_documents'))
          ActRow([
            RecordAct.asking(strings('legal.products.parties.addSite'), () => _addSite(context)),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }
}

class _Site extends StatelessWidget {
  const _Site(this.site, {required this.party, required this.auth});

  final Json site;
  final Json party;
  final AuthController auth;

  Widget _addCertificate(BuildContext context) {
    final strings = Strings.of(context);
    final asking = Asking(context, auth);
    String said(String key) => strings('legal.products.parties.$key');

    return AskSheet(
      title: said('addCertificate'),
      action: strings('app.save'),
      asks: (_) => [
        pickAsk(
          'kind',
          strings('legal.shared.kind'),
          choices: asking.named(_certificates, 'legal.products.parties.kind'),
          required: true,
        ),
        FormAsk.words(
          'standard_reference',
          strings('legal.products.file.standard'),
          required: true,
        ),
        FormAsk.words('number', strings('legal.products.file.number'), required: true),
        FormAsk.words('issued_by', said('issuedBy'), required: true),
        FormAsk.day('issued_on', said('issuedOn')),
        FormAsk.day('expires_on', strings('legal.products.file.expiresOn')),
        FormAsk.words('scope', said('scope'), lines: 2),
        asking.paper(idOf(party['legal_entity_id'])),
      ],
      send: (body) => ProductFilesRepository(auth.api).recordCertificate(idOf(site['id']), body),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final where = _where(strings, site);
    final certificates = rowsOf(site['certificates']);
    final name = site['withheld'] != true
        ? isolated('${site['name']}')
        : where == null
        ? strings('legal.shared.withheld')
        : strings('legal.products.parties.siteIn', {'country': where});

    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Text(name, style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two)),
          if (site['withheld'] != true)
            if (together(strings, [?where, named(site['address'])]) case final line
                when line.isNotEmpty)
              ProseText(line, style: theme.textTheme.bodySmall),
          if (certificates.isEmpty)
            ProseText(
              strings('legal.products.parties.noCertificates'),
              style: theme.textTheme.bodySmall,
            ),
          for (final row in certificates) _Certificate(row, auth: auth),
          if (auth.may('legal.manage_documents'))
            ActRow([
              RecordAct.asking(
                strings('legal.products.parties.addCertificate'),
                () => _addCertificate(context),
                quiet: true,
              ),
            ], done: (_) => SectionedPage.refresh(context)),
        ],
      ),
    );
  }
}

class _Certificate extends StatelessWidget {
  const _Certificate(this.row, {required this.auth});

  final Json row;
  final AuthController auth;

  Widget _withdraw(Strings strings) {
    String said(String key) => strings('legal.products.parties.$key');

    return AskSheet(
      title: said('withdrawTitle'),
      body: said('withdrawIntro'),
      action: said('withdraw'),
      danger: true,
      held: {'withdrawn_on': today},
      asks: (_) => [FormAsk.day('withdrawn_on', said('withdrawnOn'), required: true)],
      send: (body) => ProductFilesRepository(auth.api).withdrawCertificate(idOf(row['id']), body),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final valid = row['in_force'] == true;
    String said(String key) => strings('legal.products.parties.$key');
    String? day(String name) => row[name] == null ? null : formats.date('${row[name]}');

    final facts = {
      strings('legal.products.file.number'): isolated('${row['number'] ?? ''}'),
      said('issuedBy'): isolated('${row['issued_by'] ?? ''}'),
      said('scope'): isolated('${row['scope'] ?? ''}'),
      said('issuedOn'): day('issued_on') ?? '',
      strings('legal.products.file.expiresOn'): day('expires_on') ?? '',
      said('withdrawnOn'): day('withdrawn_on') ?? '',
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Divider(height: 14),
        FigureRow(
          start: Text(
            row['standard_reference'] == null
                ? said('kind.${row['kind']}')
                : isolated('${row['standard_reference']}'),
            style: Theme.of(context).textTheme.bodyLarge,
          ),
          end: StateChip(
            said(valid ? 'inForce' : 'notInForce'),
            valid ? Signal.positive : Signal.danger,
          ),
        ),
        for (final MapEntry(key: label, :value) in facts.entries)
          if (value != isolated('') && value.isNotEmpty) FactRow(label, value: value),
        if (auth.may('legal.manage_documents') && row['withdrawn_on'] == null)
          ActRow([
            RecordAct.asking(said('withdraw'), () => _withdraw(strings), quiet: true),
          ], done: (_) => SectionedPage.refresh(context)),
      ],
    );
  }
}
