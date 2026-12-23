/// One entry of a register: what is wrong with it first, then what it says, what it rests on, and
/// what may be done with it.
///
/// The server says what may be done. A decision is made by somebody else on the approvals page, and
/// the document an entry rests on is kept by version.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show placeOf;
import '../../../models/work.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_evidence.dart';
import 'compliance_lists.dart';
import 'compliance_notices.dart';
import 'compliance_paper.dart';
import 'compliance_pieces.dart';
import 'compliance_register.dart';
import 'compliance_workflows.dart' show RunsAbout, beginSteps;
import 'contract_pieces.dart' show ItsDraft;
import 'listed_mark.dart';
import 'paper_pieces.dart' show QuoteText;
import 'work_pieces.dart';

class ComplianceEntryScreen extends StatelessWidget {
  const ComplianceEntryScreen({super.key, required this.desk, required this.id, this.area});

  final ComplianceDesk desk;
  final int id;

  /// The name of the area it is in, where whoever opened the page knew it.
  final String? area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ComplianceRecordPage(
      title: area ?? strings('legal.modules.${desk.workspace.name}'),
      titled: (answer) => said(strings, answer['data'], 'module_label'),
      load: () => desk.repository.record(id),
      notHere: strings('legal.compliance.entry.notHere'),
      regions: (context, answer) {
        final record = mapOf(answer['data']);
        final meta = mapOf(answer['meta']);
        final kind = mapOf(record['definition']);
        final deadlines = rowsOf(record['deadlines']);
        final requirements = rowsOf(record['requirements']);

        return [
          PageHead(
            title: entryName(strings, kind, record),
            lines: [said(strings, record, 'kind_label'), desk.entityName(strings)],
          ),
          _Stands(desk, record, kind),
          if (rowsOf(record['work']) case final work when work.isNotEmpty)
            WorkOn(work, auth: desk.auth),
          if (rowsOf(record['runs']) case final runs when runs.isNotEmpty) RunsAbout(desk, runs),
          if (deadlines.isNotEmpty) _Clocks(deadlines, settled: record['standing'] == 'ended'),
          if (mapOrNull(record['decided']) case final decided?) _Decision(desk, decided),
          if (mapOrNull(meta['notices']) case final words?) NoticesCard(desk, record, words),
          _Says(desk, record, kind),
          if (record['from_its_paper'] != null)
            ReadInItsPaper(
              desk,
              record,
              replace: (context, taken) => _newVersion(context, desk, record, taken),
            ),
          // No engagement opens the drafts of a business to an adviser.
          if (record['kind'] == 'contract' && !desk.auth.fromOutside) ItsDraft(desk.center, record),
          for (final child in rowsOf(record['registers_under'])) _Under(desk, record, child),
          if (requirements.isNotEmpty)
            RequirementsCard(desk, requirements, words: mapOf(meta['words']), open: true),
          EvidenceCard(
            desk,
            rowsOf(record['evidence']),
            subject: 'compliance-records/$id',
            own: mapOrNull(record['document']),
            adding: strings('legal.compliance.evidence.onFile'),
          ),
        ];
      },
    );
  }
}

/// Records the next version, begun with what this one says and with [taken] over it, and opens it.
Future<void> _newVersion(
  BuildContext context,
  ComplianceDesk desk,
  Json record, [
  Json taken = const {},
]) async {
  final strings = Strings.of(context);
  final made = await desk.ask(
    context,
    title: strings('legal.compliance.entry.newVersion'),
    note: strings('legal.compliance.entry.newVersionNote'),
    questions: entryQuestions(strings, mapOf(record['definition'])),
    held: [...entryHeld(record), ...starting(taken)],
    save: (sent) => desk.repository.addVersion(idOf(record['id']), entryPayload(sent)),
  );
  if (made == null || !context.mounted) return;

  await openEntry(
    context,
    desk,
    mapOf(made['data'])['id'],
    area: said(strings, record, 'module_label'),
  );
}

/// The words of the document an entry was read from and where they stand, or that they are kept from
/// this reader. Null where nobody recorded any.
Widget? _passage(Strings strings, Json record) => switch (record) {
  {'citation': final String words} => QuoteText(words, place: placeOf(strings, record)),
  _ => switch (placeOf(strings, record)) {
    final place? => ProseText(place),
    null => null,
  },
};

/// Where the entry stands, what is wrong with it, and what may be done.
class _Stands extends StatelessWidget {
  const _Stands(this.desk, this.record, this.kind);

  final ComplianceDesk desk;
  final Json record;
  final Json kind;

  int get _id => idOf(record['id']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Wrap(
            spacing: 10,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StateChip(said(strings, record, 'standing_label'), signalOf(record['standing'])),
              Text(said(strings, record, 'status_label'), style: text.bodyMedium),
              if (kind['versioned'] == true)
                ProseText(
                  strings('legal.compliance.evidence.version', {
                    'n': formatsOf(context).count(countOf(record['version'])),
                  }),
                  style: text.bodyMedium,
                ),
            ],
          ),
          if (referenceOf(strings, kind, record) case final reference?)
            ProseText(reference, style: text.bodyMedium),
          if (EntryDates.any(record)) EntryDates(record, kind),
          for (final sentence in wrongWith(strings, kind, record))
            ProseText(
              sentence,
              style: text.bodyMedium?.copyWith(color: PremierColors.of(context).warning),
            ),
          for (final mark in rowsOf(record['listed']))
            ListedMark(
              mark,
              name: '${mark['name']}',
              entity: desk.entityId,
              auth: desk.auth,
              filters: desk.filters,
            ),
          for (final (key, other) in const [
            ('newerVersion', 'superseded_by_id'),
            ('olderVersion', 'supersedes_id'),
          ])
            if (record[other] case final version?)
              LinkLine(
                strings('legal.compliance.entry.$key'),
                () =>
                    openEntry(context, desk, version, area: said(strings, record, 'module_label')),
              ),
          if (desk.mayWrite) _acts(strings),
        ],
      ),
    );
  }

  Widget _acts(Strings strings) {
    final may = mapOf(record['may']);
    final waits = switch (may) {
      {'confirm': true} => PageAct(strings('legal.compliance.entry.confirm'), (_) async {
        await desk.repository.confirmRecord(_id);

        return null;
      }),
      {'ask_for_decision': true} => PageAct.asking(
        strings('legal.compliance.decision.ask'),
        (context) => desk.ask(
          context,
          title: strings('legal.compliance.decision.ask'),
          note: strings('legal.compliance.decision.bySomebodyElse'),
          action: strings('legal.compliance.decision.ask'),
          questions: decisionQuestions(strings),
          save: (sent) => desk.repository.askForDecision(_id, sent),
        ),
      ),
      _ => null,
    };

    return ActBar(
      desk,
      first: waits,
      others: [
        if (may['revise'] == true)
          PageAct.asking(
            strings('legal.compliance.revise'),
            (context) => desk.ask(
              context,
              title: said(strings, kind),
              questions: entryQuestions(strings, kind),
              held: entryHeld(record),
              save: (sent) => desk.repository.reviseRecord(_id, entryPayload(sent)),
            ),
          ),
        if (may['supersede'] == true)
          PageAct.asking(
            strings('legal.compliance.entry.newVersion'),
            (context) => _newVersion(context, desk, record),
          ),
        // One review at a time. The one that is open is given to somebody else beneath.
        if (!rowsOf(record['work']).any(isOpenReview))
          reviewAct(desk, strings, 'compliance-records/$_id', area: record['module']),
        if (record['standing'] != 'ended') beginSteps(desk, strings, {'compliance_record_id': _id}),
        for (final status in listOf(may['move_to']))
          PageAct(
            strings('legal.compliance.entry.markAs', {
              'status': wordFor(strings, kind['statuses'], status),
            }),
            (_) async {
              await desk.repository.moveRecord(_id, '$status');

              return null;
            },
          ),
      ],
    );
  }
}

/// The clocks an entry started, one for each country it reaches.
///
/// A date is only ever the one an approved rule gives. A country without such a rule is listed with
/// that as its answer, because no date is not the same as nothing to do.
class _Clocks extends StatelessWidget {
  const _Clocks(this.deadlines, {required this.settled});

  final List<Json> deadlines;
  final bool settled;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings('legal.compliance.deadline.title'),
      rows: [
        for (final one in deadlines)
          RowTile(
            title: one['jurisdiction'] == null
                ? strings('legal.compliance.notRecorded')
                : said(strings, one['jurisdiction'], 'name'),
            children: [
              if (one['due_on'] case final String on) DateDue(on, settled: settled),
              for (final words in [
                if (one['due_on'] == null)
                  switch (said(strings, one, 'because')) {
                    '' => strings('legal.compliance.deadline.none'),
                    final why => why,
                  }
                else ...[
                  strings('legal.compliance.deadline.from', {
                    'moment': isolated(formatsOf(context).dateTime('${one['counted_from']}')),
                  }),
                  if (said(strings, one['rule'], 'title') case final rule when rule.isNotEmpty)
                    isolated(rule),
                ],
              ])
                ProseText(words, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// Who was asked to decide about the entry, and what they decided.
class _Decision extends StatelessWidget {
  const _Decision(this.desk, this.decided);

  final ComplianceDesk desk;
  final Json decided;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    String step(String key, Object? name, Object? moment) =>
        strings('legal.compliance.decision.$key', {
          'name': name == null ? strings('legal.compliance.nobody') : isolated('$name'),
          'moment': isolated(formatsOf(context).dateTime('$moment')),
        });

    return SectionCard(
      title: strings('legal.compliance.decision.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 7,
        children: [
          StateChip(said(strings, decided), signalOf(decided['state'])),
          for (final (key, name, moment) in const [
            ('requested', 'requested_by', 'requested_at'),
            ('decided', 'decided_by', 'decided_at'),
          ])
            if (decided[moment] != null)
              ProseText(step(key, decided[name], decided[moment]), style: text.bodySmall),
          if (decided['reason'] case final String why)
            ProseText(isolated(why), style: text.bodyMedium),
          if (decided['changed_since'] == true)
            ProseText(
              strings('legal.compliance.decision.changedSince'),
              style: text.bodyMedium?.copyWith(color: PremierColors.of(context).warning),
            ),
          if (decided['state'] == 'pending') WhereDecided(desk),
        ],
      ),
    );
  }
}

/// Everything the entry says, field by field as its register declares them, and what is known
/// about it besides.
class _Says extends StatelessWidget {
  const _Says(this.desk, this.record, this.kind);

  final ComplianceDesk desk;
  final Json record;
  final Json kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final lines = {for (final line in rowsOf(record['fields'])) line['key']: line};
    String byOn(Object? name, Object? moment) => strings('legal.compliance.entry.byOn', {
      'name': name == null ? strings('legal.compliance.nobody') : isolated('$name'),
      'moment': isolated(formats.dateTime('$moment')),
    });

    return SectionCard(
      title: strings('legal.compliance.entry.says'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final field in rowsOf(kind['fields'])) _field(context, field, lines[field['key']]),
          for (final (label, words) in [
            ('form.country', said(strings, record['jurisdiction'], 'name')),
            ('registration.authority', said(strings, record['authority'], 'name')),
            (
              'form.owner',
              mapOf(record['owner'])['name'] == null
                  ? strings('legal.compliance.nobody')
                  : isolated('${mapOf(record['owner'])['name']}'),
            ),
            (
              'form.citation',
              record['citation_withheld'] == true ? strings('legal.compliance.withheld') : '',
            ),
            (
              'entry.confirmedBy',
              record['confirmed_at'] == null
                  ? ''
                  : byOn(record['confirmed_by'], record['confirmed_at']),
            ),
            (
              'form.retainUntil',
              record['retain_until'] == null ? '' : formats.date('${record['retain_until']}'),
            ),
            (
              'entry.erasedOn',
              record['personal_data_erased_at'] == null
                  ? ''
                  : formats.date('${record['personal_data_erased_at']}'),
            ),
            ('entry.recordedBy', byOn(record['recorded_by'], record['recorded_at'])),
          ])
            if (words.isNotEmpty) FactRow(strings('legal.compliance.$label'), value: words),
          if (_passage(strings, record) case final passage?) ...[
            const SizedBox(height: 8),
            if (record['citation_withheld'] != true)
              Text(
                strings('legal.compliance.form.citation'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            passage,
          ],
        ],
      ),
    );
  }

  /// What was recorded in one field. A value kept from this reader says so, one that was erased
  /// says that, and one nobody recorded is told apart from both.
  Widget _field(BuildContext context, Json field, Json? line) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final label = said(strings, field);
    final value = line?['value'];
    final type = field['type'];
    FactRow quiet(String key) =>
        FactRow(label, value: strings('legal.compliance.$key'), quiet: true);

    if (line?['withheld'] == true) return quiet('withheld');
    if (value == null || value == '' || (value is List && value.isEmpty)) {
      return quiet(line?['erased'] == true ? 'erased' : 'notRecorded');
    }

    return switch (type) {
      'amount' => FactRow(
        label,
        child: MoneyText(
          mapOf(value)['amount'],
          currency: mapOf(value)['currency'] as String?,
          style: text.titleMedium?.copyWith(fontSize: 15),
        ),
      ),
      'url' => FactRow(
        label,
        child: SelectableText(
          '$value',
          textDirection: TextDirection.ltr,
          style: text.bodyMedium?.copyWith(color: PremierColors.of(context).brand),
        ),
      ),
      'records' => FactRow(
        label,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in rowsOf(value))
              LinkLine(
                isolated(said(strings, one)),
                () => openEntry(context, desk, one['id']),
                below: one['standing'] == 'current'
                    ? null
                    : Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: StateChip(
                          said(strings, one, 'standing_label'),
                          signalOf(one['standing']),
                        ),
                      ),
              ),
          ],
        ),
      ),
      _ => FactRow(
        label,
        value: formatsOf(context)
            .list([for (final word in valueWords(strings, field, value)) isolated(word)]),
      ),
    };
  }
}

/// The entries kept under this one, a duty of a contract or an app of an account, and a way to add
/// another.
class _Under extends StatelessWidget {
  const _Under(this.desk, this.record, this.child);

  final ComplianceDesk desk;
  final Json record;

  /// The register they are kept in.
  final Json child;

  /// What the document says of a duty, once: where the entry repeats its passage word for word, the
  /// passage says it.
  static String? _wording(Json one) =>
      rowsOf(one['fields'])
          .where((line) => line['key'] == 'wording' && line['withheld'] != true)
          .map((line) => '${line['value'] ?? ''}')
          .where((words) => words.isNotEmpty && words != one['citation'])
          .map(isolated)
          .firstOrNull;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: said(strings, child, 'plural'),
      action: desk.mayWrite
          ? (
              strings('legal.compliance.addTo'),
              () => addEntry(context, desk, child, parent: idOf(record['id'])),
            )
          : null,
      empty: strings('legal.compliance.noEntries'),
      rows: [
        for (final one in rowsOf(record['under_it']))
          if (one['kind'] == child['key'])
            RowTile(
              title: entryName(strings, child, one),
              quiet: one['standing'] == 'ended',
              chips: [StateChip(said(strings, one, 'standing_label'), signalOf(one['standing']))],
              lines: [_wording(one), ...wrongWith(strings, child, one)],
              children: [?_passage(strings, one), if (EntryDates.any(one)) EntryDates(one, child)],
              onTap: () =>
                  openEntry(context, desk, one['id'], area: said(strings, record, 'module_label')),
            ),
      ],
    );
  }
}
