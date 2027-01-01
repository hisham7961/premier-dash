/// What the pages about papers and letters are made of on a handset: whose they are, the page one
/// record opens on, the acts it takes, and the rows, quotes and facts they are drawn with.
library;

import 'dart:io';

import 'package:flutter/foundation.dart' show listEquals;
import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/api_client.dart';
import '../../../data/advisers_repository.dart' show PortalRepository;
import '../../../data/legal_choices.dart';
import '../../../data/papers_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/records.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/choice_menu.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FewRows;
import 'document_screen.dart' show DocumentScreen;

/// Whose papers a page reads and what its reader may do with them, handed on to the pages opened
/// from it.
class Desk {
  const Desk({required this.auth, required this.filters, required this.entity});

  /// The one of a list read over every company the reader may open. It asks for the list and for
  /// nothing of any one company: a record is opened at the desk of its own (`openUnder`).
  const Desk.ofEvery({required this.auth, required this.filters}) : entity = const {};

  /// The one of an entity known only by its number, which is how a request for a decision names it.
  static Future<Desk> ofEntity(AuthController auth, FiltersController filters, int id) async {
    final entities = rowsOf((await LegalRepository(auth.api).entities())['data']);

    return Desk(
      auth: auth,
      filters: filters,
      entity: entities.firstWhere((row) => idOf(row['id']) == id, orElse: () => {'id': id}),
    );
  }

  final AuthController auth;
  final FiltersController filters;

  /// The row of `GET /legal/entities` they belong to. Nothing where they are of every company.
  final Json entity;

  bool get every => entity.isEmpty;

  int get entityId => idOf(entity['id']);

  /// Whose list is asked for: null is every company.
  int? get listed => every ? null : entityId;
  PapersRepository get papers => PapersRepository(auth.api, listed);

  String entityName(Strings strings) => legalEntityName(strings, entity);

  /// Who work of one [kind] about this entity can be given to.
  Future<List<Json>> holders(String kind, {Object? company, Object? letter}) =>
      LegalChoices(auth.api).holders(kind, entity: entityId, company: company, letter: letter);

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  /// Read by an adviser, who is answered from a list of addresses. Every other one asked for them is
  /// written down as something they tried, so a page asks for nothing else on their behalf.
  bool get fromOutside => auth.fromOutside;

  /// The companies whose books this reader has. An adviser is offered no choice among them, and has
  /// those whose accounts were opened to them.
  List<Company> get companies => fromOutside ? auth.user?.companies ?? const [] : filters.available;

  /// A part of the center is theirs to read. Always so for whoever works here; an engagement opens
  /// some parts and leaves the others closed.
  bool opens(String area) => auth.user?.engagedIn(area) ?? false;

  /// A page about the whole entity is theirs to read. To an adviser it is given by its name.
  bool opensWhole(String page) => auth.user?.opensWhole(page) ?? false;

  /// [open] where the part it leads to is open to them, and null where it is not.
  VoidCallback? into(String area, VoidCallback open) => opens(area) ? open : null;

  /// [open] where [page] is theirs on the record it leads to, and null where it is not.
  VoidCallback? intoRecord(String page, Object? id, VoidCallback open) =>
      id is num && auth.opensRecord(page, id.toInt()) ? open : null;

  /// The way to a paper on the register, for whoever may open that one.
  VoidCallback? intoPaper(BuildContext context, Object? id) => intoRecord(
    'legal.document',
    id,
    () => openPage<void>(context, DocumentScreen(desk: this, id: idOf(id))),
  );

  /// A file can be taken away. An engagement says so on its own, apart from what may be read.
  bool get mayTakeCopies => !fromOutside || _can('reports.export');

  /// Where the file of a paper on the register is fetched. An adviser from outside is given it
  /// through pages of their own, which write down under which engagement it was taken.
  String fileOf(int paper) => fromOutside
      ? PortalRepository(auth.api, entityId).paperFile(paper)
      : papers.documentFile(paper);

  /// File papers, write letters, and settle what was read off either.
  bool get mayFile => _can('legal.manage_documents');

  /// Turn something into a duty or a task.
  bool get mayOblige => _can('legal.manage_obligations');

  /// Decide how long a file is kept, and hold it.
  bool get mayKeep => _can('legal.manage_settings');
}

// ─── One record ───

typedef _Read<W> = ({Json? record, W? words, String? reason});

/// The page of one paper or one letter.
///
/// Every act answers with the record as it then stands, and that answer replaces the one on screen:
/// what was open stays open, and nothing is asked for twice.
class RecordPage<W> extends StatefulWidget {
  const RecordPage({
    super.key,
    required this.title,
    required this.load,
    required this.words,
    required this.regions,
    required this.notFound,
    required this.open,
    this.next,
    this.hasSides = false,
  });

  /// Its regions are laid in two columns (`Sides`) where the window has room for them.
  final bool hasSides;

  /// The name of the list it is from. A record's own name does not fit in a bar and heads the page.
  final String title;
  final Future<Json> Function() load;

  /// The names of the things a record is described with.
  final Future<W> Function() words;
  final List<Widget> Function(BuildContext context, Json record, W words) regions;

  /// Said where there is no such record among this entity's.
  final ({String title, String body}) notFound;

  /// The page of another record of this kind, which some acts answer with.
  final Widget Function(int id) open;

  /// The one thing to do about it now, kept within reach of a thumb. Null where there is none.
  final RecordAct? Function(BuildContext context, Json record, W words)? next;

  static RecordPageState of(BuildContext context) =>
      context.findAncestorStateOfType<RecordPageState>()!;

  @override
  State<RecordPage<W>> createState() => RecordPageState<W>();
}

class RecordPageState<W> extends State<RecordPage<W>> {
  final _section = GlobalKey<AsyncSectionState<_Read<W>>>();
  final _shown = ValueNotifier<Json?>(null);
  Json? _answered;
  W? _words;

  @override
  void dispose() {
    _shown.dispose();
    super.dispose();
  }

  Future<_Read<W>> _ask() async {
    final read = await _read();
    if (mounted) _shown.value = read.record;

    return read;
  }

  Future<_Read<W>> _read() async {
    final answered = _answered;
    _answered = null;
    if (answered != null) return (record: answered, words: _words, reason: null);

    try {
      final [record as Json, words as W] = await Future.wait<Object?>([
        widget.load(),
        widget.words(),
      ]);
      _words = words;

      return (record: record, words: words, reason: null);
    } on ApiException catch (cause) {
      // Whose record it is can be said even where the record cannot be shown.
      final withheld = mapOrNull(cause.payload['data']);
      if (cause.status == 404) return (record: null, words: _words, reason: null);
      if (cause.isForbidden && withheld?['reason'] != null && mounted) {
        final strings = Strings.of(context);

        return (
          record: null,
          words: _words,
          reason: inLanguage(strings, withheld!['reason'], withheld['reason_ar']),
        );
      }
      rethrow;
    }
  }

  /// The record as the page has it now. Null while there is none to show.
  Json? get record => _shown.value;

  Future<void> again() async => _section.currentState?.refresh();

  /// Shows what an act answered with, or opens it where it is another record.
  Future<void> take(Json answer) async {
    final here = _section.currentState?.value?.record;

    if (here != null && answer['id'] != here['id']) {
      await openPage<void>(context, widget.open(idOf(answer['id'])));
      if (mounted) await again();

      return;
    }

    _answered = answer;
    await again();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(widget.title)),
    // The page runs on behind the button at its foot, and its last line still comes to rest above it.
    extendBody: true,
    bottomNavigationBar: widget.next == null
        ? null
        : ValueListenableBuilder(
            valueListenable: _shown,
            builder: (context, record, _) => switch (record) {
              final shown? => switch (widget.next!(context, shown, _words as W)) {
                final step? => ReachBar(
                  hasSides: widget.hasSides,
                  child: ActRow([step], fill: true),
                ),
                null => const SizedBox.shrink(),
              },
              null => const SizedBox.shrink(),
            },
          ),
    body: SectionedPage(
      padding: widget.hasSides ? pageRoom(context, hasSides: true) : null,
      child: AsyncSection<_Read<W>>(
        key: _section,
        load: _ask,
        shape: const RecordShape(),
        builder: (context, read) => switch (read) {
          (:final record?, :final words?, reason: _) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: widget.regions(context, record, words),
          ),
          (record: _, words: _, reason: final closed?) => Blank(
            sign: Signs.lock,
            title: Strings.of(context)('state.forbidden'),
            body: closed,
            room: Room.page,
          ),
          _ => Blank(
            sign: Signs.search,
            title: widget.notFound.title,
            body: widget.notFound.body,
            room: Room.page,
          ),
        },
      ),
    ),
  );
}

/// A record while it is on the way: the black piece that leads it, what grips into that, and its rows.
class RecordShape extends StatelessWidget {
  const RecordShape({super.key});

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        HeldTogether(
          above: (grip) => Tile(
            rank: Rank.lead,
            grip: grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const _Ghost(width: 190, height: 18),
                const SizedBox(height: Space.two),
                const _Ghost(width: 130, height: 10),
                const SizedBox(height: Space.five),
                const _Ghost(width: 170, height: 44, radius: Corner.inner),
                const SizedBox(height: Space.five),
                const Shape(height: 10),
                const SizedBox(height: Space.five),
                AboveGrip(grip, child: const _Ghost(width: 90, height: 10)),
              ],
            ),
          ),
          below: (grip) => Tile(
            grip: grip,
            child: const Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SizedBox(height: Space.five),
                _Ghost(width: 150, height: 14),
                SizedBox(height: Space.three),
                Shape(height: 10),
                SizedBox(height: Space.two),
                _Ghost(width: 210, height: 10),
              ],
            ),
          ),
        ),
        Shape.rows(4),
      ],
    ),
  );
}

/// A shape as wide as the words that come, at the side they begin from.
class _Ghost extends StatelessWidget {
  const _Ghost({required this.width, required this.height, this.radius = Corner.mark});

  final double width;
  final double height;
  final double radius;

  @override
  Widget build(BuildContext context) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: Shape(width: width, height: height, radius: radius),
  );
}

/// The foot of a page, under which the rest of it goes away. The last of what is above it fades into the page.
class ReachBar extends StatelessWidget {
  const ReachBar({super.key, required this.child, this.onSheet = false, this.hasSides = false});

  final Widget child;

  /// The page over it has two sides, so that its foot is as wide as both.
  final bool hasSides;

  /// At the foot of a sheet it stands on the sheet's own colour.
  final bool onSheet;

  @override
  Widget build(BuildContext context) {
    final ground = onSheet ? context.shades.floating : context.shades.page;
    // As wide as the page over it.
    final aside = onSheet ? 12.0 : pageRoom(context, hasSides: hasSides).left;

    return FadingFoot(
      ground: ground,
      // As wide as it may be, whatever it holds.
      child: Padding(
        padding: EdgeInsets.fromLTRB(aside, 8, aside, 10),
        child: SizedBox(width: double.infinity, child: child),
      ),
    );
  }
}

/// What a record is called and what it is, over everything else on its page.
class RecordHead extends StatelessWidget {
  const RecordHead({super.key, required this.title, this.lines = const [], this.quiet = false});

  final String title;
  final List<String?> lines;

  /// The name is withheld, and this says so instead.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.fromLTRB(2, 2, 2, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          Semantics(
            header: true,
            child: Text(
              written(title),
              style: theme.textTheme.headlineSmall?.copyWith(
                color: quiet ? PremierColors.of(context).muted : null,
              ),
            ),
          ),
          for (final line in lines.nonNulls)
            if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}

/// Something a person can do about a record: at once, or on a sheet that asks first.
class RecordAct {
  /// [work] answers with the record as it then stands, with true where it has to be read again, or
  /// with null where nothing on the page changed.
  const RecordAct(this.label, this.work, {this.primary = false, this.quiet = false, this.short})
    : sheet = null;
  const RecordAct.asking(this.label, this.sheet, {this.primary = false, this.quiet = false})
    : work = null,
      short = null;

  final String label;

  /// What stands on its button where the piece around it says the rest. Whoever hears the page hears [label].
  final String? short;
  final Future<Object?> Function()? work;
  final Widget Function()? sheet;

  /// The one thing its page is waiting for.
  final bool primary;

  /// Seldom the answer, beside one that usually is.
  final bool quiet;

  /// The same act where it is what its page waits for.
  RecordAct get leading => switch (sheet) {
    final asks? => RecordAct.asking(label, asks, primary: true),
    null => RecordAct(label, work, primary: true),
  };
}

/// What is said of a change that waits for somebody else, from the answer to it. Null where it has
/// happened.
String? waitingFor(Strings strings, Object? answer) {
  if (answer is! Json) return null;
  final waits = mapOf(mapOf(answer['meta'])['waits']);

  return inLanguage(strings, waits['text'], waits['text_ar']);
}

/// The acts that belong together, side by side while there is room, and why one was refused beneath.
class ActRow extends StatefulWidget {
  const ActRow(this.acts, {super.key, this.fill = false, this.done});

  final List<RecordAct?> acts;

  /// What becomes of an answer on a page that is not one record. Left out, the record's page
  /// takes it.
  final Future<void> Function(Object answer)? done;

  /// The first of them is what the page is for, and runs its whole width.
  final bool fill;

  @override
  State<ActRow> createState() => _ActRowState();
}

class _ActRowState extends State<ActRow> with Acts {
  /// What was pressed, which turns until its answer is here.
  String? _pressed;

  @override
  void didUpdateWidget(ActRow old) {
    super.didUpdateWidget(old);
    // What is offered has changed, so what was refused before is no longer about any of it.
    List<String?> names(ActRow row) => [for (final act in row.acts) act?.label];
    if (!listEquals(names(old), names(widget))) refusals = const [];
  }

  Future<void> _take(Object answer) async {
    if (widget.done case final done?) return done(answer);

    final page = RecordPage.of(context);
    if (answer case final Json record) return page.take(record);

    return page.again();
  }

  Future<void> _do(RecordAct chosen) async {
    Object? answer;
    _pressed = chosen.label;

    if (chosen.work case final work?) {
      if (!await act(() async => answer = await work())) return;
    } else {
      setState(() => refusals = const []);
      answer = await showSheet<Object>(context, chosen.sheet!());
    }

    if (answer case final answered? when mounted) {
      if (waitingFor(Strings.of(context), answered) case final words?) sayDone(context, words);
      await _take(answered);
    }
  }

  @override
  Widget build(BuildContext context) {
    final acts = widget.acts.nonNulls.toList();
    if (acts.isEmpty) return const SizedBox.shrink();

    Widget button(RecordAct one, {bool wide = false}) {
      final size = Size(wide ? double.infinity : 0, wide ? 48 : 44);
      const padding = EdgeInsets.symmetric(horizontal: 16, vertical: 8);
      final isAtEdge = one.quiet && !one.primary && AboveGrip.isAround(context);
      final said = Text(
        one.short ?? one.label,
        semanticsLabel: one.short == null ? null : one.label,
        textAlign: isAtEdge ? TextAlign.start : TextAlign.center,
      );
      final words = busy && _pressed == one.label ? TurningWords(said) : said;
      final press = busy ? null : () => _do(one);

      return switch (one) {
        RecordAct(primary: true) => FilledButton(
          style: FilledButton.styleFrom(minimumSize: size, padding: padding),
          onPressed: press,
          child: words,
        ),
        // A line around it and no ground: a word that can be pressed, and never the heading of what comes after it. At
        // the foot of a piece that something grips into it begins at the edge of the text and has the arrow of a way on.
        RecordAct(quiet: true) => TextButton(
          style: TextButton.styleFrom(
            minimumSize: size,
            padding: EdgeInsets.symmetric(horizontal: isAtEdge ? 0 : 14, vertical: 8),
            side: isAtEdge ? null : BorderSide(color: context.shades.edge),
          ),
          onPressed: press,
          child: isAtEdge
              ? Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.one,
                  children: [
                    Flexible(child: words),
                    const Icon(Signs.onward, size: 16),
                  ],
                )
              : words,
        ),
        _ => OutlinedButton(
          style: OutlinedButton.styleFrom(minimumSize: size, padding: padding),
          onPressed: press,
          child: words,
        ),
      };
    }

    return Column(
      // At the foot of a page it would otherwise stand as tall as the page.
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.fill)
          for (final (index, one) in acts.indexed) ...[
            if (index > 0) const SizedBox(height: 8),
            button(one, wide: true),
          ]
        else
          Wrap(spacing: 8, runSpacing: 8, children: [for (final one in acts) button(one)]),
        if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
      ],
    );
  }
}

/// Fetches a file and hands it to the phone's own sheet, to open or to keep. The copy on this phone
/// goes with the session. Without a [name] it keeps the one it has on the server.
Future<Json?> shareFile(BuildContext context, Desk desk, String path, [String? name]) async {
  await shareDownload(context, desk.auth, path, name);

  return null;
}

/// The same for a page that is not about papers.
Future<void> shareDownload(
  BuildContext context,
  AuthController auth,
  String path, [
  String? name,
]) => shareKept(context, () => auth.downloads.fetch(path, filename: name), name);

/// Hands over the file [make] puts on this phone.
Future<void> shareKept(BuildContext context, Future<File> Function() make, [String? name]) async {
  final box = context.findRenderObject() as RenderBox?;

  try {
    final file = await make();
    await SharePlus.instance.share(
      ShareParams(
        files: [XFile(file.path)],
        fileNameOverrides: [name ?? file.uri.pathSegments.last],
        sharePositionOrigin: box == null ? null : box.localToGlobal(Offset.zero) & box.size,
      ),
    );
  } on FileSystemException catch (cause) {
    throw ApiException(status: 500, code: 'client', message: cause.message);
  }
}

// ─── What a page is drawn with ───

/// What leads a record and what grips into it: hooked into each other where the window is wide enough for it, and otherwise one
/// under the other.
class HeldTogether extends StatelessWidget {
  const HeldTogether({super.key, required this.above, required this.below});

  final Widget Function(Cuts? grip) above;

  /// Null where nothing of the page goes with its lead.
  final Widget Function(Cuts? grip)? below;

  @override
  Widget build(BuildContext context) => switch (below) {
    null => above(null),
    final under when Gripping.isFor(context) => Gripping(above: above, below: under),
    final under => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [above(null), under(null)],
    ),
  };
}

/// A part of a record, able to grip into the piece over it: its name, what is said of all of it, and what it holds.
class HeldPart extends StatelessWidget {
  const HeldPart({
    super.key,
    this.grip,
    required this.title,
    this.about,
    this.marks,
    this.rank = Rank.usual,
    required this.children,
  });

  final Cuts? grip;
  final String title;
  final String? about;

  /// How each thing in it stands, in one line under its name.
  final Widget? marks;
  final Rank rank;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Tile(
    rank: rank,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Headline(title),
                if (marks case final drawn?)
                  Align(alignment: AlignmentDirectional.centerStart, child: drawn),
              ],
            ),
          ),
          if (about case final said?)
            ProseText(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          ...children,
        ],
      ),
    ),
  );
}

/// Something to be known of a record that leads to another record.
class RecordNote extends StatelessWidget {
  const RecordNote(this.what, {super.key, this.about, this.leads, this.onOpen});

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

/// What a line opens to, one part under the other.
WidgetBuilder within(List<Widget> parts) =>
    (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: parts,
    );

/// The name that stands on the line a part was opened from, so that the part does not say it again.
class NamedAbove extends InheritedWidget {
  const NamedAbove(this.name, {super.key, required super.child});

  final String name;

  static bool says(BuildContext context, String title) =>
      context.dependOnInheritedWidgetOfExactType<NamedAbove>()?.name == title;

  @override
  bool updateShouldNotify(NamedAbove old) => old.name != name;
}

/// A part of a record under its own name: what belongs together in one card.
class Panel extends StatelessWidget {
  const Panel({
    super.key,
    required this.title,
    this.note,
    this.rows = const [],
    this.foot,
    this.most,
  });

  final String title;

  /// Said once, over the rows it is about.
  final String? note;

  /// Held apart by the room between them; the one line is under the head.
  final List<Widget> rows;

  /// What can be done about all of it.
  final Widget? foot;

  /// How many rows are in view until somebody asks for the others.
  final int? most;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isNamed = NamedAbove.says(context, title);

    return Tile(
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!isNamed || note != null)
            Padding(
              padding: EdgeInsets.fromLTRB(18, isNamed ? 0 : 16, 18, 10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 3,
                children: [
                  if (!isNamed) Headline(title),
                  if (note case final words?) ProseText(words, style: theme.textTheme.bodySmall),
                ],
              ),
            ),
          if (most case final few?)
            FewRows(rows, most: few)
          else
            for (final (at, row) in rows.indexed) ...[
              at == 0 && !isNamed ? const RowLine() : const SizedBox(height: Space.one),
              row,
            ],
          if (foot case final last?) ...[
            const SizedBox(height: Space.two),
            Padding(padding: const EdgeInsets.fromLTRB(18, 12, 18, 16), child: last),
          ],
        ],
      ),
    );
  }
}

/// The inside of a panel's row.
class PanelRow extends StatelessWidget {
  const PanelRow({super.key, required this.children, this.onTap});

  final List<Widget> children;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final body = Padding(
      padding: EdgeInsetsDirectional.fromSTEB(18, 12, onTap == null ? 18 : 14, 12),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: children,
            ),
          ),
          if (onTap != null) ...[
            const SizedBox(width: 6),
            Icon(Signs.onward, size: 20, color: PremierColors.of(context).subtle),
          ],
        ],
      ),
    );

    return onTap == null
        ? body
        : Semantics(
            button: true,
            child: InkWell(onTap: onTap, child: body),
          );
  }
}

/// Whose a line is, under what it is about: `desk.whose(strings, row)`. A list of one company has none,
/// because the company stands over all of it.
class WhoseLine extends StatelessWidget {
  const WhoseLine(this.company, {super.key});

  final String company;

  @override
  Widget build(BuildContext context) => Text(
    company,
    style: Theme.of(context).textTheme.bodySmall
        ?.copyWith(color: PremierColors.of(context).text, fontWeight: FontWeight.w500),
  );
}

/// What a reader looks for once in a while, each part behind a line that says what it comes to, so
/// that most readers need not open it.
class FoldedParts extends StatelessWidget {
  const FoldedParts(this.parts, {super.key, this.rows = false, this.foot});

  final List<({String title, String? said, List<Widget> children})> parts;

  /// What holds for all of them, in sight under the last one.
  final Widget? foot;

  /// What each part holds are rows of a panel.
  final bool rows;

  @override
  Widget build(BuildContext context) => Tile(
    padding: EdgeInsets.zero,
    child: Column(
      children: [
        for (final (index, part) in parts.indexed) ...[
          if (index > 0) const SizedBox(height: Space.one),
          // Not a storage key: whatever scrolls inside would read "open" as how far it had
          // scrolled, and fail.
          FoldedPart(
            key: ValueKey(part.title),
            title: part.title,
            said: part.said,
            rows: rows,
            children: part.children,
          ),
        ],
        if (foot case final foot?) ...[
          const RowLine(),
          Padding(padding: const EdgeInsets.fromLTRB(18, Space.three, 18, 18), child: foot),
        ],
      ],
    ),
  );
}

/// One part of a card behind the line that names it.
class FoldedPart extends StatefulWidget {
  const FoldedPart({
    super.key,
    required this.title,
    this.said,
    required this.children,
    this.inset = 18,
    this.rows = false,
    this.open = false,
    this.isSaidKept = true,
  });

  final String title;
  final String? said;
  final List<Widget> children;

  /// It stands open from the start, where what it holds is what a reader came for.
  final bool open;

  /// How far in from the edges. Nought where what holds it stands clear of them already.
  final double inset;

  /// The children are rows of a panel, which stand clear of the edges themselves.
  final bool rows;

  /// What is said of it goes on standing under its name while it is open. Not where the first thing it opens to says the same.
  final bool isSaidKept;

  @override
  State<FoldedPart> createState() => _FoldedPartState();
}

class _FoldedPartState extends State<FoldedPart> {
  late bool _isOpen = widget.open;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return ExpansionTile(
      shape: const Border(),
      collapsedShape: const Border(),
      initiallyExpanded: widget.open,
      onExpansionChanged: widget.isSaidKept ? null : (isOpen) => setState(() => _isOpen = isOpen),
      tilePadding: EdgeInsets.symmetric(horizontal: widget.inset, vertical: 2),
      childrenPadding: widget.rows
          ? EdgeInsets.zero
          : EdgeInsets.fromLTRB(widget.inset, 0, widget.inset, 14),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      title: Text(widget.title, style: theme.textTheme.titleMedium),
      subtitle: widget.said == null || (_isOpen && !widget.isSaidKept)
          ? null
          : ProseText(widget.said!, style: theme.textTheme.bodySmall),
      children: widget.children,
    );
  }
}

/// A label and what it says, on one line while both fit on it.
class Fact extends StatelessWidget {
  const Fact(this.label, this.value, {super.key, this.note, this.tone, this.quiet = false});

  final String label;
  final String value;
  final String? note;

  /// How much the note wants attention, in words that say so too.
  final Urgency? tone;

  /// The answer is that nobody recorded one, or that this reader may not see it.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: Text(label, style: theme.textTheme.bodyMedium),
            end: Text(
              value,
              style: theme.textTheme.bodyLarge?.copyWith(
                color: quiet ? PremierColors.of(context).muted : null,
              ),
            ),
          ),
          if (note case final words?)
            ProseText(
              words,
              style: theme.textTheme.bodySmall?.copyWith(
                color: toneColor(context, tone),
                fontWeight: tone == null ? null : FontWeight.w500,
              ),
            ),
        ],
      ),
    );
  }
}

/// Words out of a paper, set apart from the page's own and in the direction they were written in,
/// with the place they stand at.
class QuoteText extends StatelessWidget {
  const QuoteText(this.quote, {super.key, this.place});

  final String quote;
  final String? place;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    // The line stands at the edge the quote begins at, whichever way the page is read.
    return Directionality(
      textDirection: directionOf(quote),
      child: Container(
        margin: const EdgeInsets.only(top: 2),
        padding: const EdgeInsetsDirectional.fromSTEB(12, 2, 0, 2),
        decoration: BoxDecoration(
          border: BorderDirectional(start: BorderSide(color: context.shades.edge, width: 2)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Text(
              isolateFiguresInProse(quote),
              style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
            ),
            if (place case final words?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Directionality(
                  textDirection: Directionality.of(context),
                  child: ProseText(words, style: theme.textTheme.bodySmall),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// One thing read off a paper: what it is, what it says, the words it was read from, and what a
/// person can decide about it.
class ReadRow extends StatelessWidget {
  const ReadRow({
    super.key,
    required this.name,
    required this.passage,
    this.value,
    this.quiet = false,
    this.marks = const [],
    this.more = const [],
    this.lines = const [],
    this.acts = const [],
    this.foot,
  });

  final String name;

  /// The row that carries `quote` and where it was found.
  final Json passage;
  final String? value;
  final bool quiet;
  final List<Widget> marks;

  /// Between the words it was read from and the lines about it.
  final List<Widget> more;
  final List<String> lines;
  final List<RecordAct?> acts;

  /// What can be done about it, on a page that is not one record and takes no [acts].
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final place = placeOf(strings, passage);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(name, style: theme.textTheme.labelLarge),
          end: Wrap(spacing: 6, runSpacing: 4, children: marks),
        ),
        if (value case final said?)
          ProseText(
            said,
            style: theme.textTheme.titleMedium?.copyWith(
              color: quiet ? PremierColors.of(context).muted : null,
            ),
          ),
        if (passage['quote'] case final String quote)
          QuoteText(quote, place: aboutQuote(strings, quote, passage))
        else if (place != null)
          ProseText(place, style: theme.textTheme.bodySmall),
        ...more,
        for (final line in lines) ProseText(line, style: theme.textTheme.bodySmall),
        if (acts.nonNulls.isNotEmpty)
          Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
        if (foot case final foot?) Padding(padding: const EdgeInsets.only(top: 6), child: foot),
      ],
    );
  }
}

/// A count after the word that says what it counts, small enough to share a line.
class Counted extends StatelessWidget {
  const Counted(this.label, this.figure, {super.key, this.tone});

  final String label;
  final String figure;
  final Urgency? tone;

  @override
  Widget build(BuildContext context) => Text.rich(
    TextSpan(
      text: '$label ',
      children: [
        TextSpan(
          text: isolated(figure),
          style: TextStyle(
            color: toneColor(context, tone) ?? PremierColors.of(context).text,
            fontWeight: FontWeight.w500,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ],
    ),
    style: Theme.of(context).textTheme.bodyMedium,
  );
}

/// A few words whose weight says how much they want attention.
class SaidText extends StatelessWidget {
  const SaidText(this.said, {super.key});

  final Said said;

  @override
  Widget build(BuildContext context) => ProseText(
    said.text,
    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
      color: toneColor(context, said.tone),
      fontWeight: said.tone == null ? null : FontWeight.w500,
    ),
  );
}

/// The name of something that opens, tall enough for a thumb.
class LinkText extends StatelessWidget {
  const LinkText(this.words, {super.key, required this.onTap});

  final String words;

  /// Null where it leads nowhere for whoever reads this. The words then stand on their own.
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => onTap == null
      ? ProseText(words)
      : Align(
          alignment: AlignmentDirectional.centerStart,
          child: TextButton(
            style: TextButton.styleFrom(
              padding: EdgeInsets.zero,
              minimumSize: const Size(0, 44),
              alignment: AlignmentDirectional.centerStart,
            ),
            onPressed: onTap,
            // The arrow of every way on: a word alone does not say that it opens something.
            child: Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one,
              children: [
                Flexible(child: ProseText(words)),
                const Icon(Signs.onward, size: 16),
              ],
            ),
          ),
        );
}
