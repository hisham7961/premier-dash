/// The files a malware scan found something in, and what becomes of each: kept shut, or destroyed.
///
/// Nothing here opens one. The scanner itself stands above the list, because an empty list means one
/// thing where every file is looked at and nothing at all where none is.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/files_aside_repository.dart';
import '../../l10n/strings.dart';
import '../../models/compliance.dart' show Signal;
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show SessionUser;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/compliance_pieces.dart' show FactRow, PageAct, RowTile, StateChip;
import 'legal/searched_list.dart' show PagedRows;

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

  String _at(Object? moment) => isolated(formatsOf(context).dateTime('$moment'));

  /// A scanner by its name and its version, without the number of its definitions.
  static String _engine(Object? name, Object? version) =>
      isolated(['$name', if (version != null) '$version'.split('/').first].join(' '));

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(_w('title'))),
    body: SectionedPage(
      child: AsyncSection<Json>(key: _list, load: _api.list, rows: 5, builder: _page),
    ),
  );

  Widget _page(BuildContext context, Json first) {
    final meta = mapOf(first['meta']);
    final scanner = mapOf(meta['scanner']);
    final least = '${mapOf(meta['words'])['least']}';
    final off = mapOf(scanner['state'])['key'] == 'off';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _scanner(scanner, off: off),
        if (scanner['warning'] != null)
          NoteBox(tone: Urgency.warning, lines: [_said(scanner['warning'])]),
        Card(
          clipBehavior: Clip.antiAlias,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                child: ProseText(_w('subtitle'), style: Theme.of(context).textTheme.bodySmall),
              ),
              PagedRows(
                first: first,
                page: (page) => _api.list(page: page),
                row: (row) => _row(row, least),
                empty: StateBlock(state: LoadState.empty, title: _w(off ? 'noneOff' : 'none')),
              ),
            ],
          ),
        ),
      ],
    );
  }

  // ─── The scanner ───

  Widget _scanner(Json scanner, {required bool off}) {
    final state = mapOf(scanner['state']);
    final waiting = (scanner['waiting'] as num?)?.toInt() ?? 0;

    return SectionCard(
      title: _w('scanner'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(nameOf(Strings.of(context), state) ?? '', switch (state['key']) {
              'answering' => Signal.positive,
              'silent' => Signal.danger,
              'connected' => Signal.info,
              _ => Signal.none,
            }),
          ),
          const SizedBox(height: 6),
          ProseText(_said(state), style: Theme.of(context).textTheme.bodyMedium),
          if (scanner['engine'] case final engine?)
            FactRow(_w('engine'), value: _engine(engine, scanner['version'])),
          if (scanner['definitions_on'] case final day?)
            FactRow(_w('definitions'), value: isolated(formatsOf(context).date('$day'))),
          if (scanner['silent_since'] case final since?)
            FactRow(_w('silentSince'), value: _at(since)),
          if (!off) FactRow(_w('waiting'), value: formatsOf(context).count(waiting)),
          if (scanner['waiting_since'] case final since?)
            ProseText(
              _w('oldest', {'at': _at(since)}),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        ],
      ),
    );
  }

  // ─── What it found ───

  String _file(Json row) => row['name'] == null
      ? _w('nameless', {'type': '${row['extension'] ?? ''}'.toUpperCase()})
      : isolated('${row['name']}');

  Widget _row(Json row, String least) {
    final strings = Strings.of(context);
    final standing = mapOf(row['standing']);
    final may = mapOf(row['may']);
    final size = isolated(formatsOf(context).fileSize((row['bytes'] as num?)?.toInt()));
    final found = together(strings, [
      _engine(row['engine'], row['engine_version']),
      if (row['found_at'] case final then?) _at(then),
    ]);

    return RowTile(
      title: isolated('${row['finding']}'),
      quiet: standing['key'] != 'undecided',
      chips: [
        StateChip(
          nameOf(strings, standing) ?? '',
          standing['key'] == 'undecided' ? Signal.warning : Signal.none,
        ),
      ],
      lines: [
        together(strings, [_file(row), size]),
        nameOf(strings, row['place']),
        together(strings, [
          if (row['brought_by'] case final who?) named(who),
          if (row['brought_at'] case final then?) _at(then),
        ]),
        '${_w('foundBy')}: $found',
        if (row['decided_at'] case final then?)
          together(strings, [named(row['decided_by']), _at(then)]),
        if (row['reason'] case final reason?) isolated('$reason'),
        for (final why in rowsOf(row['why_not_destroyed'])) _said(why),
      ],
      acts: [
        if (may['keep'] == true)
          PageAct.asking(_w('keep'), (context) => _decide(row, 'kept', least)),
        if (may['destroy'] == true)
          PageAct.asking(_w('destroy'), (context) => _decide(row, 'destroyed', least)),
      ],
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
        head: [
          FactRow(_w('finding'), value: isolated('${row['finding']}')),
          FactRow(_w('file'), value: _file(row), quiet: row['name'] == null),
          if (row['sha256'] case final String sum) FactRow(_w('sha256'), value: isolated(sum)),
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
