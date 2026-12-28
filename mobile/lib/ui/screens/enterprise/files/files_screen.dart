/// Statements and tables brought by hand: what came, what it is about, and the way to bring another.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/files_repository.dart';
import '../../../../data/file_source.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show together;
import '../../../../models/json.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../area_screen.dart' show countOf;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'file_words.dart';

class FilesScreen extends StatelessWidget {
  const FilesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.files',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      ProseText(Strings.of(context)('enterprise.files.subtitle')),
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

  Future<void> _bring(Map<String, dynamic> now) async {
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
        held: {if (sources.length == 1) 'source': '${sources.single['id']}'},
        asks: (_) => [
          FormAsk.choice('source', _t('bring.source'), [
            for (final one in sources)
              ('${one['id']}', '${one['name']}', nameOf(strings, one['kind'])),
          ], required: true),
          FormAsk.choice('kind', _t('bring.kind'), hint: _t('bring.kindSelf'), [
            for (final one in listOf(now['kinds']).map(mapOf))
              ('${one['key']}', nameOf(strings, one) ?? '', null),
          ]),
          FormAsk.file('file', _t('bring.file'), [
            for (final one in listOf(now['accepts'])) '$one'.replaceFirst('.', ''),
          ], required: true),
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
    load: _load,
    rows: 6,
    builder: (context, now) {
      final strings = Strings.of(context);
      final files = [...listOf(now['files']).map(mapOf), ..._older];
      final sources = listOf(now['sources']).map(mapOf).toList();
      final next = _next ?? now['next'] as int? ?? 0;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (sources.isNotEmpty)
            FilledButton(onPressed: () => _bring(now), child: Text(_t('bring.title'))),
          if (sources.isEmpty) ...[
            ProseText(_t('bring.first')),
            FilledButton(onPressed: () => _nameOne(now), child: Text(_t('source.open'))),
          ],
          RefusalNote(refusals),
          RowsCard(
            title: _t('history.title'),
            empty: _t('history.none'),
            rows: [
              for (final file in files)
                RowTile(
                  title: isolated('${file['name']}'),
                  chips: [stateChip(strings, file)],
                  lines: [
                    together(strings, [
                      isolated('${mapOf(file['source'])['name'] ?? ''}'),
                      ?nameOf(strings, file['kind']),
                    ]),
                    daysOf(context, file),
                    together(strings, [
                      for (final key in const ['fresh', 'refused'])
                        if (countOf(mapOf(file['rows'])[key]) case final count when count > 0)
                          strings.plural('enterprise.files.history.$key', count),
                    ]),
                  ],
                  onTap: () => _open(countOf(file['id'])),
                ),
            ],
          ),
          if (next > 0)
            OutlinedButton(
              onPressed: busy ? null : () => _more(next),
              child: Text(_t('history.more')),
            ),
          if (sources.isNotEmpty) ...[
            RowsCard(
              title: _t('sources.title'),
              rows: [
                for (final one in sources)
                  RowTile(
                    title: isolated('${one['name']}'),
                    lines: [
                      nameOf(strings, one['kind']),
                      switch (one['covered_to']) {
                        final String day => _t('source.covered', {
                          'day': isolated(formatsOf(context).date(day)),
                        }),
                        _ => one['has_files'] == true ? null : _t('source.none'),
                      },
                    ],
                  ),
              ],
            ),
            OutlinedButton(onPressed: () => _nameOne(now), child: Text(_t('source.open'))),
          ],
        ],
      );
    },
  );
}
