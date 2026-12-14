/// The assistant's side of the wire.
///
/// An answer is not text. It arrives as a short list of blocks from a closed vocabulary —
/// paragraph, list, figures, table, note — and the handset draws each one. Nothing the model
/// wrote is ever interpreted as markup, and no number on screen was written by a model: the
/// figures and tables are the rows the engine measured, already formatted, already carrying
/// their units.
///
/// A block type this build does not know is dropped rather than guessed at, so an older app
/// meeting a newer server shows less than it could and never shows nonsense.
library;

class AnswerBlock {
  const AnswerBlock({
    required this.type,
    this.text = '',
    this.items = const [],
    this.figures = const [],
    this.columns = const [],
    this.rows = const [],
    this.totalRows,
    this.tone,
  });

  /// 'paragraph' | 'list' | 'figures' | 'table' | 'note'.
  final String type;

  final String text;

  /// For a list block.
  final List<String> items;

  /// For a figures block: a label and the written value beside it.
  final List<({String label, String value})> figures;

  /// For a table block. `kind` is 'dimension', 'metric' or 'period', which is how a measured
  /// column is told from a named one without keeping a list of column names on the handset.
  final List<({String key, String label, String kind})> columns;

  final List<Map<String, String>> rows;

  /// How many rows the engine actually grouped, where that is known. A reader deciding on
  /// five customers is in a different position depending on whether the sixth exists or the
  /// two thousandth does.
  final int? totalRows;

  /// For a note block: 'info' | 'warning' | 'danger'.
  final String? tone;

  bool get truncated => totalRows != null && totalRows! > rows.length;

  static const vocabulary = {'paragraph', 'list', 'figures', 'table', 'note'};

  static AnswerBlock? from(Object? node) {
    if (node is! Map) return null;
    final map = node.cast<String, dynamic>();
    final type = '${map['type'] ?? ''}';

    if (!vocabulary.contains(type)) return null;

    return AnswerBlock(
      type: type,
      text: '${map['text'] ?? ''}',
      items: ((map['items'] as List?) ?? const [])
          .where((item) => item is! Map)
          .map((item) => '$item')
          .toList(),
      figures: [
        for (final item in ((map['items'] as List?) ?? const []).whereType<Map>())
          (label: '${item['label'] ?? ''}', value: '${item['value'] ?? ''}'),
      ],
      columns: [
        for (final column in ((map['columns'] as List?) ?? const []).whereType<Map>())
          (
            key: '${column['key'] ?? ''}',
            label: '${column['label'] ?? ''}',
            kind: '${column['kind'] ?? 'metric'}',
          ),
      ],
      rows: [
        for (final row in ((map['rows'] as List?) ?? const []).whereType<Map>())
          {for (final cell in row.entries) '${cell.key}': '${cell.value}'},
      ],
      totalRows: map['total_rows'] is int ? map['total_rows'] as int : null,
      tone: map['tone'] == null ? null : '${map['tone']}',
    );
  }
}

/// A record the application created and can resolve. Never a link the model invented.
class AnswerSource {
  const AnswerSource({required this.kind, required this.label, this.recordId, this.href});

  final String kind;
  final String label;
  final String? recordId;

  /// A path inside this application, or null where the kind has no screen of its own.
  final String? href;

  factory AnswerSource.from(Map<String, dynamic> map) => AnswerSource(
    kind: '${map['kind'] ?? 'record'}',
    label: '${map['label'] ?? ''}',
    recordId: map['record_id'] == null ? null : '${map['record_id']}',
    href: map['href'] == null ? null : '${map['href']}',
  );
}

class ChatMessage {
  const ChatMessage({
    required this.id,
    required this.role,
    required this.state,
    required this.content,
    required this.blocks,
    required this.sources,
    this.model,
    this.toolCalls = 0,
    this.failure,
    this.pending = false,
  });

  final int id;

  /// 'user' | 'assistant'.
  final String role;

  /// 'answered' | 'refused' | 'failed' | 'pending'.
  final String state;

  /// The reader's own words, for a user turn. An assistant turn carries blocks instead.
  final String content;

  final List<AnswerBlock> blocks;
  final List<AnswerSource> sources;

  final String? model;
  final int toolCalls;
  final String? failure;

  /// Shown optimistically while the request is in flight; replaced by the server's record.
  final bool pending;

  bool get isUser => role == 'user';

  bool get refused => state == 'refused';

  factory ChatMessage.from(Map<String, dynamic> map) => ChatMessage(
    id: map['id'] is int ? map['id'] as int : 0,
    role: '${map['role'] ?? 'assistant'}',
    state: '${map['state'] ?? 'answered'}',
    content: '${map['content'] ?? ''}',
    blocks: [for (final node in (map['blocks'] as List?) ?? const []) ?AnswerBlock.from(node)],
    sources: ((map['sources'] as List?) ?? const [])
        .whereType<Map>()
        .map((node) => AnswerSource.from(node.cast<String, dynamic>()))
        .toList(),
    model: map['model'] == null ? null : '${map['model']}',
    toolCalls: map['tool_calls'] is int ? map['tool_calls'] as int : 0,
    failure: map['failure'] == null ? null : '${map['failure']}',
  );
}

class Conversation {
  const Conversation({
    required this.id,
    required this.title,
    required this.messageCount,
    this.lastMessageAt,
    this.messages = const [],
    this.withheld = 0,
  });

  final int id;
  final String title;
  final int messageCount;
  final DateTime? lastMessageAt;
  final List<ChatMessage> messages;

  /// Earlier turns covering a company this reader no longer has access to. Counted and
  /// named, never quietly dropped: memory is re-checked against today's permissions on
  /// every read, and the reader is told when that hid something.
  final int withheld;

  factory Conversation.from(Map<String, dynamic> map, {int withheld = 0}) => Conversation(
    id: map['id'] is int ? map['id'] as int : 0,
    title: '${map['title'] ?? ''}',
    messageCount: map['message_count'] is int ? map['message_count'] as int : 0,
    lastMessageAt: DateTime.tryParse('${map['last_message_at']}')?.toUtc(),
    messages: ((map['messages'] as List?) ?? const [])
        .whereType<Map>()
        .map((node) => ChatMessage.from(node.cast<String, dynamic>()))
        .toList(),
    withheld: withheld,
  );
}

/// Whether the assistant may be used at all, and what is missing if not.
class AssistantStatus {
  const AssistantStatus({required this.ready, required this.blockers, this.privacy});

  final bool ready;

  /// Already-written sentences, in the reader's language. The handset prints them; it does
  /// not decide what counts as a blocker.
  final List<String> blockers;

  /// What the configured privacy mode means, in a sentence.
  final String? privacy;

  static const AssistantStatus unknown = AssistantStatus(ready: false, blockers: []);

  factory AssistantStatus.from(Map<String, dynamic> body) {
    final data = (body['data'] as Map?)?.cast<String, dynamic>() ?? body;
    final privacy = (data['privacy'] as Map?)?.cast<String, dynamic>();

    return AssistantStatus(
      ready: data['ready'] == true,
      blockers: ((data['blockers'] as List?) ?? const []).map((line) => '$line').toList(),
      privacy: privacy?['explained'] == null ? null : '${privacy!['explained']}',
    );
  }
}
