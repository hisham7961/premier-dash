/// The AI Workforce Center out of the lists of its pieces.
///
/// The app's menu holds one entry for all of it. A piece lists its pages in `pages/<piece>.dart`, and
/// nowhere else on the phone but for their addresses in `models/workforce_pages.dart`:
///
/// ```dart
/// const workPages = <WorkforceModule>[
///   WorkforceModule('workforce.work', piece: 'work', name: 'work', group: WorkforceGroup.operations,
///       takes: {WorkforceFilter.entity, WorkforceFilter.days}, opens: _work),
///   WorkforceModule('workforce.work.item', piece: 'work', name: 'order', behind: 'workforce.work', opens: _order),
/// ];
/// ```
///
/// Ids, names, groups and what a page takes are the web's (`resources/js/lib/workforce/pages`), and
/// `workforce_frame_test.dart` holds the two to each other. Whose a page is, the server says by its id.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/records.dart' show SessionUser;
import '../../../models/workforce_pages.dart';
import '../../../state/app_state.dart';
import '../../../state/workforce_view.dart';
import '../center/center.dart';
import 'pages/academy.dart';
import 'pages/arrange.dart';
import 'pages/chief.dart';
import 'pages/cost.dart';
import 'pages/gov.dart';
import 'pages/memory.dart';
import 'pages/office.dart';
import 'pages/ops.dart';
import 'pages/people.dart';
import 'pages/quality.dart';
import 'pages/shell.dart';
import 'pages/skills.dart';
import 'pages/studio.dart';
import 'pages/talk.dart';
import 'pages/work.dart';

export '../center/center.dart' show OpensAPage, numberIn;

/// The groups of the center, in the order it draws them. One with nothing to open is not drawn.
enum WorkforceGroup { headquarters, workforce, operations, learning, governance }

/// Whom a page is about: one office, one person over all their offices, or the installation.
enum Whose { office, mine, center }

/// The pages in the order they stand in their groups, by name, on the web as here (`sitemap.js`). One
/// that is not named comes last in its group.
const workforceSitemap = <WorkforceGroup, List<String>>{
  WorkforceGroup.headquarters: ['office', 'organisation', 'rooms', 'meetings'],
  WorkforceGroup.workforce: ['employees', 'studio', 'templates', 'skills', 'people', 'assistant'],
  WorkforceGroup.operations: [
    'tower',
    'ask',
    'myWork',
    'work',
    'projects',
    'schedules',
    'results',
    'messages',
    'myLook',
  ],
  WorkforceGroup.learning: ['academy', 'memory', 'lessons', 'performance', 'models', 'cost'],
  WorkforceGroup.governance: [
    'approvals',
    'governance',
    'quality',
    'emergency',
    'trail',
    'health',
    'settings',
  ],
};

class WorkforceModule implements CenterPage<WorkforceGroup> {
  const WorkforceModule(
    this.page, {
    required this.piece,
    required this.name,
    WorkforceGroup? group,
    this.behind,
    this.whose = Whose.office,
    this.takes = const {},
    this.isDrawn = false,
    required this.opens,
  }) : _group = group,
       assert((group == null) != (behind == null), 'an entry of the navigation, or behind one');

  @override
  final String page;
  final String piece;
  final String name;
  final WorkforceGroup? _group;

  /// The page it stands behind: a record, or a further part of it that is found by its name.
  final String? behind;
  final Whose whose;

  /// Which filters its answers follow. No other is offered on it or sent by it.
  final Set<WorkforceFilter> takes;

  /// It can be read as an office and as lists, and both stand at its one address.
  final bool isDrawn;
  final OpensAPage opens;

  bool get isEntry => _group != null;

  /// It is about one record, which belongs to one office.
  bool get isRecord => address.contains(':');

  @override
  WorkforceGroup get group => _group ?? workforceModule(behind!)!.group;

  @override
  String get address => workforceAddresses[page]!;

  @override
  String get label => 'workforce.$piece.pages.$name';

  @override
  Widget screen(AuthController auth, FiltersController filters) => opens(auth, filters, const {});
}

/// Every page of the center this app has.
List<WorkforceModule> get workforcePages => workforcePagesOfATest ?? _pages;

/// Stands in for the list while the frame is tested, which is about any page and no piece's own.
@visibleForTesting
List<WorkforceModule>? workforcePagesOfATest;

const _pages = <WorkforceModule>[
  ...officePages,
  ...arrangePages,
  ...peoplePages,
  ...studioPages,
  ...skillsPages,
  ...chiefPages,
  ...opsPages,
  ...workPages,
  ...qualityPages,
  ...talkPages,
  ...academyPages,
  ...memoryPages,
  ...costPages,
  ...govPages,
  ...shellPages,
];

/// The pages of the center that stay on the web, by id, each with its reason: arranging furniture and
/// forms of administration, and nothing else.
const workforceWebOnly = <String, String>{
  'workforce.rooms.arrange':
      'Furniture and walls are placed to a hand’s breadth on a plan of the whole floor. Who sits where and '
      'how somebody looks are changed on the phone as well, and the versions are read there.',
};

WorkforceModule? workforceModule(String page) =>
    workforcePages.where((one) => one.page == page).firstOrNull;

/// The center its navigation, its frame and its search are made of.
PagesCenter<WorkforceGroup, WorkforceModule> get workforceCenter => PagesCenter(
  entry: 'nav.workforce',
  title: 'workforce.shell.title',
  groupLabels: 'workforce.shell.groups',
  groups: WorkforceGroup.values,
  pages: inOrderOf(workforceSitemap, [
    for (final page in workforcePages)
      if (page.isEntry) page,
  ], nameOf: (page) => page.name),
);

/// The page an address is of, with what stands in the places it leaves open. Null where this app has no
/// such page.
({WorkforceModule module, Map<String, String> at})? workforcePageAt(String path) =>
    pageByAddress(workforcePages, path);

/// The page the one entry of the menu leads to: the office where it is theirs, or else the first page of
/// the center that is. Null for whoever may open none.
WorkforceModule? wayIntoWorkforce(SessionUser? reader) => workforceCenter.wayIn(reader);
