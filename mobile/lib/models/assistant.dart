/// The assistant's side of the wire.
///
/// An answer is not text. It arrives as a short list of blocks from a closed vocabulary —
/// paragraph, list, figures, table, note, report, offer — and the handset draws each one. Nothing the model
/// wrote is ever interpreted as markup, and no number on screen was written by a model: the
/// figures and tables are the rows the engine measured, already formatted, already carrying
/// their units.
///
/// A block type this build does not know is dropped rather than guessed at, so an older app
/// meeting a newer server shows less than it could and never shows nonsense.
library;

import 'ask_about.dart';
import 'json.dart';
import 'papers.dart' show Json;

class AnswerBlock {
  const AnswerBlock({
    required this.type,
    this.text = '',
    this.items = const [],
    this.figures = const [],
    this.columns = const [],
    this.rows = const [],
    this.title,
    this.totalRows,
    this.tone,
    this.report,
    this.offer,
  });

  /// 'paragraph' | 'list' | 'figures' | 'table' | 'note' | 'report' | 'offer'.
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

  /// What the rows of a table are, where an answer holds the tables of several readings.
  final String? title;

  /// How many rows the engine actually grouped, where that is known. A reader deciding on
  /// five customers is in a different position depending on whether the sixth exists or the
  /// two thousandth does.
  final int? totalRows;

  /// For a note block: 'info' | 'warning' | 'danger'.
  final String? tone;

  /// For a report block: the report the Reports Centre actually ran, and what the reader may
  /// do with it. Every value in it was put there by the server from the catalogue's own
  /// definition — the key, the label, the route, the formats this reader may ask for. The model
  /// names a report; it never composes a link or a format list, and it cannot produce a file.
  final ReportOffer? report;

  /// For an offer block: a file the reader may have made, which nothing has made yet, and the one
  /// address that makes it. All of it was put there by the server.
  final Json? offer;

  bool get truncated => totalRows != null && totalRows! > rows.length;

  static const vocabulary = {'paragraph', 'list', 'figures', 'table', 'note', 'report', 'offer'};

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
      title: map['title'] is String ? map['title'] as String : null,
      totalRows: map['total_rows'] is int ? map['total_rows'] as int : null,
      tone: map['tone'] == null ? null : '${map['tone']}',
      report: type == 'report' ? ReportOffer.from(map) : null,
      offer: type == 'offer' ? map : null,
    );
  }
}

/// A report that was run, and the offers attached to it.
///
/// The buttons the handset draws from this call the same export and saved-report endpoints the
/// Reports Centre uses, as the reader's own request, so the `reports.export` permission, the
/// throttle and the audit row all still apply. Showing the card produces nothing.
class ReportOffer {
  const ReportOffer({
    required this.key,
    required this.label,
    required this.labelAr,
    required this.kind,
    required this.href,
    this.formats = const [],
    this.canExport = false,
    this.fileNeeds,
    this.canSave = false,
    this.methodology = '',
    this.methodologyAr = '',
    this.rangePreset,
    this.rangeStart,
    this.rangeEnd,
  });

  final String key;
  final String label;
  final String labelAr;

  /// 'analysis' for a grouped report, 'records' for a register of individual documents. A
  /// register's rows stay on the server, so the card says to open it rather than listing them.
  final String kind;

  /// The application's own route. Followed only when it starts with a single slash.
  final String href;

  final List<String> formats;
  final bool canExport;

  /// Why the reader cannot take it in a file, as `{en, ar}`, or null.
  final Object? fileNeeds;
  final bool canSave;
  final String methodology;
  final String methodologyAr;

  /// What the report ran under, so an export covers the period the answer describes rather
  /// than whatever the reader's filters say now.
  final String? rangePreset;
  final String? rangeStart;
  final String? rangeEnd;

  static ReportOffer? from(Map<String, dynamic> map) {
    final key = '${map['key'] ?? ''}';
    if (key.isEmpty) return null;

    final parameters = mapOf(map['parameters']);
    final range = mapOrNull(parameters['range']);

    return ReportOffer(
      key: key,
      label: '${map['label'] ?? ''}',
      labelAr: '${map['label_ar'] ?? ''}',
      kind: '${map['kind'] ?? ''}',
      href: '${map['href'] ?? ''}',
      formats: ((map['formats'] as List?) ?? const []).map((f) => '$f').toList(),
      canExport: map['can_export'] == true,
      fileNeeds: map['file_needs'],
      canSave: map['can_save'] == true,
      methodology: '${map['methodology'] ?? ''}',
      methodologyAr: '${map['methodology_ar'] ?? ''}',
      rangePreset: range?['preset'] == null ? null : '${range!['preset']}',
      rangeStart: range?['start'] == null ? null : '${range!['start']}',
      rangeEnd: range?['end'] == null ? null : '${range!['end']}',
    );
  }
}

/// A record the application created and can resolve. Never a link the model invented.
class AnswerSource {
  const AnswerSource({
    required this.kind,
    required this.label,
    this.recordId,
    this.href,
    this.entityId,
  });

  final String kind;
  final String label;
  final String? recordId;

  /// The legal entity it belongs to, where it is a legal record.
  final int? entityId;

  /// A path inside this application, or null where the kind has no screen of its own.
  final String? href;

  factory AnswerSource.from(Map<String, dynamic> map) => AnswerSource(
    kind: '${map['kind'] ?? 'record'}',
    label: '${map['label'] ?? ''}',
    recordId: map['record_id'] == null ? null : '${map['record_id']}',
    href: map['href'] == null ? null : '${map['href']}',
    entityId: map['legal_entity_id'] is int ? map['legal_entity_id'] as int : null,
  );
}

/// A file the reader attached to a conversation, as the server reports it.
///
/// Every field here is the server's own account of what it did with the file: whether it
/// could read it, what it got out of it, and anything the reader needs to be told. The
/// handset decides nothing about a file — it has not seen the bytes, and a phone that
/// guessed "probably fine" about a scan nobody could read would be guessing about whether
/// an answer covered the invoice or not.
class Attachment {
  const Attachment({
    required this.id,
    required this.name,
    required this.extension,
    required this.state,
    required this.readable,
    this.bytes = 0,
    this.rows,
    this.sheets,
    this.pages,
    this.truncated = false,
    this.detail = '',
    this.warnings = const [],
    this.failure,
    this.recognition,
  });

  final int id;
  final String name;
  final String extension;

  /// 'extracted' | 'empty' | 'no_text_layer' | 'unreadable_text' | 'unsupported' |
  /// 'too_large' | 'failed' | 'waiting' | 'quarantined' | 'withheld'. Said in [detail].
  final String state;

  /// Why nothing was read, as a code.
  final String? failure;

  /// Who recognised its words from a picture and how sure of each page, or null where they are the
  /// file's own.
  final Map<String, dynamic>? recognition;

  /// Whether anything was read out of it. A file that is not readable cannot be carried on
  /// a question: there would be nothing to carry.
  final bool readable;

  final int bytes;
  final int? rows;
  final int? sheets;
  final int? pages;

  /// Only part of the file was kept — long documents are cut at a limit, and an answer
  /// drawn from the first part of a file is not an answer about the whole of it.
  final bool truncated;

  /// The server's sentence about this file, in the reader's language. Shown as it stands.
  final String detail;

  /// Anything the reader has to be told: text in the file aimed at the assistant, a
  /// truncation, formulas with no stored value. Also the server's own words.
  final List<String> warnings;

  /// A file the reader may no longer have. It stays listed, without its name, because hiding it
  /// would leave a conversation that quietly made less sense.
  bool get withheld => state == 'withheld';

  /// Nothing has read it yet, so it is worth asking about again.
  bool get waits => state == 'waiting';

  /// The malware scan found something in it or has not looked at it yet, so it opens for nobody.
  bool get shut => state == 'quarantined' || (waits && failure != 'reading_queued');

  factory Attachment.from(Map<String, dynamic> map) => Attachment(
    id: map['id'] is int ? map['id'] as int : 0,
    name: '${map['name'] ?? ''}',
    extension: '${map['extension'] ?? ''}',
    state: '${map['state'] ?? 'failed'}',
    readable: map['readable'] == true,
    bytes: map['bytes'] is int ? map['bytes'] as int : 0,
    rows: map['rows'] is int ? map['rows'] as int : null,
    sheets: map['sheets'] is int ? map['sheets'] as int : null,
    pages: map['pages'] is int ? map['pages'] as int : null,
    truncated: map['truncated'] == true,
    detail: '${map['detail'] ?? ''}',
    warnings: ((map['warnings'] as List?) ?? const []).map((line) => '$line').toList(),
    failure: map['failure'] as String?,
    recognition: map['recognition'] is Map
        ? Map<String, dynamic>.from(map['recognition'] as Map)
        : null,
  );
}

/// What the server will accept as an attachment, and how much of it.
class AttachmentLimits {
  const AttachmentLimits({
    required this.accepted,
    required this.maxBytes,
    required this.perConversation,
    required this.perQuestion,
    required this.textRecognition,
  });

  /// Extensions without the dot, as the server lists them.
  final List<String> accepted;

  final int maxBytes;
  final int perConversation;
  final int perQuestion;

  /// Whether the server can read a photograph or a scan. Where it cannot, pictures are not among
  /// [accepted], and one that is sent all the same is refused with the reason.
  final bool textRecognition;

  static const none = AttachmentLimits(
    accepted: [],
    maxBytes: 0,
    perConversation: 0,
    perQuestion: 0,
    textRecognition: false,
  );

  bool get usable => accepted.isNotEmpty && maxBytes > 0;

  factory AttachmentLimits.from(Map<String, dynamic> map) => AttachmentLimits(
    accepted: ((map['accepted_extensions'] as List?) ?? const []).map((line) => '$line').toList(),
    maxBytes: map['max_bytes'] is int ? map['max_bytes'] as int : 0,
    perConversation: map['max_per_conversation'] is int ? map['max_per_conversation'] as int : 0,
    perQuestion: map['max_per_question'] is int ? map['max_per_question'] as int : 0,
    textRecognition: map['text_recognition'] == true,
  );
}

/// What voice can do here, as the server reports it.
///
/// Two halves, reported separately because they are not the same kind of thing.
///
/// [input] is false until the owner has approved a model that may hear confidential audio. A
/// recording cannot be minimised — nothing knows which seconds of a waveform are a customer's
/// name — so it is classified confidential outright, and protected privacy mode caps a hosted
/// provider below that. In practice this means a transcription model on the owner's own
/// hardware. Where there is none, the microphone is not offered: a control that is always
/// there and always refuses is worse than no control.
///
/// [output] needs no model and no network. Reading text already on the screen aloud happens on
/// the handset, so it is true wherever the handset has a voice for the language.
class VoiceLimits {
  const VoiceLimits({
    required this.input,
    required this.output,
    required this.maxBytes,
    required this.maxSeconds,
    required this.accepted,
    required this.confirmBeforeAsking,
  });

  final bool input;
  final bool output;
  final int maxBytes;
  final int maxSeconds;

  /// Containers the server accepts, without the dot.
  final List<String> accepted;

  /// Whether the transcript is handed to the reader rather than asked. Always true, and read
  /// from the server rather than assumed, so the screen cannot drift from the contract.
  final bool confirmBeforeAsking;

  static const none = VoiceLimits(
    input: false,
    output: false,
    maxBytes: 0,
    maxSeconds: 0,
    accepted: [],
    confirmBeforeAsking: true,
  );

  factory VoiceLimits.from(Map<String, dynamic> map) => VoiceLimits(
    input: map['input'] == true,
    output: map['output'] == true,
    maxBytes: map['max_bytes'] is int ? map['max_bytes'] as int : 0,
    // A ceiling the server did not state is not "no ceiling": fall back to the same two
    // minutes the server defaults to rather than letting a phone record without limit.
    maxSeconds: map['max_seconds'] is int ? map['max_seconds'] as int : 120,
    accepted: ((map['accepted_extensions'] as List?) ?? const []).map((line) => '$line').toList(),
    confirmBeforeAsking: map['confirm_before_asking'] != false,
  );
}

/// A spoken question as the server heard it.
class Transcript {
  const Transcript({required this.text, this.language, this.seconds, this.model});

  final String text;

  /// What the model reported hearing. Shown when it differs from the language asked for,
  /// because that is the reader's clue that it misheard the whole thing.
  final String? language;

  final double? seconds;
  final String? model;

  factory Transcript.from(Map<String, dynamic> map) => Transcript(
    text: '${map['text'] ?? ''}'.trim(),
    language: map['language'] == null ? null : '${map['language']}',
    seconds: map['seconds'] is num ? (map['seconds'] as num).toDouble() : null,
    model: map['model'] == null ? null : '${map['model']}',
  );

  bool get empty => text.isEmpty;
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
    this.answeredBy,
    this.legal,
    this.toolCalls = 0,
    this.failure,
    this.attachments = const [],
    this.askedAbout,
    this.givenAt,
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

  /// The specialist this turn was sent to, as `{agent, label, label_ar, …}`, where one was.
  final Json? answeredBy;

  /// What an answer about the law stands on, as the application recorded it. Null for an answer
  /// about anything else.
  final Json? legal;

  final int toolCalls;
  final String? failure;

  /// The files this question was about. Shown on the question, because an answer drawn
  /// partly from a document someone sent in is not the same claim as one drawn from the
  /// ledger alone, and a reader scrolling back has no other way to tell.
  final List<Attachment> attachments;

  /// What the reader was looking at when they asked, as the server resolved it.
  ///
  /// Shown on the question, not on the answer: it is part of what was asked. A reader
  /// scrolling back needs to see that "how is this selling?" came from one product's screen,
  /// which product, and over which period.
  final AskedAboutChip? askedAbout;

  /// When this turn was written, as the server sent it. An answer is kept as it was given, and its
  /// figures are those of that moment.
  final String? givenAt;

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
    answeredBy: mapOrNull(map['answered_by']),
    legal: mapOrNull(map['legal']),
    toolCalls: map['tool_calls'] is int ? map['tool_calls'] as int : 0,
    failure: map['failure'] == null ? null : '${map['failure']}',
    askedAbout: AskedAboutChip.from(map['asked_about']),
    givenAt: map['created_at'] is String ? map['created_at'] as String : null,
    attachments: ((map['attachments'] as List?) ?? const [])
        .whereType<Map>()
        .map((node) => Attachment.from(node.cast<String, dynamic>()))
        .toList(),
  );
}

class Conversation {
  const Conversation({
    required this.id,
    required this.title,
    required this.messageCount,
    this.lastMessageAt,
    this.messages = const [],
    this.attachments = const [],
    this.withheld = 0,
    this.titleWithheld = false,
  });

  final int id;
  final String title;
  final int messageCount;
  final DateTime? lastMessageAt;
  final List<ChatMessage> messages;

  /// Every file on the conversation, not only the ones carried on a given question.
  final List<Attachment> attachments;

  /// Earlier turns covering a company this reader no longer has access to. Counted and
  /// named, never quietly dropped: memory is re-checked against today's permissions on
  /// every read, and the reader is told when that hid something.
  final int withheld;

  /// Whether the title was withheld for the same reason the turns were.
  ///
  /// A title is the reader's own first question, so it names whatever they asked about. The
  /// server replaces it with null when the companies that question was asked under are no
  /// longer in scope — which is not the same as having no title, and must not read as
  /// "Untitled".
  final bool titleWithheld;

  factory Conversation.from(Map<String, dynamic> map, {int withheld = 0}) => Conversation(
    id: map['id'] is int ? map['id'] as int : 0,
    title: '${map['title'] ?? ''}',
    messageCount: map['message_count'] is int ? map['message_count'] as int : 0,
    lastMessageAt: DateTime.tryParse('${map['last_message_at']}')?.toUtc(),
    messages: ((map['messages'] as List?) ?? const [])
        .whereType<Map>()
        .map((node) => ChatMessage.from(node.cast<String, dynamic>()))
        .toList(),
    attachments: ((map['attachments'] as List?) ?? const [])
        .whereType<Map>()
        .map((node) => Attachment.from(node.cast<String, dynamic>()))
        .toList(),
    withheld: withheld,
    titleWithheld: map['title_withheld'] == true,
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
    final data = mapOrNull(body['data']) ?? body;
    final privacy = mapOrNull(data['privacy']);

    return AssistantStatus(
      ready: data['ready'] == true,
      blockers: ((data['blockers'] as List?) ?? const []).map((line) => '$line').toList(),
      privacy: privacy?['explained'] == null ? null : '${privacy!['explained']}',
    );
  }
}
