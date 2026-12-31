/// What somebody does to one version of a place's law: beginning it, putting it right, saying how far
/// it has come, and each step of its way until it is published.
///
/// Nothing here approves anything. Publishing sends the number of an approval that was given on the
/// page of approvals, and the server holds the two against each other.
library;

import 'dart:convert';

import 'package:flutter/widgets.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import 'act_sheet.dart';
import 'choosing.dart' show AskSheet;
import 'law_pieces.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart' show SourceRights, choicesOf;
import 'write_rule_screen.dart';

/// A version of a pack: its name, the days it covers and what it is about.
List<FormAsk> _versionAsks(Strings strings) => [
  FormAsk.words(
    'version_label',
    strings('legal.law.versionName'),
    hint: strings('legal.law.versionNameHint'),
    required: true,
  ),
  FormAsk.day('effective_from', strings('legal.source.from'), required: true),
  FormAsk.day('effective_to', strings('legal.source.until'), hint: strings('legal.law.untilHint')),
  FormAsk.day('published_on', strings('legal.source.publishedOn')),
  FormAsk.words(
    'summary',
    strings('legal.frame.fieldInEnglish', {'field': strings('legal.law.summary')}),
    lines: 3,
  ),
  FormAsk.words(
    'summary_ar',
    strings('legal.frame.fieldInArabic', {'field': strings('legal.law.summary')}),
    lines: 3,
  ),
];

/// What a version stands without: the day it was published and what it is about.
const _mayWait = {'published_on', 'summary', 'summary_ar'};

/// A new version of [subject]: empty, or with the rules of version [from] and their cases. Answers with
/// its number.
RecordAct newVersion(Strings strings, Desk desk, Json subject, {Json? from}) => RecordAct.asking(
  strings('legal.law.newVersion'),
  () => AskSheet(
    title: from == null
        ? strings('legal.law.newVersion')
        : strings('legal.law.newFrom', {'name': named(from['version_label'])}),
    body: from == null ? null : strings('legal.law.newFromBody'),
    action: strings('legal.law.newVersion'),
    held: {'summary': ?from?['summary'], 'summary_ar': ?from?['summary_ar']},
    about: titleIn(strings, subject),
    mayWait: _mayWait,
    asks: (_) => _versionAsks(strings),
    send: (body) => desk.rules.addVersion(
      idOf(subject['id']),
      body,
      from: from == null ? null : idOf(from['id']),
    ),
  ),
  // Where nothing is written yet, beginning is what the page waits for.
  primary: from == null,
);

/// Says how far a version has come where no step of its way does. One whose law could not be had, or
/// cannot be held here, says what was looked for.
RecordAct markAct(
  Strings strings,
  Json version,
  Object? marks,
  Future<void> Function(Json body) send,
) => RecordAct.asking(
  strings('legal.law.mark'),
  () => AskSheet(
    title: strings('legal.law.mark'),
    body: strings('legal.law.markBody'),
    action: strings('app.save'),
    asks: (answers) => [
      FormAsk.choice('status', strings('legal.place.standing'), [
        for (final mark in choicesOf(strings, marks))
          if (mark.$1 != version['status']) mark,
      ], required: true),
      if (const {'unavailable', 'unsupported'}.contains(answers['status']))
        FormAsk.words('note', strings('legal.law.markNote'), required: true, lines: 3),
    ],
    send: (body) => send(body).then((_) => true),
  ),
  quiet: true,
);

/// The acts of the version in [detail], of [subject].
class VersionActs {
  VersionActs(this.context, this.desk, this.subject, this.detail) : strings = Strings.of(context);

  final BuildContext context;
  final Desk desk;
  final Json subject;
  final Json detail;
  final Strings strings;

  Json get _version => mapOf(detail['version']);
  int get _pack => idOf(subject['id']);
  int get _id => idOf(_version['id']);
  String get _name => named(_version['version_label']);

  bool get mayWrite => desk.keepsSources && _version['may_still_change'] == true;

  Future<Object?> _step(String step, [Json body = const {}]) =>
      desk.rules.act(_pack, _id, step, body).then((_) => true);

  RecordAct _correct(String label, {bool primary = false}) => RecordAct.asking(
    label,
    () => AskSheet(
      title: strings('legal.source.correctOf', {'name': _name}),
      action: strings('app.save'),
      held: _version,
      about: titleIn(strings, subject),
      mayWait: _mayWait,
      asks: (_) => _versionAsks(strings),
      send: (body) => desk.rules.correctVersion(_pack, _id, body).then((_) => true),
    ),
    primary: primary,
    quiet: !primary,
  );

  /// Its page is opened once it is written, for that is where its text is named.
  Future<void> writeRule() async {
    final made = await openPage<int>(context, WriteRuleScreen(desk: desk, pack: _pack, into: _id));
    if (made != null && context.mounted) await openRule(context, desk, made);
  }

  RecordAct tryOut({bool again = false, bool isNext = true}) => RecordAct(
    strings(again ? 'legal.law.tryAgain' : 'legal.law.tryOut'),
    () => _step('dry-run'),
    primary: isNext,
  );

  /// What each step of its way takes.
  Map<String, RecordAct> get steps => {
    'filled': RecordAct(strings('legal.law.writeRule'), () async {
      await writeRule();

      return true;
    }, primary: true),
    'dated': _correct(strings('legal.law.setDays'), primary: true),
    'tried_out': tryOut(),
    'reviewed': RecordAct(
      strings('legal.law.markChecked'),
      () => _step('status', {'status': 'reviewed'}),
      primary: true,
    ),
    'asked': RecordAct(
      strings('legal.shared.askApproval'),
      () => _step('publication'),
      primary: true,
    ),
    if (mapOf(mapOf(detail['path'])['approval'])['id'] case final approval?)
      'put_out': RecordAct(
        strings('legal.law.publish'),
        () => _step('publish', {'approval_id': approval}),
        primary: true,
      ),
  };

  /// What else can be done about it. [inForce] is the one that applies now.
  List<RecordAct?> others({required bool inForce}) => [
    if (mayWrite) ...[
      _correct(strings('legal.source.correct')),
      markAct(
        strings,
        _version,
        detail['marks'],
        (body) => desk.rules.act(_pack, _id, 'status', body),
      ),
    ],
    if ((desk.auth.user?.can('reports.export') ?? false))
      RecordAct(strings('legal.law.saveFile'), _save, quiet: true),
    if (desk.decidesOnTexts && inForce)
      RecordAct.asking(
        strings('legal.law.withdraw'),
        () => AskSheet(
          title: strings('legal.law.withdrawOf', {'name': _name}),
          about: titleIn(strings, subject),
          body: strings('legal.law.withdrawBody'),
          action: strings('legal.law.withdraw'),
          danger: true,
          asks: (_) => [
            FormAsk.words('reason', strings('legal.change.why'), required: true, lines: 3),
          ],
          send: (body) => _step('withdraw', body),
        ),
        quiet: true,
      ),
  ];

  /// The file as it was hashed, so that what is saved can be read in elsewhere.
  Future<Object?> _save() async {
    final file = await desk.rules.file(_pack, _id);
    if (!context.mounted) return null;

    final name = '${subject['code']}-${_version['version_label']}.json';
    await shareKept(
      context,
      () => desk.auth.downloads.keep(const JsonEncoder.withIndent('  ').convert(file), name),
      name,
    );

    return null;
  }
}
