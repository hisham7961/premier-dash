/// What could be changed about the AI staff of an office. The advice that weighs most leads, drawn with what speaks
/// for it, and the way to the form where it is decided under it; the others and what several offices could share come
/// after it, and what was already done stands apart. Nothing here changes anything.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../closed_office.dart' show listOfActs;
import '../parts/further_pages.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'advice_drawn.dart';
import 'quality_words.dart';

/// What the page knows once it stands: nothing is drawn before it is known what leads. What did not come is null, and
/// asks again for itself where it would stand.
typedef _Known = ({Json advice, bool may, Json? done, Json? sharing});

/// One advice as it is drawn, wherever it comes from.
typedef _Advice = ({
  Json kind,
  List<Advisee> whom,
  String? join,
  List<Json> because,
  String? label,
  VoidCallback? way,
  bool isShared,
});

class AdviceScreen extends StatelessWidget {
  const AdviceScreen({super.key, required this.auth, required this.filters, this.done});

  final AuthController auth;
  final FiltersController filters;

  /// The one a history or a test led here for. It stands first, however old it is.
  final int? done;

  Future<Json> _done(OfficeSubject office) =>
      QualityRepository(office.desk).whatWasCarriedOut(done: done);

  /// What several offices could share is about all of them, and only for whoever may change their staff.
  Future<Json> _sharing() => whatOfficesCouldShare(WorkforceDesk.ofTheCenter(auth.api));

  Future<_Known> _load(OfficeSubject office) async {
    Future<Json?> orNothing(Future<Json> answer) async {
      try {
        return await answer;
      } on Exception {
        return null;
      }
    }

    final taken = orNothing(_done(office));
    final advice = await QualityRepository(office.desk).advice();
    final may = listOfActs(mapOf(advice['meta'])).contains('change_staff');

    return (
      advice: advice,
      may: may,
      sharing: may ? await orNothing(_sharing()) : null,
      done: await taken,
    );
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.performance.advice',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<_Known>(
        rows: 6,
        panel: true,
        load: () => _load(office),
        builder: (context, known) => _known(context, office, known),
      ),
      FurtherPages(const ['workforce.performance'], office: office, auth: auth, filters: filters),
    ],
  );

  Widget _known(BuildContext context, OfficeSubject office, _Known known) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'advice.$key');
    final all = [
      ..._weighed(rowsOf(known.advice['data']))
          .map((one) => _here(context, office, one, known.may)),
      for (final one in rowsOf(known.sharing?['data'])) _between(context, one),
    ];
    final carried = rowsOf(known.done?['data']);
    final asked = carried.where((one) => done != null && one['id'] == done).firstOrNull;
    final first = asked == null ? all.firstOrNull : null;
    final others = [...all.where((one) => !identical(one, first))];
    final earlier = [...carried.where((one) => !identical(one, asked))];
    final counted = strings.plural(
      'workforce.quality.advice.how',
      mapOf(known.advice['meta'])['days'] as int? ?? 0,
    );
    // Where something else leads, that nothing speaks for a change in this office is said under it.
    final nothingHere = rowsOf(known.advice['data']).isEmpty
        ? '${t('here')}: ${amidLine(t('none'))} $counted'
        : null;
    final notBetween = known.sharing != null && rowsOf(known.sharing?['data']).isEmpty
        ? t('noneBetween')
        : null;
    VoidCallback? toWhatCame(Json one) => _way(context, one['to'], office.desk.office);

    Widget lead(Cuts? grip) => asked != null
        ? _WasDone(
            asked,
            way: toWhatCame(asked),
            openOf: (who) => _person(context, office, who),
            foot: [?nothingHere, ?notBetween].join(' '),
            grip: grip,
          )
        : _Lead(
            first,
            title: t(first?.isShared ?? false ? 'between' : 'here'),
            foot: [
              if (first?.isShared ?? false) t('betweenHow') else counted,
              if (first?.isShared ?? false) ?nothingHere,
              if (first == null) t('noneMeans'),
              ?notBetween,
              if (known.done != null && carried.isEmpty) t('nothingCarriedOut'),
            ].join(' '),
            grip: grip,
          );
    final followed = [
      if (known.done == null)
        (Cuts? grip) => AsyncSection<Json>(
          called: t('carriedOut'),
          grip: grip,
          rows: 2,
          load: () => _done(office),
          builder: (context, answer) => rowsOf(answer['data']).isEmpty
              ? Tile(title: t('carriedOut'), grip: grip, child: ProseText(t('nothingCarriedOut')))
              : AdviceFollowed(
                  rowsOf(answer['data']),
                  title: t('carriedOut'),
                  wayOf: toWhatCame,
                  grip: grip,
                ),
        )
      else if (earlier.isNotEmpty)
        (Cuts? grip) => AdviceFollowed(
          earlier,
          title: t(asked == null ? 'carriedOut' : 'alsoDone'),
          wayOf: toWhatCame,
          grip: grip,
        ),
    ];
    final further = [
      for (final (at, one) in others.indexed)
        (Cuts? grip) => _Other(
          one,
          foot: asked != null && at == 0 && !one.isShared ? counted : null,
          grip: grip,
        ),
      if (known.may && known.sharing == null)
        (Cuts? grip) => AsyncSection<Json>(
          called: t('between'),
          grip: grip,
          rows: 2,
          load: _sharing,
          builder: (context, answer) => rowsOf(answer['data']).isEmpty
              ? Tile(title: t('between'), grip: grip, child: ProseText(t('noneBetween')))
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    for (final one in rowsOf(answer['data'])) _Other(_between(context, one)),
                  ],
                ),
        ),
    ];

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      final beside = [...followed, ...further];

      return beside.isEmpty
          ? lead(null)
          : Sides([
              lead(null),
              for (final (at, one) in beside.indexed) at.isEven ? Aside(one(null)) : one(null),
            ]);
    }
    // In a hand what waits for a decision comes before what is done.
    final rest = [...further, ...followed];
    final isHeld = rest.isNotEmpty && Gripping.isFor(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isHeld) Gripping(above: lead, below: rest.first) else lead(null),
        for (final one in rest.skip(isHeld ? 1 : 0)) one(null),
      ],
    );
  }

  /// What cannot wait stands first: who should rest, then work that lies on one desk while another is free, then the
  /// order of the server.
  Iterable<Json> _weighed(List<Json> rows) {
    bool isKind(Json one, String code) => mapOf(one['kind'])['code'] == code;

    return [
      ...rows.where((one) => isKind(one, 'hold')),
      ...rows.where((one) => isKind(one, 'move_work')),
      ...rows.where((one) => !isKind(one, 'hold') && !isKind(one, 'move_work')),
    ];
  }

  _Advice _here(BuildContext context, OfficeSubject office, Json one, bool may) {
    // The form the advice means, where this app has its page, and else the page of the employee.
    final form = _way(context, one['form'], office.desk.office);
    final own = may && one['form'] != null ? _person(context, office, one['who']) : null;

    return (
      kind: mapOf(one['kind']),
      whom: [
        for (final who in [one['who'], ?one['with']])
          (who: who, at: null, open: _person(context, office, who)),
      ],
      join: joinOf(one),
      because: rowsOf(one['because']),
      label: form == null && own == null
          ? null
          : qualitySay(
              Strings.of(context),
              'advice.ways.${form == null ? 'employee' : mapOf(one['kind'])['code']}',
            ),
      way: form ?? own,
      isShared: false,
    );
  }

  _Advice _between(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String officeName(Object? id) {
      final its = filters.workforce.offices.where((one) => one['id'] == id).firstOrNull;

      return its == null
          ? qualitySay(strings, 'advice.anOffice')
          : inLanguage(strings, its['name'], its['name_ar']) ?? '';
    }

    return (
      kind: mapOf(one['kind']),
      whom: [
        for (final its in rowsOf(one['staff']))
          (who: its['who'], at: officeName(its['office_id']), open: null),
      ],
      join: null,
      because: [
        {
          'key': 'offices_with_little_work',
          'count': one['orders'],
          'en': one['en'],
          'ar': one['ar'],
        },
      ],
      label: qualitySay(strings, 'advice.ways.share'),
      way: _way(context, one['form'], null),
      isShared: true,
    );
  }

  VoidCallback? _person(BuildContext context, OfficeSubject office, Object? who) =>
      _way(context, mapOf(who)['to'], office.desk.office);

  VoidCallback? _way(BuildContext context, Object? link, int? office) {
    if (link is! String) return null;
    final own = link.contains('office=') ? '' : '${link.contains('?') ? '&' : '?'}office=$office';

    return workforceLink(context, '$link$own', auth: auth, filters: filters);
  }
}

/// What is advised first, or that nothing is.
class _Lead extends StatelessWidget {
  const _Lead(this.one, {required this.title, required this.foot, this.grip});

  final _Advice? one;
  final String title;
  final String foot;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: title,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final said = ProseText(
          foot,
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Text(
              one == null ? qualitySay(strings, 'advice.none') : saidIn(strings, one!.kind) ?? '',
              style: FigureSize.high.words(context),
            ),
            if (one case final advice?) ...[
              AdviceDrawn(advice.whom, because: advice.because, join: advice.join, isLarge: true),
              if (advice.way != null)
                Act(
                  advice.label ?? '',
                  kind: ActKind.main,
                  isWide: true,
                  after: Signs.onward,
                  onPressed: advice.way,
                ),
            ],
            if (grip case final cut?) AboveGrip(cut, child: said) else said,
          ],
        );
      },
    ),
  );
}

/// The one a history led here for, with what spoke for it then and the way to what came of it.
class _WasDone extends StatelessWidget {
  const _WasDone(this.one, {required this.openOf, required this.foot, this.way, this.grip});

  /// What the office and those beside it have no advice about now.
  final String foot;

  final Json one;
  final VoidCallback? Function(Object? who) openOf;
  final VoidCallback? way;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: qualitySay(Strings.of(context), 'advice.carriedOut'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                ProseText(saidIn(strings, one['did']) ?? '', style: FigureSize.high.words(context)),
                if (saidIn(strings, one['kind']) case final kind?) Text(kind),
                ProseText(followedBy(context, one), style: quiet),
              ],
            ),
            AdviceDrawn(
              [
                for (final who in [?one['who'], ?one['with']])
                  (who: who, at: null, open: openOf(who)),
              ],
              because: rowsOf(one['because']),
              join: joinOf(one),
              isLarge: true,
            ),
            if (foot.isNotEmpty) ProseText(foot, style: quiet),
            if (way != null || grip != null)
              AboveGrip(
                grip,
                child: way == null
                    ? null
                    : Align(
                        alignment: AlignmentDirectional.topStart,
                        child: WordLink.on(
                          qualitySay(strings, 'advice.toWhatCame'),
                          onPressed: way,
                        ),
                      ),
              ),
          ],
        );
      },
    ),
  );
}

class _Other extends StatelessWidget {
  const _Other(this.one, {this.foot, this.grip});

  /// Over how many days it was counted, where no piece over it says so.
  final String? foot;

  final _Advice one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final head = one.isShared
            ? Headline(
                qualitySay(strings, 'advice.between'),
                about: qualitySay(strings, 'advice.betweenHow'),
              )
            : Headline(saidIn(strings, one.kind) ?? '');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            AdviceDrawn(one.whom, because: one.because, join: one.join),
            if (foot case final said?)
              ProseText(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
            if (one.way != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(one.label ?? '', onPressed: one.way),
              ),
          ],
        );
      },
    ),
  );
}
