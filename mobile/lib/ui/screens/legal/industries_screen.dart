/// What a business does, where, and what each activity brings with it.
///
/// It leads with the requirements its own activities bring, and says beside them how many
/// activities they were read from: an activity nobody has confirmed is one no rule has read, and a
/// short list that kept quiet about it would look like a complete one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/industries_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_industries.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'activity_screen.dart';
import 'dated_records.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'industry_coverage_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'products_first.dart';

class IndustriesScreen extends StatelessWidget {
  const IndustriesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.industries,
    title: Strings.of(context)('legal.industries.title'),
    auth: auth,
    filters: filters,
    entity: true,
    follows: const {ViewPart.place, ViewPart.activity, ViewPart.day},
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () => IndustriesRepository(auth.api).scope(subject.entityId, subject.view),
        rows: 6,
        panel: true,
        builder: (context, answer) => _Business(
          answer,
          entity: subject.entityId,
          viewed: subject.viewed,
          auth: auth,
          filters: filters,
        ),
      ),
      // One company can be without products while the next one has them.
      if (auth.opens(LegalModule.products) &&
          !listOf(subject.entity['parts_off']).contains(LegalModule.products.name))
        ProductsToSeeTo(auth: auth, filters: filters, view: subject.view, entity: subject.entityId),
    ],
  );
}

class _Business extends StatelessWidget {
  const _Business(
    this.answer, {
    required this.entity,
    required this.viewed,
    required this.auth,
    required this.filters,
  });

  final Json answer;
  final int entity;

  /// Something was left out by what was chosen at the top, so an empty list is not an empty record.
  final bool viewed;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final scope = mapOf(answer['data']);
    final activities = rowsOf(scope['activities']);
    final mayWrite = auth.may('legal.manage_entities');
    // A rule reads an activity once somebody has confirmed it, so what waits for that comes first.
    final waiting = [
      if (mayWrite)
        for (final one in activities)
          if (one['standing'] == 'not_confirmed') one,
    ];
    final isMissing = mayWrite && !viewed && activities.isEmpty;
    Widget does([Cuts? grip]) =>
        _does(context, scope, activities.where((one) => !waiting.contains(one)).toList(), grip);
    final asks = waiting.isEmpty && !isMissing
        ? does
        : ([Cuts? grip]) =>
              _waits(context, scope, waiting, grip, isAll: activities.length == waiting.length);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: (grip) => _lead(context, scope, grip), below: asks)
        else ...[
          _lead(context, scope, null),
          asks(),
        ],
        if (asks != does && activities.length > waiting.length) does(),
        _Requirements(answer, viewed: viewed),
        _Places(
          scope,
          entity: entity,
          auth: auth,
          onCoverage: () =>
              openPage<void>(context, IndustryCoverageScreen(auth: auth, filters: filters)),
        ),
      ],
    );
  }

  /// How many requirements what it does brings, over every requirement as a dot.
  Widget _lead(BuildContext context, Json scope, Cuts? grip) {
    final strings = Strings.of(context);
    final counts = requirementCounts(rowsOf(scope['requirements']));
    final read = rowsOf(scope['activities']).where((one) => one['standing'] != 'not_confirmed');
    final isRead = read.isNotEmpty || counts.brought > 0;
    final kinds = <(String, int, HueStep Function(Spectrum))>[
      (strings('legal.industries.brought'), counts.brought, (hues) => hues.sky),
      (strings('legal.industries.regardless'), counts.regardless, (hues) => hues.mute),
      (strings('legal.industries.open'), counts.open, (hues) => hues.amber),
      (strings('legal.industries.letOff'), counts.exempt, (hues) => hues.teal),
    ];

    return Tile(
      title: kinds.first.$1,
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            // Without one activity to read there is nothing a nought could be counted from.
            if (isRead)
              Figure(counted(counts.brought), kind: MetricKind.count, size: FigureSize.lead)
            else
              LeadWord(strings('legal.applies.columns.unknown')),
            if (isRead || counts.regardless + counts.open + counts.exempt > 0) ...[
              CountDots(
                kinds,
                unsure: const {2},
                says: [
                  for (final (name, count, _) in kinds) '$name: ${formatsOf(context).count(count)}',
                ].join(strings.isArabic ? '، ' : ', '),
              ),
              ExcludeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    for (final (name, count, hue) in kinds.skip(1))
                      Row(
                        spacing: Space.two,
                        children: [
                          HueMark(hue),
                          Expanded(child: Text(name, style: context.type.bodySmall)),
                          Figure(counted(count), kind: MetricKind.count, size: FigureSize.dense),
                        ],
                      ),
                  ],
                ),
              ),
            ],
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
                child: ProseText(
                  strings('legal.industries.readFrom', {
                    'activities': strings.plural('legal.industries.activitiesRead', read.length),
                    'places': strings.plural(
                      'legal.industries.placesRead',
                      listOf(scope['jurisdictions']).length,
                    ),
                  }),
                  style: context.type.bodySmall,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  RecordAct _record(BuildContext context, {bool isMain = false}) => RecordAct.asking(
    Strings.of(context)('legal.industries.record'),
    () => activitySheet(
      context,
      auth: auth,
      entity: entity,
      listed: rowsOf(mapOf(answer['meta'])['activities']),
    ),
    primary: isMain,
  );

  /// The activities nobody has confirmed, or that none is on record.
  Widget _waits(
    BuildContext context,
    Json scope,
    List<Json> waiting,
    Cuts? grip, {
    required bool isAll,
  }) {
    final strings = Strings.of(context);
    final isMissing = waiting.isEmpty;

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(
                  strings(isMissing ? 'legal.industries.does' : 'legal.industries.toConfirm'),
                ),
              ),
            ),
            ProseText(
              strings(isMissing ? 'legal.industries.doesNothing' : 'legal.industries.doesNote'),
              style: isMissing ? context.type.titleSmall : context.type.bodySmall,
            ),
            for (final one in waiting) _activity(context, one, isSaid: true),
            // No piece with the others follows, so what would stand in it is said here.
            if (isAll) ...[
              ?_onlyShown(context, scope),
              ActRow([_record(context, isMain: isMissing)], done: (_) => _recorded(context)),
            ],
          ],
        ),
      ),
    );
  }

  /// What the dashboard is set to show and nobody has recorded.
  Widget? _onlyShown(BuildContext context, Json scope) {
    final strings = Strings.of(context);
    final onlyShown = rowsOf(mapOf(scope['dashboard'])['only_on_the_dashboard']);
    if (onlyShown.isEmpty) return null;

    return Padding(
      padding: const EdgeInsets.only(top: Space.two),
      child: ProseText(
        strings.plural('legal.industries.dashboardOnly', onlyShown.length, {
          'activities': activityNames(strings, [
            for (final one in onlyShown) one['code'],
          ], onlyShown),
        }),
        style: context.type.bodySmall,
      ),
    );
  }

  Widget _does(BuildContext context, Json scope, List<Json> rows, Cuts? grip) {
    final strings = Strings.of(context);
    final nothing = strings('legal.industries.bringsNothing');
    // What most of them agree on is said once over them, and a row speaks where it differs.
    final isUsual = rows.where((one) => whatItBrings(strings, one) == nothing).length > 2;

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Semantics(header: true, child: Headline(strings('legal.industries.does'))),
            ),
            if (rows.isEmpty)
              ProseText(strings(viewed ? 'legal.view.nothing' : 'legal.industries.doesNothing')),
            if (isUsual)
              ProseText(
                strings('legal.governance.unlessSaid', {'state': nothing}),
                style: context.type.bodySmall,
              ),
            for (final one in rows) _activity(context, one, unsaid: isUsual ? nothing : null),
            if (rows.any((one) => one['standing'] == 'not_confirmed'))
              ProseText(strings('legal.industries.doesNote'), style: context.type.bodySmall),
            ?_onlyShown(context, scope),
            if (auth.may('legal.manage_entities'))
              ActRow([_record(context)], done: (_) => _recorded(context)),
          ],
        ),
      ),
    );
  }

  /// One activity: how it stands, unless that is [isSaid] over it, and what it brings, unless that is [unsaid].
  Widget _activity(BuildContext context, Json one, {bool isSaid = false, String? unsaid}) {
    final strings = Strings.of(context);
    final brings = whatItBrings(strings, one);
    final standing = strings('legal.industries.standing.${one['standing']}');
    final news = switch (activitySignal(one['standing'])) {
      Signal.warning => News.watch,
      _ => News.calm,
    };

    return EntryRow(
      name: isolated(labelled(strings, one)),
      about: brings == unsaid ? null : brings,
      state: isSaid ? null : NewsMark(standing, news: news),
      goesOn: true,
      onTap: () => openAndReturn(
        context,
        ActivityScreen(
          auth: auth,
          filters: filters,
          entity: entity,
          code: one['code'],
          label: one['label'],
        ),
      ),
    );
  }
}

/// The duties are worked out again after a record is made, so the page may still show the ones
/// before it.
Future<void> _recorded(BuildContext context) async {
  sayDone(context, Strings.of(context)('legal.industries.form.recorded'));
  await SectionedPage.refresh(context);
}

/// Everything asked of the business: because of what it does, whatever it does, and what asks about
/// something it has not recorded. The first stands open, for it is what the page is about.
class _Requirements extends StatelessWidget {
  const _Requirements(this.answer, {required this.viewed});

  final Json answer;
  final bool viewed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final listed = rowsOf(meta['activities']);
    final requirements = rowsOf(mapOf(answer['data'])['requirements']);
    // Those nobody has settled come before those that are settled.
    List<Json> of(String group) => [
      for (final isOpen in const [true, false])
        for (final one in requirements)
          if (one['group'] == group && (one['applicability'] == 'unknown') == isOpen) one,
    ];
    final brought = of('brought_by_activity');

    Widget part(String group, List<Json> rows, {bool isOpen = false}) => rows.isEmpty
        ? EntryRow(
            name: strings('legal.industries.group.$group'),
            about: strings(viewed ? 'legal.view.nothing' : 'legal.industries.groupEmpty.$group'),
          )
        : FoldRow(
            name: strings('legal.industries.group.$group'),
            figureText: formatsOf(context).count(rows.length),
            isOpen: isOpen,
            within: (context) =>
                ShortList([for (final one in rows) _Requirement(one, listed: listed)]),
          );

    return RowPanel(
      title: strings('legal.industries.asked'),
      about: strings('legal.industries.askedNote'),
      foot: switch (inLanguage(strings, meta['note'], meta['note_ar'])) {
        final note? => Padding(
          padding: const EdgeInsets.only(bottom: Space.three),
          child: ProseText(note, style: context.type.bodySmall),
        ),
        _ => null,
      },
      children: [
        part('brought_by_activity', brought, isOpen: true),
        part('regardless', of('regardless'), isOpen: brought.isEmpty),
        // The first two say something when they are empty, and this one has nothing to say.
        if (of('asks_about_another_activity') case final rows when rows.isNotEmpty)
          part('asks_about_another_activity', rows),
      ],
    );
  }
}

/// One requirement, open on the rules that ask for it and the exemptions that let it off. Two rules
/// for the same thing are one row that names both, and an exemption stays after it has ended.
class _Requirement extends StatelessWidget {
  const _Requirement(this.one, {required this.listed});

  final Json one;
  final List<Json> listed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final place = named(nameOf(strings, one['jurisdiction']));
    final because = listOf(one['activities']);
    final due = one['due_on'] == null ? null : formats.date('${one['due_on']}');
    String said(String key, [Map<String, Object?> args = const {}]) =>
        strings('legal.industries.$key', args);

    Widget named_(Json rule, List<String> lines) => Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          ProseText(isolated(titleOf(strings, rule) ?? ''), style: theme.textTheme.bodyLarge),
          for (final line in lines) ProseText(line, style: small),
        ],
      ),
    );

    // Whom the rule asks: by name, everybody but the named, or everybody.
    String asks(Json rule) {
      final lines = [
        if (listOf(rule['asks_for']).isNotEmpty)
          said('asksFor', {'activities': activityNames(strings, rule['asks_for'], listed)}),
        if (listOf(rule['leaves_out']).isNotEmpty)
          said('leavesOut', {'activities': activityNames(strings, rule['leaves_out'], listed)}),
      ];

      return lines.isEmpty ? said('asksEverybody') : lines.join(' ');
    }

    Widget heading(String words) => Padding(
      padding: const EdgeInsets.only(top: 4, bottom: 4),
      child: Text(words, style: theme.textTheme.labelLarge),
    );

    final applies = one['applicability'];

    return FoldRow(
      name: isolated(titleOf(strings, one) ?? ''),
      about: because.isEmpty
          ? place
          : said('because', {
              'place': place,
              'activities': activityNames(strings, because, listed),
            }),
      // That it applies is what the reader expects of a list of requirements.
      state: applies == 'yes'
          ? null
          : NewsMark(
              said('applicability.$applies'),
              news: applies == 'unknown' ? News.watch : News.calm,
            ),
      figureText: due == null ? null : isolated(due),
      under: due == null ? null : said('due'),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (applies == 'yes') NewsMark(said('applicability.yes')),
          heading(said('says')),
          for (final rule in rowsOf(one['rules']))
            named_(rule, [
              rule['in_force'] == true
                  ? said('ruleFrom', {
                      'v': named(rule['version_label']),
                      'on': formats.date('${rule['effective_from']}'),
                    })
                  : said('ruleOver', {'v': named(rule['version_label'])}),
              asks(rule),
            ]),
          if (rowsOf(one['exemptions']) case final exemptions when exemptions.isNotEmpty) ...[
            heading(said('exemptions')),
            for (final exemption in exemptions)
              named_(exemption, [
                exemption['is_full'] == true
                    ? said('exemptFull', {'scope': named(exemption['scope'])})
                    : said('exemptPart', {'scope': named(exemption['scope'])}),
                exemption['ended_on'] == null
                    ? said('exemptSince', {'on': formats.date('${exemption['effective_from']}')})
                    : said('exemptEnded', {'on': formats.date('${exemption['ended_on']}')}),
              ]),
          ],
          Pairs([
            if (one['period_start'] != null)
              (
                said('period'),
                formats.range(one['period_start'] as String?, one['period_end'] as String?) ?? '',
              ),
            (said('due'), due ?? said('dueUnknown')),
          ]),
        ],
      ),
    );
  }
}

/// The countries its rules are read from, why each is one of them, and what somebody recorded about
/// dealing with it.
class _Places extends StatelessWidget {
  const _Places(this.scope, {required this.entity, required this.auth, required this.onCoverage});

  final Json scope;
  final int entity;
  final AuthController auth;

  /// To what has been researched in every country.
  final VoidCallback onCoverage;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final markets = rowsOf(scope['markets']);
    final mayWrite = auth.may('legal.manage_entities');
    final api = IndustriesRepository(auth.api);
    final acts = RecordActs(strings);
    final coded = [
      for (final one in rowsOf(scope['activities']))
        if (one['code'] != null) one,
    ];
    String said(String key) => strings('legal.industries.$key');
    String reached(Object? way) => switch (way) {
      'market' => said('reached.market'),
      'customer_country' => said('reached.customer_country'),
      'supplier_country' => said('reached.supplier_country'),
      'crossing' => said('reached.crossing'),
      'presence' => said('reached.presence'),
      _ => said('reached.here'),
    };
    int covered(Json place) => coded
        .where(
          (one) => rowsOf(one['coverage']).any(
            (row) => row['jurisdiction_id'] == place['id'] && row['coverage'] == 'rules_approved',
          ),
        )
        .length;

    return RowPanel(
      title: said('places'),
      about: said('placesNote'),
      foot: mayWrite
          ? ActRow([
              RecordAct.asking(
                said('recordPlace'),
                () => placeSheet(context, auth: auth, entity: entity),
              ),
            ], done: (_) => _recorded(context))
          : null,
      children: [
        for (final place in rowsOf(scope['jurisdictions']))
          _place(
            context,
            place,
            through: inTurn([
              for (final way in listOf(place['reached_through'])) reached(way),
              if (listOf(place['reached_through']).isEmpty) reached(null),
            ]),
            covered: covered(place),
            of: coded.length,
          ),
        if (markets.isNotEmpty)
          FoldRow(
            name: said('placeRecords'),
            figureText: formats.count(markets.length),
            // That nobody has researched one of them is not left behind a press.
            isOpen: markets.any((fact) => fact['jurisdiction_id'] == null),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                for (final fact in markets)
                  DatedRecord(
                    fact,
                    name: countryName(strings, mapOf(fact['value'])['country']) ?? '',
                    says: reached(fact['kind']),
                    // It stands in no list of places, so this line is where a reader is told.
                    note: fact['jurisdiction_id'] == null
                        ? said('nothingHeld')
                        : named(fact['source_note']),
                    acts: [
                      if (mayWrite && fact['is_confirmed'] != true)
                        acts.confirm(
                          (body) => api.confirm(entity, idOf(fact['id']), body),
                          about: together(strings, [
                            isolated(countryName(strings, mapOf(fact['value'])['country']) ?? ''),
                            reached(fact['kind']),
                          ]),
                        ),
                      if (mayWrite && fact['effective_to'] == null)
                        acts.end(
                          (body) => api.end(entity, idOf(fact['id']), body),
                          about: together(strings, [
                            isolated(countryName(strings, mapOf(fact['value'])['country']) ?? ''),
                            reached(fact['kind']),
                          ]),
                        ),
                    ],
                    done: (_) => _recorded(context),
                  ),
              ],
            ),
          ),
        EntryRow(name: said('tabs.coverage'), goesOn: true, onTap: onCoverage),
      ],
    );
  }

  /// One country: through what it is one of them, its rules for everybody, and a dot for each of its
  /// activities, full where rules about it are approved.
  Widget _place(
    BuildContext context,
    Json place, {
    required String through,
    required int covered,
    required int of,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final said =
        '${strings('legal.industries.activitiesCovered')} ${strings('legal.industries.of', {'n': formats.count(covered), 'total': formats.count(of)})}';

    return EntryRow(
      name: isolated(nameOf(strings, place) ?? ''),
      about: together(strings, [
        through,
        strings.plural(
          'legal.industries.coverage.forEverybody',
          (place['rules_for_everybody'] as num?)?.toInt() ?? 0,
        ),
      ]),
      beneath: of == 0
          ? null
          : Row(
              spacing: Space.three,
              children: [
                Flexible(
                  child: InHue(
                    (hues) => hues.sky,
                    child: Dots(done: covered, of: of),
                  ),
                ),
                Flexible(flex: 2, child: ProseText(said, style: context.type.bodySmall)),
              ],
            ),
    );
  }
}
