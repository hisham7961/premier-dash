/// How one tax was worked out for one set of books and one period, step by step, and the workings
/// somebody chose to keep. One that is kept stays as it was after the books and the rules move on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/states.dart';
import '../../widgets/primitives.dart' show ProseText, isolated;
import 'choosing.dart';
import 'area_pieces.dart';

import 'compliance_pieces.dart' show LeadWord;
import 'filing_pieces.dart' show Book, bookInUse, booksOfEntity, chooseBook;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_pieces.dart';
import 'tax_working_pieces.dart';
import 'tax_working_screen.dart';

class TaxWorkingsScreen extends StatelessWidget {
  const TaxWorkingsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.kind,
    this.place,
    this.now,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The tax and the place abroad it opens on, where the tax position leads here.
  final String? kind;
  final int? place;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxPosition,
    page: 'legal.taxWorkings',
    title: Strings.of(context)('legal.taxWork.tabs.working'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    hasSides: true,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        if (desk.book case final book?)
          _Working(desk, book, kind: kind, place: place, key: ValueKey((book.key, desk.entity)))
        else ...[
          NoBooks(desk, 'legal.taxWork.tabs.working'),
          _KeptAsked(desk),
        ],
      ];
    },
  );
}

/// One of the taxes, worked out as the rules and the books stand now.
class _Working extends StatefulWidget {
  const _Working(this.desk, this.book, {super.key, this.kind, this.place});

  final TaxDesk desk;
  final Book book;
  final String? kind;
  final int? place;

  @override
  State<_Working> createState() => _WorkingState();
}

class _WorkingState extends State<_Working> {
  late String _kind = workingKinds.contains(widget.kind) ? widget.kind! : workingKinds.first;

  /// The entity's own country among the places to choose from. No place has this number.
  static const _home = 0;

  /// A registration abroad, or null for the entity's own country.
  late int? _place = widget.place;

  /// Where else it is registered for this tax in these days, as the last answer said.
  List<Json> _places = const [];

  /// The answer holds the kept ones. Until it is there, and where it cannot be had, they stand by themselves.
  bool _isAnswered = false;

  Json get _about => {'kind': _kind, ...widget.desk.about, 'place': ?_place};

  Future<Json> _ask() async {
    final asked = (_kind, _place);
    final answer = await widget.desk.api.working(_about);
    if (mounted && asked == (_kind, _place)) {
      final working = mapOf(answer['data']);
      setState(() {
        _places = rowsOf(working['places']);
        _isAnswered = true;
      });
    }

    return answer;
  }

  @override
  void didUpdateWidget(_Working old) {
    super.didUpdateWidget(old);
    // Another period may have other registrations, so it begins at home.
    if (old.desk.period.from != widget.desk.period.from) _place = null;
  }

  /// Which tax, where and out of whose books: one line of what the page is asked. Three would run on past the edge, and so
  /// the books stand under the other two there, in sight.
  Widget _scope(Strings strings) {
    final desk = widget.desk.desk;
    final books = booksOfEntity(desk);
    String said(String key) => strings('legal.taxWork.working.$key');
    String kindOf(String kind) => strings('legal.taxWork.kind.$kind');
    final places = [
      (_home, said('home')),
      for (final one in _places) (idOf(one['id']), nameOf(strings, one) ?? ''),
    ];
    // One question with a sheet of its answers.
    ScopePick pick<T>(String label, List<(T, String)> choices, T value, ValueChanged<T> choose) =>
        ScopePick(
          label: label,
          value: choices.where((one) => one.$1 == value).firstOrNull?.$2 ?? '',
          onTap: () async {
            final chosen = await showChoiceSheet<T>(
              context,
              title: label,
              value: value,
              choices: [for (final (key, name) in choices) (key, name, null)],
            );
            if (chosen != null && mounted) choose(chosen);
          },
        );

    final whose = books.length > 1
        ? pick<int>(
            strings('legal.filing.books'),
            [for (final book in books) (book.key, book.called(strings))],
            bookInUse(desk)!.key,
            (key) => chooseBook(desk, key),
          )
        : null;
    final line = [
      pick<String>(
        said('which'),
        [for (final kind in workingKinds) (kind, kindOf(kind))],
        _kind,
        (kind) => setState(() {
          _kind = kind;
          _place = null;
          _isAnswered = false;
        }),
      ),
      if (_places.isNotEmpty)
        pick<int>(
          said('where'),
          places,
          _place ?? _home,
          (place) => setState(() {
            _place = place == _home ? null : place;
            _isAnswered = false;
          }),
        ),
      if (_places.isEmpty) ?whose,
    ];

    if (line.length < 2) return ScopeLine(line);

    return LayoutBuilder(
      builder: (context, room) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 6,
        children: [
          // The longer name takes a second line in its own pick rather than one more row over the answer.
          if (MediaQuery.textScalerOf(context).scale(1) < 1.3)
            Row(
              mainAxisSize: MainAxisSize.min,
              spacing: 6,
              children: [
                ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: room.maxWidth * 0.6),
                  child: line.first,
                ),
                Flexible(child: line.last),
              ],
            )
          else
            ScopeLine(line),
          if (_places.isNotEmpty) ?whose,
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      _scope(Strings.of(context)),
      AsyncSection<Json>(
        key: ValueKey((_kind, _place)),
        rows: 6,
        panel: true,
        load: _ask,
        builder: (context, answer) => _shown(context, mapOf(answer['data'])),
      ),
      if (!_isAnswered) _KeptAsked(widget.desk),
    ],
  );

  Widget _shown(BuildContext context, Json working) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxWork.working.$key');

    // It cannot be worked out, or it is not owed here at all. Neither is a tax of nought.
    if (working['refused'] ?? working['not_applicable'] case final why?) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: gripped(
          context,
          above: (grip) => _lead(
            context,
            working,
            grip,
            answer: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                LeadWord(said(working['refused'] == null ? 'notApplicable' : 'refused')),
                ProseText(sentenceOf(strings, why) ?? '', style: context.type.bodyMedium),
              ],
            ),
          ),
          below: (grip) => _KeptAsked(widget.desk, grip: grip, isAlone: true),
        ),
      );
    }

    final parts = workingParts(context, working);
    final rules = rowsOf(working['rules']);

    return Sides([
      ...gripped(
        context,
        above: (grip) => _lead(context, working, grip, answer: (_) => WorkingAnswer(working)),
        below: widget.desk.auth.may('tax.prepare_calculations') ? _keeps : null,
      ),
      ...parts,
      if (rules.isNotEmpty) Aside(RulesBehind(rules)),
      Aside(_KeptAsked(widget.desk)),
    ]);
  }

  Widget _lead(BuildContext context, Json working, Cuts? grip, {required WidgetBuilder answer}) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              strings('legal.taxWork.kind.$_kind'),
              about: together(strings, [
                widget.desk.period.label(strings),
                if (nameOf(strings, working['place']) case final place?) isolated(place),
                ?whoseBooks(strings, widget.desk),
              ]),
            ),
            answer(context),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// To hold on to it as it stands, with what that means beside the act.
  Widget _keeps(Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String said(String key) => strings('legal.taxWork.working.$key');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(said('keep'))),
            ProseText(said('keepBody'), style: context.type.bodyMedium),
            ActRow([_keep(strings)], fill: true, done: (what) => settled(context, what)),
          ],
        );
      },
    ),
  );

  RecordAct _keep(Strings strings) {
    String said(String key) => strings('legal.taxWork.working.$key');

    return RecordAct.asking(
      said('keep'),
      () => AskSheet(
        title: said('keep'),
        body: said('keepBody'),
        action: said('keep'),
        send: (_) async {
          await widget.desk.api.keep(_about);

          return said('keepSaid');
        },
      ),
      primary: true,
    );
  }
}

/// The workings somebody kept, asked for by themselves.
class _KeptAsked extends StatelessWidget {
  const _KeptAsked(this.desk, {this.grip, this.isAlone = false});

  final TaxDesk desk;
  final Cuts? grip;

  /// It is the second piece of the page, and says so where nothing is kept.
  final bool isAlone;

  @override
  Widget build(BuildContext context) {
    final title = Strings.of(context)('legal.taxWork.working.kept');

    return AsyncSection<Json>(
      called: title,
      grip: grip,
      load: desk.api.kept,
      builder: (context, answer) {
        final kept = rowsOf(answer['data']);

        return kept.isEmpty && !isAlone
            ? const SizedBox.shrink()
            : _Kept(desk, kept, title: title, grip: grip);
      },
    );
  }
}

class _Kept extends StatelessWidget {
  const _Kept(this.desk, this.workings, {required this.title, required this.grip});

  final TaxDesk desk;
  final List<Json> workings;
  final String title;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        BesideGrip(grip, child: Headline(title)),
        if (workings.isEmpty)
          SmallWords([Strings.of(context)('legal.taxWork.working.keptNone')])
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in workings)
                EntryRow(
                  name: keptName(context, one),
                  about: keptBy(context, one),
                  goesOn: true,
                  onTap: () => openPage<void>(
                    context,
                    TaxWorkingScreen(auth: desk.auth, filters: desk.filters, id: idOf(one['id'])),
                  ),
                ),
            ],
          ),
      ],
    ),
  );
}
