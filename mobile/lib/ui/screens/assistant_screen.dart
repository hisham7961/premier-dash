/// The assistant — المساعد.
///
/// An answer is never a block of model text. It arrives as a short list of blocks from a
/// closed vocabulary and this screen draws each one by type: a paragraph, a list, the period
/// totals, the rows the engine actually measured, a note. Nothing the model wrote is ever
/// interpreted as markup, and every figure on screen was formatted by the server from a
/// measured value, so the phone and the dashboard cannot disagree about a number.
///
/// Sources are the application's own: a chip opens the record it names, and only for a kind
/// that has a screen. A model cannot put a link here.
///
/// Until the owner has configured and switched the assistant on, the composer is disabled
/// and says why — rather than taking a question nothing can answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/assistant.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'customers_screen.dart';
import 'record_detail_screens.dart';
import 'suppliers_screen.dart';

/// Everything the screen needs to open: whether the assistant may be used, and what has been
/// asked before.
typedef _Opening = ({AssistantStatus status, List<Conversation> conversations});

class AssistantScreen extends StatefulWidget {
  const AssistantScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;

  /// Carried only so a cited record opens the screen it belongs to, which needs the same
  /// period the rest of the app is looking at. The assistant itself asks the server for a
  /// range; it never reads one from here.
  final FiltersController filters;

  @override
  State<AssistantScreen> createState() => _AssistantScreenState();
}

class _AssistantScreenState extends State<AssistantScreen> {
  final _view = GlobalKey<AsyncViewState<_Opening>>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings('assistant.title'))),
      body: AsyncView<_Opening>(
        key: _view,
        load: () async {
          final status = await widget.auth.assistant.status();
          // A reader who cannot use the assistant yet still sees what was asked before.
          final conversations = await widget.auth.assistant.conversations();
          return (status: status, conversations: conversations);
        },
        builder: (context, opening, state) => ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
          children: [
            if (!opening.status.ready)
              SectionCard(
                title: strings('assistant.notReady'),
                child: Text(
                  opening.status.blockers.join(' '),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).muted),
                ),
              ),

            const SizedBox(height: 12),
            FilledButton.icon(
              onPressed: opening.status.ready ? () => _open(null) : null,
              icon: const Icon(Icons.add_comment_outlined, size: 18),
              label: Text(strings('assistant.new')),
            ),
            const SizedBox(height: 16),

            if (opening.conversations.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 24),
                child: StateBlock(
                  state: LoadState.empty,
                  title: strings('assistant.openerTitle'),
                  body: strings('assistant.openerBody'),
                ),
              )
            else
              for (final conversation in opening.conversations)
                Card(
                  child: ListTile(
                    title: Text(
                      conversation.title.isEmpty
                          ? strings('assistant.untitled')
                          : conversation.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      // The title is the reader's own first question, which may run the
                      // other way from the interface.
                      textDirection: directionOf(conversation.title),
                    ),
                    subtitle: Text(
                      strings.plural('assistant.turns', conversation.messageCount, {
                        'n': '${conversation.messageCount}',
                      }),
                    ),
                    trailing: const Icon(Icons.chevron_right_rounded),
                    onTap: () => _open(conversation.id),
                  ),
                ),
          ],
        ),
      ),
    );
  }

  Future<void> _open(int? id) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            ConversationScreen(auth: widget.auth, filters: widget.filters, conversation: id),
      ),
    );
    if (!mounted) return;
    _view.currentState?.refresh();
  }
}

/// One conversation: the turns so far, and the box to add another.
class ConversationScreen extends StatefulWidget {
  const ConversationScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.conversation,
  });

  final AuthController auth;
  final FiltersController filters;
  final int? conversation;

  @override
  State<ConversationScreen> createState() => _ConversationScreenState();
}

class _ConversationScreenState extends State<ConversationScreen> {
  final _question = TextEditingController();
  final _scroll = ScrollController();

  List<ChatMessage> _messages = const [];
  int? _id;
  int _withheld = 0;
  bool _loading = false;
  bool _sending = false;
  String? _failed;

  @override
  void initState() {
    super.initState();
    _id = widget.conversation;
    if (_id != null) _load();
  }

  @override
  void dispose() {
    _question.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final id = _id;
    if (id == null) return;

    setState(() => _loading = true);
    try {
      final conversation = await widget.auth.assistant.conversation(id);
      if (!mounted) return;
      setState(() {
        _messages = conversation.messages;
        _withheld = conversation.withheld;
        _loading = false;
        _failed = null;
      });
    } catch (cause) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _failed = '$cause';
      });
    }
  }

  Future<void> _ask() async {
    final asked = _question.text.trim();
    if (asked.length < 2 || _sending) return;

    // Shown straight away so the screen answers the tap, and replaced by the server's own
    // record of the turn when it comes back. On failure it is taken away again and the
    // words are handed back to the box, because a question that was never asked must not
    // sit in the thread looking as though it was.
    setState(() {
      _sending = true;
      _failed = null;
      _question.clear();
      _messages = [
        ..._messages,
        ChatMessage(
          id: -1,
          role: 'user',
          state: 'pending',
          content: asked,
          blocks: const [],
          sources: const [],
          pending: true,
        ),
      ];
    });
    _toBottom();

    try {
      final answer = await widget.auth.assistant.ask(question: asked, conversation: _id);
      if (!mounted) return;
      setState(() {
        _id = answer.conversation.id;
        _messages = answer.conversation.messages.isNotEmpty
            ? answer.conversation.messages
            : [..._messages.where((turn) => !turn.pending), answer.message];
        _sending = false;
      });
      _toBottom();
    } catch (cause) {
      if (!mounted) return;
      setState(() {
        _messages = _messages.where((turn) => !turn.pending).toList();
        _question.text = asked;
        _sending = false;
        _failed = '$cause';
      });
    }
  }

  Future<void> _remove() async {
    final id = _id;
    if (id == null) return;

    final strings = Strings.of(context);
    final agreed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        content: Text(strings('assistant.deleteAsk')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(true),
            style: TextButton.styleFrom(foregroundColor: Tone.negative),
            child: Text(strings('app.delete')),
          ),
        ],
      ),
    );

    if (agreed != true || !mounted) return;

    try {
      await widget.auth.assistant.remove(id);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(strings('assistant.deleted'))));
      Navigator.of(context).pop();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(strings('assistant.failed')), backgroundColor: Tone.negative),
      );
    }
  }

  void _toBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!_scroll.hasClients) return;
      _scroll.animateTo(
        _scroll.position.maxScrollExtent,
        duration: const Duration(milliseconds: 220),
        curve: Curves.easeOut,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('assistant.title')),
        actions: [
          // Only once there is something to delete. A conversation is the reader's own
          // record, and deleting it takes the turns with it rather than hiding them behind
          // a flag a later feature could read back.
          if (_id != null)
            IconButton(
              tooltip: strings('assistant.delete'),
              icon: const Icon(Icons.delete_outline_rounded, size: 20),
              onPressed: _sending ? null : _remove,
            ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator.adaptive())
                  : ListView(
                      controller: _scroll,
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                      children: [
                        if (_withheld > 0)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 12),
                            child: Text(
                              strings.plural('assistant.withheld', _withheld, {'n': '$_withheld'}),
                              style: Theme.of(context).textTheme.bodySmall
                                  ?.copyWith(color: Tone.warning),
                            ),
                          ),
                        if (_messages.isEmpty)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 36),
                            child: StateBlock(
                              state: LoadState.empty,
                              title: strings('assistant.openerTitle'),
                              body: strings('assistant.openerBody'),
                            ),
                          ),
                        for (final message in _messages)
                          _Turn(message: message, auth: widget.auth, filters: widget.filters),
                      ],
                    ),
            ),

            if (_failed != null)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Text(
                  strings('assistant.failed'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Tone.negative),
                ),
              ),

            Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: TextField(
                      controller: _question,
                      enabled: !_sending,
                      minLines: 1,
                      maxLines: 4,
                      textInputAction: TextInputAction.send,
                      onSubmitted: (_) => _ask(),
                      decoration: InputDecoration(
                        hintText: strings('assistant.placeholder'),
                        border: const OutlineInputBorder(),
                        isDense: true,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  FilledButton(
                    // The app's filled buttons are full-width by theme (`Size.fromHeight`),
                    // which beside a field means infinite width and no layout at all. Here
                    // the label sizes it and only the tap target is held to a minimum, so a
                    // longer word — or a reader at 1.5× text — still gets a whole button.
                    style: FilledButton.styleFrom(minimumSize: const Size(72, 50)),
                    onPressed: _sending ? null : _ask,
                    child: _sending
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator.adaptive(strokeWidth: 2),
                          )
                        : Text(strings('assistant.send')),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
              child: Text(
                strings('assistant.caution'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Turn extends StatelessWidget {
  const _Turn({required this.message, required this.auth, required this.filters});

  final ChatMessage message;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    if (message.isUser) {
      return Align(
        alignment: AlignmentDirectional.centerEnd,
        child: Container(
          margin: const EdgeInsets.only(bottom: 14),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          constraints: const BoxConstraints(maxWidth: 320),
          decoration: BoxDecoration(
            color: theme.colorScheme.surfaceContainerHighest,
            borderRadius: BorderRadius.circular(12),
          ),
          // The reader's own words, which may run the other way from the interface: a
          // question typed in English on an Arabic phone is laid out as English, or its
          // question mark ends up at the head of the line.
          child: Text(
            message.content,
            style: theme.textTheme.bodyMedium?.copyWith(
              color: message.pending ? colors.muted : colors.text,
            ),
            textAlign: TextAlign.start,
            textDirection: directionOf(message.content),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (message.refused)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: StatusChip(strings('assistant.refused'), tone: Tone.warning),
            ),

          for (final block in message.blocks) AnswerBlockView(block: block),

          if (message.sources.isNotEmpty) ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                for (final source in message.sources)
                  _SourceChip(source: source, auth: auth, filters: filters),
              ],
            ),
          ],

          if (message.toolCalls > 0 || message.model != null) ...[
            const SizedBox(height: 8),
            Text(
              [
                if (message.toolCalls > 0)
                  strings.plural('assistant.lookups', message.toolCalls, {
                    'n': '${message.toolCalls}',
                  }),
                if (message.model != null) message.model!,
              ].join('   '),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11.5),
            ),
          ],
        ],
      ),
    );
  }
}

/// One block, drawn by type. A type this build does not know never reaches here: the model
/// layer drops it rather than guessing.
class AnswerBlockView extends StatelessWidget {
  const AnswerBlockView({super.key, required this.block});

  final AnswerBlock block;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    switch (block.type) {
      case 'paragraph':
        return Padding(
          padding: const EdgeInsets.only(bottom: 8),
          // An answer is a record of what was said, in the language it was said in. It
          // is laid out that way even when the reader has since switched languages.
          child: Text(
            block.text,
            style: theme.textTheme.bodyMedium,
            textDirection: directionOf(block.text),
          ),
        );

      case 'list':
        return Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final item in block.items)
                Padding(
                  padding: const EdgeInsetsDirectional.only(start: 10, bottom: 4),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('•  ', style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted)),
                      Expanded(
                        child: Text(
                          item,
                          style: theme.textTheme.bodyMedium,
                          textDirection: directionOf(item),
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        );

      case 'figures':
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Wrap(
            spacing: 22,
            runSpacing: 10,
            children: [
              for (final figure in block.figures)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      figure.label,
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                    const SizedBox(height: 2),
                    _Measured(text: figure.value, style: theme.textTheme.titleMedium),
                  ],
                ),
            ],
          ),
        );

      case 'table':
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Narrow enough to lay out on a phone, so it is drawn as a table: the first
              // column takes what is left and the measured ones take exactly what they
              // need. A wider answer becomes a list of rows instead — this app does not
              // put a financial figure behind a sideways scroll, where it can be read as
              // belonging to the wrong column or missed altogether.
              if (block.columns.length <= 4)
                Table(
                  columnWidths: {
                    0: const FlexColumnWidth(),
                    for (var i = 1; i < block.columns.length; i++) i: const IntrinsicColumnWidth(),
                  },
                  defaultVerticalAlignment: TableCellVerticalAlignment.middle,
                  children: [
                    TableRow(
                      decoration: BoxDecoration(
                        border: Border(
                          bottom: BorderSide(color: colors.subtle.withValues(alpha: 0.3)),
                        ),
                      ),
                      children: [
                        for (final column in block.columns)
                          _HeadCell(
                            label: column.label,
                            metric: column.kind == 'metric',
                            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                          ),
                      ],
                    ),
                    for (final row in block.rows)
                      TableRow(
                        children: [
                          for (final column in block.columns)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 7, horizontal: 4),
                              child: column.kind == 'metric'
                                  ? Align(
                                      alignment: AlignmentDirectional.centerEnd,
                                      child: _Measured(
                                        text: row[column.key] ?? '',
                                        style: theme.textTheme.bodyMedium,
                                      ),
                                    )
                                  : Text(
                                      row[column.key] ?? '',
                                      style: theme.textTheme.bodyMedium,
                                      // A customer named in Arabic and one named in Latin
                                      // sit in the same column; each reads in its own.
                                      textDirection: directionOf(row[column.key] ?? ''),
                                    ),
                            ),
                        ],
                      ),
                  ],
                )
              else
                for (final row in block.rows) _WideRow(block: block, row: row),

              if (block.truncated)
                Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Text(
                    strings.plural('assistant.tableTruncated', block.totalRows!, {
                      'shown': '${block.rows.length}',
                      'total': '${block.totalRows}',
                    }),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                ),
            ],
          ),
        );

      case 'note':
        final tone = switch (block.tone) {
          'danger' => Tone.negative,
          'warning' => Tone.warning,
          _ => colors.muted,
        };

        return Container(
          margin: const EdgeInsets.symmetric(vertical: 6),
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(
            color: tone.withValues(alpha: 0.08),
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: tone.withValues(alpha: 0.28)),
          ),
          child: Text(
            block.text,
            style: theme.textTheme.bodySmall?.copyWith(color: tone),
            textDirection: directionOf(block.text),
          ),
        );

      default:
        return const SizedBox.shrink();
    }
  }
}

/// A figure the server measured and wrote. Left to right whichever way the page runs, with
/// digits of one width, because a currency code at the wrong end of an Arabic line reads as
/// a different convention and a figure that shifts width between turns reads as a different
/// number.
/// A column heading, aligned to the edge its figures are aligned to.
class _HeadCell extends StatelessWidget {
  const _HeadCell({required this.label, required this.metric, this.style});

  final String label;
  final bool metric;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(4, 0, 4, 6),
    child: Align(
      alignment: metric ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
      child: Text(label, style: style),
    ),
  );
}

/// One row of a table too wide for a phone: what it is, then each measured column named and
/// written under it. Longer than a table and never cropped, which is the trade this app
/// makes everywhere a figure meets a narrow screen.
class _WideRow extends StatelessWidget {
  const _WideRow({required this.block, required this.row});

  final AnswerBlock block;
  final Map<String, String> row;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final named = block.columns.where((column) => column.kind != 'metric');
    final measured = block.columns.where((column) => column.kind == 'metric');
    final title = named.map((column) => row[column.key] ?? '').where((cell) => cell.isNotEmpty);

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (title.isNotEmpty)
            Text(
              title.join(' · '),
              style: theme.textTheme.titleSmall,
              textDirection: directionOf(title.first),
            ),
          const SizedBox(height: 4),
          for (final column in measured)
            Padding(
              padding: const EdgeInsets.only(bottom: 3),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Flexible(
                    child: Text(
                      column.label,
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ),
                  const SizedBox(width: 12),
                  _Measured(text: row[column.key] ?? '', style: theme.textTheme.bodyMedium),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _Measured extends StatelessWidget {
  const _Measured({required this.text, this.style});

  final String text;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Directionality(
    textDirection: TextDirection.ltr,
    child: Text(
      text,
      style: (style ?? const TextStyle()).copyWith(
        fontFeatures: const [FontFeature.tabularFigures()],
      ),
    ),
  );
}

/// A record the application cited. Opens the screen for its kind, and is a plain label for a
/// kind that has none — never a guess at a route.
class _SourceChip extends StatelessWidget {
  const _SourceChip({required this.source, required this.auth, required this.filters});

  final AnswerSource source;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final id = int.tryParse(source.recordId ?? '');

    final open = switch (source.kind) {
      'customer' when id != null => () => _push(
        context,
        CustomerDetailScreen(auth: auth, filters: filters, id: id, title: source.label),
      ),
      'product' when id != null => () => _push(
        context,
        RecordDetailScreen.product(auth: auth, id: id, title: source.label, filters: filters),
      ),
      'supplier' when id != null => () => _push(
        context,
        SupplierDetailScreen(auth: auth, filters: filters, id: id, title: source.label),
      ),
      _ => null,
    };

    return ActionChip(
      avatar: Icon(open == null ? Icons.description_outlined : Icons.link_rounded, size: 15),
      label: Text(
        source.label,
        style: const TextStyle(fontSize: 12),
        textDirection: directionOf(source.label),
      ),
      onPressed: open,
      visualDensity: VisualDensity.compact,
    );
  }

  void _push(BuildContext context, Widget screen) {
    Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen));
  }
}
