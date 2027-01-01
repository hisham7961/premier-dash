/// One file: what it holds, what has to be confirmed, its first lines as they will be taken in, and the way in and
/// back. What the columns of a table mean is told on the web.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/files_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../area_screen.dart' show countOf;
import '../enterprise_page.dart';
import 'file_lines.dart';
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
    hasSides: true,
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

  /// The server deletes the file with it, so it is asked once more, by name.
  Future<void> _letGo(Json file) async {
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: _t('letGoTitle', {'name': isolated('${file['name']}')}),
        body: _t('letGoBody'),
        action: _t('letGo'),
        danger: true,
        asks: (_) => const <FormAsk>[],
        send: (_) => _files.letGo(widget.id),
      ),
    );
    if (done != null && mounted) {
      setState(() {
        _confirmed.clear();
        _answered = mapOf(done);
      });
    }
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Map<String, dynamic>>(
    key: _now,
    load: _load,
    rows: 8,
    panel: true,
    builder: (context, read) {
      final file = _answered ?? read;
      final findings = listOf(file['findings']).map(mapOf).toList();
      final may = listOf(file['may']).toSet();
      final looked = mapOf(file['state'])['key'] == 'looked';
      final needsShape = findings.any(
        (one) => const {'shape_needed', 'headings_changed'}.contains(one['code']),
      );
      final accounts = listOf(file['accounts']).map(mapOf).toList();
      final isDecided =
          !isUnderWay(file) &&
          !may.contains('take') &&
          !may.contains('let_go') &&
          const {'taken', 'undone', 'let_go'}.contains(mapOf(file['state'])['key']);
      Widget next(Cuts? grip) =>
          isDecided ? _course(file, may, grip) : _decide(file, may, findings, needsShape, grip);

      return LayoutBuilder(
        builder: (context, room) {
          final isWide = room.maxWidth >= Sides.from;
          final isHeld = !isWide && Gripping.isFor(context);
          Widget lead(Cuts? grip) => FileLines(file, grip: grip);

          return Sides([
            if (isHeld) Gripping(above: lead, below: next) else ...[lead(null), Aside(next(null))],
            if (accounts.length > 1 && looked) Aside(_accounts(accounts)),
            if (looked && !needsShape && listOf(file['asked']).isNotEmpty)
              Aside(
                Tile(
                  title: _t('given'),
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Act(
                      _t('lookAgain'),
                      key: const ValueKey('file.given'),
                      onPressed: () => _tell(file),
                    ),
                  ),
                ),
              ),
            if (listOf(file['statements']).isNotEmpty) _statements(context, file),
            if (file['sample'] != null) _sample(context, file),
            if (listOf(mapOf(file['seen'])['lines']).isNotEmpty) _leftOut(file),
            if (!isDecided) Aside(_course(file, may, null)),
          ]);
        },
      );
    },
  );

  /// What has to be settled, confirmed or known before the file goes in, and the two ways it can go.
  Widget _decide(Json file, Set<Object?> may, List<Json> findings, bool needsShape, Cuts? grip) {
    final strings = Strings.of(context);
    final state = '${mapOf(file['state'])['key']}';
    final mayTake = may.contains('take');
    List<Json> of(String level) => [
      for (final one in findings)
        if (one['level'] == level) one,
    ];
    final asks = of('asks');
    final codes = [for (final one in asks) '${one['code']}'];
    final ready =
        codes.isEmpty || (codes.every(_confirmed.contains) && _why.text.trim().isNotEmpty);
    final isHindered = of('stops').isNotEmpty || state == 'stopped';
    final why = saidOf(strings, file['why']);

    return Tile(
      rank: mayTake ? Rank.signal : Rank.usual,
      block: mayTake
          ? null
          : isUnderWay(file)
          ? (hues) => hues.sky
          : isHindered
          ? (hues) => hues.coral
          : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(nameOf(strings, file['state']) ?? '')),
            if (isUnderWay(file)) Text(_t('working.$state'), style: context.type.titleMedium),
            if (why != null && !isUnderWay(file)) Text(why, style: context.type.titleMedium),
            for (final level in ['stops', if (!mayTake) 'asks'])
              ..._noted(context, findings, level),
            if (needsShape && may.contains('shape'))
              Text(strings('enterprise.files.phone.explain')),
            if (mayTake && asks.isNotEmpty) ...[
              Text(_t('asks'), style: context.type.titleSmall),
              for (final one in asks)
                ChoiceRow(
                  saidOf(strings, one) ?? '',
                  key: ValueKey('confirm.${one['code']}'),
                  isOfSeveral: true,
                  isChosen: _confirmed.contains(one['code']),
                  onTap: () {
                    if (busy) return;
                    setState(() {
                      if (!_confirmed.remove('${one['code']}')) _confirmed.add('${one['code']}');
                    });
                  },
                ),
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
            ..._noted(context, findings, 'says'),
            if (mayTake && state == 'looked' && findings.isEmpty) Text(_t('clean')),
            RefusalNote(refusals),
            if (mayTake)
              Act(
                _t(state == 'stopped' ? 'continue' : 'take'),
                key: const ValueKey('file.take'),
                kind: ActKind.main,
                isWide: true,
                isUnderWay: busy,
                onPressed: !ready
                    ? null
                    : () => _do(
                        () => _files.take(
                          widget.id,
                          digest: '${file['digest']}',
                          acknowledged: codes,
                          because: codes.isEmpty ? null : _why.text.trim(),
                        ),
                      ),
              ),
            if (may.contains('let_go')) ...[
              Act(
                _t('letGo'),
                key: const ValueKey('file.letGo'),
                isWide: true,
                onPressed: busy ? null : () => _letGo(file),
              ),
              if (file['kept_until'] case final String until)
                Text(
                  _t('keptUntil', {'when': isolated(formatsOf(context).dateTime(until))}),
                  style: context.type.bodySmall,
                ),
            ],
          ],
        ),
      ),
    );
  }

  List<Widget> _noted(BuildContext context, List<Json> findings, String level) => [
    for (final (nth, one) in findings.where((one) => one['level'] == level).indexed) ...[
      if (nth == 0) Text(_t(level), style: context.type.titleSmall),
      Text(saidOf(Strings.of(context), one) ?? ''),
    ],
  ];

  /// Who brought it, took it in and took it back, with the way back while there is one.
  Widget _course(Json file, Set<Object?> may, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final why = saidOf(strings, file['why']);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(_t('course'))),
          TimeLine([
            for (final (key, what) in const [
              ('looked', 'brought'),
              ('taken', 'taken'),
              ('undone', 'undone'),
            ])
              if (mapOrNull(file[key]) case final one?)
                Happening(
                  isolated(formats.dateTime(one['at'] as String?)),
                  _t(what),
                  about: [
                    isolated('${one['by'] ?? ''}'),
                    if (key == 'undone' && file['undone_because'] != null)
                      '${_t('undoWhy')}: ${isolated('${file['undone_because']}')}',
                  ].join('\n'),
                ),
          ]),
          // Where it waits, the piece of the decision says these.
          if (const {'taken', 'undone', 'let_go'}.contains(mapOf(file['state'])['key'])) ...[
            if (why != null) Text(why),
            for (final level in const ['stops', 'asks', 'says'])
              ..._noted(context, listOf(file['findings']).map(mapOf).toList(), level),
          ],
          if (nameOf(strings, file['format']) case final format?)
            Text('${_t('format')}: ${isolated(format)}', style: context.type.bodySmall),
          if (may.contains('undo')) ...[
            RefusalNote(refusals),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                _t('undo'),
                key: const ValueKey('file.undo'),
                onPressed: busy ? null : () => _undo(file),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _accounts(List<Json> accounts) => RowPanel(
    title: _t('accounts'),
    children: [
      for (final one in accounts)
        EntryRow(
          name: one['hint'] == null
              ? _t('unknownAccount')
              : _t('accountEnding', {'hint': isolated('${one['hint']}')}),
          about: one['currency'] as String?,
          goesOn: one['account'] != null,
          onTap: one['account'] == null || busy
              ? null
              : () => _do(() => _files.lookAgain(widget.id, {'account': one['account']})),
        ),
    ],
  );

  Widget _leftOut(Json file) {
    final strings = Strings.of(context);
    final lines = listOf(mapOf(file['seen'])['lines']).map(mapOf).toList();

    return RowPanel(
      title: _t('refused'),
      children: _inSight(
        lines,
        5,
        (one) => EntryRow(
          name: '${_t('line')} ${one['line']}',
          about: [?nameOf(strings, one['field']), ?saidOf(strings, one)].join('\n'),
        ),
      ),
    );
  }

  /// The first rows; the rest open under them.
  List<Widget> _inSight(List<Json> all, int most, Widget Function(Json one) row) => [
    for (final one in all.take(most)) row(one),
    if (all.length > most)
      FoldRow(
        name: Strings.of(context)('enterprise.hub.showAll'),
        figureText: formatsOf(context).count(all.length),
        within: (_) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [for (final one in all.skip(most)) row(one)],
        ),
      ),
  ];

  Widget _statements(BuildContext context, Json file) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String balance(Object? at, Object? currency) => isolated('${mapOf(at)['amount']} $currency');

    return RowPanel(
      title: _t('statements'),
      children: _inSight(
        [
          for (final (at, one) in listOf(file['statements']).map(mapOf).indexed)
            {...one, 'statement': one['statement'] ?? at + 1},
        ],
        4,
        (one) => EntryRow(
          name: '${_t('statement')} ${isolated('${one['statement']}')}',
          state: NewsMark(
            _t(switch (one['fits']) {
              true => 'fits',
              false => 'fitsNot',
              _ => 'fitsUnknown',
            }),
            news: switch (one['fits']) {
              true => News.good,
              false => News.critical,
              _ => News.calm,
            },
          ),
          about: [
            ?daysHeld(context, one),
            for (final which in const ['opening', 'closing'])
              if (one[which] != null) '${_t(which)}: ${balance(one[which], one['currency'])}',
            formats.facts([
              '${_t('moved')}: ${formats.count(countOf(one['booked']))}',
              if (countOf(one['pending']) case final still when still > 0)
                strings.plural('enterprise.files.file.pending', still),
            ]),
          ].join('\n'),
        ),
      ),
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
              // A sign stands before its amount in Arabic as well.
              _ when double.tryParse('$value') != null => '\u2066$value\u2069',
              _ => '$value',
            };
    }

    return RowPanel(
      title: _t('sample'),
      foot: Text(_t('sampleHidden'), style: context.type.bodySmall),
      children: _inSight(
        listOf(sample['rows']).map(mapOf).toList(),
        3,
        (row) => EntryRow(
          name: '${_t('line')} ${row['line']}',
          about: [
            for (final column in columns)
              if (told(column, mapOf(row['values'])[column['key']]) case final value?)
                '${nameOf(strings, column)}: ${isolated(value)}',
          ].join('\n'),
        ),
      ),
    );
  }
}
