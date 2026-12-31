/// Statements and tables brought by hand: what came, what it is about, and the way to bring another.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/files_repository.dart';
import '../../../../data/file_source.dart';
import '../../../../l10n/strings.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../area_screen.dart' show countOf;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'file_words.dart';
import 'reach.dart';

class FilesScreen extends StatelessWidget {
  const FilesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.files',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      _Files(subject.desk, key: ValueKey('${subject.desk}'), auth: auth, filters: filters),
    ],
  );
}

class _Files extends StatefulWidget {
  const _Files(this.desk, {super.key, required this.auth, required this.filters});

  final EnterpriseDesk desk;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Files> createState() => _FilesState();
}

class _FilesState extends State<_Files> with Acts {
  final _now = GlobalKey<AsyncSectionState<Map<String, dynamic>>>();
  late final _files = FilesRepository(widget.desk);
  final _older = <Map<String, dynamic>>[];

  /// The oldest that is drawn, where there are older ones. Null before anybody asked for them.
  int? _next;

  String _t(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('enterprise.files.$key', args);

  Future<Map<String, dynamic>> _load() async {
    final answer = await _files.list();
    _older.clear();
    _next = null;

    return answer;
  }

  Future<void> _more(int before) => act(() async {
    final answer = await _files.list(before: before);
    _older.addAll(listOf(answer['files']).map(mapOf));
    _next = answer['next'] as int? ?? 0;
  });

  void _open(int id) {
    final open = enterpriseLink(
      context,
      '/enterprise/integrations/files/$id',
      auth: widget.auth,
      filters: widget.filters,
    );
    if (open != null) unawaited(open().then((_) => _now.currentState?.refresh()));
  }

  Future<void> _nameOne(Map<String, dynamic> now) async {
    final strings = Strings.of(context);
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: _t('source.open'),
        action: _t('source.act'),
        held: const {'zone': 'Asia/Kuwait'},
        asks: (_) => [
          FormAsk.words('name', _t('source.name'), hint: _t('source.nameHint'), required: true),
          FormAsk.choice('kind', _t('source.kind'), [
            for (final one in listOf(now['source_kinds']).map(mapOf))
              ('${one['key']}', nameOf(strings, one) ?? '', null),
          ], required: true),
          FormAsk.words('currency', _t('source.currency'), hint: _t('source.currencyHint')),
          FormAsk.words('zone', _t('source.zone'), required: true),
        ],
        send: _files.open,
      ),
    );
    if (done != null) await _now.currentState?.refresh();
  }

  Future<void> _bring(Map<String, dynamic> now, [Json? about]) async {
    final strings = Strings.of(context);
    final sources = listOf(now['sources']).map(mapOf).toList();
    final brought = await showSheet<Object>(
      context,
      FormSheet(
        title: _t('bring.title'),
        body: _t('bring.accepts', {
          'size': countOf(now['most_bytes']) ~/ (1024 * 1024),
          'rows': formatsOf(context).count(countOf(now['most_rows'])),
        }),
        action: _t('bring.look'),
        held: {if (about ?? sources.singleOrNull case final one?) 'source': '${one['id']}'},
        // Both are recognised by themselves, and are said only where that went wrong.
        mayWait: const {'kind', 'letters'},
        asks: (_) => [
          FormAsk.choice('source', _t('bring.source'), [
            for (final one in sources)
              ('${one['id']}', '${one['name']}', nameOf(strings, one['kind'])),
          ], required: true),
          FormAsk.file('file', _t('bring.file'), [
            for (final one in listOf(now['accepts'])) '$one'.replaceFirst('.', ''),
          ], required: true),
          FormAsk.choice('kind', _t('bring.kind'), hint: _t('bring.kindSelf'), [
            for (final one in listOf(now['kinds']).map(mapOf))
              ('${one['key']}', nameOf(strings, one) ?? '', null),
          ]),
          FormAsk.choice('letters', _t('bring.letters'), hint: _t('bring.lettersSelf'), [
            for (final one in const ['utf_8', 'windows_1256', 'iso_8859_6', 'windows_1252'])
              (one, _t('bring.letterKinds.$one'), null),
          ]),
        ],
        send: (answers) => _files.bring(
          answers['file'] as ChosenFile,
          source: '${answers['source']}',
          kind: answers['kind'] as String?,
          letters: answers['letters'] as String?,
        ),
      ),
    );
    if (brought != null && mounted) _open(countOf(mapOf(brought)['id']));
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Map<String, dynamic>>(
    key: _now,
    called: _t('pages.files'),
    load: _load,
    rows: 6,
    panel: true,
    builder: (context, now) {
      final files = [...listOf(now['files']).map(mapOf), ..._older];
      final sources = listOf(now['sources']).map(mapOf).toList();
      final next = _next ?? now['next'] as int? ?? 0;
      if (sources.isEmpty && files.isEmpty) return _first(now);

      final list = _list(files, next);

      return sources.isEmpty
          ? Sides([_first(now), Aside(list)])
          : LayoutBuilder(
              builder: (context, room) =>
                  _reach(now, sources, files, list, isWide: room.maxWidth >= Sides.from),
            );
    },
  );

  /// Nothing has a place for files yet: what it is for, and the one step that begins it.
  Widget _first(Map<String, dynamic> now) => LeadWords(
    _t('history.none'),
    name: _t('history.title'),
    about: _t('bring.first'),
    act: Act(
      _t('source.open'),
      key: const ValueKey('files.source'),
      kind: ActKind.main,
      onPressed: () => _nameOne(now),
    ),
  );

  Widget _reach(
    Map<String, dynamic> now,
    List<Json> sources,
    List<Json> files,
    Widget list, {
    required bool isWide,
  }) {
    // What waits for the reader opens the page; the next file to be brought waits under the lanes it is read from.
    final waits = files.any(isWaiting) || files.any(isUnderWay);
    Widget lead(Cuts? grip) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(waits ? grip : null, child: Headline(_t('sources.title'))),
            MergeSemantics(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                spacing: Space.three,
                children: [
                  Digits(
                    Decimal.tryParse(sources.where((one) => one['has_files'] == true).length),
                    style: FigureSize.lead.style(context),
                  ),
                  Expanded(
                    child: Text(
                      Strings.of(context).plural('enterprise.files.reach.of', sources.length),
                      style: context.type.titleSmall,
                    ),
                  ),
                ],
              ),
            ),
            ReachLanes(sources: sources, files: files, onBring: (source) => _bring(now, source)),
            AboveGrip(
              waits ? null : grip,
              child: Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Act(
                    _t('bring.title'),
                    key: const ValueKey('files.bring'),
                    onPressed: () => _bring(now),
                  ),
                  WordLink(
                    _t('source.open'),
                    key: const ValueKey('files.source'),
                    onPressed: () => _nameOne(now),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
    Widget next(Cuts? grip) => NextFile(
      isAbove: waits,
      sources: sources,
      files: files,
      grip: grip,
      onOpen: (file) => _open(countOf(file['id'])),
      onBring: (source) => _bring(now, source),
    );

    if (isWide) return Sides([lead(null), Aside(next(null)), Aside(list)]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: waits ? next : lead, below: waits ? lead : next)
        else ...[
          if (waits) next(null),
          lead(null),
          if (!waits) next(null),
        ],
        list,
      ],
    );
  }

  Widget _list(List<Json> files, int next) {
    final strings = Strings.of(context);
    final usual = files.where((one) => mapOf(one['state'])['key'] == 'taken').firstOrNull;

    return RowPanel(
      title: _t('history.title'),
      foot: usual == null && next == 0 && refusals.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                // That it was taken in is what a file is for: a row says only what else became of it.
                if (usual != null)
                  Text(
                    strings('enterprise.ground.usualRow', {
                      'label': _t('history.state'),
                      'value': nameOf(strings, usual['state']),
                    }),
                    style: context.type.bodySmall,
                  ),
                RefusalNote(refusals),
                if (next > 0)
                  Act(_t('history.more'), isUnderWay: busy, onPressed: () => _more(next)),
              ],
            ),
      children: [
        if (files.isEmpty) Blank(title: _t('history.none'), room: Room.row),
        for (final file in files)
          EntryRow(
            key: ValueKey('file.${file['id']}'),
            name: isolated('${file['name']}'),
            state: file['state'] == null || mapOf(file['state'])['key'] == 'taken'
                ? null
                : stateMark(strings, file),
            about: [
              ?nameOf(strings, file['kind']),
              isolated('${mapOf(file['source'])['name'] ?? ''}'),
              formatsOf(context).facts([
                daysHeld(context, file, isInList: true),
                for (final key in const ['fresh', 'refused'])
                  if (countOf(mapOf(file['rows'])[key]) case final count when count > 0)
                    strings.plural('enterprise.files.history.$key', count),
              ]),
            ].where((line) => line.isNotEmpty).join('\n'),
            goesOn: true,
            onTap: () => _open(countOf(file['id'])),
          ),
      ],
    );
  }
}
