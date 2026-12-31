/// How one paper stands: what it is called, how long it still holds, and what has to be known before it is read.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../models/ask_about.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import '../ask_sheet.dart';
import 'act_sheet.dart';
import 'case_screen.dart';
import 'compliance_pieces.dart' show LeadWord, RecordName;
import 'document_acts.dart';
import 'document_part.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

class PaperLead extends PaperPart {
  PaperLead(super.page) : super.of();

  Json get _expiry => mapOf(paper['expiry']);

  String? get _ends => _expiry['expires_on'] as String?;

  /// How many days are left, to a day somebody vouched for. One read off the paper is shown as the day it reads and not
  /// counted to, because a count beside it would already have been believed.
  int? get _days => daysTo(_expiry['days_remaining']);

  bool get _mayEnd => words.mayEnd(paper);

  Widget build(Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final title = titleOf(strings, paper);
        final marks = _marks;
        final own = _acts;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              title ?? w('nameWithheld'),
              about: [
                if (paper['masked'] != true && (_mayEnd || !active || paper['issued_on'] != null))
                  words.kind(strings, paper['classification']),
                named(desk.entityName(strings)),
              ],
            ),
            _answer(context),
            ?_time(context),
            if (marks.isNotEmpty) StateLine(marks),
            ..._leads(context),
            ActRow(own),
            if (_isAsked)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: AskAboutButton(
                  auth: desk.auth,
                  filters: desk.filters,
                  subject: AskSubject(
                    kind: AskSubject.agreement,
                    id: '$id',
                    label: title ?? w('nameWithheld'),
                  ),
                ),
              ),
            AboveGrip(
              grip,
              child: ProseText(
                _foot,
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
          ],
        );
      },
    ),
  );

  /// The last quiet words of the piece: whose word the day is, or why there is none.
  String get _foot => [
    if (_mayEnd)
      _ends == null ? w('ends.why.none') : '${w('provenance.${_expiry['provenance']}')}.'
    else
      w('versions.added', {'date': dayOf(_added)}),
    if (mapOrNull(paper['renewal']) case final renewal?)
      w('renewal.done', {'date': dayOf(renewal['due_on'])}),
  ].join(' ');

  /// The day this version came in.
  Object? get _added => [
    for (final one in rowsOf(paper['version_chain']))
      if (one['id'] == paper['id']) one['recorded_at'],
    paper['recorded_at'],
    paper['created_at'],
  ].nonNulls.firstOrNull;

  /// The figure of the page is how long it still holds. Of one that does not end it is the day it was issued.
  Widget _answer(BuildContext context) {
    final days = _days;
    final issued = paper['issued_on'];
    Widget over(String name, Widget answer) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(name, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
        answer,
      ],
    );

    // What is out of use, replaced or not signed yet says that before anything else.
    if (!active) {
      return Text(
        w('state.${paper['state']}'),
        style: FigureSize.high.style(context).copyWith(height: 1.35),
      );
    }
    if (_mayEnd) {
      return switch (days) {
        null || 0 => over(
          w('field.ends'),
          LeadWord(
            _ends == null
                ? w('ends.none')
                : days == 0
                ? w('ends.today')
                : dayOf(_ends),
          ),
        ),
        final count => over(
          w(count > 0 ? 'ends.left' : 'ends.past'),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            spacing: Space.four,
            children: [
              Digits(Decimal.tryParse('${count.abs()}'), style: FigureSize.hero.style(context)),
              if (const {'lapsed', 'lapsing'}.contains(_expiry['position']))
                Flexible(
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: Space.three),
                    child: NewsMark(
                      w('view.${_expiry['position']}', {'n': _expiry['window_days']}),
                      news: count < 0 ? News.critical : News.watch,
                    ),
                  ),
                ),
            ],
          ),
        ),
      };
    }

    return issued == null
        ? LeadWord(words.kind(strings, paper['classification']))
        : over(w('field.issued'), LeadWord(dayOf(issued)));
  }

  /// The time it holds for, from the day it was issued, or came in, to the day it ends. What runs on past that day is hatched.
  Widget? _time(BuildContext context) {
    final ends = DateTime.tryParse(_ends ?? '');
    final issued = DateTime.tryParse('${paper['issued_on']}');
    final from = issued ?? DateTime.tryParse('$_added');
    if (!active || !_mayEnd || ends == null || from == null) return null;
    final today = DateTime.now();
    final isOver = ends.isBefore(today);
    if (!ends.isAfter(from)) return null;

    return InHue(
      (hues) => isOver
          ? hues.coral
          : _days == null || _expiry['position'] == 'lapsing'
          ? hues.amber
          : hues.teal,
      child: LifeLine(
        from: from,
        to: isOver ? today : ends,
        starts: issued == null
            ? w('versions.added', {'date': dayOf(_added)})
            : dayOf(paper['issued_on']),
        ends: dayOf(_ends),
        on: isOver ? ends : today,
      ),
    );
  }

  bool get _isAsked =>
      paper['classification'] == 'contract' && paper['privilege'] == null && draft == null;

  List<RecordAct?> get _acts => [
    if (active && _days != null && _mayEnd && paper['renewal'] == null && desk.mayOblige)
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
  ];

  /// What changes how everything beneath is read, and leads somewhere: a line each, which opens it.
  List<Widget> _leads(BuildContext context) {
    final newest = rowsOf(paper['version_chain']).lastOrNull;

    return [
      if (draft != null)
        _Told(
          strings('legal.contractText.onItsPaper'),
          leads: strings('legal.contractText.openDraft'),
          onOpen: legalLink(
            context,
            '/legal/documents/contracts/${draft!['id']}?entity=${paper['legal_entity_id']}',
            auth: desk.auth,
            filters: desk.filters,
          ),
        ),
      if (paper['state'] == 'superseded' && newest != null)
        _Told(
          null,
          leads: w('openVersion', {'n': newest['version']}),
          onOpen: desk.intoPaper(context, newest['id']),
        ),
      if (mapOrNull(paper['privilege']) case final told?) _privileged(context, told),
      if (mapOrNull(paper['redacted_from']) case final source?) _redacted(context, source),
    ];
  }

  /// Only ever answered to somebody who may read it.
  Widget _privileged(BuildContext context, Json told) {
    final mayOpen =
        told['legal_case_id'] != null &&
        desk.auth.opensRecord('legal.case', idOf(told['legal_case_id']));

    return _Told(
      w('privileged.title'),
      about: w('privileged.by', {
        'who': named(told['by']),
        'date': dayOf(told['at']),
        'reason': named(told['reason']),
      }),
      leads: w('privileged.openCase'),
      onOpen: !mayOpen
          ? null
          : () => openPage<void>(context, CaseScreen(desk: desk, id: idOf(told['legal_case_id']))),
    );
  }

  /// Words of the paper this one was made from are not in it, and nothing else here would say so.
  Widget _redacted(BuildContext context, Json source) {
    String r(String key, [Json? args]) => strings('legal.redaction.$key', args);
    final from = mapOrNull(source['document']);
    // Each is a name on its own, and stands inside a sentence here.
    final kinds = formatsOf(context).list([
      for (final kind in rowsOf(source['kinds']))
        if (nameOf(strings, kind) case final name? when name.isNotEmpty) amidLine(name),
    ]);

    return _Told(
      r('title'),
      about: [
        '${strings.plural('legal.redaction.places', (source['places'] as num?)?.toInt() ?? 0)}: $kinds',
        if (source['reason'] case final why?) r('because', {'why': named(why)}),
        if (from == null) '${r('madeFrom')} ${r('outOfReach')}',
      ].join('\n'),
      leads: from == null
          ? null
          : '${r('madeFrom')} ${named(titleOf(strings, from) ?? w('nameWithheld'))}',
      onOpen: from == null ? null : desk.intoPaper(context, from['id']),
    );
  }

  /// What is to be known of the paper and of its file before a word of it is believed.
  List<Caution> get _marks {
    final state = file?['state'];
    // Words out of a picture, and pages nobody read: what follows can be wrong or is not all there.
    final recognised = file?['recognition'] != null;
    final unread = [for (final said in listOf(file?['unread'])) '$said'];

    return [
      if (paper['masked'] == true) Caution(title: w('namesWithheldWhy'), news: News.calm),
      if (paper['state'] == 'retired')
        Caution(
          title: w('retiredNote'),
          body: switch (mapOrNull(paper['retirement'])) {
            final told? => whoDecided(
              told['reason_withheld'] == true ? 'retiredByOnly' : 'retiredBy',
              told,
            ),
            null => '',
          },
          isGrave: true,
        ),
      if (paper['scan_state'] == 'waiting')
        Caution(
          title: w('file.unscanned'),
          body: '${mapOf(file?['scan'])['sentence'] ?? ''}',
          isGrave: true,
        )
      else if (file != null && file!['readable'] != true)
        Caution(
          title: w('file.$state'),
          body: '${file!['sentence'] ?? ''}',
          news: switch (fileTone('$state')) {
            Urgency.danger => News.critical,
            Urgency.warning => News.watch,
            _ => News.calm,
          },
          isGrave: fileTone('$state') == Urgency.danger,
        ),
      if (recognised || unread.isNotEmpty)
        Caution(
          title: w(recognised ? 'file.recognised' : 'file.inPart'),
          body: recognised ? '${file!['sentence']}' : '',
          points: unread,
        ),
      for (final warning in listOf(file?['warnings']))
        Caution(title: w('file.instructions'), body: '$warning', isGrave: true),
    ];
  }
}

/// Something to be known of the paper that leads to another record.
class _Told extends StatelessWidget {
  const _Told(this.what, {this.about, this.leads, this.onOpen});

  final String? what;
  final String? about;
  final String? leads;

  /// Null for whoever may not go there. The words then stand for themselves.
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (what case final words?) ProseText(words, style: context.type.titleSmall),
      if (about case final words?)
        ProseText(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      if (leads case final words? when onOpen != null)
        EntryRow(name: words, goesOn: true, onTap: onOpen),
    ],
  );
}
