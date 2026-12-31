/// One file: what it holds, what has to be confirmed, its first lines as they will be taken in, and the way in and
/// back. What the columns of a table mean is told on the web.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/files_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show together;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Urgency;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../area_screen.dart' show countOf;
import '../enterprise_page.dart';
import 'file_words.dart';

class FileScreen extends StatelessWidget {
  const FileScreen(this.id, {super.key, required this.auth, required this.filters});

  final int? id;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.file',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      if (id case final id?) _File(subject.desk, id, key: ValueKey('${subject.desk}')),
    ],
  );
}

class _File extends StatefulWidget {
  const _File(this.desk, this.id, {super.key});

  final EnterpriseDesk desk;
  final int id;

  @override
  State<_File> createState() => _FileState();
}

class _FileState extends State<_File> with Acts {
  final _now = GlobalKey<AsyncSectionState<Map<String, dynamic>>>();
  final _why = TextEditingController();
  late final _files = FilesRepository(widget.desk);
  final _confirmed = <String>{};

  /// What an act answered with stands for the file until it is read again.
  Map<String, dynamic>? _answered;
  Timer? _again;

  @override
  void dispose() {
    _again?.cancel();
    _why.dispose();
    super.dispose();
  }

  String _t(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('enterprise.files.file.$key', args);

  Future<Map<String, dynamic>> _load() async {
    final file = await _files.file(widget.id);
    _answered = null;
    _follow(file);

    return file;
  }

  /// Asks again while the server is at work on it, and no longer.
  void _follow(Map<String, dynamic> file) {
    _again?.cancel();
    if (isUnderWay(file) && mounted) {
      _again = Timer(const Duration(seconds: 4), () => _now.currentState?.refresh());
    }
  }

  Future<void> _do(Future<Map<String, dynamic>> Function() work) => act(() async {
    final file = await work();
    _confirmed.clear();
    _answered = file;
    _follow(file);
  });

  Future<void> _undo(Map<String, dynamic> file) async {
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: _t('undoTitle', {'name': isolated('${file['name']}')}),
        body: _t('undoBody'),
        action: _t('undo'),
        danger: true,
        asks: (_) => [FormAsk.words('because', _t('undoWhy'), required: true, lines: 3)],
        send: (answers) => _files.undo(widget.id, '${answers['because']}'),
      ),
    );
    if (done != null && mounted) {
      final undone = mapOf(done);
      setState(() => _answered = undone);
      _follow(undone);
    }
  }

  Future<void> _tell(Map<String, dynamic> file) async {
    final strings = Strings.of(context);
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: _t('given'),
        action: _t('lookAgain'),
        held: mapOf(file['given']),
        asks: (_) => [
          for (final one in listOf(file['asked']).map(mapOf))
            if (one['type'] == 'one_of')
              FormAsk.choice('${one['key']}', nameOf(strings, one) ?? '', [
                for (final word in listOf(one['words']).map(mapOf))
                  ('${word['key']}', nameOf(strings, word) ?? '', null),
              ])
            else if (one['type'] == 'day')
              FormAsk.day('${one['key']}', nameOf(strings, one) ?? '')
            else
              FormAsk.words('${one['key']}', nameOf(strings, one) ?? ''),
        ],
        send: (answers) => _files.lookAgain(widget.id, {'given': answers}),
      ),
    );
    if (done != null && mounted) setState(() => _answered = mapOf(done));
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Map<String, dynamic>>(
    key: _now,
    load: _load,
    rows: 8,
    builder: (context, read) {
      final file = _answered ?? read;
      final strings = Strings.of(context);
      final findings = listOf(file['findings']).map(mapOf).toList();
      final may = listOf(file['may']).toSet();
      final state = '${mapOf(file['state'])['key']}';
      final looked = state == 'looked';
      final asks = [
        for (final one in findings)
          if (one['level'] == 'asks') '${one['code']}',
      ];
      final needsShape = findings.any(
        (one) => const {'shape_needed', 'headings_changed'}.contains(one['code']),
      );
      final accounts = listOf(file['accounts']).map(mapOf).toList();

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          SectionCard(title: isolated('${file['name']}'), child: _facts(context, file)),
          if (isUnderWay(file)) NoteBox(tone: Urgency.info, lines: [_t('working.$state')]),
          if (saidOf(strings, file['why']) case final why? when !isUnderWay(file))
            NoteBox(tone: state == 'stopped' ? Urgency.danger : Urgency.info, lines: [why]),
          if (file['may_read'] == false) NoteBox(lines: [_t('notYours')]),
          for (final (level, tone) in const [
            ('stops', Urgency.danger),
            ('asks', Urgency.warning),
            ('says', Urgency.info),
          ])
            if (findings.where((one) => one['level'] == level).toList() case final said
                when said.isNotEmpty && !(level == 'asks' && may.contains('take')))
              NoteBox(
                tone: tone,
                title: _t(level),
                lines: [for (final one in said) saidOf(strings, one) ?? ''],
              ),
          if (needsShape && may.contains('shape'))
            NoteBox(lines: [strings('enterprise.files.phone.explain')]),
          if (accounts.length > 1 && looked)
            RowsCard(
              title: _t('accounts'),
              rows: [
                for (final one in accounts)
                  RowTile(
                    title: one['hint'] == null
                        ? _t('unknownAccount')
                        : _t('accountEnding', {'hint': isolated('${one['hint']}')}),
                    lines: [one['currency'] as String?],
                    onTap: one['account'] == null || busy
                        ? null
                        : () => _do(() => _files.lookAgain(widget.id, {'account': one['account']})),
                  ),
              ],
            ),
          if (looked && !needsShape && listOf(file['asked']).isNotEmpty)
            OutlinedButton(onPressed: () => _tell(file), child: Text(_t('given'))),
          if (listOf(file['statements']).isNotEmpty) _statements(context, file),
          if (file['sample'] != null) _sample(context, file),
          if (listOf(mapOf(file['seen'])['lines']).isNotEmpty)
            RowsCard(
              title: _t('refused'),
              most: 5,
              rows: [
                for (final one in listOf(mapOf(file['seen'])['lines']).map(mapOf))
                  RowTile(
                    title: '${_t('line')} ${one['line']}',
                    lines: [nameOf(strings, one['field']), saidOf(strings, one)],
                  ),
              ],
            ),
          RefusalNote(refusals),
          ..._decide(context, file, may, asks, findings),
        ],
      );
    },
  );

  List<Widget> _decide(
    BuildContext context,
    Map<String, dynamic> file,
    Set<Object?> may,
    List<String> asks,
    List<Map<String, dynamic>> findings,
  ) {
    final strings = Strings.of(context);
    final ready = asks.isEmpty || (asks.every(_confirmed.contains) && _why.text.trim().isNotEmpty);

    return [
      if (may.contains('take')) ...[
        if (asks.isNotEmpty)
          SectionCard(
            title: _t('asks'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in findings)
                  if (one['level'] == 'asks')
                    CheckboxListTile(
                      value: _confirmed.contains(one['code']),
                      onChanged: busy
                          ? null
                          : (yes) => setState(() {
                              yes == true
                                  ? _confirmed.add('${one['code']}')
                                  : _confirmed.remove(one['code']);
                            }),
                      title: Text(saidOf(strings, one) ?? ''),
                      controlAffinity: ListTileControlAffinity.leading,
                      contentPadding: EdgeInsets.zero,
                    ),
                const SizedBox(height: 8),
                TextField(
                  controller: _why,
                  minLines: 2,
                  maxLines: 4,
                  decoration: InputDecoration(
                    labelText: _t('because'),
                    helperText: _t('becauseHint'),
                  ),
                  onChanged: (_) => setState(() {}),
                ),
              ],
            ),
          ),
        FilledButton(
          onPressed: busy || !ready
              ? null
              : () => _do(
                  () => _files.take(
                    widget.id,
                    digest: '${file['digest']}',
                    acknowledged: asks,
                    because: asks.isEmpty ? null : _why.text.trim(),
                  ),
                ),
          child: Text(_t(mapOf(file['state'])['key'] == 'stopped' ? 'continue' : 'take')),
        ),
      ],
      if (may.contains('let_go')) ...[
        OutlinedButton(
          onPressed: busy ? null : () => _do(() => _files.letGo(widget.id)),
          child: Text(_t('letGo')),
        ),
        if (file['kept_until'] case final String until)
          ProseText(
            _t('keptUntil', {'when': isolated(formatsOf(context).dateTime(until))}),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
      if (may.contains('undo'))
        OutlinedButton(onPressed: busy ? null : () => _undo(file), child: Text(_t('undo'))),
    ];
  }

  Widget _facts(BuildContext context, Map<String, dynamic> file) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rows = mapOf(file['rows']);
    final seen = mapOf(file['seen']);
    String who(Object? one) => _t('by', {
      'name': isolated('${mapOf(one)['by'] ?? ''}'),
      'when': isolated(formats.dateTime(mapOf(one)['at'] as String?)),
    });
    final counts = seen.isEmpty
        ? {
            for (final key in const [
              'read',
              'fresh',
              'changed',
              'same',
              'older',
              'refused',
              'gone',
            ])
              key: rows[key],
          }
        : {'read': seen['read'], 'same': seen['there'], 'refused': seen['refused']};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(alignment: AlignmentDirectional.centerStart, child: stateChip(strings, file)),
        for (final (label, value) in [
          ('about', mapOf(file['source'])['name'] as String?),
          ('holds', nameOf(strings, file['kind'])),
          ('format', nameOf(strings, file['format'])),
          ('days', daysHeld(context, file)),
          ('account', file['account'] as String?),
          ('brought', file['looked'] == null ? null : who(file['looked'])),
          ('taken', file['taken'] == null ? null : who(file['taken'])),
          ('undone', file['undone'] == null ? null : who(file['undone'])),
          ('undoWhy', file['undone_because'] as String?),
        ])
          if (value != null && value.isNotEmpty) FactRow(_t(label), value: isolated(value)),
        for (final MapEntry(:key, :value) in counts.entries)
          if (countOf(value) > 0) FactRow(_t('rows.$key'), value: formats.count(countOf(value))),
      ],
    );
  }

  Widget _statements(BuildContext context, Map<String, dynamic> file) {
    final strings = Strings.of(context);
    String balance(Object? at, Object? currency) => isolated('${mapOf(at)['amount']} $currency');

    return RowsCard(
      title: _t('statements'),
      most: 4,
      rows: [
        for (final (at, one) in listOf(file['statements']).map(mapOf).indexed)
          RowTile(
            title: '${_t('statement')} ${isolated('${one['statement'] ?? at + 1}')}',
            lines: [
              daysHeld(context, one),
              for (final which in const ['opening', 'closing'])
                if (one[which] != null) '${_t(which)}: ${balance(one[which], one['currency'])}',
              together(strings, [
                '${_t('moved')}: ${formatsOf(context).count(countOf(one['booked']))}',
                if (countOf(one['pending']) case final still when still > 0)
                  strings.plural('enterprise.files.file.pending', still),
              ]),
              _t(switch (one['fits']) {
                true => 'fits',
                false => 'fitsNot',
                _ => 'fitsUnknown',
              }),
            ],
          ),
      ],
    );
  }

  /// The first few as they will be taken in: what a column says, by the name of what it says.
  Widget _sample(BuildContext context, Map<String, dynamic> file) {
    final strings = Strings.of(context);
    final sample = mapOf(file['sample']);
    final columns = listOf(sample['columns']).map(mapOf).toList();

    String? told(Map<String, dynamic> column, Object? value) {
      if (value == null || '$value'.isEmpty) return null;
      final word = listOf(column['words'])
          .map(mapOf)
          .where((one) => one['key'] == value)
          .firstOrNull;

      return word != null
          ? nameOf(strings, word)
          : switch (column['type']) {
              'day' => formatsOf(context).date('$value'),
              'moment' => formatsOf(context).dateTime('$value'),
              'flag' => strings(value == '1' ? 'app.yes' : 'app.no'),
              _ => '$value',
            };
    }

    return RowsCard(
      title: _t('sample'),
      note: _t('sampleHidden'),
      most: 3,
      rows: [
        for (final row in listOf(sample['rows']).map(mapOf))
          RowTile(
            title: '${_t('line')} ${row['line']}',
            lines: [
              for (final column in columns)
                if (told(column, mapOf(row['values'])[column['key']]) case final value?)
                  '${nameOf(strings, column)}: ${isolated(value)}',
            ],
          ),
      ],
    );
  }
}
