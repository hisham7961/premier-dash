/// The files a malware scan found something in, and what becomes of each: kept shut, or destroyed.
///
/// Nothing here opens one. The scanner itself stands above the list, because an empty list means one
/// thing where every file is looked at and nothing at all where none is.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/files_aside_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show SessionUser;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/searched_list.dart' show PagedRows;
import 'settings_pieces.dart' show FileSieve;

/// Both keys, in the order the routes nest them.
bool mayDecideFiles(SessionUser? user) => user != null && user.opens('admin.files');

class FilesSetAsideScreen extends StatefulWidget {
  const FilesSetAsideScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<FilesSetAsideScreen> createState() => _FilesSetAsideScreenState();
}

class _FilesSetAsideScreenState extends State<FilesSetAsideScreen> {
  final _list = GlobalKey<AsyncSectionState<Json>>();

  FilesAsideRepository get _api => FilesAsideRepository(widget.auth.api);

  String _w(String key, [Json? args]) => Strings.of(context)('filesAside.$key', args);

  String _said(Object? words) {
    final both = mapOf(words);

    return inLanguage(Strings.of(context), both['text'], both['text_ar']) ?? '';
  }

  /// A day and its hour, which go into the next line together.
  String _at(Object? moment) =>
      isolated(formatsOf(context).momentInList('$moment').replaceAll(' ', '\u00a0'));

  /// A scanner by its name and its version, without the number of its definitions.
  static String _engine(Object? name, Object? version) =>
      isolated(['$name', if (version != null) '$version'.split('/').first].join(' '));

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(_w('title'))),
    body: SectionedPage(
      padding: pageRoom(context, hasSides: true),
      child: AsyncSection<Json>(key: _list, load: _load, rows: 5, panel: true, builder: _page),
    ),
  );

  /// The file that waits longest is asked about by itself and is no row under it as well.
  Future<Json> _load() async {
    final answer = await _api.list();
    final rows = rowsOf(answer['data']);
    final asked = rows.where((row) {
      final may = mapOf(row['may']);

      return mapOf(row['standing'])['key'] == 'undecided' &&
          (may['keep'] == true || may['destroy'] == true);
    }).lastOrNull;

    return {
      ...answer,
      'asked': asked,
      'found': rows.where((row) => mapOf(row['standing'])['key'] == 'undecided').length,
      'data': [
        for (final row in rows)
          if (!identical(row, asked)) row,
      ],
    };
  }

  Widget _page(BuildContext context, Json first) {
    final meta = mapOf(first['meta']);
    final scanner = mapOf(meta['scanner']);
    final least = '${mapOf(meta['words'])['least']}';
    final off = mapOf(scanner['state'])['key'] == 'off';
    final asked = mapOrNull(first['asked']);
    final rest = rowsOf(first['data']);

    Widget lead(Cuts? grip) => _scanner(scanner, grip, found: (first['found'] as int?) ?? 0);
    Widget waits(Cuts? grip) => asked == null
        ? _nothing(
            grip,
            off: off,
            read: rest.length,
            hasMore: ((meta['total'] as num?) ?? 0) > rest.length,
          )
        : _asks(asked, least, grip);
    final warning = scanner['warning'] == null
        ? null
        : StateLine([Caution(title: _said(scanner['warning']), isGrave: true)]);
    final rows = rest.isEmpty
        ? null
        : Tile(
            title: _w('found'),
            child: PagedRows(
              first: first,
              page: (page) => _api.list(page: page),
              row: (row) => _row(row, least),
            ),
          );

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([lead(null), Aside(waits(null)), ?warning, ?rows]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: waits)
        else ...[
          lead(null),
          waits(null),
        ],
        ?warning,
        ?rows,
      ],
    );
  }

  // ─── The scanner ───

  /// Whether anything looks at what comes in, as the files run through it.
  Widget _scanner(Json scanner, Cuts? grip, {required int found}) {
    final state = mapOf(scanner['state']);
    final key = '${state['key']}';
    final waiting = (scanner['waiting'] as num?)?.toInt() ?? 0;
    final known = <(String, Object)>[
      if (scanner['engine'] case final engine?) (_w('engine'), _engine(engine, scanner['version'])),
      if (scanner['definitions_on'] case final day?)
        (_w('definitions'), isolated(formatsOf(context).date('$day'))),
      if (scanner['silent_since'] case final since?) (_w('silentSince'), _at(since)),
      if (key != 'off') (_w('waiting'), formatsOf(context).count(waiting)),
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: _w('scanner'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(
              liveRegion: true,
              child: Text(
                nameOf(Strings.of(context), state) ?? '',
                style: FigureSize.head.words(context),
              ),
            ),
            FileSieve(state: key, found: found),
            if (known.isNotEmpty) Pairs(known),
            if (scanner['waiting_since'] case final since?)
              ProseText(_w('oldest', {'at': _at(since)}), style: context.type.bodySmall),
            AboveGrip(grip, child: ProseText(_said(state), style: context.type.bodySmall)),
          ],
        ),
      ),
    );
  }

  // ─── What it found ───

  String _file(Json row) => row['name'] == null
      ? _w('nameless', {'type': '${row['extension'] ?? ''}'.toUpperCase()})
      : isolated('${row['name']}');

  /// No file to decide about. Where some were found before, they stand under it, so that it is not said that there
  /// never was one; where more of them are still to be read, it is said of how many it holds.
  Widget _nothing(Cuts? grip, {required bool off, required int read, required bool hasMore}) =>
      Tile(
        grip: grip,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(switch (read) {
                0 => _w(off ? 'noneOff' : 'none'),
                _ when hasMore => _w('noneOfLast', {'n': formatsOf(context).count(read)}),
                _ => _w('noneWaits'),
              }),
            ),
            ProseText(_w('subtitle'), style: context.type.bodySmall),
          ],
        ),
      );

  /// What is known of one: the file and its size, where it came in and by whom, and what found it.
  List<(String, Object)> _known(Json row) {
    final strings = Strings.of(context);

    return [
      (
        _w('file'),
        together(strings, [
          _file(row),
          isolated(formatsOf(context).fileSize((row['bytes'] as num?)?.toInt())),
        ]),
      ),
      if (nameOf(strings, row['place']) case final place?) (_w('place'), place),
      if (row['brought_by'] != null || row['brought_at'] != null)
        (
          _w('broughtBy'),
          together(strings, [
            if (row['brought_by'] case final who?) named(who),
            if (row['brought_at'] case final then?) _at(then),
          ]),
        ),
      (
        _w('foundBy'),
        together(strings, [
          _engine(row['engine'], row['engine_version']),
          if (row['found_at'] case final then?) _at(then),
        ]),
      ),
    ];
  }

  Widget _asks(Json row, String least, Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  nameOf(Strings.of(context), row['standing']) ?? '',
                  style: context.type.bodySmall,
                ),
                NameText('${row['finding']}', style: context.type.titleLarge),
              ],
            ),
          ),
          Pairs(_known(row)),
          for (final why in rowsOf(row['why_not_destroyed']))
            ProseText(_said(why), style: context.type.bodyMedium),
          _acts(row, least, isFirst: true),
          ProseText(_w('subtitle'), style: context.type.bodySmall),
        ],
      ),
    ),
  );

  Widget _acts(Json row, String least, {bool isFirst = false}) {
    final may = mapOf(row['may']);

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [
        if (may['keep'] == true)
          Act(
            _w('keep'),
            kind: isFirst ? ActKind.main : ActKind.usual,
            onPressed: () => _decide(row, 'kept', least),
          ),
        if (may['destroy'] == true)
          Act(_w('destroy'), harms: !isFirst, onPressed: () => _decide(row, 'destroyed', least)),
      ],
    );
  }

  Widget _row(Json row, String least) {
    final strings = Strings.of(context);
    final standing = mapOf(row['standing']);
    final may = mapOf(row['may']);

    return FoldRow(
      name: '${row['finding']}',
      about: _file(row),
      isAboutKept: false,
      state: NewsMark(
        nameOf(strings, standing) ?? '',
        news: standing['key'] == 'undecided' ? News.watch : News.calm,
      ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            ..._known(row),
            if (row['decided_at'] case final then?)
              (_w('standing'), together(strings, [named(row['decided_by']), _at(then)])),
            if (row['reason'] case final reason?) (_w('reason'), isolated('$reason')),
          ]),
          for (final why in rowsOf(row['why_not_destroyed']))
            ProseText(_said(why), style: context.type.bodyMedium),
          if (may['keep'] == true || may['destroy'] == true) _acts(row, least),
        ],
      ),
    );
  }

  // ─── Deciding about one ───

  Future<void> _decide(Json row, String decision, String least) async {
    final destroys = decision == 'destroyed';
    final said = await showSheet<Object?>(
      context,
      FormSheet(
        title: _w(destroys ? 'destroyTitle' : 'keepTitle'),
        body: _w(destroys ? 'destroyBody' : 'keepBody'),
        action: _w(destroys ? 'destroyDo' : 'keep'),
        danger: destroys,
        about: isolated('${row['finding']}'),
        head: [
          Pairs([
            (_w('file'), _file(row)),
            if (row['sha256'] case final String sum) (_w('sha256'), isolated(sum)),
          ]),
        ],
        asks: (_) => [
          FormAsk.words(
            'reason',
            _w('reason'),
            hint: _w('reasonHint', {'n': least}),
            lines: 3,
            required: true,
          ),
        ],
        send: (answers) => _api.decide(idOf(row['id']), decision, answers['reason']),
      ),
    );
    if (said == null || !mounted) return;

    sayDone(context, _w(destroys ? 'destroyed' : 'kept'));
    await _list.currentState?.refresh();
  }
}
