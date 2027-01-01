/// One term beside the passage it rests on: what it says, what it came to, what happened beside it, and what was
/// credited for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/terms_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/market_pieces.dart' show quantityOf;
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import 'promise_drawn.dart';
import 'term_form.dart';
import 'term_words.dart';

class AgreementScreen extends StatelessWidget {
  const AgreementScreen(this.term, {super.key, required this.auth, required this.filters});

  final int term;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.agreement',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final terms = TermsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$term'),
          rows: 8,
          panel: true,
          load: () => terms.term(term),
          builder: (context, one) => _whole(
            context,
            one,
            terms,
            approvals: approvalsLink(
              context,
              subject.companies.single['id'],
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );

  Widget _whole(
    BuildContext context,
    Json one,
    TermsRepository terms, {
    required VoidCallback? approvals,
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final (kind, state) = ('${mapOf(one['kind'])['value']}', '${mapOf(one['state'])['value']}');
    final form = one['may_keep'] == true ? TermForm(strings, terms) : null;
    final reckoning = mapOrNull(one['reckoning']);
    final periods = rowsOf(reckoning?['periods']);
    final (beside, gaps, credits) = (
      rowsOf(one['beside']),
      rowsOf(one['gaps']),
      rowsOf(one['credits']),
    );
    final mayCredit =
        form != null &&
        const {'rebate', 'bonus', 'credit'}.contains(kind) &&
        !const {'draft', 'asked', 'dropped'}.contains(state);
    final waits = _isOnItsWay(one);
    final hasDays = one['from'] != null || one['last_day'] != null || one['notice_days'] != null;
    final Widget Function(Cuts?)? second = waits
        ? (grip) => _next(context, one, form, grip, approvals: approvals)
        : hasDays || form != null
        ? (grip) => _days(context, one, form, grip)
        : null;

    return Sides.led([
      if (second != null && Gripping.isFor(context))
        Gripping(above: (grip) => _promise(context, one, grip), below: second)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_promise(context, one, null), ?second?.call(null)],
        ),
      _passage(context, one),
      if (waits && hasDays) _days(context, one, form, null),
      if (reckoning != null) ...[
        if (periods.isEmpty)
          RowPanel(
            title: t('reckoning'),
            about: t('reckoningMeans'),
            children: [
              if (reckoning['why'] != null)
                Blank(title: wordOf(strings, reckoning['why']), room: Room.row),
            ],
          )
        else
          RowPanel(
            title: t('reckoning'),
            about: t('reckoningMeans'),
            children: [
              if (reckoning['why'] != null) ProseText(wordOf(strings, reckoning['why'])),
              _Period(periods.first, link: _link(context), isNamed: true),
              for (final its in periods.skip(1))
                FoldRow(
                  name: t('days', {
                    'from': dayIn(strings, its['from']),
                    'to': dayIn(strings, its['to']),
                  }),
                  about: its['open'] == null ? null : t('open'),
                  figure: its['open'] == null ? null : Figure(Metric.from(its['open'])),
                  within: (context) => _Period(its, link: _link(context)),
                ),
            ],
          ),
      ],
      if (beside.isNotEmpty || gaps.isNotEmpty)
        RowPanel(
          title: t('beside'),
          about: t('besideMeans'),
          foot: gaps.isEmpty
              ? null
              : ProseText(gaps.map((gap) => saidBy(strings, gap) ?? '').join('\n')),
          children: [
            for (final its in beside)
              EntryRow(
                name: saidBy(strings, its['said']) ?? '',
                figure: its['worth'] == null ? null : Figure(Metric.from(its['worth'])),
                state: NewsMark(wordOf(strings, its['kind']), news: News.watch),
                goesOn: _link(context)(its['link']) != null,
                onTap: _link(context)(its['link']),
                about: [
                  ?saidBy(strings, its['could_ask']),
                  if (mapOrNull(its['follows_from']) case final clause?)
                    t('followsFrom', {'title': isolated('${clause['title']}')}),
                  its['ask_until'] == null
                      ? t('noDayToAsk')
                      : t('askUntil', {'day': dayIn(strings, its['ask_until'])}),
                ].join('\n'),
              ),
          ],
        ),
      if (mayCredit || credits.isNotEmpty)
        RowPanel(
          title: t('credits'),
          about: t('creditsMean'),
          foot: mayCredit
              ? ActBar(
                  others: [
                    if (rowsOf(one['credit_notes']).isNotEmpty) form.creditNote(one),
                    form.credit(one),
                  ],
                )
              : null,
          children: [
            if (credits.isEmpty) Blank(title: t('noCredits'), room: Room.row),
            for (final its in credits)
              EntryRow(
                name: isolated('${its['number']}'),
                figure: Figure(Metric.from(its['amount'])),
                about: [
                  t('creditedOn', {
                    'on': dayIn(strings, its['on']),
                    'for': dayIn(strings, its['for']),
                  }),
                  if (its['is_of_the_books'] == true) t('ofTheBooks'),
                ].join('\n'),
                beneath: mayCredit ? ActBar(others: [form.takeBack(one, its)], firm: false) : null,
              ),
          ],
        ),
      Tile(
        child: FoldRow(
          name: t('about'),
          about: [
            wordOf(strings, one['read_how']),
            if (one['read_by'] != null) isolated('${one['read_by']}'),
          ].where((words) => words.isNotEmpty).join(strings.isArabic ? '، ' : ', '),
          isAboutKept: false,
          within: (context) => Pairs([
            for (final (name, value) in [
              ('with', one['partner']),
              ('service', one['service']),
              ('owes', one['owes'] == null ? null : wordOf(strings, one['owes'])),
              ('claimDays', one['claim_days']),
              ('prices', one['prices']),
              ('readHow', wordOf(strings, one['read_how'])),
              ('readBy', one['read_by']),
            ])
              if ('${value ?? ''}'.isNotEmpty) (t(name), isolated('$value')),
          ]),
        ),
      ),
    ]);
  }

  /// Whether something has to be done before it counts.
  static bool _isOnItsWay(Json one) =>
      const {'asked', 'draft', 'dropped'}.contains(mapOf(one['state'])['value']);

  /// The promise itself, drawn as its kind has it.
  Widget _promise(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    final gist = gistOf(context, one);
    final owes = one['owes'] == null
        ? null
        : '${termSay(strings, 'owes')}: ${wordOf(strings, one['owes'])}';

    return Tile(
      title: nameOfTerm(strings, one),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: Text(
                gist.figure ?? wordOf(strings, one['state']),
                // Drawn close, the last word of an Arabic line would fall into a second one.
                style:
                    (gist.figure == null || gist.isWords
                            ? FigureSize.lead.words(context)
                            : FigureSize.lead.style(context))
                        .copyWith(letterSpacing: 0),
              ),
            ),
            if (gist.says.isNotEmpty) Text(gist.says, style: context.type.bodyMedium),
            ?promiseDrawn(context, one),
            AboveGrip(
              grip,
              child: Text(
                [
                  // What waits says so in the piece of its next step.
                  // What was replaced or has ended was verified once as well, so its state is said beside who did.
                  if (!_isOnItsWay(one) &&
                      (one['verified_by'] == null || mapOf(one['state'])['value'] != 'verified'))
                    wordOf(strings, one['state']),
                  if (one['verified_by'] != null)
                    '${termSay(strings, 'verifiedBy')}: ${isolated('${one['verified_by']}')}',
                  ?owes,
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// What has to be done before it counts: a second person's look, or what is still open in the draft.
  Widget _next(
    BuildContext context,
    Json one,
    TermForm? form,
    Cuts? grip, {
    required VoidCallback? approvals,
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final state = mapOf(one['state'])['value'];
    final lacks = rowsOf(one['lacks']);
    final asks = lacks.isEmpty && one['not_in_passage'] != null;
    final isMine = switch (state) {
      'asked' => approvals != null,
      'draft' => form != null,
      _ => false,
    };

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(wordOf(strings, one['state']))),
            if (state != 'dropped')
              ProseText(
                state == 'asked'
                    ? t('askedMeans')
                    : lacks.isEmpty
                    ? t('draftMeans')
                    : t('lacks', {'names': namesOf(strings, one['lacks'])}),
              ),
            if (state == 'asked' && approvals != null)
              Act(strings('legal.shared.openApprovals'), kind: ActKind.main, onPressed: approvals),
            if (form != null)
              if (state == 'draft')
                ActBar(
                  first: asks ? form.ask(one) : form.change(one),
                  others: [if (lacks.isEmpty && asks) form.change(one), form.drop(one)],
                  isStep: true,
                )
              else if (state == 'dropped')
                ActBar(others: [form.takeUp(one)]),
          ],
        ),
      ),
    );
  }

  /// Until when it holds, along its days, and how it is ended.
  Widget _days(BuildContext context, Json one, TermForm? form, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final from = DateTime.tryParse('${one['from']}');
    final last = DateTime.tryParse('${one['last_day']}');
    final isHeld = mapOf(one['state'])['value'] == 'verified';
    double? now;
    if (from != null && last != null && last.isAfter(from)) {
      now = DateTime.now().difference(from).inHours / 24 / last.difference(from).inDays;
    }

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(t('itsDays'))),
            Text(
              last == null ? t('noLastDay') : isolated(dayIn(strings, one['last_day']) ?? ''),
              style: FigureSize.head.words(context),
            ),
            if (now != null)
              Stretches(
                [
                  if (now > 0)
                    (
                      from: 0,
                      to: now.clamp(0.02, 1),
                      look: StretchLook.whole,
                      hue: (hues) => hues.teal,
                    ),
                  if (now < 1)
                    (
                      from: now.clamp(0, 1).toDouble(),
                      to: 1,
                      look: isHeld ? StretchLook.hatched : StretchLook.outline,
                      hue: (hues) => hues.teal,
                    ),
                ],
                high: 17,
                isTime: true,
              ),
            Text(
              [
                if (from != null) t('since', {'from': dayIn(strings, one['from'])}),
                if (one['notice_days'] != null) '${t('noticeDays')}: ${one['notice_days']}',
              ].join('\n'),
              style: context.type.bodySmall,
            ),
            if (isHeld && form != null) ActBar(others: [form.end(one)], firm: false),
          ],
        ),
      ),
    );
  }

  /// The words of the contract, and what was read out of them as numbers.
  Widget _passage(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final passage = mapOf(one['passage']);
    final unsaid = one['not_in_passage'] as List?;
    final isDraft = mapOf(one['state'])['value'] == 'draft';

    return Tile(
      title: t('passage'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(
              passage['words'] == null ? t('passageGone') : isolated('${passage['words']}'),
              style: context.type.bodyLarge,
            ),
            ProseText(
              [
                if (mapOrNull(one['paper']) case final paper?) isolated('${paper['title']}'),
                if (passage['section'] != null) isolated('${passage['section']}'),
                if (passage['page'] != null) t('page', {'n': '${passage['page']}'}),
                if (passage['line'] != null) t('line', {'n': '${passage['line']}'}),
              ].join(strings.isArabic ? '، ' : ', '),
              style: context.type.bodySmall,
            ),
            if (unsaid == null)
              NewsMark(t('numbersNotHeld'), news: News.watch)
            else if (unsaid.isNotEmpty)
              NewsMark(
                t(isDraft ? 'notInPassage' : 'notInPassageNow', {
                  'numbers': unsaid
                      .map((one) => isolated('$one'))
                      .join(strings.isArabic ? '، ' : ', '),
                }),
                news: News.watch,
              ),
            Headline(t('inNumbers')),
            Pairs([
              for (final (name, said) in inNumbers(context, one, rowsOf(one['fields'])))
                (name, said.join('\n')),
            ]),
            if (rowsOf(one['open']).isNotEmpty)
              ProseText(
                t('leftOpen', {'names': namesOf(strings, one['open'])}),
                style: context.type.bodySmall,
              ),
          ],
        ),
      ),
    );
  }

  Future<void> Function()? Function(Object? to) _link(BuildContext context) =>
      (to) => to == null ? null : enterpriseLink(context, '$to', auth: auth, filters: filters);
}

/// What it came to in some days, with every order under it.
class _Period extends StatelessWidget {
  const _Period(this.its, {required this.link, this.isNamed = false});

  final Json its;
  final Future<void> Function()? Function(Object? to) link;

  /// Whether it says its days itself: the row that opens it says them elsewhere.
  final bool isNamed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    String pieces(Object? n) => t('pieces', {'n': quantityOf(formats, n)});
    final byMoney = its['measure'] == 'amount' && its['amount'] != null;
    final (missing, inPieces) = (
      its['missing'] ?? its['short'],
      its['missing_pieces'] ?? its['short_pieces'],
    );
    Widget money(Object? metric) => Figure(Metric.from(metric));
    final beyond = mapOrNull(its['beyond']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isNamed)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Text(
              t('days', {'from': dayIn(strings, its['from']), 'to': dayIn(strings, its['to'])}),
              style: context.type.titleSmall,
            ),
          ),
        for (final (name, metric) in [
          ('workedOut', its['worked_out']),
          ('credited', its['credited']),
          ('open', its['open']),
          if ((num.tryParse('${beyond?['value']}') ?? 0) > 0) ('beyond', beyond),
          if (byMoney) ('counted', its['amount']),
          if (missing != null) (its['least'] == null ? 'missingToStep' : 'missingToLeast', missing),
          ('then', its['then']),
        ])
          if (metric != null) EntryRow(name: t(name), figure: money(metric)),
        if (!byMoney) EntryRow(name: t('counted'), figureText: pieces(its['pieces'])),
        if (missing == null && inPieces != null)
          EntryRow(
            name: t(its['least'] == null ? 'missingToStep' : 'missingToLeast'),
            figureText: pieces(inPieces),
          ),
        for (final why in rowsOf(its['because'])) ProseText(saidBy(strings, why) ?? ''),
        FoldRow(
          name: t('restsOn', {'n': formats.count(idOf(its['rests_number']))}),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final line in rowsOf(its['rests']))
                _line(
                  strings,
                  line,
                  figure: line['amount'] == null ? null : money(line['amount']),
                  more: [
                    if (line['pieces'] != null) pieces(line['pieces']),
                    if (line['is_back'] == true) t('wentBack'),
                  ],
                ),
              if (idOf(its['rests_number']) > rowsOf(its['rests']).length)
                ProseText(t('firstOf', {'n': '${rowsOf(its['rests']).length}'})),
            ],
          ),
        ),
        for (final group in rowsOf(its['out']))
          FoldRow(
            name: t('leftOut', {
              'why': wordOf(strings, group['why']),
              'n': formats.count(idOf(group['number'])),
            }),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final line in rowsOf(group['lines'])) _line(strings, line)],
            ),
          ),
      ],
    );
  }

  Widget _line(Strings strings, Json line, {Widget? figure, List<String> more = const []}) =>
      EntryRow(
        name: isolated('${line['number']}'),
        figure: figure,
        goesOn: link(line['link']) != null,
        onTap: link(line['link']),
        about: [
          dayIn(strings, line['on']) ?? '',
          if (line['name'] != null) isolated('${line['name']}'),
          ...more,
        ].join(strings.isArabic ? '، ' : ', '),
      );
}
