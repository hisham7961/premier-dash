/// The Enterprise Connectivity and Operational Intelligence Center out of the lists of its pieces.
///
/// The app's menu holds one entry for all of it. A piece lists its pages in `pages/<piece>.dart` and joins
/// them in [_pages]; their addresses stand in `models/enterprise_pages.dart`. Ids, names, groups and what a
/// page takes are the web's (`resources/js/lib/enterprise/pages`), and `enterprise_frame_test.dart` holds the
/// two to each other. Whose a page is, the server says by its id.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/enterprise_pages.dart';
import '../../../models/records.dart' show SessionUser;
import '../../../state/app_state.dart';
import '../../../state/strategy_view.dart';
import '../center/center.dart';
import '../strategy/strategy_modules.dart' show About;
import 'pages/assure.dart';
import 'pages/base.dart';
import 'pages/builder.dart';
import 'pages/center.dart';
import 'pages/commerce.dart';
import 'pages/files.dart';
import 'pages/hub.dart';
import 'pages/keep.dart';
import 'pages/links.dart';
import 'pages/plan.dart';
import 'pages/tech.dart';
import 'pages/marketing.dart';
import 'pages/ops.dart';
import 'pages/supply.dart';
import 'pages/terms.dart';
import 'pages/ties.dart';
import 'pages/tower.dart';
import 'pages/treasury.dart';
import 'pages/trust.dart';

export '../center/center.dart' show OpensAPage, numberIn;
export '../strategy/strategy_modules.dart' show About;

/// The groups of the center, in the order it draws them: its nine areas, and what stands inside beside them.
enum EnterpriseGroup { areas, inside }

/// The nine areas in the order of the web and of the server. The first opens first.
const enterpriseAreas = [
  'tower',
  'integrations',
  'data',
  'marketing',
  'commerce',
  'treasury',
  'supply',
  'technology',
  'excellence',
];

class EnterpriseModule implements CenterPage<EnterpriseGroup> {
  const EnterpriseModule(
    this.page, {
    required this.piece,
    required this.name,
    EnterpriseGroup? group,
    this.behind,
    this.about = About.either,
    this.takes = const {},
    required this.opens,
  }) : _group = group,
       assert((group == null) != (behind == null), 'an entry of the navigation, or behind one');

  @override
  final String page;
  final String piece;
  final String name;
  final EnterpriseGroup? _group;

  /// The page it stands behind: a record, or a further part of it that is found by its name.
  final String? behind;

  /// One company or several is as good as always. What is asked of one company alone says so.
  final About about;

  /// Which filters its answers follow. No other is offered on it or sent by it.
  final Set<StrategyFilter> takes;
  final OpensAPage opens;

  bool get isEntry => _group != null;

  @override
  EnterpriseGroup get group => _group ?? enterpriseModule(behind!)!.group;

  @override
  String get address => enterpriseAddresses[page]!;

  @override
  String get label => 'enterprise.$piece.pages.$name';

  @override
  Widget screen(AuthController auth, FiltersController filters) => opens(auth, filters, const {});
}

/// Every page of the center this app has.
List<EnterpriseModule> get enterprisePages => enterprisePagesOfATest ?? _pages;

/// Stands in for the list while the frame is tested, which is about any page and no piece's own.
@visibleForTesting
List<EnterpriseModule>? enterprisePagesOfATest;

const _pages = <EnterpriseModule>[
  ...basePages,
  ...builderPages,
  ...centerPages,
  ...commercePages,
  ...termsPages,
  ...filesPages,
  ...hubPages,
  ...assurePages,
  ...keepPages,
  ...linksPages,
  ...techPages,
  ...planPages,
  ...marketingPages,
  ...opsPages,
  ...supplyPages,
  ...tiesPages,
  ...towerPages,
  ...treasuryPages,
  ...trustPages,
];

/// The pages of the center that stay on the web, by id, each with its reason: forms of administration
/// and nothing else.
const enterpriseWebOnly = <String, String>{
  'enterprise.consent':
      'The page a provider leads back to after consent, which is given in a browser.',
  'enterprise.connector.writing':
      'A form of ten steps with an answer of a system beside it, which needs a wide screen.',
};

EnterpriseModule? enterpriseModule(String page) =>
    enterprisePages.where((one) => one.page == page).firstOrNull;

/// The pages of their own that belong to an area beside its views: no record, which needs a number to be opened.
Iterable<EnterpriseModule> pagesWithin(String area) =>
    enterprisePages.where((one) => one.behind == area && !one.address.contains(':'));

/// The center its navigation, its frame and its search are made of.
PagesCenter<EnterpriseGroup, EnterpriseModule> get enterpriseCenter => PagesCenter(
  entry: 'nav.enterprise',
  title: 'enterprise.base.title',
  groupLabels: 'enterprise.base.groups',
  groups: EnterpriseGroup.values,
  pages: inOrderOf(
    {EnterpriseGroup.areas: enterpriseAreas, EnterpriseGroup.inside: const <String>[]},
    [
      for (final page in enterprisePages)
        if (page.isEntry) page,
    ],
    nameOf: (page) => page.name,
  ),
);

/// The page an address is of, with what stands in the places it leaves open. Null where this app has no
/// such page.
({EnterpriseModule module, Map<String, String> at})? enterprisePageAt(String path) =>
    pageByAddress(enterprisePages, path);

/// The page the one entry of the menu leads to: the control tower, and while the center is off the place it
/// is turned on, for whoever may turn it for any company. Null for everybody else.
EnterpriseModule? wayIntoEnterprise(SessionUser? reader) {
  final way = enterpriseCenter.wayIn(reader);
  if (way == null || way.group == EnterpriseGroup.areas) return way;

  const settings = 'enterprise.settings';
  final turn = reader!.pageOf(settings)?.parts.where((one) => one.part == 'turn').firstOrNull;
  final mayTurn = turn == null || (turn.openFor?.isNotEmpty ?? false);

  return mayTurn && reader.opens(settings) ? enterpriseModule(settings) : null;
}
