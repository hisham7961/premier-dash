/// What an adviser was given to see, on both sides of an engagement: the list, giving a record or a page
/// about the whole entity, and taking one back.
///
/// An engagement names the kinds that may be given and opens none of them, so an empty list means
/// that they see nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'choosing.dart';
import 'form_asks.dart' show today;
import 'legal_links.dart';
import 'paper_pieces.dart';

/// What a page about the whole entity is called among the kinds.
const _page = 'register';

bool _isLive(Json one) => const {'standing', 'not_begun'}.contains(one['state']);

/// The words of one assignment: what kind it is, whether a copy may be taken, what for and until when.
List<String?> _about(BuildContext context, Json one, {bool own = false}) {
  final strings = Strings.of(context);
  String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));

  return [
    [
      nameOf(strings, one['kind_label']) ?? '',
      strings('legal.adviser.assign.${one['copies'] == true ? 'mayTake' : 'toRead'}'),
      if (one['state'] == 'taken_back')
        byAndAt(context, one['ended_by'], one['ended_at'])
      else
        strings('legal.adviser.assign.until', {'date': day(one['until'])}),
    ].join('. '),
    if (one['purpose'] case final String purpose) isolated(purpose),
    [
      ?saidIn(strings, one['because']),
      if (!own && one['given_by'] != null)
        strings('legal.adviser.assign.by', {
          'who': named(one['given_by']),
          'date': day(one['given_at']),
        }),
    ].join(' '),
    if (one['ended_because'] case final String why) isolated(why),
  ];
}

String _nameOf(Strings strings, Json one) =>
    isolated(titleOf(strings, one) ?? strings('legal.adviser.assign.nameWithheld'));

/// The way to what was given, or null where this reader has none.
Future<void> Function()? _wayTo(BuildContext context, Desk desk, Json one) => switch (one['to']) {
  final String to => legalLink(context, to, auth: desk.auth, filters: desk.filters),
  _ => null,
};

// ─── For whoever manages the engagement ───

class AssignedPart extends StatefulWidget {
  const AssignedPart({super.key, required this.desk, required this.engagement});

  final Desk desk;
  final Json engagement;

  @override
  State<AssignedPart> createState() => _AssignedPartState();
}

class _AssignedPartState extends State<AssignedPart> {
  final _list = GlobalKey<AsyncSectionState<Json>>();

  int get _id => idOf(widget.engagement['id']);
  bool get _open => _isLive(widget.engagement);

  Future<void> _again(BuildContext context) async {
    await _list.currentState?.refresh();
    // Taking a record back takes back a question about it, which the page shows.
    if (context.mounted) await RecordPage.of(context).again();
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: _list,
    load: () => engagementsOf(widget.desk).assigned(_id),
    rows: 2,
    panel: true,
    builder: (context, answer) {
      final strings = Strings.of(context);
      String t(String key) => strings('legal.adviser.assign.$key');
      final rows = rowsOf(answer['data']);
      final live = rows.where(_isLive).toList();
      final over = rows.where((one) => !_isLive(one)).toList();
      final meta = mapOf(answer['meta']);

      // What most of them agree on is said once under the rows, and a row says only where it differs.
      bool isUsual(Json one) =>
          one['copies'] != true &&
          '${one['until']}'.split('T').first == '${widget.engagement['until']}';
      String terms(Json one) => together(strings, [
        amidLine(t(one['copies'] == true ? 'mayTake' : 'toRead')),
        amidLine(
          strings('legal.adviser.assign.until', {
            'date': isolated(formatsOf(context).dayInList('${one['until'] ?? ''}')),
          }),
        ),
      ]);
      String about(Json one) => together(strings, [
        nameOf(strings, one['kind_label']),
        if (!_isLive(one))
          amidLine(nameOf(strings, one['state_label']) ?? '')
        else if (!isUsual(one))
          terms(one),
      ]);
      String? sameIn(List<Json> heap) =>
          heap.map(about).toSet().length == 1 ? about(heap.first) : null;
      // [heap] is the one it stands in, whose purpose and terms are said over it.
      Widget row(Json one, {List<Json>? heap}) => FoldRow(
        name: _nameOf(strings, one),
        state: one['state'] == 'standing' || !_isLive(one)
            ? null
            : NewsMark(nameOf(strings, one['state_label']) ?? ''),
        about: heap != null && sameIn(heap) != null ? null : about(one),
        beneath: heap == null && one['purpose'] is String
            ? NameText('${one['purpose']}', style: context.type.bodyMedium)
            : null,
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            // What it was given for stands in the row already.
            for (final line in _about(context, one).skip(one['purpose'] is String ? 2 : 1))
              if (line != null && line.isNotEmpty) ProseText(line, style: context.type.bodyMedium),
            if (!_isLive(one))
              ProseText(_about(context, one).first ?? '', style: context.type.bodySmall),
            if (_isLive(one))
              ActRow([
                if (_wayTo(context, widget.desk, one) case final open?)
                  RecordAct(t('open'), () async {
                    await open();

                    return null;
                  }),
                if (_open)
                  RecordAct.asking(
                    t('takeBack'),
                    () => whySheet(
                      strings,
                      title: t('takeBack'),
                      about: _nameOf(strings, one),
                      body: t('takeBackBody'),
                      send: (why) =>
                          engagementsOf(widget.desk).takeAssignedBack(_id, idOf(one['id']), why),
                    ),
                    quiet: true,
                  ),
              ], done: (_) => _again(this.context)),
          ],
        ),
      );

      return RowPanel(
        title: t('title'),
        about: _open ? t('subtitle') : null,
        foot: _open && _offered(strings, meta).isNotEmpty
            ? ActRow([
                RecordAct.asking(
                  t('act'),
                  () => _assignSheet(context, widget.desk, widget.engagement, meta),
                ),
              ], done: (_) => _again(this.context))
            : null,
        children: [
          if (live.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.three),
              child: ProseText(t(_open ? 'none' : 'noneStands')),
            ),
          if (live.isNotEmpty)
            ShortList(
              _inHeaps(
                context,
                live,
                (one) => one,
                (one, {required hasPurpose}) => row(
                  one,
                  heap: hasPurpose
                      ? null
                      : [
                          for (final other in live)
                            if (other['purpose'] == one['purpose']) other,
                        ],
                ),
                same: sameIn,
              ),
              first: 4,
              says: strings('statistics.showAll', {'n': live.length}),
            ),
          if (live.where(isUsual).firstOrNull case final one?)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: ProseText(
                strings('legal.adviser.assign.unless', {'what': terms(one)}),
                style: context.type.bodySmall,
              ),
            ),
          if (over.isNotEmpty)
            FoldRow(
              name: strings.plural('legal.adviser.assign.over', over.length),
              within: (context) => Column(children: [for (final one in over) row(one)]),
            ),
        ],
      );
    },
  );
}

/// The kinds the engagement names, and a page about the whole entity where it names one of those.
List<Choice> _offered(Strings strings, Json meta) => [
  ..._named(strings, meta, 'kinds'),
  if (_named(strings, meta, 'pages').isNotEmpty)
    (_page, strings('legal.adviser.assign.page'), null),
];

List<Choice> _named(Strings strings, Json meta, String among) {
  final may = listOf(meta['may_be_given']);

  return [
    for (final one in rowsOf(mapOf(meta['choices'])[among]))
      if (may.contains(one['area'])) ('${one['key']}', nameOf(strings, one) ?? '', null),
  ];
}

Widget _assignSheet(BuildContext page, Desk desk, Json engagement, Json meta) {
  final strings = Strings.of(page);
  final formats = formatsOf(page);
  String t(String key) => strings('legal.adviser.assign.$key');
  final kinds = _offered(strings, meta);

  return AskSheet(
    title: t('act'),
    body: t('body'),
    action: t('send'),
    held: {if (kinds.length == 1) 'kind': kinds.single.$1, 'copies': false},
    settle: (name, answers) {
      if (name == 'kind') answers['subject_id'] = null;
    },
    asks: (answers) => [
      FormAsk.choice('kind', t('kind'), kinds, required: true),
      if (answers['kind'] == _page)
        severalAsk(
          'pages',
          t('pages'),
          _named(strings, meta, 'pages'),
          hint: t('pagesHint'),
          required: true,
        )
      else if (answers['kind'] case final String kind)
        pickAsk(
          'subject_id',
          t('which'),
          hint: t('whichHint'),
          required: true,
          search: (words) async => [
            for (final row in await engagementsOf(
              desk,
            ).assignable(idOf(engagement['id']), kind, words))
              ('${row['id']}', _nameOf(strings, row), lineAbout(strings, formats, row)),
          ],
        ),
      FormAsk.words('purpose', t('purpose'), hint: t('purposeHint'), lines: 2),
      FormAsk.day(
        'until',
        t('last'),
        hint: t('lastHint'),
        from: dayIn(today()),
        to: dayIn(engagement['until']),
      ),
      if (meta['may_allow_copies'] == true)
        FormAsk.yes('copies', t('copies'), hint: t('copiesHint')),
    ],
    send: (body) async {
      final one = body.remove('subject_id');
      await engagementsOf(desk).assign(idOf(engagement['id']), {
        ...body,
        'copies': body['copies'] == true,
        if (one != null) 'subject_ids': [one],
      });

      return true;
    },
  );
}

/// Those that were given for the same thing stand together at one line, which says once what for, and under it what else
/// holds for each of them ([same]).
List<Widget> _inHeaps<T>(
  BuildContext context,
  Iterable<T> all,
  Json? Function(T one) givenAs,
  Widget Function(T one, {required bool hasPurpose}) row, {
  String? Function(List<T> heap)? same,
}) {
  final heaps = <Object, List<T>>{};
  for (final one in all) {
    (heaps[givenAs(one)?['purpose'] ?? Object()] ??= []).add(one);
  }

  return [
    for (final MapEntry(key: purpose, value: heap) in heaps.entries)
      if (heap.length == 1)
        row(heap.single, hasPurpose: true)
      else
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: DecoratedBox(
            decoration: BoxDecoration(
              border: BorderDirectional(start: BorderSide(color: context.shades.edge, width: 2)),
            ),
            child: Padding(
              padding: const EdgeInsetsDirectional.only(start: Space.three),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  NameText('$purpose', style: context.type.bodyMedium),
                  if (same?.call(heap) case final held?)
                    ProseText(held, style: context.type.bodySmall),
                  ShortList([for (final one in heap) row(one, hasPurpose: false)]),
                ],
              ),
            ),
          ),
        ),
  ];
}

// ─── For the adviser ───

/// A page of the center that an engagement opens: its name, its address on the web, and the way there.
typedef OpenPage = ({String name, String address, VoidCallback open});

/// What lies open to an adviser: the records they were given, each with what it was given for, and under them the pages
/// about the whole entity. A page that was given by its name carries what for as well, and stands once.
class AssignedToYou extends StatelessWidget {
  const AssignedToYou({super.key, required this.desk, required this.given, required this.pages});

  final Desk desk;
  final List<Json> given;
  final List<OpenPage> pages;

  static bool _isReport(Json one) => '${one['page'] ?? ''}'.startsWith('report:');
  static String? _pathOf(Json one) => one['to'] is String ? Uri.parse('${one['to']}').path : null;

  /// A report that was handed over as a file is taken from its row, where its terms leave a copy.
  Widget? _report(BuildContext context, Json one, Widget? what) =>
      one['kind'] != 'report' || one['copies'] != true
      ? what
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ?what,
            ActRow([
              RecordAct(
                Strings.of(context)('legal.portal.papers.take'),
                () => shareFile(context, desk, portalOf(desk).reportFile(idOf(one['subject_id']))),
                quiet: true,
              ),
            ], done: (_) async {}),
          ],
        );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.portal.$key');
    final addresses = {for (final page in pages) page.address};
    final whole = {
      for (final one in given)
        // A report has the page of the reports for all of them, and an address of its own there: it stands by its name.
        if (one['kind'] == _page && addresses.contains(_pathOf(one)) && !_isReport(one))
          _pathOf(one)!: one,
    };
    final records = [
      for (final one in given)
        if (!whole.containsValue(one)) one,
    ];

    // What most of them agree on is said once under the rows, and a row says only where it differs.
    String terms(Json one) => together(strings, [
      amidLine(strings('legal.adviser.assign.${one['copies'] == true ? 'mayTake' : 'toRead'}')),
      amidLine(
        strings('legal.adviser.assign.until', {
          'date': isolated(formatsOf(context).dayInList('${one['until'] ?? ''}')),
        }),
      ),
    ]);
    final counted = <String, int>{};
    for (final one in given) {
      counted.update(terms(one), (n) => n + 1, ifAbsent: () => 1);
    }
    final usual = counted.entries
        .where((one) => one.value > 1)
        .fold<MapEntry<String, int>?>(
          null,
          (most, one) => most == null || one.value > most.value ? one : most,
        )
        ?.key;

    Widget? what(Json? one, {bool hasPurpose = true, bool saysTerms = false}) {
      if (one == null) return null;
      final lines = [
        if (saysTerms && terms(one) != usual) ProseText(terms(one), style: context.type.bodySmall),
        if (one['purpose'] case final String purpose when hasPurpose)
          NameText(purpose, style: context.type.bodyMedium),
        if (saidIn(strings, one['because']) case final why?)
          ProseText(why, style: context.type.bodySmall),
      ];

      return lines.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: lines,
            );
    }

    // A heap is one line of the list and several things to open.
    String all(int count) => strings('statistics.showAll', {'n': count});

    Widget row(Json one, {required bool hasPurpose}) {
      final way = _wayTo(context, desk, one);

      return EntryRow(
        name: _nameOf(strings, one),
        about: together(strings, [
          nameOf(strings, one['kind_label']),
          if (terms(one) != usual) terms(one),
        ]),
        beneath: _report(context, one, what(one, hasPurpose: hasPurpose)),
        goesOn: way != null,
        onTap: way,
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowPanel(
          title: t('assigned.title'),
          about: given.isEmpty ? null : t('assigned.body'),
          foot: usual == null
              ? null
              : ProseText(
                  strings('legal.adviser.assign.unless', {'what': usual}),
                  style: context.type.bodySmall,
                ),
          children: [
            if (given.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: ProseText(t('assigned.nothing')),
              ),
            if (records.isNotEmpty)
              ShortList(
                _inHeaps(context, records, (one) => one, row),
                first: 4,
                says: all(records.length),
              ),
          ],
        ),
        if (pages.isNotEmpty)
          RowPanel(
            title: t('pages.title'),
            about: t('pages.body'),
            children: [
              ShortList(
                _inHeaps(
                  context,
                  [
                    // Those given for something come first.
                    for (final isGiven in const [true, false])
                      for (final page in pages)
                        if (whole.containsKey(page.address) == isGiven) page,
                  ],
                  (page) => whole[page.address],
                  (page, {required hasPurpose}) => EntryRow(
                    name: page.name,
                    beneath: what(whole[page.address], hasPurpose: hasPurpose, saysTerms: true),
                    goesOn: true,
                    onTap: page.open,
                  ),
                ),
                first: 6,
                says: all(pages.length),
              ),
            ],
          ),
      ],
    );
  }
}
