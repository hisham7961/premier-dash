/// What the compliance pages are made of on a handset: whose file they read, what may be done
/// there, the page one record opens on, and the rows all of it is drawn with.
library;

import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/api_client.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_form.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart' show Desk, NamedAbove, WhoseLine;

/// Whose file a compliance page reads and what its reader may do there, handed on to every page
/// opened from it.
class ComplianceDesk {
  const ComplianceDesk({
    required this.auth,
    required this.filters,
    required this.workspace,
    required this.entity,
  });

  /// The one of a page read over every company the reader may open: what is on their registers, and
  /// what is asked of them. Nothing is written there, and an entry is opened at the desk of its own.
  const ComplianceDesk.ofEvery({required this.auth, required this.filters, required this.workspace})
    : entity = const {};

  final AuthController auth;
  final FiltersController filters;

  /// `controls` or `technology`: the page of the center this one belongs to.
  final LegalModule workspace;

  /// The row of `GET /legal/entities` it is about. Nothing where it is about every company.
  final Json entity;

  bool get every => entity.isEmpty;

  int get entityId => idOf(entity['id']);

  /// What the pages of the center outside the compliance ones are opened with.
  Desk get center => every
      ? Desk.ofEvery(auth: auth, filters: filters)
      : Desk(auth: auth, filters: filters, entity: entity);

  ComplianceRepository get repository => ComplianceRepository(auth.api, every ? null : entityId);

  /// A company that does not exist yet owes nothing: what "applies" to it is what would.
  bool get planned => entity['kind'] == 'planned';

  bool can(String permission) => auth.user?.can(permission) ?? false;

  bool get mayWrite => !every && can('legal.manage_obligations');

  String entityName(Strings strings) => legalEntityName(strings, entity);

  /// Opens a page over this one. This one asks its questions again afterwards: what was changed on
  /// the other may be what it lists.
  Future<void> open(BuildContext context, Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await SectionedPage.refresh(context);
  }

  /// The same for what a [row] of a list is about. Over every company it is read under the row's own.
  Future<void> openUnder(
    BuildContext context,
    Json row,
    Widget Function(ComplianceDesk desk) page, {
    required String title,
  }) async {
    if (!every) return open(context, page(this));

    await center.openUnder(
      context,
      row,
      (found) => page(
        ComplianceDesk(auth: auth, filters: filters, workspace: workspace, entity: found.entity),
      ),
      title: title,
    );
    if (context.mounted) await SectionedPage.refresh(context);
  }

  /// Puts the questions of one form. Once it is saved, says so, asks the page's own again and
  /// hands on what the server answered.
  Future<Json?> ask(
    BuildContext context, {
    required String title,
    required List<Question> questions,
    required Future<Json> Function(Json sent) save,
    List<Json> held = const [],
    String? about,
    String? note,
    String? action,
    bool danger = false,

    /// Says what came of it, where that is more than having been saved.
    String Function(Json answer)? done,
  }) async {
    final answer = await showSheet<Json>(
      context,
      QuestionSheet(
        title: title,
        repository: repository,
        // What this reader would be refused for answering is not asked of them.
        questions: [
          for (final question in questions)
            if (question.permission == null || can(question.permission!)) question,
        ],
        held: held,
        save: save,
        about: about,
        note: note,
        action: action,
        danger: danger,
      ),
    );
    if (answer != null && context.mounted) settled(context, done?.call(answer));

    return answer;
  }

  void settled(BuildContext context, [String? words]) => settledOn(context, words).ignore();

  /// Fetches a file of this entity and hands it to the phone's own sheet, to open or to keep. The
  /// copy on this phone goes with the session.
  Future<void> share(BuildContext context, String path, String name) async {
    // iPadOS anchors the sheet to a rectangle and throws without one.
    final box = context.findRenderObject() as RenderBox?;

    try {
      final file = await auth.downloads.fetch(path, filename: name);
      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(file.path)],
          fileNameOverrides: [name],
          sharePositionOrigin: box == null ? null : box.localToGlobal(Offset.zero) & box.size,
        ),
      );
    } on FileSystemException catch (cause) {
      throw ApiException(status: 500, code: 'client', message: cause.message);
    }
  }
}

Color? signalColor(BuildContext context, Signal signal) {
  final colors = PremierColors.of(context);

  return switch (signal) {
    Signal.positive => colors.positive,
    Signal.danger => colors.negative,
    Signal.warning => colors.warning,
    Signal.info => colors.info,
    Signal.none => null,
  };
}

/// How much of a news a state of this center is.
News newsOf(Object? state) => newsOfSignal(signalOf(state));

News newsOfSignal(Signal signal) => switch (signal) {
  Signal.positive => News.good,
  Signal.danger => News.critical,
  Signal.warning => News.watch,
  Signal.info || Signal.none => News.calm,
};

/// A state in words, tinted by how much it wants attention.
class StateChip extends StatelessWidget {
  const StateChip(this.words, this.signal, {super.key});

  final String words;
  final Signal signal;

  @override
  Widget build(BuildContext context) => StatusChip(words, tone: signalColor(context, signal));
}

// ─── What may be done ───

/// One thing a person can do about what is on the page.
class PageAct {
  /// Changes something at once: the page says so, in the words [press] answers with where it has
  /// any, and asks again. A refusal is shown where the button is.
  const PageAct(this.label, Future<Object?> Function(BuildContext context) this.press)
    : form = null,
      changes = true;

  /// Hands something over, a file for instance, and changes nothing here.
  const PageAct.taking(this.label, Future<Object?> Function(BuildContext context) this.press)
    : form = null,
      changes = false;

  /// Asks first, on a sheet that shows its own refusals.
  const PageAct.asking(this.label, Future<void> Function(BuildContext context) this.form)
    : press = null,
      changes = false;

  final String label;
  final Future<Object?> Function(BuildContext context)? press;
  final Future<void> Function(BuildContext context)? form;
  final bool changes;
}

/// Asks a person to look at something again by a day, as a task of theirs. [subject] is what about,
/// as `compliance-records/12`, which stands in [area].
PageAct reviewAct(ComplianceDesk desk, Strings strings, String subject, {required Object? area}) =>
    PageAct.asking(
      strings('legal.compliance.review.ask'),
      (context) => desk.ask(
        context,
        title: strings('legal.compliance.review.ask'),
        action: strings('legal.compliance.review.ask'),
        questions: reviewQuestions(strings, area as String?),
        save: (sent) => desk.repository.askForReview(subject, sent),
      ),
    );

/// That a second person decides, who that may be, and the way to where they do it. [then] is what follows once they have.
class WhereDecided extends StatelessWidget {
  const WhereDecided(this.desk, {super.key, this.then});

  final ComplianceDesk desk;
  final PageAct? then;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(strings('legal.compliance.decision.second'), style: context.type.bodyMedium),
        Wrap(
          spacing: Space.two,
          runSpacing: Space.two,
          children: [
            Act(
              strings('legal.compliance.decision.where'),
              onPressed: () =>
                  desk.open(context, LegalModule.approvals.screen(desk.auth, desk.filters)),
            ),
            if (then case final act?) ActBar(others: [act]),
          ],
        ),
      ],
    );
  }
}

Future<PageAct?> _chosenOf(BuildContext context, List<PageAct> acts) async {
  final chosen = await showChoiceSheet<int>(
    context,
    title: Strings.of(context)('legal.compliance.actions'),
    value: null,
    choices: [for (final (index, one) in acts.indexed) (index, one.label, null)],
  );

  return chosen == null || !context.mounted ? null : acts[chosen];
}

/// Says that something was done, and asks the page's questions again. It is finished when they are answered.
Future<void> settledOn(BuildContext context, [String? words]) async {
  sayDone(context, words ?? Strings.of(context)('legal.compliance.saved'));
  await SectionedPage.refresh(context);
}

/// What may be done about one thing: the likeliest as a button and the rest behind one word, so
/// that a page is not a wall of buttons.
class ActBar extends StatefulWidget {
  const ActBar({
    super.key,
    this.first,
    this.others = const [],
    this.firm = true,
    this.isEven = false,
    this.isFolded = false,
  });

  /// Even one of them stands behind the word for what else can be done: seldom wanted, and not to be pressed by chance.
  final bool isFolded;

  /// All of them stand in one line and are as wide as each other: a yes and a no.
  final bool isEven;

  /// It speaks for the page. One of many like it, a row's own, is quieter.
  final bool firm;

  /// The one the page is waiting for. Null where nothing is.
  final PageAct? first;
  final List<PageAct> others;

  @override
  State<ActBar> createState() => _ActBarState();
}

class _ActBarState extends State<ActBar> with Acts {
  Future<void> _do(PageAct chosen) async {
    // Shut until its form is put away as well: opening it can ask the server something, and that can fail.
    if (chosen.form case final ask?) {
      await act(() async => ask(context));

      return;
    }

    // The button stays shut until the page shows what came of it: what was done is not offered again.
    await act(() async {
      final said = await chosen.press!(context);
      if (chosen.changes && mounted) await settledOn(context, said is String ? said : null);
    });
  }

  Future<void> _choose() async {
    final chosen = await _chosenOf(context, widget.others);
    if (chosen != null && mounted) await _do(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final others = widget.others;
    const padding = EdgeInsets.symmetric(horizontal: 16, vertical: 8);
    final outlined = OutlinedButton.styleFrom(minimumSize: const Size(0, 44), padding: padding);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.isEven)
          Row(
            spacing: Space.two,
            children: [
              for (final one in [?widget.first, ...others])
                Expanded(
                  child: Act(
                    one.label,
                    kind: identical(one, widget.first) ? ActKind.main : ActKind.usual,
                    isWide: true,
                    onPressed: busy ? null : () => _do(one),
                  ),
                ),
            ],
          )
        else
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (widget.first case final one?)
                if (widget.firm)
                  FilledButton(
                    style: FilledButton.styleFrom(minimumSize: const Size(0, 44), padding: padding),
                    onPressed: busy ? null : () => _do(one),
                    child: Text(one.label, textAlign: TextAlign.center),
                  )
                else
                  OutlinedButton(
                    style: outlined,
                    onPressed: busy ? null : () => _do(one),
                    child: Text(one.label, textAlign: TextAlign.center),
                  ),
              // One more is as short as the word it would be hidden behind.
              if (others.length == 1 && widget.firm && !widget.isFolded)
                OutlinedButton(
                  style: outlined,
                  onPressed: busy ? null : () => _do(others.single),
                  child: Text(others.single.label, textAlign: TextAlign.center),
                )
              else if (others.length == 1 && !widget.isFolded)
                TextButton(
                  style: TextButton.styleFrom(minimumSize: const Size(48, 44)),
                  onPressed: busy ? null : () => _do(others.single),
                  child: Text(others.single.label, textAlign: TextAlign.center),
                )
              else if (others.isNotEmpty)
                OutlinedButton(
                  style: outlined,
                  onPressed: busy ? null : _choose,
                  child: Text(strings('legal.compliance.actions')),
                ),
            ],
          ),
        if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
      ],
    );
  }
}

// ─── The page one record opens on ───

/// An ordinary page over the one it was opened from. It loads one answer and shows what is in it.
class ComplianceRecordPage extends StatefulWidget {
  const ComplianceRecordPage({
    super.key,
    required this.title,
    required this.load,
    required this.regions,
    required this.notHere,
    this.titled,
  });

  /// The name of the list it is from. A record's own name does not fit in a bar and heads the page.
  final String title;

  /// Reads that name out of the answer, for a page opened from outside the list.
  final String Function(Json answer)? titled;
  final Future<Json> Function() load;
  final List<Widget> Function(BuildContext context, Json answer) regions;

  /// Said where there is no such record among this entity's.
  final String notHere;

  @override
  State<ComplianceRecordPage> createState() => _ComplianceRecordPageState();
}

class _ComplianceRecordPageState extends State<ComplianceRecordPage> {
  late String _title = widget.title;

  Future<({Json? answer})> _ask() async {
    try {
      final answer = await widget.load();
      final title = widget.titled?.call(answer) ?? '';
      if (mounted && title.isNotEmpty && title != _title) setState(() => _title = title);

      return (answer: answer);
    } on ApiException catch (cause) {
      if (cause.status == 404) return (answer: null);
      rethrow;
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(_title)),
    body: SectionedPage(
      child: AsyncSection<({Json? answer})>(
        load: _ask,
        rows: 5,
        panel: true,
        builder: (context, read) => switch (read.answer) {
          final answer? => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: widget.regions(context, answer),
          ),
          null => Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: widget.notHere,
              body: Strings.of(context)('legal.compliance.notHereBody'),
            ),
          ),
        },
      ),
    ),
  );
}

/// What the record is called, on the black piece over what it answers, and under the name what it is and whose.
class RecordName extends StatelessWidget {
  const RecordName(this.name, {super.key, this.about = const [], this.beneath});

  final String name;

  /// A line of its own under what is said about it.
  final String? beneath;
  final List<String?> about;

  @override
  Widget build(BuildContext context) {
    final words = [
      for (final one in about.nonNulls)
        if (one.isNotEmpty) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Semantics(header: true, child: ProseText(name, style: context.type.titleLarge)),
        for (final line in [if (words.isNotEmpty) together(Strings.of(context), words), ?beneath])
          ProseText(line, style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
      ],
    );
  }
}

/// The answer of a record in a word or two, or how far its day is. It is large already and grows by a quarter at most, so
/// that no word of it is broken.
class LeadWord extends StatelessWidget {
  const LeadWord(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => MediaQuery.withClampedTextScaling(
    maxScaleFactor: 1.25,
    child: Text(
      words,
      style: FigureSize.lead
          .style(context)
          .copyWith(height: Strings.of(context).isArabic ? _twoLinesOfArabic : null),
    ),
  );

  /// A second line of Arabic keeps its dots and its tanwin clear of what hangs from the first.
  static const _twoLinesOfArabic = 1.35;
}

/// What a page is about and whose, over everything else on it.
class PageHead extends StatelessWidget {
  const PageHead({super.key, required this.title, this.lines = const []});

  final String title;
  final List<String?> lines;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.fromLTRB(2, 2, 2, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          Semantics(header: true, child: Text(title, style: theme.textTheme.headlineSmall)),
          for (final line in lines.nonNulls)
            if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}

// ─── Rows ───

/// A titled list: what it holds, one act of its own, and its rows under hairlines.
class RowsCard extends StatelessWidget {
  const RowsCard({
    super.key,
    required this.title,
    this.note,
    this.action,
    this.beside,
    this.head = const [],
    this.rows = const [],
    this.foot = const [],
    this.empty,
    this.most,
    this.rank = Rank.usual,
    this.block,
  });

  /// [Rank.signal] for the one of the page that needs somebody.
  final Rank rank;

  /// Makes a block of colour of it.
  final HueStep Function(Spectrum hues)? block;

  /// Null inside a frame that has said it already.
  final String? title;
  final String? note;

  /// One thing to do about the whole list, at the end of its heading.
  final (String, VoidCallback)? action;

  /// A round button in the line of the heading, before that.
  final Widget? beside;

  /// What stands between the heading and the first row.
  final List<Widget> head;
  final List<Widget> rows;

  /// What stands beneath the last row.
  final List<Widget> foot;

  /// Said where there are no rows.
  final String? empty;

  /// How many rows are in view until somebody asks for the others.
  final int? most;

  @override
  Widget build(BuildContext context) => Tile(
    padding: EdgeInsets.zero,
    rank: rank,
    block: block,
    child: Builder(builder: _within),
  );

  Widget _within(BuildContext context) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    // The line that opened it has said its name already, and what can be done about it then stands beneath.
    final isNamed = title != null && NamedAbove.says(context, title!);
    final shown = isNamed ? null : title;
    final clear = MediaQuery.textScalerOf(context).scale(14);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Where nothing is said over the rows there is no head, and no hollow in its place.
        if (shown != null ||
            (note ?? '').isNotEmpty ||
            head.isNotEmpty ||
            empty != null && rows.isEmpty)
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(18, 14, 10, 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (shown case final title?)
                  Row(
                    children: [
                      Expanded(child: Headline(title)),
                      ?beside,
                      if (action case (final words, final onTap)?) _EndButton(words, onTap),
                    ],
                  ),
                if (note case final words? when words.isNotEmpty)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(top: 2, end: 8),
                    child: ProseText(words, style: small),
                  ),
                for (final (at, part) in head.indexed)
                  Padding(
                    // A field's name stands on its top edge, so the first keeps clear of the words above.
                    padding: EdgeInsetsDirectional.only(top: at == 0 ? clear : 10, end: 8),
                    child: part,
                  ),
                if (empty case final words? when rows.isEmpty)
                  Padding(
                    padding: const EdgeInsetsDirectional.only(top: 6, end: 8, bottom: 2),
                    child: ProseText(words, style: theme.textTheme.bodyMedium),
                  ),
              ],
            ),
          ),
        if (most case final few?)
          FewRows(rows, most: few)
        else
          for (final (at, row) in rows.indexed) ...[
            at == 0 && shown != null ? const RowLine() : const SizedBox(height: Space.one),
            row,
          ],
        if (foot.isNotEmpty) ...[
          const RowLine(),
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 10, 18, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: foot,
            ),
          ),
        ],
        if (isNamed)
          if (action case (final words, final onTap)?)
            Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(18, 4, 18, 14),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(words, onPressed: onTap),
              ),
            ),
      ],
    );
  }
}

/// One thing to do about what stands before it on the line.
class _EndButton extends StatelessWidget {
  const _EndButton(this.words, this.onTap);

  final String words;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => TextButton(
    onPressed: onTap,
    style: TextButton.styleFrom(
      minimumSize: const Size(48, 40),
      padding: const EdgeInsets.symmetric(horizontal: 10),
    ),
    child: Text(words),
  );
}

/// What may be done about one row of a list, behind a mark at its end.
class ActsMark extends StatefulWidget {
  const ActsMark(this.acts, {super.key});

  final List<PageAct> acts;

  @override
  State<ActsMark> createState() => _ActsMarkState();
}

class _ActsMarkState extends State<ActsMark> with Acts {
  Future<void> _choose() async {
    final chosen = await _chosenOf(context, widget.acts);
    if (chosen == null || !mounted) return;
    if (chosen.form case final ask?) {
      await act(() async => ask(context));

      return;
    }

    await act(() async {
      final said = await chosen.press!(context);
      if (chosen.changes && mounted) await settledOn(context, said is String ? said : null);
    });
  }

  @override
  Widget build(BuildContext context) => IconButton(
    tooltip: Strings.of(context)('legal.compliance.actions'),
    icon: Icon(Signs.moreDown, size: 20, color: PremierColors.of(context).muted),
    onPressed: _choose,
  );
}

/// One line of a list: its name, what tells it from the others, and where it stands. One that opens
/// says so with a chevron.
class RowTile extends StatelessWidget {
  const RowTile({
    super.key,
    required this.title,
    this.company,
    this.figure,
    this.chips = const [],
    this.lines = const [],
    this.children = const [],
    this.onTap,
    this.action,
    this.acts = const [],
    this.quiet = false,
    this.isAligned = false,
  }) : assert(onTap == null || acts.length == 0);

  final String title;

  /// Whose it is, in a list of several companies.
  final String? company;

  /// What the row comes to, at the end of its first line.
  final Widget? figure;

  /// Short states, side by side under the name.
  final List<Widget> chips;

  /// Sentences and facts under those, each on a line of its own. Empty ones are left out.
  final List<String?> lines;
  final List<Widget> children;
  final VoidCallback? onTap;

  /// The one thing to do about a row that does not open.
  final (String, VoidCallback)? action;

  /// What may be done about it, behind one mark at its end. In a long list a button on every row
  /// would weigh more than what the rows say. Each of them asks first.
  final List<PageAct> acts;

  /// It has ended, or was withheld, and is read after the others.
  final bool quiet;

  /// Another row beside it leads on. The room of its mark stays free here too, so that what is drawn in each of them
  /// is measured alike.
  final bool isAligned;

  static const _mark = 18.0;
  static const _beforeMark = 4.0;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final name = ProseText(
      title,
      style: theme.textTheme.titleSmall?.copyWith(color: quiet ? colors.muted : null),
    );

    final body = Padding(
      padding: EdgeInsetsDirectional.fromSTEB(
        18,
        12,
        acts.isNotEmpty
            ? 6
            : onTap != null || action != null
            ? 12
            : isAligned
            ? 12 + _beforeMark + _mark
            : 18,
        12,
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 5,
              children: [
                // The name takes its room first: the figure stands beside it only where the name would
                // read there in two lines, and under it otherwise, whole. A `Wrap` gave the figure its
                // width first and left a counterparty ninety points of a three-hundred-and-sixty-point
                // screen, with the name running down the side of the row one word at a time.
                if (figure case final figure?)
                  NameAndFigure(least: 0, way: Directionality.of(context), children: [name, figure])
                else
                  name,
                if (company case final whose?) WhoseLine(whose),
                if (chips.isNotEmpty)
                  Wrap(
                    spacing: 8,
                    runSpacing: 5,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: chips,
                  ),
                for (final line in lines.nonNulls)
                  if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
                ...children,
              ],
            ),
          ),
          if (onTap != null) ...[
            const SizedBox(width: _beforeMark),
            Icon(Signs.onward, size: _mark, color: colors.subtle),
          ],
          if (action case (final words, final press)?) _EndButton(words, press),
          if (acts.isNotEmpty)
            IconButton(
              tooltip: Strings.of(context)('legal.compliance.actions'),
              icon: Icon(Signs.moreDown, size: 20, color: colors.muted),
              onPressed: () async {
                final chosen = await _chosenOf(context, acts);
                if (chosen != null && context.mounted) await chosen.form!(context);
              },
            ),
        ],
      ),
    );

    return onTap == null
        ? body
        : Semantics(
            button: true,
            child: InkWell(
              onTap: onTap,
              // A row of one line is as high as a finger needs it.
              child: ConstrainedBox(constraints: const BoxConstraints(minHeight: 48), child: body),
            ),
          );
  }
}

/// A label and what it says: on one line while both fit, and one over the other where they do not.
class FactRow extends StatelessWidget {
  const FactRow(this.label, {super.key, this.value, this.child, this.quiet = false});

  final String label;
  final String? value;
  final Widget? child;

  /// There is no answer, and this says why.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: FigureRow(
        start: Text(label, style: theme.textTheme.bodySmall),
        end:
            child ??
            ProseText(
              value ?? '',
              style: theme.textTheme.bodyMedium?.copyWith(
                color: quiet ? colors.muted : colors.text,
              ),
            ),
      ),
    );
  }
}

/// A line that opens something else, inside a row or a page that is about more than that.
class LinkLine extends StatelessWidget {
  const LinkLine(this.words, this.onTap, {super.key, this.below});

  final String words;
  final VoidCallback onTap;

  /// What is worth knowing about it before it is opened.
  final Widget? below;

  @override
  Widget build(BuildContext context) => Semantics(
    link: true,
    child: InkWell(
      onTap: onTap,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 44),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              spacing: Space.one,
              children: [
                Flexible(child: ProseText(words, style: context.type.labelLarge)),
                Icon(Signs.onward, size: 16, color: context.shades.text3),
              ],
            ),
            ?below,
          ],
        ),
      ),
    ),
  );
}

/// Several ways on from one row, beside one another as long as they fit.
class LinksBeside extends StatelessWidget {
  const LinksBeside(this.links, {super.key});

  final List<Widget> links;

  @override
  Widget build(BuildContext context) =>
      Wrap(spacing: 24, children: [for (final link in links) IntrinsicWidth(child: link)]);
}

/// Behind a line that says what it holds, open where [open] says so.
class Folded extends StatelessWidget {
  const Folded({
    super.key,
    required this.title,
    required this.children,
    this.subtitle,
    this.open = false,
    this.flush = false,
    this.bare = false,
  });

  final String title;
  final Widget? subtitle;
  final List<Widget> children;
  final bool open;

  /// Its children are rows of their own and run to its edges.
  final bool flush;

  /// Inside a part that keeps off the edges already.
  final bool bare;

  @override
  Widget build(BuildContext context) => ExpansionTile(
    initiallyExpanded: open,
    maintainState: true,
    shape: const Border(),
    collapsedShape: const Border(),
    expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
    tilePadding: EdgeInsets.symmetric(horizontal: bare ? 0 : 18),
    childrenPadding: flush || bare ? EdgeInsets.zero : const EdgeInsets.fromLTRB(18, 0, 18, 16),
    title: ProseText(title, style: context.type.titleSmall),
    subtitle: subtitle,
    children: children,
  );
}

/// The first few of a list, and the rest once somebody asks.
class FirstFew extends StatefulWidget {
  const FirstFew({super.key, required this.count, required this.most, required this.builder});

  final int count;
  final int most;

  /// Builds the list around how many to show and the button that shows the others.
  final Widget Function(BuildContext context, int shown, List<Widget> more) builder;

  @override
  State<FirstFew> createState() => _FirstFewState();
}

class _FirstFewState extends State<FirstFew> {
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return widget.builder(context, _all ? widget.count : widget.count.clamp(0, widget.most), [
      if (widget.count > widget.most)
        FootButton(
          _all
              ? strings('legal.compliance.showFewer')
              : strings('legal.compliance.showAll', {'n': formatsOf(context).count(widget.count)}),
          () => setState(() => _all = !_all),
          isOpen: _all,
        ),
    ]);
  }
}

/// The rows of a card under hairlines, the first [most] of them until somebody asks for the others.
///
/// Whoever uses it puts first what decides: what is late, refused or unknown is never what is folded
/// away without a word.
class FewRows extends StatelessWidget {
  const FewRows(this.rows, {super.key, required this.most, this.isUnderHead = true});

  final List<Widget> rows;
  final int most;

  /// Whether something stands over them that the one line closes off.
  final bool isUnderHead;

  @override
  Widget build(BuildContext context) => FirstFew(
    count: rows.length,
    // One row more is not worth a press.
    most: rows.length == most + 1 ? rows.length : most,
    builder: (context, shown, more) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, row) in rows.take(shown).indexed) ...[
          if (at > 0) const SizedBox(height: Space.one) else if (isUnderHead) const RowLine(),
          row,
        ],
        // The way to the others stands clear of the last row, and not behind a second line.
        if (more.isNotEmpty)
          Padding(padding: const EdgeInsets.fromLTRB(10, Space.one, 10, 6), child: more.single),
      ],
    ),
  );
}

/// How many rows the server hands over at once.
const _mostRows = 200;

/// The way to the rest of a list that arrives in parts, or how much of it is shown where there is
/// more than the server hands over.
List<Widget> restOf(
  BuildContext context, {
  required int shown,
  required int total,
  required VoidCallback onMore,
}) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return [
    if (total > shown)
      shown < _mostRows
          ? FootButton(strings('app.more'), onMore)
          : ProseText(
              strings('legal.compliance.invoice.firstOf', {
                'shown': formats.count(shown),
                'n': formats.count(total),
              }),
              style: Theme.of(context).textTheme.bodySmall,
            ),
  ];
}

/// Something to do with the list above it: more of it, or less.
class FootButton extends StatelessWidget {
  const FootButton(this.words, this.onTap, {super.key, this.after, this.isOpen});

  final String words;

  /// Null while it is being done.
  final VoidCallback? onTap;

  /// Behind the words, where they lead on.
  final IconData? after;

  /// Where it opens the rest of a list: whether that is open, in its mark and to whoever hears it.
  final bool? isOpen;

  @override
  Widget build(BuildContext context) {
    final mark = switch (isOpen) {
      true => Signs.up,
      false => Signs.down,
      null => after,
    };
    final button = TextButton(
      onPressed: onTap,
      style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8)),
      child: mark == null
          ? Text(words)
          : Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one,
              children: [
                Flexible(child: Text(words)),
                Icon(mark, size: 16),
              ],
            ),
    );

    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: isOpen == null
          ? button
          : MergeSemantics(
              child: Semantics(expanded: isOpen, child: button),
            ),
    );
  }
}

// ─── Dates ───

/// How far away a day is, in words, with a colour only when it is gone or near.
class DateDue extends StatelessWidget {
  const DateDue(this.on, {super.key, this.what, this.days, this.settled = false});

  final String on;

  /// What happens on the day, before it.
  final String? what;

  /// Whole days from today in the zone of the duty, where the server counted them.
  final int? days;

  /// Nothing waits for this date any more, so how far away it is says nothing.
  final bool settled;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final left = days ?? daysUntil(on);
    // "in 1 / day" reads as two things, so neither a date nor a number of days is broken in two.
    String whole(String words) => words.replaceAll(' ', '\u00A0');
    final far = settled
        ? null
        : switch (left) {
            0 => strings('legal.compliance.due.today'),
            < 0 => strings.plural('legal.compliance.due.daysAgo', -left),
            _ => strings.plural('legal.compliance.due.inDays', left),
          };

    return Text.rich(
      TextSpan(
        children: [
          if (what case final words? when words.isNotEmpty) TextSpan(text: '$words '),
          TextSpan(
            text: isolated(whole(formatsOf(context).date(on))),
            style: TextStyle(color: colors.text, fontWeight: FontWeight.w500),
          ),
          if (far != null)
            TextSpan(
              text: '${strings.isArabic ? '،' : ','} ${whole(far)}',
              style: TextStyle(
                fontWeight: FontWeight.w500,
                color: left < 0
                    ? colors.negative
                    : left <= 30
                    ? colors.warning
                    : null,
              ),
            ),
        ],
      ),
      style: small,
    );
  }
}

/// A day somebody has to act on: what it is, when, and how many whole days are left to it.
typedef EntryDay = ({String key, String name, String on, int left});

/// The days of one entry, the one that comes first in front. The server counts those left until it ends in the zone of the
/// duty, and its word is taken.
List<EntryDay> datesOf(Strings strings, Json record, Json kind) {
  final names = mapOf(kind['dates']);

  return [
    for (final key in EntryDates._dated)
      if (record[key] case final String on)
        (
          key: key,
          name: switch (said(strings, names[key])) {
            '' => strings('legal.compliance.date.$key'),
            final words => words,
          },
          on: on,
          left: key == 'ends_on' && record['days_left'] != null
              ? countOf(record['days_left'])
              : daysUntil(on),
        ),
  ]..sort((one, other) => one.on.compareTo(other.on));
}

/// The dates of one entry that somebody has to act on, each with what it is.
class EntryDates extends StatelessWidget {
  const EntryDates(this.record, this.kind, {super.key});

  /// Whether [record] has any: a line without words still takes its place among the others.
  static bool any(Json record) => [..._dated, 'known_at'].any((key) => record[key] != null);

  static const _dated = ['ends_on', 'due_on', 'review_on'];

  final Json record;

  /// The register's declaration, which says what it calls each of its dates.
  final Json kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final dates = [
      for (final one in datesOf(strings, record, kind))
        DateDue(one.on, what: one.name, days: one.left, settled: record['standing'] == 'ended'),
    ];

    return switch (dates) {
      [] when record['known_at'] == null => const SizedBox.shrink(),
      [] => Text(
        '${strings('legal.compliance.date.known_at')} '
        '${isolated(formatsOf(context).dateTime('${record['known_at']}'))}',
        style: small,
      ),
      _ => Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 3, children: dates),
    };
  }
}
