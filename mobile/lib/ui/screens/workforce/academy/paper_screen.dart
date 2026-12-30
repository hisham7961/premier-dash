/// One paper as the sheet it is: the words employees are told of it, what has to happen before it is used, and the way it
/// went so far with who took each step. Its words are read as text and can never act as an instruction.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart';
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'academy_drawings.dart';
import 'academy_words.dart';
import 'led_list.dart' show InFoot, LedPair;
import 'paper_acts.dart';

class PaperScreen extends StatefulWidget {
  const PaperScreen(this.id, {super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  State<PaperScreen> createState() => _PaperScreenState();
}

class _PaperScreenState extends State<PaperScreen> {
  String? _name;

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.material',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);

      return [
        RecordSection(
          missing: academySay(Strings.of(context), 'papers.gone'),
          load: () async {
            final one = await academy.paper(widget.id);
            if (mounted) setState(() => _name = '${one['title']}');

            return one;
          },
          builder: (context, one) => _parts(context, academy, one),
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, AcademyRepository academy, Json one) {
    final acts = paperActs(
      Strings.of(context),
      academy,
      one,
      auth: widget.auth,
      filters: widget.filters,
      onAdded: (id) => _tap('/workforce/academy/materials/$id')?.call(),
    );
    final reading = mapOf(mapOf(one['proposed'])['state'])['key'];

    return Sides([
      LedPair(
        above: (grip) => _Words(one, grip: grip),
        below: (grip) => _Step(one, grip: grip, acts: acts),
      ),
      // It is read on the server while nobody looks.
      if (const {'being_read', 'awaits_a_scan'}.contains(reading)) const WhileUnderWay(isOn: true),
      Aside(_Way(one)),
      Aside(_about(context, one)),
    ]);
  }

  Widget _about(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'papers.$key');
    final needs = [for (final right in rowsOf(one['needs_said'])) namedWord(strings, right)];

    return Tile(
      title: word('about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (word('for'), forWhom(strings, one)),
            if (wordOf(strings, one['kind']) case final kind?) (word('act.kind'), kind),
            // From what day it is used stands over its acts; here only that it has no end, or both where it was ended.
            if (one['ended_why'] != null)
              if (one['effective_from'] case final Object day) (word('from'), dayOf(context, day)),
            if (one['effective_from'] != null && (one['until'] == null || one['ended_why'] != null))
              (word('until'), one['until'] == null ? word('noEnd') : dayOf(context, one['until'])),
            (word('language'), word('languages.${one['language']}')),
            (academySay(strings, 'employee.version'), '${one['version']}'),
            if (needs.isNotEmpty) (word('needs'), needs.join(strings.isArabic ? '، ' : ', ')),
          ]),
          if (one['knowledge_id'] case final Object id)
            if (_tap('/workforce/memory/$id') case final open?) WayOn(word('memory'), open),
          if (one['replaces_id'] case final Object id)
            if (_tap('/workforce/academy/materials/$id') case final open?)
              WayOn(word('before'), open),
          Quiet(word('gave')),
        ],
      ),
    );
  }
}

/// The paper itself: a sheet as wide as the page with its words on it, the first of them in sight and the rest one press
/// further.
class _Words extends StatefulWidget {
  const _Words(this.one, {this.grip});

  final Json one;
  final Cuts? grip;

  @override
  State<_Words> createState() => _WordsState();
}

class _WordsState extends State<_Words> {
  static const _lines = 9;
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = widget.one;
    String word(String key) => academySay(strings, 'papers.$key');
    final proposed = mapOrNull(one['proposed']);
    final words = '${one['text'] ?? proposed?['text'] ?? ''}'.trim();
    final orders = countIn(
      (one['text'] == null ? proposed : null)?['attempts_to_give_orders'] ??
          one['attempts_to_give_orders'],
    );

    return Tile(
      title: word('words'),
      // Where nothing is left to do, the piece that grips into this one is called by its state already.
      beside: const {'draft', 'read'}.contains(mapOf(one['state'])['key'])
          ? Builder(builder: (context) => newsMark(strings, 'state', one['standing']))
          : null,
      rank: Rank.lead,
      grip: widget.grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              PaperSheet(
                stands: words.isEmpty ? PaperStands.empty : PaperStands.added,
                hasLines: false,
                fold: 34,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(Space.five, 44, Space.five, Space.five),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 96),
                    child: words.isEmpty
                        ? Quiet(wordOf(strings, mapOf(proposed?['state'])) ?? word('emptyWords'))
                        : _written(context, words),
                  ),
                ),
              ),
              ?ordersLine(strings, orders),
              if (proposed?['cut_off'] == true && one['text'] == null) WarnLine(word('cut')),
              InFoot(
                widget.grip,
                child: Quiet(word(one['text'] == null ? 'wordsNote' : 'wordsKept')),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _written(BuildContext context, String words) {
    final strings = Strings.of(context);
    final way = widget.one['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr;
    final style = context.type.titleMedium?.copyWith(height: 1.7, fontWeight: FontWeight.w400);

    return LayoutBuilder(
      builder: (context, room) {
        final laid = TextPainter(
          text: TextSpan(text: words, style: DefaultTextStyle.of(context).style.merge(style)),
          textDirection: way,
          textScaler: MediaQuery.textScalerOf(context),
          maxLines: _lines,
        )..layout(maxWidth: room.maxWidth);
        final isLong = laid.didExceedMaxLines;
        laid.dispose();

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            SelectionArea(
              child: Text(
                words,
                textDirection: way,
                textAlign: TextAlign.start,
                maxLines: isLong && !_isWhole ? _lines : null,
                overflow: isLong && !_isWhole ? TextOverflow.fade : null,
                style: style,
              ),
            ),
            if (isLong)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink(
                  strings('workforce.phone.academy.${_isWhole ? 'lessWords' : 'allWords'}'),
                  onPressed: () => setState(() => _isWhole = !_isWhole),
                ),
              ),
          ],
        );
      },
    );
  }
}

/// What has to be done to it next with its button: on the signal where this reader can do it. Of one that is in use or
/// over it says that, with what may still be done.
class _Step extends StatelessWidget {
  const _Step(this.one, {required this.acts, this.grip});

  final Json one;
  final List<PageAct> acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'papers.$key');
    final state = mapOf(one['state'])['key'];
    final moves = paperMovesOn(one);
    final waits = const {'draft', 'read'}.contains(state);
    final says = [
      if (waits) word('way.$state'),
      if (one['waits_for_another'] == true) academySay(strings, 'anotherApproves'),
      if (!waits && one['ended_why'] == null && one['effective_from'] != null)
        together(strings, [
          dayLine(context, 'from', one['effective_from']),
          if (one['until'] != null) dayLine(context, 'until', one['until']),
        ]),
      if (one['ended_why'] case final String why)
        why == 'replaced' ? academySay(strings, 'replaced') : '${word('why')}: ${written(why)}',
    ];

    return Tile(
      rank: moves ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(
            state == 'draft'
                ? word('step.read')
                : state == 'read'
                ? word('step.used')
                : wordOf(strings, one['standing']) ?? '',
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              for (final line in says) ProseText(line, style: context.type.titleMedium),
              if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1), firm: moves),
            ],
          );
        },
      ),
    );
  }
}

/// Its way from added to in use, who took each step and when, broken from the step on that nobody took yet.
class _Way extends StatelessWidget {
  const _Way(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Happening step(String key, String who, String at) => Happening(
      one[at] == null ? '' : momentOf(context, one[at]),
      academySay(strings, 'papers.step.$key'),
      about: one[who] == null ? null : isolated(ownWords(strings, mapOf(one[who])) ?? ''),
      isNotYet: one[at] == null,
      saysSo: true,
    );

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          TimeLine([
            step('added', 'made_by', 'created_at'),
            // One that was ended before a step was taken never comes to it.
            if (one['ended_at'] == null || one['read_at'] != null)
              step('read', 'read_by', 'read_at'),
            if (one['ended_at'] == null || one['approved_at'] != null)
              step('used', 'approved_by', 'approved_at'),
            if (one['ended_at'] != null) step('ended', 'ended_by', 'ended_at'),
          ]),
          if (one['by_one_person'] == true) Quiet(academySay(strings, 'onePerson')),
        ],
      ),
    );
  }
}
