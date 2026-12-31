/// One request as it stands: what exactly is asked, what it costs, what it rests on, who may decide and what
/// happened with it. A yes is given to what was read. Where it changed meanwhile nothing is approved: what is
/// new is shown over the request, and it is asked again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/lesson_told.dart';
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'evidence.dart';
import 'gov_words.dart';

class OfficeApprovalScreen extends StatefulWidget {
  const OfficeApprovalScreen(this.approval, {super.key, required this.auth, required this.filters});

  final int approval;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<OfficeApprovalScreen> createState() => _OfficeApprovalScreenState();
}

class _OfficeApprovalScreenState extends State<OfficeApprovalScreen> {
  final _foot = FootActs();

  /// The request an answer was given to and that was no longer the one that stands.
  Json? _read;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.approvals.one',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final gov = GovRepository(office.desk);

      return [
        RecordSection(
          missing: govSay(Strings.of(context), 'approval.gone'),
          load: () => gov.approval(widget.approval),
          builder: (context, request) => SaysItsActs(
            _foot,
            acts: _acts(context, gov, request),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: _parts(context, office, request),
            ),
          ),
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, OfficeSubject office, Json request) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'approval.$key', args);
    final waits = request['status'] == 'pending';
    final asked = rowsOf(request['asked']);
    final about = mapOrNull(request['about']);
    final elsewhere = request['answered_here'] != true;

    return [
      if (_read case final read?) _Changed(read, request),
      SectionCard(
        title: isolated(requestCalled(strings, request)),
        subtitle: request['title'] == null ? null : nameIn(strings, request['operation']),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: [
            StateMark(StateOf.approval, request['status']),
            if (waits) ProseText(whyNotIn(strings, request) ?? t('waitsForYou')),
            for (final one in rowsOf(request['in_the_way']))
              ProseText(inLanguage(strings, one['en'], one['ar']) ?? ''),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                FactRow(t('who'), value: nameOrNobody(strings, request['asked_by'])),
                FactRow(t('askedAt'), value: momentOf(context, request['asked_at'])),
                // A long print of the words is no version, and what is asked for may have said its own.
                if (request['version'] case final version?
                    when num.tryParse('$version') != null &&
                        !rowsOf(request['asked'])
                            .any((one) => mapOf(one['label'])['en'] == 'Version'))
                  FactRow(t('version'), value: isolated('$version')),
                if (waits)
                  FactRow(
                    t('until'),
                    value: request['expires_at'] == null
                        ? t('noEnd')
                        : momentOf(context, request['expires_at']),
                  ),
                if (request['decided_by'] case final by?)
                  FactRow(t('decidedBy'), value: nameOrNobody(strings, by)),
                if (request['decided_at'] case final at?)
                  FactRow(t('decidedAt'), value: momentOf(context, at)),
              ],
            ),
            if (request['note'] case final String note when note.isNotEmpty) QuoteText(note),
            if (request['answer'] case final String answer when answer.isNotEmpty)
              QuoteText(answer),
          ],
        ),
      ),
      if (elsewhere)
        SectionCard(
          title: t('elsewhere'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              ProseText(t('elsewhereBody.${request['of']}')),
              if (legalLink(
                    context,
                    request['to'] as String?,
                    auth: widget.auth,
                    filters: widget.filters,
                  )
                  case final open?)
                LinkLine(t('elsewhereWay.${request['of']}'), open),
            ],
          ),
        ),
      if (asked.isNotEmpty)
        SectionCard(
          title: t('what'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              for (final line in asked)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    Text(askedLabel(strings, line), style: Theme.of(context).textTheme.bodySmall),
                    ProseText(
                      askedValue(context, line),
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        fontWeight: line['kind'] == 'money' || line['kind'] == 'count'
                            ? FontWeight.w500
                            : null,
                      ),
                    ),
                  ],
                ),
              QuietLine(
                t(asked.any((line) => line['kind'] == 'money') ? 'costIsAsked' : 'costNone'),
              ),
            ],
          ),
        ),
      if (about != null)
        EvidenceCard(
          request,
          about: about,
          tap: (link) => workforceLink(
            context,
            '$link?office=${office.desk.office}',
            auth: widget.auth,
            filters: widget.filters,
          ),
        ),
      if (about?['kind'] == 'version') VersionChanges(about!),
      if (about?['kind'] == 'lesson') LessonTold(about!),
      if (about?['kind'] == 'work' && about?['id'] != null)
        CostOf(
          'order',
          idOf(about!['id']),
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      if (waits) _WhoDecides(mapOf(request['decides'])),
      _Steps(rowsOf(request['steps'])),
    ];
  }

  List<PageAct> _acts(BuildContext context, GovRepository gov, Json request) {
    final may = listOfActs(request);

    return [
      if (may.contains('approve')) _answer(context, gov, request, 'approve'),
      if (may.contains('refuse')) _answer(context, gov, request, 'refuse'),
      if (may.contains('withdraw'))
        askAct(
          govSay(Strings.of(context), 'approval.withdraw'),
          title: govSay(Strings.of(context), 'approval.withdrawTitle'),
          record: isolated(requestCalled(Strings.of(context), request)),
          body: govSay(Strings.of(context), 'approval.withdrawBody'),
          asks: () async =>
              (_) => [noteAsk('why', govSay(Strings.of(context), 'approval.why'), required: false)],
          send: (answers) => gov.withdraw(idOf(request['id']), _typed(answers['why'])),
          done: govSay(Strings.of(context), 'approval.withdrawDone'),
        ),
    ];
  }

  static String? _typed(Object? words) => switch ('${words ?? ''}'.trim()) {
    '' => null,
    final said => said,
  };

  PageAct _answer(BuildContext context, GovRepository gov, Json request, String what) {
    String t(String key) => govSay(Strings.of(context), 'approval.$key');

    return PageAct.asking(t(what), (page) async {
      final done = await showSheet<Object>(
        page,
        FormSheet(
          title: t('${what}Title'),
          body: t('${what}Body'),
          action: t(what),
          danger: what == 'refuse',
          head: [
            ProseText(
              isolated(requestCalled(Strings.of(context), request)),
              style: Theme.of(context).textTheme.titleSmall,
            ),
          ],
          // What was written stays when the request turns out to be another one by now.
          held: typedBefore(page, what),
          asks: (_) => [
            noteAsk('note', t('note'), hint: t('noteHint'), required: what == 'refuse'),
          ],
          send: (answers) async {
            try {
              await gov.answer(request, yes: what == 'approve', note: _typed(answers['note']));

              return true;
            } on ApiException catch (cause) {
              // It is not the one that was read: the page says what is new and asks again.
              if (cause.status != 409 && cause.status != 404) rethrow;
              if (page.mounted) keepTyped(page, what, {'note': answers['note']});

              return false;
            }
          },
        ),
      );
      if (done == null || !page.mounted) return;
      if (done == true) {
        keepTyped(page, what, const {});
        setState(() => _read = null);
        await settledOn(page, t('${what}Done'));
      } else {
        setState(() => _read = request);
        await SectionedPage.refresh(page);
      }
    });
  }
}

/// Said over a request that changed after it was read: what it said then, and what it says now.
class _Changed extends StatelessWidget {
  const _Changed(this.read, this.now);

  final Json read;
  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('workforce.phone.gov.$key', args);
    if (now['status'] != 'pending') {
      return NoteBox(tone: Urgency.warning, title: t('changed'), lines: [t('answered')]);
    }
    final news = whatIsNew(context, read, now);

    return Semantics(
      liveRegion: true,
      child: NoteBox(
        tone: Urgency.warning,
        title: t('changed'),
        lines: [
          t('changedBody'),
          if (news.isEmpty) t('changedSame'),
          for (final one in news) ...[
            one.label,
            t('readBefore', {'what': isolated(one.before)}),
            t('readNow', {'what': isolated(one.now)}),
          ],
        ],
      ),
    );
  }
}

/// Which permission it takes, that it takes somebody else, and who could do it now.
class _WhoDecides extends StatelessWidget {
  const _WhoDecides(this.decides);

  final Json decides;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'decides.$key', args);
    final permissions = [
      for (final one in rowsOf(decides['permissions']))
        t('named', {'name': isolated(nameIn(strings, one) ?? '')}),
    ];
    final people = decides['people'] is List ? rowsOf(decides['people']) : null;
    final more = decides['more'] as int? ?? 0;

    return SectionCard(
      title: t('title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          if (permissions.isNotEmpty)
            ProseText(
              t(permissions.length == 1 ? 'takesOne' : 'takes', {
                'permissions': formatsOf(context).list(permissions),
              }),
            ),
          if (decides['second_person'] == true) ProseText(t('second')),
          if (people != null && people.isEmpty) ProseText(t('nobody')),
          if (people != null && people.isNotEmpty) ...[
            Text(t('now'), style: Theme.of(context).textTheme.titleSmall),
            for (final one in people) WhoLine(one, size: 32),
            if (more > 0)
              QuietLine(more == 1 ? t('moreOne') : t('more', {'n': countOf(context, more)})),
          ],
        ],
      ),
    );
  }
}

/// What happened with it, in the order it happened in.
class _Steps extends StatelessWidget {
  const _Steps(this.steps);

  final List<Json> steps;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => govSay(strings, 'steps.$key');

    return RowsCard(
      title: t('title'),
      most: 6,
      rows: [
        for (final one in steps)
          RowTile(
            title: strings.or('workforce.gov.steps.${one['action']}', t('other')),
            lines: [
              together(strings, [
                one['by'] == null ? t('platform') : nameOrNobody(strings, one['by']),
                momentOf(context, one['at']),
              ]),
              for (final why in rowsOf(one['because'])) inLanguage(strings, why['en'], why['ar']),
            ],
            children: [
              if (one['note'] case final String note when note.isNotEmpty) QuoteText(note),
            ],
          ),
      ],
    );
  }
}
