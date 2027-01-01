/// A decision as a form: what every kind of it asks, what one kind asks besides, and the answers as
/// the server keeps them.
///
/// The details of each kind come from the server with their names, so nothing here says what a
/// change of capital holds. The rules are the web's (`lib/decisionForms.js`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart' show chooseOne;
import 'common_asks.dart' show Asking;
import 'company_forms.dart';
import 'company_words.dart';
import 'form_asks.dart' show rowsAsk;

/// What ends an authority to sign or to act. It names the one it ends and has no term of its own.
const revocation = 'authority_revocation';

/// Somebody at a meeting who holds no share, among those who do.
const _noHolder = 'none';

/// What every kind of decision says of itself.
const _common = ['title', 'title_ar', 'decided_by_body', 'decision_mode'];

/// The same for one decision alone: another that takes its place was taken on a day of its own.
const _itsOwn = ['decided_on', 'minute_reference', 'operative_from', 'operative_to'];

extension DecisionForms on RecordForms {
  /// Writes a decision down, as a draft that decides nothing yet, and answers with it.
  ///
  /// [kinds] are those offered, or every one of them. [held] is what is known already: the meeting
  /// it was taken at, the authority it ends. [like] is an earlier decision whose words it opens with.
  Future<Object?> writeDecision(
    BuildContext context, {
    List<String>? kinds,
    Json held = const {},
    Json like = const {},
  }) async {
    final strings = Strings.of(context);
    final (catalogue, authorities) = (
      desk.record.decisionKinds(),
      kinds?.contains(revocation) ?? true
          ? desk.record.authorities()
          : Future.value(const <Json>[]),
    );
    await Future.wait([catalogue, authorities]);
    final (answer, running) = (await catalogue, (await authorities).where(isRunning).toList());
    if (!context.mounted) return null;

    final kind = await _oneOf(context, [
      for (final kind in rowsOf(answer['data']))
        if (kinds?.contains(kind['key']) ?? true)
          if (kind['key'] != revocation || running.isNotEmpty) kind,
    ]);
    if (kind == null || !context.mounted) return null;

    return _form(
      context,
      kind,
      mapOf(answer['meta']),
      running: running,
      body: strings('legal.decision.writeBody'),
      action: strings('legal.decision.saveDraft'),
      held: {
        // A planned company has no standing to change yet.
        if (!desk.isPlanned) 'from_status': desk.company['status'],
        for (final key in _common) key: ?like[key],
        ...held,
      },
      act: like,
      besides: {
        for (final key in const ['authorising_act_id', 'supersedes_act_id']) key: ?held[key],
      },
      send: desk.record.draftDecision,
    );
  }

  /// Changes a draft. The server is told the whole of it, so what no box shows goes with the rest.
  Future<Object?> reviseDecision(BuildContext context, Json act) async {
    final strings = Strings.of(context);
    final answer = await desk.record.decisionKinds();
    if (!context.mounted) return null;

    return _form(
      context,
      rowsOf(answer['data']).firstWhere((kind) => kind['key'] == act['kind']),
      mapOf(answer['meta']),
      action: strings('app.save'),
      held: {
        for (final key in const [..._common, ..._itsOwn]) key: ?act[key],
      },
      act: act,
      besides: {
        for (final key in const ['body_detail', 'subject_type', 'subject_id']) key: ?act[key],
        'authorising_act_id': ?mapOf(act['authorised_by'])['id'],
        'supersedes_act_id': ?mapOf(act['supersedes'])['id'],
      },
      send: (said) => desk.record.reviseDecision(idOf(act['id']), said),
    );
  }

  Future<Json?> _oneOf(BuildContext context, List<Json> kinds) async {
    if (kinds.length == 1) return kinds.single;

    final strings = Strings.of(context);
    final chosen = await chooseOne(
      context,
      title: strings('legal.governance.kindFilter'),
      choices: [
        for (final {'key': key} in kinds) ('$key', strings('legal.governance.kind.$key'), null),
      ]..sort((a, b) => a.$2.compareTo(b.$2)),
    );

    return kinds.where((kind) => kind['key'] == chosen?.$1).firstOrNull;
  }

  /// The boxes of one [kind] of decision. [act] is the one whose details they open with, and
  /// [besides] is what is sent without being asked.
  Future<Object?> _form(
    BuildContext context,
    Json kind,
    Json lists, {
    required String action,
    required Json held,
    required Json act,
    required Json besides,
    required Future<Object?> Function(Json said) send,
    String? body,
    List<Json> running = const [],
  }) async {
    final fields = [...rowsOf(kind['fields']), ...rowsOf(lists['on_any'])];
    final holders = fields.any((field) => field['type'] == 'attendance')
        ? holdersNow(await desk.record.facts())
        : const <Holder>[];
    if (!context.mounted) return null;

    return open(context, (strings, offered) {
      final key = kind['key'];

      return BoxSheet(
        title: strings('legal.governance.kind.$key'),
        body: body,
        action: action,
        boxes: [
          if (key == revocation && running.isNotEmpty) _whichAuthority(strings, running),
          ..._titles(strings),
          Box.choice(
            'decided_by_body',
            strings('legal.governance.decidedBy'),
            required: true,
            choices: [
              for (final body in listOf(lists['bodies']))
                Choice('$body', strings('legal.governance.body.$body')),
            ],
          ),
          Box.choice(
            'decision_mode',
            strings('legal.decision.form.mode'),
            required: true,
            choices: [
              for (final mode in listOf(lists['decision_modes']))
                Choice('$mode', strings('legal.decision.mode.$mode')),
            ],
          ),
          Box.day('decided_on', strings('legal.governance.decidedOn'), required: true),
          Box.words('minute_reference', strings('legal.decision.form.minutes')),
          if (key == revocation)
            Box.day('operative_from', strings('legal.decision.form.endsFrom'), required: true)
          else ...[
            Box.day('operative_from', strings('legal.decision.form.from')),
            Box.day('operative_to', strings('legal.decision.form.to')),
          ],
          for (final field in fields) ?_detail(context, strings, field, offered, holders),
        ],
        mayWait: {
          if (!strings.isArabic) 'title_ar',
          'minute_reference',
          for (final field in rowsOf(lists['on_any'])) '${field['key']}',
        },
        held: {..._opened(strings, fields, act), ...held},
        send: (said) => send({...besides, ..._asDraft(kind, fields, said, act)}),
      );
    });
  }

  /// Which of the authorities that still run it ends.
  Box _whichAuthority(Strings strings, List<Json> running) => Box.choice(
    'supersedes_act_id',
    strings('legal.decision.whichAuthority'),
    required: true,
    choices: [
      for (final one in running)
        Choice(
          '${one['act_id']}',
          one['masked'] == true ? strings('legal.record.nameWithheld') : '${one['holder']}',
          detail: together(strings, [
            strings('legal.decision.gives.${one['kind']}'),
            dayIn(strings, one['from']),
          ]),
          sent: idOf(one['act_id']),
        ),
    ],
  );

  /// What it is called, the reader's own language first. The register needs it in English.
  List<Box> _titles(Strings strings) {
    final label = strings('legal.decision.form.title');
    final both = [
      Box.words('title', strings('legal.frame.fieldInEnglish', {'field': label}), required: true),
      Box.words('title_ar', strings('legal.frame.fieldInArabic', {'field': label})),
    ];

    return strings.isArabic ? both.reversed.toList() : both;
  }

  /// One detail as a box of the form, or nothing where no form can ask for it.
  Box? _detail(
    BuildContext context,
    Strings strings,
    Json field,
    Offered offered,
    List<Holder> holders,
  ) {
    String word(String of) => strings('legal.decision.row.$of');
    Box rows(
      String one, {
      required List<FormAsk> Function(Json row) of,
      required String Function(Json row) said,
      String? Function(Json row)? detail,
    }) => Box.asked(
      rowsAsk(
        '${field['key']}',
        nameOf(strings, field) ?? '${field['key']}',
        add: strings('legal.decision.addRow.$one'),
        of: of,
        said: said,
        detail: detail,
        row: _filled,
        required: field['required'] == true,
      ),
    );

    switch (field['type']) {
      case 'lines':
        return rows(
          'line',
          of: (_) => [FormAsk.words('line', word('line'), lines: 2, required: true)],
          said: (row) => '${row['line']}',
        );

      case 'people':
        return rows(
          'person',
          of: (_) => [
            FormAsk.words('name', word('name'), required: true),
            FormAsk.words('capacity', word('capacity')),
          ],
          said: (row) => named(row['name']),
          detail: (row) => row['capacity'] as String?,
        );

      case 'documents':
        return rows(
          'paper',
          of: (_) => [
            Asking(
              context,
              desk.auth,
            ).paper(desk.id, name: 'id', label: strings('legal.record.paper'), required: true),
          ],
          said: (row) => (row['id'] as (String, String, String?)).$2,
        );

      case 'changes':
        final names = {
          for (final choice in rowsOf(field['choices']))
            '${choice['key']}': nameOf(strings, choice) ?? '${choice['key']}',
        };

        return rows(
          'change',
          of: (_) => [
            FormAsk.choice('field', word('field'), [
              for (final MapEntry(:key, value: name) in names.entries) (key, name, null),
            ], required: true),
            FormAsk.words('to', word('to'), required: true),
          ],
          said: (row) => '${names[row['field']] ?? row['field']}: ${named(row['to'])}',
        );

      case 'attendance':
        final names = {for (final (id, name, _) in holders) '$id': name};

        return rows(
          'attendance',
          of: (row) => [
            if (holders.isNotEmpty)
              FormAsk.choice('holding_id', word('holding_id'), [
                for (final (id, name, share) in holders) ('$id', isolated(name), share),
                (_noHolder, word('notAHolder'), null),
              ], required: true),
            if (row['holding_id'] == _noHolder || holders.isEmpty && row['holding_id'] == null)
              FormAsk.words('name', word('name'), required: true),
            FormAsk.words('represented_by', word('represented_by')),
          ],
          said: (row) => named(
            names[row['holding_id']] ?? row['name'] ?? strings('legal.record.nameWithheld'),
          ),
          detail: (row) => switch (row['represented_by']) {
            null => null,
            final who => strings('legal.decision.representedBy', {'who': named(who)}),
          },
        );

      case 'study':
        return null;

      default:
        return boxFor(strings, field, offered);
    }
  }
}

/// A row without what was left empty in it.
Json _filled(Json row) => {
  for (final MapEntry(:key, :value) in row.entries)
    if ('${value ?? ''}'.trim().isNotEmpty) key: value is String ? value.trim() : value,
};

/// The details of a decision, as their boxes open with them.
Json _opened(Strings strings, List<Json> fields, Json act) {
  final papers = {
    for (final paper in rowsOf(act['documents'])) paper['id']: paperName(strings, paper),
  };
  Object opened(Object? type, Object value) => switch (type) {
    'lines' => [
      for (final line in listOf(value)) {'line': line},
    ],
    'documents' => [
      for (final id in listOf(value))
        {'id': ('$id', papers[id] ?? strings('legal.record.paperWithheld'), null)},
    ],
    'attendance' => [
      for (final row in rowsOf(value)) {...row, 'holding_id': '${row['holding_id'] ?? _noHolder}'},
    ],
    _ => value,
  };

  return {
    for (final field in fields)
      if (mapOf(act['particulars'])[field['key']] case final value?)
        '${field['key']}': opened(field['type'], value as Object),
  };
}

/// The whole draft, from what the form gave. What no box asks for stays as it was in [act].
Json _asDraft(Json kind, List<Json> fields, Json said, Json act) {
  final types = {for (final field in fields) '${field['key']}': field['type']};

  return {
    for (final MapEntry(:key, :value) in said.entries)
      if (!types.containsKey(key)) key: value,
    'kind': kind['key'],
    'particulars': {
      for (final MapEntry(:key, value: type) in types.entries)
        if (type == 'study')
          key: ?mapOf(act['particulars'])[key]
        else if (said[key] case final value?)
          key: _kept(type, value),
    },
  };
}

/// An answer as the record holds it.
Object? _kept(Object? type, Object? value) => switch (type) {
  'lines' => [for (final row in rowsOf(value)) row['line']],
  'documents' => [
    for (final row in rowsOf(value)) int.parse((row['id'] as (String, String, String?)).$1),
  ],
  // Somebody on the register is named by their holding, and the name is not written down again.
  'attendance' => [
    for (final row in rowsOf(value))
      {
        if (int.tryParse('${row['holding_id']}') case final holding?)
          'holding_id': holding
        else
          'name': row['name'],
        'represented_by': ?row['represented_by'],
      },
  ],
  _ => value,
};
