/// One paper: how long it has left, what it says and in which words, and what became of its file.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/ask_about.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../ask_sheet.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'case_screen.dart';
import 'compliance_paper.dart' show recordContract;
import 'document_acts.dart';
import 'document_file.dart';
import 'document_part.dart';
import 'document_readings.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

class DocumentScreen extends StatelessWidget {
  const DocumentScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<PaperWords>(
      title: strings('legal.document.title'),
      load: () => desk.papers.document(id),
      words: () => PaperWords.of(desk),
      open: (id) => DocumentScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.document.notFoundTitle'),
        body: strings('legal.document.notFoundBody'),
      ),
      regions: (context, paper, words) => _Paper(context, desk, paper, words).parts,
    );
  }
}

/// The parts of the page, in the order somebody reads them: what stands in the way first, what the
/// paper says next, and what is seldom looked for folded away at the end.
class _Paper extends PaperPart {
  _Paper(super.context, super.desk, super.paper, super.words);

  List<Widget> get parts {
    final values = rowsOf(paper['values']);
    final clauses = rowsOf(paper['clauses']);
    final readings = PaperReadings(this);
    final onFile = PaperFile(this);
    final rests = mapOf(paper['relied_on_for']);
    final (uses, withheld) = (rowsOf(rests['entries']), (rests['withheld'] as num?)?.toInt() ?? 0);

    return [
      Following(
        going: file?['state'] == 'waiting',
        pause: Following.whileAFileWaits,
        again: (context) => RecordPage.of(context).again(),
        child: _head(),
      ),
      // One that is privileged is given to no assistant, and a draft is no contract yet.
      if (paper['classification'] == 'contract' && paper['privilege'] == null && draft == null)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: AskAboutButton(
            auth: desk.auth,
            filters: desk.filters,
            subject: AskSubject(
              kind: AskSubject.agreement,
              id: '$id',
              label: titleOf(strings, paper) ?? w('nameWithheld'),
            ),
          ),
        ),
      ActRow([
        if (paper['may_download'] == true && desk.mayTakeCopies)
          RecordAct(
            w('download'),
            () => shareFile(
              context,
              desk,
              desk.fileOf(id),
              '${paper['original_name'] ?? 'document-$id'}',
            ),
          ),
        if (desk.mayFile && active)
          RecordAct.asking(
            w('upload.newer'),
            () => addPaperSheet(strings, desk, words, replaces: paper),
          ),
      ]),
      ..._notes(),
      if (words.mayEnd(paper)) _standing(),
      if (values.isNotEmpty) readings.values(values),
      if (clauses.isNotEmpty) readings.clauses(clauses),
      _details(),
      _links(),
      if (uses.isNotEmpty || withheld > 0 || _unrecorded(uses)) _restsOn(uses, withheld),
      FoldedParts([
        if (listOf(paper['version_chain']).length > 1) onFile.versions(),
        if (onFile.mayBeRedacted || listOf(paper['redacted_copies']).isNotEmpty)
          onFile.redactedCopies(),
        onFile.keeping(),
        onFile.about(),
        if (listOf(paper['access_history']).isNotEmpty) onFile.history(),
      ]),
    ];
  }

  Widget _head() {
    final title = titleOf(strings, paper);
    final kind = words.kind(strings, paper['classification']);

    return RecordHead(
      title: title ?? w('nameWithheld'),
      quiet: title == null,
      lines: [
        paper['masked'] == true ? w('namesWithheldWhy') : kind,
        named(desk.entityName(strings)),
      ],
    );
  }

  /// What changes how everything beneath is read.
  List<Widget> _notes() {
    final newest = rowsOf(paper['version_chain']).lastOrNull;
    final state = file?['state'];
    // Words out of a picture, and pages nobody read: what follows can be wrong or is not all there.
    final recognised = file?['recognition'] != null;
    final unread = [for (final said in listOf(file?['unread'])) '$said'];

    return [
      if (draft != null)
        NoteBox(
          tone: Urgency.info,
          title: strings('legal.contractText.onItsPaper'),
          action: switch (legalLink(
            context,
            '/legal/documents/contracts/${draft!['id']}?entity=${paper['legal_entity_id']}',
            auth: desk.auth,
            filters: desk.filters,
          )) {
            final open? => LinkText(strings('legal.contractText.openDraft'), onTap: open),
            null => null,
          },
        ),
      if (paper['state'] == 'superseded' && newest != null)
        NoteBox(
          tone: Urgency.info,
          title: w('supersededNote'),
          action: LinkText(
            w('openVersion', {'n': newest['version']}),
            onTap: () =>
                openPage<void>(context, DocumentScreen(desk: desk, id: idOf(newest['id']))),
          ),
        ),
      if (paper['state'] == 'retired')
        NoteBox(
          tone: Urgency.info,
          title: w('retiredNote'),
          lines: [
            if (mapOrNull(paper['retirement']) case final told?)
              whoDecided(told['reason_withheld'] == true ? 'retiredByOnly' : 'retiredBy', told),
          ],
        ),
      // Only ever answered to somebody who may read it.
      if (mapOrNull(paper['privilege']) case final told?)
        NoteBox(
          tone: Urgency.info,
          title: w('privileged.title'),
          lines: [
            w('privileged.by', {
              'who': named(told['by']),
              'date': dayOf(told['at']),
              'reason': named(told['reason']),
            }),
          ],
          action: told['legal_case_id'] == null || !desk.opens('cases')
              ? null
              : LinkText(
                  w('privileged.openCase'),
                  onTap: () => openPage<void>(
                    context,
                    CaseScreen(desk: desk, id: idOf(told['legal_case_id'])),
                  ),
                ),
        ),
      if (mapOrNull(paper['redacted_from']) case final source?) _redacted(source),
      if (paper['scan_state'] == 'waiting')
        NoteBox(
          tone: fileTone('waiting'),
          title: w('file.unscanned'),
          lines: [?mapOf(file?['scan'])['sentence'] as String?],
        )
      else if (file != null && file!['readable'] != true)
        NoteBox(
          tone: fileTone('$state'),
          title: w('file.$state'),
          lines: [if (file!['sentence'] != null) '${file!['sentence']}'],
        ),
      if (recognised || unread.isNotEmpty)
        NoteBox(
          tone: Urgency.warning,
          title: w(recognised ? 'file.recognised' : 'file.inPart'),
          lines: [if (recognised) '${file!['sentence']}', ...unread],
        ),
      for (final warning in listOf(file?['warnings']))
        NoteBox(tone: Urgency.warning, title: w('file.instructions'), lines: ['$warning']),
    ];
  }

  /// Words of the paper this one was made from are not in it, and nothing else here would say so.
  Widget _redacted(Json source) {
    String r(String key, [Json? args]) => strings('legal.redaction.$key', args);
    final from = mapOrNull(source['document']);
    // Each is a name on its own, and stands inside a sentence here.
    final kinds = formatsOf(context).list([
      for (final kind in rowsOf(source['kinds']))
        if (nameOf(strings, kind) case final name? when name.isNotEmpty)
          name[0].toLowerCase() + name.substring(1),
    ]);

    return NoteBox(
      tone: Urgency.info,
      title: r('title'),
      lines: [
        '${strings.plural('legal.redaction.places', (source['places'] as num?)?.toInt() ?? 0)}: $kinds',
        if (source['reason'] case final why?) r('because', {'why': named(why)}),
        if (from == null) '${r('madeFrom')} ${r('outOfReach')}',
      ],
      action: from == null
          ? null
          : LinkText(
              '${r('madeFrom')} ${named(titleOf(strings, from) ?? w('nameWithheld'))}',
              onTap: () =>
                  openPage<void>(context, DocumentScreen(desk: desk, id: idOf(from['id']))),
            ),
    );
  }

  /// How long it has left, or what stands in the way of saying so.
  ///
  /// Days are counted to a day somebody vouched for. One read off the paper is shown as the day it
  /// reads, with the button that settles it, because a count beside it would already have been
  /// believed.
  Widget _standing() {
    final expiry = mapOf(paper['expiry']);
    final days = daysTo(expiry['days_remaining']);
    final on = expiry['expires_on'];
    final position = '${expiry['position']}';
    final renewal = mapOrNull(paper['renewal']);
    final tone = switch (position) {
      'lapsed' => PremierColors.of(context).negative,
      'lapsing' => PremierColors.of(context).warning,
      _ => null,
    };

    final (label, statement) = switch (days) {
      null => (w('field.ends'), on == null ? w('ends.none') : dayOf(on)),
      0 => (w('ends.left'), w('ends.today')),
      > 0 => (w('ends.left'), null),
      _ => (w('ends.past'), null),
    };

    return LeadFigure(
      label: label,
      metric: counted(days?.abs()),
      kind: MetricKind.count,
      statement: statement,
      answer: [
        if (days != null) ...[
          if (active && tone != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(w('view.$position', {'n': expiry['window_days']}), tone: tone),
            ),
          line('${dayOf(on)}. ${w('provenance.${expiry['provenance']}')}.'),
        ] else
          line(w(on == null ? 'ends.why.none' : 'ends.why.unconfirmed')),
        if (renewal != null) line(w('renewal.done', {'date': dayOf(renewal['due_on'])})),
        if (active)
          ActRow([
            if (expiry['proposed'] == true && desk.mayFile)
              RecordAct(
                w('confirmDate'),
                () => onPaper('expiry-verification', {'expires_on': on}),
                primary: true,
              )
            else if (days != null && renewal == null && desk.mayOblige)
              RecordAct.asking(
                w('renewal.record'),
                () => daySheet(
                  strings,
                  title: w('renewal.record'),
                  body: w('renewal.body'),
                  label: w('dueOn'),
                  send: (day) => onPaper('renewal-obligation', {'due_on': day}),
                ),
              ),
          ]),
      ],
    );
  }

  Widget _details() {
    final suggested = paper['classification_is_suggested'] == true;
    final reference = paper['reference'];
    final none = w('field.notRecorded');

    Fact day(String label, Object? value, {String? note}) =>
        Fact(label, value == null ? none : dayOf(value), quiet: value == null, note: note);
    Fact name(String label, Object? thing, String absent) {
      final said = nameOf(strings, thing);

      return Fact(label, said == null ? absent : isolated(said), quiet: said == null);
    }

    return Panel(
      title: w('details'),
      rows: [
        PanelRow(
          children: [
            Fact(w('kind'), words.kindOf(strings, paper)),
            Fact(w('field.reference'), switch (reference) {
              null => none,
              _ when paper['masked'] == true => w('file.withheld'),
              _ => isolated('$reference'),
            }, quiet: reference == null || paper['masked'] == true),
            day(w('field.issued'), paper['issued_on']),
            if (paper['expires_on'] != null)
              day(
                w('field.ends'),
                paper['expires_on'],
                note: w('provenance.${paper['expiry_provenance']}'),
              ),
            name(w('field.country'), paper['jurisdiction'], none),
            name(w('authority'), paper['authority'], w('noAuthority')),
          ],
        ),
      ],
      foot: !desk.mayFile
          ? null
          : ActRow([
              // Nobody is asked to confirm a guess about a file that is gone.
              if (suggested && !gone)
                RecordAct(
                  w('confirmKind'),
                  () => desk.papers.amendDocument(id, {'classification': paper['classification']}),
                ),
              // What a draft is called is changed in the draft, and its paper follows it.
              if (paper['masked'] != true && draft == null)
                RecordAct.asking(w('edit'), () => detailsSheet(strings, desk, words, paper)),
            ]),
    );
  }

  Widget _links() {
    final links = rowsOf(paper['links']);
    // Nothing for whoever does not look after the rooms, and a draft is shown to nobody outside.
    final rooms = draft != null
        ? null
        : legalLink(
            context,
            '/legal/data-room?entity=${desk.entityId}&document=$id',
            auth: desk.auth,
            filters: desk.filters,
          );

    return Panel(
      title: w('links.title'),
      rows: [
        if (links.isEmpty) PanelRow(children: [line(w('links.none'))]),
        for (final link in links)
          PanelRow(
            children: [
              Text(w('linkKind.${link['kind']}'), style: textTheme.labelLarge),
              _leadsTo(_named(link), link['page']),
              for (final more in [besides(context, link['detail']), link['note']].nonNulls)
                Text(isolated('$more'), style: textTheme.bodySmall),
              if (desk.mayFile)
                ActRow([
                  RecordAct(
                    w('links.remove'),
                    () => desk.papers.unlink(id, idOf(link['id'])),
                    quiet: true,
                  ),
                ]),
            ],
          ),
        if (rooms != null)
          PanelRow(children: [LinkText(strings('legal.room.withThis'), onTap: rooms)]),
      ],
      foot: desk.mayFile
          ? ActRow([
              RecordAct.asking(
                w('links.add'),
                () => LinkSheet(desk: desk, words: words, paper: paper),
              ),
            ])
          : null,
    );
  }

  /// A contract's days and duties are followed from its entry on the register of contracts, so one
  /// nobody has recorded there says so.
  bool _unrecorded(List<Json> uses) =>
      paper['classification'] == 'contract' &&
      active &&
      uses.every((use) => use['record_kind'] != 'contract');

  /// Replacing a paper leaves whatever was judged on it standing on the old text, so what rests on
  /// any of its versions is here. A part this account may not open is counted and not named.
  Widget _restsOn(List<Json> uses, int withheld) {
    return Panel(
      title: w('restsOn.title'),
      rows: [
        if (_unrecorded(uses))
          PanelRow(
            children: [
              line(w('contract.unrecorded')),
              if (desk.mayOblige)
                ActRow([RecordAct(w('contract.record'), () => recordContract(context, desk, id))]),
            ],
          ),
        for (final use in uses)
          PanelRow(
            children: [
              Text(
                together(strings, [
                  inLanguage(strings, use['sort'], use['sort_ar']),
                  inLanguage(strings, use['area'], use['area_ar']),
                ]),
                style: textTheme.labelLarge,
              ),
              _leadsTo(
                together(strings, [
                  named(inLanguage(strings, use['title'], use['title_ar'])),
                  named(use['period']),
                ]),
                use['page'],
              ),
              if (use['on'] case final String on)
                line(strings('legal.compliance.evidence.addedOn', {'date': dayOf(on)})),
              if (use['accepted'] == false) line(w('restsOn.waiting')),
              if (use['document_id'] != id && use['version'] != null)
                ProseText(
                  w('restsOn.otherVersion', {'n': use['version']}),
                  style: textTheme.bodyMedium?.copyWith(color: PremierColors.of(context).warning),
                ),
            ],
          ),
        if (withheld > 0)
          PanelRow(children: [line(strings.plural('legal.document.restsOn.withheld', withheld))]),
      ],
    );
  }

  Widget _leadsTo(String name, Object? page) =>
      switch (legalLink(context, page as String?, auth: desk.auth, filters: desk.filters)) {
        final open? => LinkText(name, onTap: open),
        null => Text(name, style: textTheme.bodyLarge),
      };

  String _named(Json record) => switch (titleOf(strings, record)) {
    final name? => isolated(name),
    null => w('links.withheld'),
  };
}
