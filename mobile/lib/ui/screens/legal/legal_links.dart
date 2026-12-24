/// Where a link into the Legal & Compliance Center opens on this phone.
///
/// The server addresses a legal record by the page it is on and the legal entity it belongs to:
/// `/legal/cases?entity=7&record=12`. The pages here are the web's under the same addresses, so the
/// link is read once, for a search hit and for an alert alike. The pages of a group of companies are
/// opened here too, and those of the business where money is planned and purchases are decided: what is
/// decided about them is asked for in the same list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../account_kinds_screen.dart';
import '../cash_flow_screen.dart';
import '../consolidation/group_links.dart';
import '../reorder_screen.dart';
import 'act_sheet.dart' show openPage;
import 'legal_modules.dart';
import 'legal_records.dart';
import 'market_pieces.dart' show Rights;
import 'of_entity.dart';
import 'portal_screen.dart';

/// Opens the page a link names, on the entity it names, and is done when the reader has come back
/// from it. Null where this phone has no such page or the reader may not open it, so the caller can
/// draw no tap target at all.
Future<void> Function()? legalLink(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
  LegalModule? otherwise,
}) {
  final address = Uri.tryParse(link ?? '');
  if (address == null || address.hasScheme) return null;
  // What a group of companies puts up for approval, and what is decided on a page of the business,
  // waits among everything else that does.
  if (groupPageAt(address, auth, filters) ?? _businessPageAt(address, auth, filters)
      case final page?) {
    return () => openPage(context, page);
  }
  if (!'${address.path}/'.startsWith('/legal/')) return null;

  // A company's own page, entering it and an engagement with it are at its number, and every other
  // page says whose it opens on.
  final entity = int.tryParse(
    address.queryParameters['entity'] ??
        RegExp(r'^/legal/(?:(?:entities|onboarding)/(\d+)|advisors/(\d+)/engagements/)')
            .firstMatch(address.path)
            ?.groups([1, 2])
            .nonNulls
            .firstOrNull ??
        '',
  );
  if (address.path == '/legal/portal' || address.path.startsWith('/legal/portal/')) {
    return _ownPage(context, address, entity, auth, filters);
  }

  // A record is open to whoever may open the page it is listed on, and opens that page where this
  // phone has none of its own for it.
  final record = legalRecord(address, auth, filters);
  final module = LegalModule.at(address.path) ?? otherwise;
  if (module == null) return null;

  // What one business opened to an adviser from outside says nothing about what the next one did.
  final reader = entity == null ? auth.user : auth.user?.under(entity);
  if (reader == null ||
      !_alsoAsks(address.path).every(reader.canSomewhere) ||
      !module.opensTo(
        reader.canSomewhere,
        reader.engagedFor,
        given: reader.givenPages,
        area: _readIn(address.path),
        oneRecord: _givenByItself(address.path),
      )) {
    return null;
  }

  final books = int.tryParse(address.queryParameters['company'] ?? '');
  final place = int.tryParse(address.queryParameters['jurisdiction_id'] ?? '');
  final period = RegExp(r'^\d{4}(-Q[1-4])?$').stringMatch(address.queryParameters['period'] ?? '');

  final isOfEvery = entity != null && filters.legal.every;

  Future<void> open() {
    // Before the page is built, so that it never opens on another entity or other books first.
    if (entity != null) {
      workUnder(auth, filters, entity);
      if (!isOfEvery) filters.legal.chooseEntity(entity);
    }
    if (books != null) {
      entity == null ? filters.legal.openBooks(books) : filters.legal.chooseBooks(books);
    }
    // The place and the filing period a link names become the center's own, as they do on the web.
    if (place != null) {
      final view = filters.legal;
      view.setView(place: place, activity: view.activity, asOf: view.asOf);
    }
    if (period != null) filters.legal.choosePeriod(period);
    final page = record ?? module.screen(auth, filters);

    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (context) => entity == null && books == null
            ? page
            : OfEntity(
                auth: auth,
                filters: filters,
                entityId: entity,
                booksOf: books,
                ofOneCompany: _ofOneCompany.any(address.path.startsWith),
                title: Strings.of(context)('legal.modules.${module.name}'),
                page: (_) => page,
              ),
      ),
    );
  }

  // Where every company is being read, only what the link opens is of the one it names.
  return isOfEvery ? () => filters.legal.reading(entity, open, booksOf: books) : open;
}

/// The records one company of an entity keeps, and another of the same entity does not open.
const _ofOneCompany = [
  '/legal/closing/',
  '/legal/products/files/',
  '/legal/products/recalls/',
  '/legal/products/reports/',
];

/// The page of a plan or of a purchase that somebody asked to have approved. Null where it is another
/// address, or this reader may not open it.
Widget? _businessPageAt(Uri address, AuthController auth, FiltersController filters) =>
    switch (address.path) {
      '/cash-flow' when auth.mayBeside('finance.view') => CashFlowScreen(
        auth: auth,
        filters: filters,
      ),
      '/finance/account-kinds' when auth.mayBeside('finance.view_expenses') => AccountKindsScreen(
        auth: auth,
        filters: filters,
      ),
      '/reorder' when auth.mayBeside('inventory.view') => ReorderScreen(
        auth: auth,
        filters: filters,
        product: int.tryParse(address.queryParameters['product'] ?? ''),
      ),
      _ => null,
    };

/// What a page asks of its reader besides what the list it stands behind asks, as on the web.
List<String> _alsoAsks(String path) => switch (path) {
  '/legal/filings/adjustments' => const ['legal.view_financial_exposure', 'tax.view_exposure'],
  _ when '$path/'.startsWith('/legal/filings/reports/') => const ['reports.view'],
  _ when RegExp(r'^/legal/(entities/\d+/from-file|documents/\d+/redacted-copy)\b').hasMatch(path) =>
    const ['legal.manage_documents'],
  _ => const [],
};

/// Whether an address is of one record that is given to an adviser by itself, though the list it is
/// on is a page about the whole entity: a duty, or one version of a rule.
bool _givenByItself(String path) => RegExp(r'^/legal/(status|rules/versions)/\d+$').hasMatch(path);

/// The part of the center an adviser from outside reads a page in, where it is not the part of the
/// list it stands behind. Nothing for a page that no engagement opens.
String? _readIn(String path) {
  bool behind(String address) => path.startsWith('$address/');

  return switch (path) {
    '/legal/filings/adjustments' => 'tax',
    _ when behind('/legal/jurisdictions') || behind('/legal/cross-border/treaties') => 'rules',
    _ when behind('/legal/rules/packs') || '$path/'.startsWith('/legal/filings/reports/') => '',
    _
        when RegExp(
          r'^/legal/(entities/\d+/(access|from-file|on)|documents/(\d+/redacted-copy|contracts))\b',
        ).hasMatch(path) =>
      '',
    _ => null,
  };
}

/// A page that is an adviser's own: where they start, one of their lists, or one question put to
/// them. Null for whoever works here, who reads the same things on the engagement.
Future<void> Function()? _ownPage(
  BuildContext context,
  Uri address,
  int? entity,
  AuthController auth,
  FiltersController filters,
) {
  if (!auth.fromOutside) return null;

  return () {
    if (entity != null) workUnder(auth, filters, entity);

    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PortalScreen.pageAt('$address', auth: auth, filters: filters),
      ),
    );
  };
}
