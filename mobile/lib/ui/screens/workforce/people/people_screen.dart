/// The colleagues of an office: people with an account and rights of their own, those who are here and
/// those who were.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;

import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show Acts, FormAsk, RefusalNote;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show bothAsks;
import '../../legal/paper_pieces.dart' show FoldedPart;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'staff_words.dart';

class PeopleScreen extends StatelessWidget {
  const PeopleScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.people',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final staff = StaffRepository(subject.desk);
      VoidCallback? open(Json one) => workforceLink(
        context,
        '/workforce/people/${mapOf(one['person'])['id']}?office=${subject.desk.office}',
        auth: auth,
        filters: filters,
      );

      return [
        AsyncSection<Json>(
          load: staff.people,
          shape: const LeadShape(),
          builder: (context, answer) {
            final people = rowsOf(answer['people']);
            final own = people.where((one) => listOfActs(one).contains('stand')).firstOrNull;
            Widget wall(Cuts? grip) => _Wall(
              people,
              open: open,
              takeIn: listOfActs(answer).contains('take_in') ? _takeIn(strings, staff) : null,
              isNarrowed: subject.isNarrowed,
              isQuiet: own != null,
              grip: grip,
            );

            return own == null
                ? wall(null)
                : LedPair(
                    above: wall,
                    below: (grip) => _OwnWord(own, act: standAct(strings, staff, own), grip: grip),
                  );
          },
        ),
        Tile(
          padding: EdgeInsets.zero,
          // What it holds is asked for only once it is opened.
          child: FoldedPart(
            title: peopleSay(strings, 'people.former'),
            rows: true,
            children: [
              AsyncSection<Json>(
                load: () => staff.people(isFormer: true),
                rows: 2,
                builder: (context, answer) => _former(context, strings, answer, open),
              ),
            ],
          ),
        ),
      ];
    },
  );

  Widget _former(
    BuildContext context,
    Strings strings,
    Json answer,
    VoidCallback? Function(Json one) open,
  ) {
    final people = rowsOf(answer['people']);

    return RowSides(
      18,
      child: people.isEmpty
          ? Padding(
              padding: const EdgeInsets.fromLTRB(18, 0, 18, 18),
              child: QuietLine(peopleSay(strings, 'people.noneFormer')),
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in people) ColleagueRow(one, onTap: open(one))],
            ),
    );
  }

  PageAct _takeIn(Strings strings, StaffRepository staff) => askAct(
    peopleSay(strings, 'people.takeIn'),
    body: peopleSay(strings, 'people.takeInBody'),
    mayWait: const {'title', 'title_ar', 'manager', 'from'},
    asks: () async {
      final (candidates, departments) = await (staff.candidates(), staff.departments()).wait;

      return (_) => [
        FormAsk.choice(
          'user',
          peopleSay(strings, 'people.person'),
          [
            for (final one in candidates)
              if (one['is_a_colleague'] != true)
                ('${one['id']}', namedIn(strings, one) ?? '', null),
          ],
          hint: peopleSay(strings, 'people.personHint'),
          required: true,
        ),
        ...placeAsks(strings, departments, candidates),
      ];
    },
    send: (answers) => staff.takeIn(idOf(answers['user']), placeIn(answers)),
    done: peopleSay(strings, 'people.tookIn'),
  );
}

/// Everybody of the office beside each other, under the word they said of themselves; where all of them stand alike that
/// is said once over them. The place after the last is whoever is taken in next.
class _Wall extends StatefulWidget {
  const _Wall(
    this.people, {
    required this.open,
    required this.takeIn,
    required this.isNarrowed,
    required this.isQuiet,
    this.grip,
  });

  final List<Json> people;
  final VoidCallback? Function(Json one) open;
  final PageAct? takeIn;
  final bool isNarrowed;

  /// Something else of this page is on lime.
  final bool isQuiet;
  final Cuts? grip;

  @override
  State<_Wall> createState() => _WallState();
}

class _WallState extends State<_Wall> with Acts {
  static const _order = ['available', 'busy', 'away', 'off', null];

  /// Who said the same, until the same hour.
  List<List<Json>> get _groups {
    final groups = <String, List<Json>>{};
    for (final one in widget.people) {
      (groups['${one['standing']} ${one['standing_until']}'] ??= []).add(one);
    }
    int rank(List<Json> some) {
      final at = _order.indexOf(some.first['standing'] as String?);

      return at < 0 ? _order.length : at;
    }

    return groups.values.toList()..sort((one, other) => rank(one).compareTo(rank(other)));
  }

  Future<void> _ask(PageAct act) => this.act(() async => act.form!(context));

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final groups = _groups;
        final isAlike = groups.length < 2;
        final next = switch (widget.takeIn) {
          final takeIn? => _Next(
            takeIn.label,
            isQuiet: widget.isQuiet,
            onTap: busy ? null : () => _ask(takeIn),
          ),
          null => null,
        };

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(child: Headline(strings('workforce.people.pages.people'))),
                if (widget.people.isNotEmpty)
                  Text('${widget.people.length}', style: FigureSize.lead.style(context)),
              ],
            ),
            if (isAlike && widget.people.isNotEmpty)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  Text(
                    peopleSay(strings, 'people.allOfThem'),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                  Flexible(child: StandingMark(widget.people.first)),
                ],
              ),
            if (widget.people.isEmpty)
              Text(
                peopleSay(strings, 'people.${widget.isNarrowed ? 'noneFound' : 'none'}'),
                style: context.type.titleMedium,
              ),
            if (groups.isNotEmpty)
              LayoutBuilder(
                builder: (context, room) {
                  final letters = MediaQuery.textScalerOf(context).scale(1);
                  final across = (room.maxWidth / (132 * letters)).floor().clamp(1, 6);

                  return Wrap(
                    runSpacing: Space.five,
                    children: [
                      for (final (index, some) in groups.indexed)
                        _group(
                          [
                            for (final one in some)
                              _Colleague(one, isBeside: across == 1, onTap: widget.open(one)),
                            if (index == groups.length - 1) ?next,
                          ],
                          // Where all stand alike it is said once, over them.
                          said: isAlike ? null : StandingMark(some.first),
                          across: across,
                          cell: room.maxWidth / across,
                        ),
                    ],
                  );
                },
              ),
            if (widget.people.isEmpty) ?next,
            // Whose word it is that somebody is there. It keeps to its side of what grips in.
            if (widget.people.isNotEmpty)
              Padding(
                padding: EdgeInsetsDirectional.only(end: widget.grip?.bottomEnd?.width ?? 0),
                child: Text(
                  strings('workforce.phone.people.people.note'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ),
            if (refusals.isNotEmpty) RefusalNote(refusals),
          ],
        );
      },
    ),
  );

  /// Those who stand alike under their word. In a wide window a group is as wide as it has people, so that small
  /// ones share a line; on a phone that would break the word over them.
  Widget _group(
    List<Widget> all, {
    required Widget? said,
    required int across,
    required double cell,
  }) => SizedBox(
    width: cell * (across > 2 && all.length < across ? all.length : across),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ?said,
        Wrap(
          runSpacing: Space.five,
          children: [
            for (final one in all)
              SizedBox(
                width: cell,
                child: Padding(
                  padding: const EdgeInsetsDirectional.only(end: Space.two),
                  child: one,
                ),
              ),
          ],
        ),
      ],
    ),
  );
}

/// One of them, large: the letters of their name, what they are, and their department with their part in it.
class _Colleague extends StatelessWidget {
  const _Colleague(this.one, {required this.isBeside, required this.onTap});

  final Json one;

  /// One to a line: the words stand beside the face and not under it.
  final bool isBeside;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(asSomebody(one));
    if (who == null) return const SizedBox.shrink();
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final title = inLanguage(strings, one['title'], one['title_ar']);

    final place = together(strings, [
      namedIn(strings, one['department']),
      partTold(strings, one['part']),
    ]);
    final face = WhoFace(who, size: _faceOfAll, isMarked: false, hue: context.hues.orchid);
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 2,
      children: [
        Text(isolated(who.name(strings)), style: context.type.titleSmall),
        // Whoever hears the page is told with each that this is a person; whoever sees it reads that once, in its name.
        Text(
          title ?? who.being(strings),
          semanticsLabel: title == null ? null : together(strings, [who.being(strings), title]),
          style: context.type.bodySmall,
        ),
        if (place.isNotEmpty) Text(place, style: quiet),
        if (one['reaches_the_office'] == false)
          Text(
            peopleSay(strings, 'person.noReach'),
            style: context.type.bodySmall?.copyWith(color: PremierColors.of(context).warning),
          ),
      ],
    );

    return MergeSemantics(
      child: Semantics(
        button: onTap != null,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.small),
          child: Flex(
            direction: isBeside ? Axis.horizontal : Axis.vertical,
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: isBeside ? Space.three : Space.two,
            children: [
              face,
              if (isBeside) Expanded(child: words) else words,
            ],
          ),
        ),
      ),
    );
  }
}

const double _faceOfAll = 72;

/// The place of whoever is taken in next, as large as those who are here.
class _Next extends StatelessWidget {
  const _Next(this.words, {required this.isQuiet, required this.onTap});

  final String words;
  final bool isQuiet;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Semantics(
      button: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.small),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            Container(
              width: _faceOfAll,
              height: _faceOfAll,
              decoration: bead(
                context,
                isQuiet ? null : context.shades.signal,
                corner: Corner.pill,
                edge: isQuiet ? context.shades.text3 : null,
                width: isQuiet ? 1.5 : 0,
              ),
              child: Icon(
                Signs.add,
                size: _faceOfAll * 0.36,
                color: isQuiet ? context.shades.text : context.shades.onSignal,
              ),
            ),
            Text(words, style: context.type.titleSmall),
          ],
        ),
      ),
    ),
  );
}

/// How the reader stands themselves, which nobody else can say, and where it is said.
class _OwnWord extends StatefulWidget {
  const _OwnWord(this.one, {required this.act, this.grip});

  final Json one;
  final PageAct act;
  final Cuts? grip;

  @override
  State<_OwnWord> createState() => _OwnWordState();
}

class _OwnWordState extends State<_OwnWord> with Acts {
  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(peopleSay(strings, 'people.you'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (widget.grip case final cut?) BesideGrip(cut, child: title) else title,
            if (widget.one['standing'] == null)
              Text(peopleSay(strings, 'people.youNotSaid'), style: context.type.titleMedium)
            else
              StandingMark(widget.one),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                widget.act.label,
                kind: ActKind.main,
                isUnderWay: busy,
                onPressed: busy ? null : () => act(() async => widget.act.form!(this.context)),
              ),
            ),
            if (refusals.isNotEmpty) RefusalNote(refusals),
          ],
        );
      },
    ),
  );
}

/// How somebody stands, as only they can say it: on their own page and among their colleagues.
PageAct standAct(Strings strings, StaffRepository staff, Json one) {
  String t(String key) => peopleSay(strings, 'person.$key');

  return askAct(
    t('stand'),
    body: t('standBody'),
    action: t('standSay'),
    held: {'standing': one['standing'] ?? 'available'},
    asks: () async =>
        (answers) => [
          FormAsk.choice('standing', t('stand'), [
            for (final way in const ['available', 'busy', 'away', 'off'])
              (way, peopleSay(strings, 'standing.$way'), null),
          ], required: true),
          if (answers['standing'] != 'available')
            FormAsk.day('until', t('standUntil'), hint: t('standUntilHint')),
        ],
    send: (answers) => staff.stand(
      idOf(one['id']),
      '${answers['standing']}',
      until: answers['standing'] == 'available' ? null : answers['until'] as String?,
    ),
    done: t('stood'),
  );
}

/// What somebody is in an office: their part, title, department, whom they work for and since when.
List<FormAsk> placeAsks(Strings strings, Json departments, List<Json> candidates, {int? butNot}) {
  String t(String key) => peopleSay(strings, 'person.$key');

  return [
    FormAsk.choice('part', t('part'), [
      for (final part in const ['member', 'manager', 'reviewer', 'expert'])
        (part, partTold(strings, part), null),
    ], required: true),
    ...bothAsks(strings, 'title', t('title')),
    FormAsk.choice('department', t('department'), departmentChoices(strings, departments)),
    FormAsk.choice('manager', t('manager'), [
      for (final one in candidates)
        if (one['id'] != butNot) ('${one['id']}', namedIn(strings, one) ?? '', null),
    ]),
    FormAsk.day('from', t('from')),
  ];
}

/// The answers to [placeAsks] by their names on the server.
Json placeIn(Json answers) => {
  'part': answers['part'],
  'title_en': answers['title'],
  'title_ar': answers['title_ar'],
  'department_id': int.tryParse('${answers['department']}'),
  'manager_user_id': int.tryParse('${answers['manager']}'),
  'from_on': answers['from'],
};

/// The open departments of an office, by their names.
List<(String, String, String?)> departmentChoices(Strings strings, Json answer, {int? butNot}) => [
  for (final one in rowsOf(answer['departments']))
    if (one['closed_at'] == null && one['id'] != butNot)
      ('${one['id']}', namedIn(strings, one) ?? '', staffOf(strings, one)),
];
