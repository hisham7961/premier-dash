/// What a person does with a paper from a sheet: adds it, writes what it is, corrects what was read
/// off it, and links it to the records it belongs to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/file_source.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/field.dart' show FindField;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

/// What a person may write about a paper: its kind, its names, its number, its dates, whose it is.
List<FormAsk> detailAsks(Strings strings, PaperWords words, Json answers, {bool fromFile = false}) {
  final place = answers['jurisdiction_id'];
  final kind = answers['classification'];
  final ends = words.listed('may_end_categories').contains('$kind');

  return [
    FormAsk.choice(
      'classification',
      strings('legal.document.kind'),
      words.kinds(strings),
      required: !fromFile,
      hint: fromFile && kind == null ? strings('legal.document.upload.kindFromFile') : null,
    ),
    FormAsk.words('title_ar', strings('legal.document.field.titleAr'), required: !fromFile),
    FormAsk.words('title', strings('legal.document.field.titleEn'), required: !fromFile),
    FormAsk.words('reference', strings('legal.document.field.reference')),
    FormAsk.day('issued_on', strings('legal.document.field.issued')),
    // Nobody is asked when an audit report ends. A day that is written there stays, to be taken out.
    if (ends || kind == null || answers['expires_on'] != null)
      FormAsk.day(
        'expires_on',
        strings('legal.document.field.ends'),
        hint: ends || kind == null ? null : strings('legal.document.field.neverEnds'),
      ),
    FormAsk.choice(
      'jurisdiction_id',
      strings('legal.document.field.country'),
      PaperWords.named(strings, words.places),
    ),
    FormAsk.choice(
      'authority_id',
      strings('legal.document.authority'),
      PaperWords.named(strings, [
        for (final row in words.authorities)
          if (place == null || '${row['jurisdiction_id']}' == '$place') row,
      ]),
    ),
  ];
}

/// An authority belongs to one place, so choosing either settles the other.
void settlePlace(PaperWords words, String name, Json answers) {
  final authority = words.authority(answers['authority_id']);
  if (authority == null) return;

  if (name == 'authority_id') answers['jurisdiction_id'] = '${authority['jurisdiction_id']}';
  if (name == 'jurisdiction_id' &&
      '${authority['jurisdiction_id']}' != '${answers['jurisdiction_id']}') {
    answers['authority_id'] = null;
  }
}

const _details = [
  'classification',
  'title',
  'title_ar',
  'reference',
  'issued_on',
  'expires_on',
  'jurisdiction_id',
  'authority_id',
];

Json _detailsOf(Json paper) => {
  for (final name in _details) name: paper[name] == null ? null : '${paper[name]}',
};

/// The question of a file.
FormAsk fileAsk(Strings strings, PaperWords words, {String name = 'file'}) => FormAsk.file(
  name,
  strings('legal.document.upload.file'),
  words.listed('accepted_extensions'),
  hint: words.largest == null
      ? null
      : strings('legal.document.upload.hint', {'size': words.largest! ~/ (1024 * 1024)}),
);

/// One paper out of the register, asked for by opening it. The answer is its row. [among] narrows
/// which are offered, as the archive's own filters do.
FormAsk paperAsk(
  Strings strings,
  Desk desk,
  PaperWords words, {
  String name = 'document',
  String? label,
  String? hint,
  Map<String, String> among = const {},
  bool required = true,
}) {
  final asked = label ?? strings('legal.document.choice.label');

  return FormAsk.own(
    name,
    asked,
    (value, onChanged, error) => _PaperField(
      desk: desk,
      words: words,
      label: asked,
      hint: hint ?? strings('legal.document.choice.choose'),
      among: among,
      chosen: value as Json?,
      onChanged: onChanged,
      error: error,
    ),
    required: required,
  );
}

class _PaperField extends StatelessWidget {
  const _PaperField({
    required this.desk,
    required this.words,
    required this.label,
    required this.hint,
    required this.among,
    required this.chosen,
    required this.onChanged,
    required this.error,
  });

  final Desk desk;
  final PaperWords words;
  final String label;
  final String hint;
  final Map<String, String> among;
  final Json? chosen;
  final ValueChanged<Object?> onChanged;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PressField(
      label: label,
      value: switch (chosen) {
        null => null,
        final paper => named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
      },
      hint: chosen == null ? hint : null,
      error: error,
      onTap: () async {
        final paper = await showSheet<Json>(
          context,
          PaperChooser(desk: desk, words: words, among: among),
        );
        if (paper != null) onChanged(paper);
      },
    );
  }
}

/// The papers in use, to choose one from: a word to look for it by, and those that have it.
class PaperChooser extends StatefulWidget {
  const PaperChooser({super.key, required this.desk, required this.words, this.among = const {}});

  final Desk desk;
  final PaperWords words;

  /// What is offered of them, as the archive's own filters narrow them.
  final Map<String, String> among;

  @override
  State<PaperChooser> createState() => _PaperChooserState();
}

class _PaperChooserState extends State<PaperChooser> {
  String _q = '';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height * 0.72,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 0, 20, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  Text(strings('legal.document.choice.choose'), style: theme.textTheme.titleLarge),
                  FindField(
                    says: strings('legal.document.search'),
                    help: strings('legal.document.searchHint'),
                    afterPause: true,
                    onChanged: (words) => setState(() => _q = words),
                  ),
                ],
              ),
            ),
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(4, 0, 4, 20),
                child: AsyncSection<Json>(
                  key: ValueKey(_q),
                  rows: 5,
                  load: () => widget.desk.papers.documents({
                    ...widget.among,
                    'state': 'active',
                    if (_q.isNotEmpty) 'q': _q,
                  }, perPage: 50),
                  builder: (context, answer) {
                    final papers = rowsOf(answer['data']).where((row) => row['withheld'] != true);

                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (papers.isEmpty)
                          PanelRow(children: [ProseText(strings('legal.document.choice.none'))]),
                        for (final paper in papers)
                          PanelRow(
                            onTap: () => Navigator.of(context).pop(paper),
                            children: [
                              Text(
                                named(
                                  titleOf(strings, paper) ?? strings('legal.document.nameWithheld'),
                                ),
                                style: theme.textTheme.titleMedium,
                              ),
                              // Two papers can be called the same.
                              ProseText(
                                together(strings, [
                                  widget.words.kind(strings, paper['classification']),
                                  if (paper['issued_on'] != null)
                                    formatsOf(context).date('${paper['issued_on']}'),
                                ]),
                                style: theme.textTheme.bodySmall,
                              ),
                            ],
                          ),
                        if (((mapOf(answer['meta'])['last_page'] as num?) ?? 1) > 1)
                          PanelRow(
                            children: [
                              ProseText(
                                strings('legal.document.choice.more'),
                                style: theme.textTheme.bodySmall,
                              ),
                            ],
                          ),
                      ],
                    );
                  },
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Why the file chosen cannot travel, or that there is none.
String? wrongFile(Strings strings, PaperWords words, Object? file) => switch (file) {
  null => strings('legal.document.upload.none'),
  final ChosenFile chosen when words.largest != null && chosen.bytes > words.largest! => strings(
    'legal.document.upload.tooLarge',
  ),
  _ => null,
};

/// Files a paper, or a newer version of [replaces]. Answers with the paper as it was filed, or with
/// the one that is already here when its reader would rather open that.
FormSheet addPaperSheet(Strings strings, Desk desk, PaperWords words, {Json? replaces}) {
  final carried = replaces == null
      ? const <String, dynamic>{}
      : ({
          ..._detailsOf(replaces),
        }..removeWhere((name, _) => const {'reference', 'issued_on', 'expires_on'}.contains(name)));

  return FormSheet(
    title: strings(replaces == null ? 'legal.document.add' : 'legal.document.upload.newer'),
    body: strings('legal.document.upload.enough'),
    action: strings('legal.document.upload.save'),
    doing: strings('legal.document.upload.saving'),
    held: carried,
    asks: (answers) => [
      fileAsk(strings, words),
      FormAsk.yes('more', strings('legal.document.upload.more')),
      if (answers['more'] == true) ...detailAsks(strings, words, answers, fromFile: true),
    ],
    settle: (name, answers) => settlePlace(words, name, answers),
    wrong: (name, answers) => name == 'file' ? wrongFile(strings, words, answers['file']) : null,
    send: (answers) {
      final told = answers['more'] == true ? answers : carried;

      return desk.papers.addDocument(answers['file'] as ChosenFile, {
        for (final name in _details) name: told[name],
        if (told['expires_on'] != null) 'expiry_provenance': 'asserted',
        'supersedes_id': replaces?['id'],
        'allow_duplicate': answers['allow_duplicate'],
      });
    },
    offer: (context, cause, again) {
      final same = rowsOf(cause.payload['same_file_as']);
      if (cause.status != 409 || same.isEmpty) return null;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          for (final paper in same)
            OutlinedButton(
              onPressed: () => Navigator.of(context).pop(paper),
              child: Text(
                '${strings('legal.document.upload.open')}'
                '${titleOf(strings, paper) == null ? '' : ': ${named(titleOf(strings, paper))}'}',
                textAlign: TextAlign.center,
              ),
            ),
          TextButton(
            onPressed: () => again({'allow_duplicate': true}),
            child: Text(strings('legal.document.upload.anyway')),
          ),
        ],
      );
    },
  );
}

/// Changing what the register says about a paper. Only what was changed is sent.
FormSheet detailsSheet(Strings strings, Desk desk, PaperWords words, Json paper) {
  final before = _detailsOf(paper);

  return FormSheet(
    title: strings('legal.document.edit'),
    action: strings('app.save'),
    held: before,
    asks: (answers) => detailAsks(strings, words, answers),
    settle: (name, answers) => settlePlace(words, name, answers),
    send: (answers) async {
      final changes = changedFields(before, answers);

      return changes.isEmpty ? true : desk.papers.amendDocument(idOf(paper['id']), changes);
    },
  );
}

/// Writing what a paper really says, where the reading got it wrong.
FormSheet correctSheet(Strings strings, Desk desk, Json paper, Json row) {
  final read = mapOf(row['value']);

  // Which of its parts a person writes: a number, a day, a name, a period in its three parts, or an
  // amount with its currency.
  final part = const [
    'date',
    'days',
    'amount',
    'number',
    'name',
  ].firstWhere(read.containsKey, orElse: () => 'number');
  final shouldBe = strings('legal.document.values.shouldBe');
  List<Choice> listed(String family, List<String> keys) => [
    for (final key in keys) (key, strings('legal.document.$family.$key'), null),
  ];

  return FormSheet(
    title: strings('legal.document.values.correctTitle'),
    action: strings('legal.document.values.confirm'),
    held: {'day_type': 'unstated', 'runs_from': 'unstated', ...read},
    head: [Fact(strings('legal.document.values.asRead'), valueText(strings, read) ?? '')],
    asks: (_) => switch (part) {
      'date' => [FormAsk.day('date', shouldBe, required: true)],
      'days' => [
        FormAsk.words('days', strings('legal.document.values.days'), required: true, number: true),
        FormAsk.choice(
          'day_type',
          strings('legal.document.values.dayType'),
          listed('dayType', const ['calendar', 'working', 'unstated']),
          required: true,
        ),
        FormAsk.choice(
          'runs_from',
          strings('legal.document.values.runsFrom'),
          listed('runsFrom', const ['receipt', 'issue', 'unstated']),
          required: true,
        ),
      ],
      'amount' => [
        FormAsk.words('amount', shouldBe, required: true, number: true),
        FormAsk.words('currency', strings('legal.letter.form.currency'), required: true),
      ],
      _ => [FormAsk.words(part, shouldBe, required: true)],
    },
    send: (answers) =>
        desk.papers.onDocument(idOf(paper['id']), 'values/${row['id']}/confirmation', {
          'value_sha256': row['value_sha256'],
          'corrected': switch (part) {
            'days' => {
              'days': int.tryParse('${answers['days']}'.trim()) ?? answers['days'],
              'day_type': answers['day_type'],
              'runs_from': answers['runs_from'],
            },
            'amount' => {
              'amount': figureTyped(answers['amount']),
              'currency': '${answers['currency']}'.trim().toUpperCase(),
            },
            _ => {part: '${answers[part]}'.trim()},
          },
        }),
  );
}

/// Asks for one day and does something with it.
FormSheet daySheet(
  Strings strings, {
  required String title,
  required String label,
  required Future<Json> Function(String day) send,
  String? body,
  Object? day,
  bool ahead = false,
}) {
  final today = Formats.toBusiness(DateTime.now());

  return FormSheet(
    title: title,
    body: body,
    action: strings('app.save'),
    held: {'day': day},
    asks: (_) => [
      FormAsk.day(
        'day',
        label,
        required: true,
        from: ahead ? DateTime.utc(today.year, today.month, today.day) : null,
      ),
    ],
    send: (answers) => send('${answers['day']}'),
  );
}

/// Asks why, for something that is written down with its reason.
FormSheet reasonSheet(
  Strings strings, {
  required String title,
  required Future<Json> Function(String reason) send,
  String? action,
  String? body,
  String? label,
  bool required = true,
}) => FormSheet(
  title: title,
  body: body,
  action: action ?? title,
  asks: (_) => [
    FormAsk.words(
      'reason',
      label ?? strings('legal.document.keep.reason'),
      required: required,
      lines: 2,
    ),
  ],
  send: (answers) => send('${answers['reason'] ?? ''}'.trim()),
);

/// Ties a paper to a record of this entity: the kind of record, then the record.
class LinkSheet extends StatefulWidget {
  const LinkSheet({super.key, required this.desk, required this.words, required this.paper});

  final Desk desk;
  final PaperWords words;
  final Json paper;

  @override
  State<LinkSheet> createState() => _LinkSheetState();
}

class _LinkSheetState extends State<LinkSheet> {
  String? _kind;
  List<Json>? _records;
  List<String> _refused = const [];

  Future<void> _load(String? kind) async {
    setState(() {
      _kind = kind;
      _records = null;
      _refused = const [];
    });
    if (kind == null) return;

    try {
      final records = await widget.desk.papers.linkTargets(kind);
      if (mounted && _kind == kind) setState(() => _records = records);
    } on ApiException catch (cause) {
      if (mounted && _kind == kind) {
        setState(() => _refused = refusalsOf(Strings.of(context), cause));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final records = _records;

    return FormSheet(
      title: strings('legal.document.links.add'),
      action: strings('legal.document.links.save'),
      head: [if (_refused.isNotEmpty) RefusalNote(_refused)],
      settle: (name, answers) {
        if (name != 'kind') return;
        answers['record_id'] = null;
        _load(answers['kind'] as String?);
      },
      asks: (answers) => [
        FormAsk.choice(
          'kind',
          strings('legal.document.links.kind'),
          [
            for (final kind in widget.words.listed('link_kinds'))
              (kind, strings('legal.document.linkKind.$kind'), null),
          ],
          required: true,
          hint: switch (records) {
            null when _kind != null && _refused.isEmpty => strings('app.loading'),
            [] => strings('legal.document.links.empty'),
            _ => null,
          },
        ),
        if (records != null && records.isNotEmpty)
          FormAsk.choice('record_id', strings('legal.document.links.record'), [
            for (final record in records)
              (
                '${record['record_id']}',
                titleOf(strings, record) ?? strings('legal.document.links.withheld'),
                besides(context, record['detail']),
              ),
          ], required: true),
        if (_kind == 'obligation')
          FormAsk.yes('as_evidence', strings('legal.document.links.evidence')),
        FormAsk.words('note', strings('legal.document.links.note')),
      ],
      wrong: (name, answers) => switch (records) {
        null when name == 'kind' => strings('legal.frame.needed'),
        [] when name == 'kind' => strings('legal.document.links.empty'),
        _ => null,
      },
      send: (answers) => widget.desk.papers.onDocument(idOf(widget.paper['id']), 'links', {
        'kind': answers['kind'],
        'record_id': int.parse('${answers['record_id']}'),
        'note': '${answers['note'] ?? ''}'.trim().isEmpty ? null : answers['note'],
        if (answers['kind'] == 'obligation' && answers['as_evidence'] == true) 'as_evidence': true,
      }),
    );
  }
}
