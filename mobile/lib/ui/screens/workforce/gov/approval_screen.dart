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
import '../../../kit/kit.dart' show Aside, Cuts, Sides;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/led_list.dart' show LedPair;
import '../academy/lesson_told.dart';
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'approval_parts.dart';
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
    hasSides: true,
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
    final waits = request['status'] == 'pending';
    final about = mapOrNull(request['about']);
    final isElsewhere = request['answered_here'] != true;
    final lines = AskedLines(request);
    final decides = mapOf(request['decides']);
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    // All but a number stands over it: then that number stands with what the request rests on.
    final isAskedAbove = about?['kind'] == 'work' && lines.isAllAbove;
    VoidCallback? tap(String? link) => link == null
        ? null
        : workforceLink(
            context,
            '$link?office=${office.desk.office}',
            auth: widget.auth,
            filters: widget.filters,
          );

    Widget lead(Cuts? grip) => AskedLead(request, lines: lines, tap: tap, grip: grip);
    Widget word(Cuts? grip) => WhoseWord(
      request,
      grip: grip,
      open: isElsewhere
          ? legalLink(context, request['to'] as String?, auth: widget.auth, filters: widget.filters)
          : null,
    );

    return [
      if (_read case final read?) MovedSince(read, request),
      if (!isWide) LedPair(above: lead, below: word),
      Sides([
        if (isWide) ...[lead(null), Aside(word(null))],
        // One that takes the place of another is decided by what is different in it, and that comes before the whole of it.
        if (about?['kind'] == 'version' && about?['before'] != null) VersionChanges(about!),
        if (!isElsewhere && !isAskedAbove) AskedInFull(request, lines: lines, tap: tap),
        if (about != null && EvidenceCard.hasSome(about))
          EvidenceCard(
            about,
            tap: tap,
            asked: isAskedAbove ? AskedInFull.smallOf(context, request, lines) : null,
          ),
        if (about?['kind'] == 'lesson') LessonTold(about!, isDrawnAbove: about['measure'] != null),
        // Where nobody else could approve it, that is news.
        if (waits)
          Aside(
            WhoDecides(
              decides,
              isFolded:
                  request['waits_for_you'] == true &&
                  !(decides['people'] is List && rowsOf(decides['people']).isEmpty),
            ),
          ),
        Aside(WhatHappened(request)),
        if (about?['kind'] == 'work' && about?['id'] != null)
          Aside(
            CostOf(
              'order',
              idOf(about!['id']),
              office: office,
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
      ]),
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
