/// What is asked of a procedure: what it is about and who may read it, and what a version of it says.
library;

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../strategy/parts/asked_acts.dart';
import '../trust/trust_words.dart' show namedIn;
import 'keep_parts.dart';

const _kinds = ['procedure', 'policy', 'rule', 'lesson', 'guide'];
const _areas = [
  'marketing',
  'commerce',
  'treasury',
  'supply',
  'technology',
  'excellence',
  'integrations',
  'data',
];

/// A new one is written in three parts, in the order it is thought of.
enum ProcedurePart {
  whatItIs(['title', 'summary', 'because'], needs: ['title', 'because']),
  howItsDone(['steps', 'text', 'legal_document_id']),
  whoReads(['owner_id', 'area', 'needs', 'process', 'keeps_months'], needs: ['owner_id']);

  const ProcedurePart(this.asks, {this.needs = const []});

  final List<String> asks;

  /// Without these it is not kept.
  final List<String> needs;
}

class ProcedureForm {
  const ProcedureForm(this.strings, this.keep);

  final Strings strings;
  final KeepRepository keep;

  String _t(String key) => keepSay(strings, key);

  List<FormAsk> _about(Json offered) {
    final rights = _rights(offered);

    return [
      ownerAsk(strings, offered, 'procedureOwnerHint'),
      FormAsk.choice('area', _t('area'), [
        for (final area in _areas) (area, strings('enterprise.base.pages.$area'), null),
      ]),
      if (rights.isNotEmpty)
        severalAsk('needs', _t('needsRights'), rights, hint: _t('needsRightsHint')),
      FormAsk.words(
        'process',
        _t('process'),
        hint: _t('processHint'),
        offers: [
          for (final one in rowsOf(offered['processes'])) ('${one['key']}', '${one['key']}'),
        ],
      ),
      FormAsk.words('keeps_months', _t('keepsMonths'), hint: _t('keepsMonthsHint'), number: true),
    ];
  }

  List<Choice> _rights(Json offered) => [
    for (final one in rowsOf(offered['rights']))
      ('${one['value']}', namedIn(strings, one['title']), null),
  ];

  List<FormAsk> _says(Json offered) {
    final papers = papersIn(offered);
    final steps = {
      for (final one in rowsOf(offered['processes']))
        for (final step in one['steps'] as List? ?? const []) '$step',
    };

    return [
      FormAsk.words('title', _t('title'), required: true),
      FormAsk.words('summary', _t('summary'), hint: _t('summaryHint'), lines: 2),
      FormAsk.words(
        'text',
        _t('text'),
        hint: _t(papers.isEmpty ? 'textHint' : 'textOrPaper'),
        lines: 8,
      ),
      if (papers.isNotEmpty)
        FormAsk.choice('legal_document_id', _t('paper'), papers, hint: _t('paperHint')),
      linesAsk(
        'steps',
        _t('stepsOptional'),
        add: _t('addStep'),
        asks: (_) => [
          FormAsk.words('text', _t('stepText'), required: true, lines: 2),
          FormAsk.words(
            'activity',
            _t('activity'),
            hint: _t('activityHint'),
            offers: [for (final step in steps) (step, step)],
          ),
          yesNoAsk(strings, 'is_must', _t('isMust')),
        ],
        said: (line) => (
          '${line['text'] ?? ''}',
          line['is_must'] == false ? _t('maySkip') : line['activity'] as String?,
        ),
      ),
      noteAsk('because', _t('whyWritten')),
    ];
  }

  /// Another version is written for a reason, and what it changes are the steps and the text: they come first, and its
  /// name, which seldom changes, last.
  static List<FormAsk> _inVersion(List<FormAsk> asks) =>
      _inOrder(asks, const ['because', 'steps', 'text', 'legal_document_id', 'title', 'summary']);

  static List<FormAsk> _inOrder(List<FormAsk> asks, List<String> names) => [
    for (final name in names) ...asks.where((ask) => ask.name == name),
  ];

  /// Without a word on it a step has to be done.
  static Json _whole(Json said) => {
    ...said,
    'steps': [
      for (final step in rowsOf(said['steps'])) {...step, 'is_must': step['is_must'] != false},
    ],
  };

  /// What one part of a new procedure asks.
  List<FormAsk> of(ProcedurePart part, Json offered) {
    List<FormAsk> only(List<FormAsk> asks) => [
      for (final ask in asks)
        if (part.asks.contains(ask.name)) ask,
    ];

    return switch (part) {
      ProcedurePart.whatItIs => [
        FormAsk.choice('kind', _t('kind'), [
          for (final kind in _kinds) (kind, _t('procedureKinds.$kind'), _t('kindMeans.$kind')),
        ], required: true),
        ...only(_says(const {})),
      ],
      ProcedurePart.howItsDone => _inOrder(_says(offered), part.asks),
      ProcedurePart.whoReads => _about(offered),
    };
  }

  Future<int> begin(Json said) async {
    final its = await keep.beginProcedure({'needs': <Object>[], ..._whole(saidIn(said))});

    return idOf(its['id']);
  }

  /// Its [draft], or another version that begins with what [from] says.
  PageAct write(Json procedure, Json? from, {Json? draft, String? label}) {
    final its = draft ?? from;
    final paper = mapOf(its?['paper']);
    final held = <String, dynamic>{
      for (final key in ['title', 'summary', 'text'])
        if (its?[key] != null) key: its![key],
      if (paper['title'] != null) 'legal_document_id': '${paper['id']}',
      'steps': rowsOf(its?['steps']),
      if (draft != null) 'because': draft['because'],
    };

    return askAct(
      label ?? _t(draft == null ? 'newVersion' : 'changeDraft'),
      title: _t(draft == null ? 'newVersion' : 'changeDraft'),
      record: isolated('${procedure['title']}'),
      body: _t('writeSays'),
      action: _t('keepDraft'),
      mayWait: const {'summary', 'legal_document_id'},
      folds: [
        if (held['title'] != null)
          (
            name: listed(strings, [_t('title'), amidLine(_t('summary'))]),
            asks: const {'title', 'summary'},
          ),
      ],
      held: held,
      asks: () async {
        final offered = await keep.procedureChoices();

        return (_) => _inVersion(_says(offered));
      },
      send: (answers) =>
          keep.writeProcedure(procedure, _whole(saidIn(answers, held: held)), draft: draft),
      done: _t('draftKept'),
    );
  }

  PageAct change(Json procedure) {
    // What was asked for last is what is changed.
    final needs = rowsOf(procedure['needs_then'] ?? procedure['needs']);
    final held = <String, dynamic>{
      if (procedure['owner_id'] != null) 'owner_id': '${procedure['owner_id']}',
      for (final key in ['area', 'process'])
        if (procedure[key] != null) key: procedure[key],
      if (procedure['keeps_months'] != null) 'keeps_months': '${procedure['keeps_months']}',
      'needs': <Choice>[
        for (final one in needs) ('${one['value']}', namedIn(strings, one['title']), null),
      ],
    };
    final kept = <String>[];

    return askAct(
      _t('changeAbout'),
      title: _t('aboutTitle'),
      record: isolated('${procedure['title']}'),
      body: _t('aboutMeans'),
      mayWait: const {'process', 'keeps_months'},
      action: _t('keep'),
      held: held,
      asks: () async {
        final offered = await keep.procedureChoices();
        // A right the reader does not hold is not offered, and stays.
        final open = {for (final one in _rights(offered)) one.$1};
        kept
          ..clear()
          ..addAll([
            for (final one in needs)
              if (!open.contains('${one['value']}')) '${one['value']}',
          ]);

        return (_) => _about(offered);
      },
      send: (answers) {
        final said = saidIn(answers, held: held);

        return keep.about(procedure, {
          ...said,
          'needs': {...kept, ...?(said['needs'] as List?)}.toList(),
        });
      },
      done: _t('kept'),
    );
  }

  PageAct end(Json procedure) => askAct(
    _t('endDo'),
    title: _t('endProcedureTitle'),
    record: isolated('${procedure['title']}'),
    body: _t('endProcedureMeans'),
    danger: true,
    held: {'last_day': procedure['today']},
    asks: () async =>
        (_) => [FormAsk.day('last_day', _t('lastDay'), required: true)],
    send: (answers) => keep.endProcedure(procedure, saidIn(answers)),
    done: _t('kept'),
  );
}
