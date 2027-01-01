/// The platform's own fault store, as the handset reads it — V4-OPS.
///
/// Read-only on this surface, with one exception that is deliberate: triage. A fault is
/// acknowledged while somebody is standing in a warehouse being told the screen is broken, and
/// making them wait until they are at a desk is how a live problem goes unacknowledged for a day.
/// Nothing here configures a provider or touches a key — see `IntegrationVault` on the server for
/// why a handset is not where a credential is first typed.
library;

import 'json.dart';

/// The parsers this file needs that `json.dart` does not carry.
///
/// Local, and small enough to stay local: a shared `intOf` would be a fourth name for what `idOf`
/// already does for identifiers and what every other model here does inline for its own counts.
int _int(Object? raw) => raw is num ? raw.toInt() : (raw is String ? int.tryParse(raw) ?? 0 : 0);

int? _intOrNull(Object? raw) =>
    raw is num ? raw.toInt() : (raw is String ? int.tryParse(raw) : null);

/// An empty string is not a value: a route the server did not record comes back as `''` from some
/// serializers and as absent from others, and a screen must draw the same nothing for both.
String? _str(Object? raw) => raw is String && raw.isNotEmpty ? raw : null;

List<Map<String, dynamic>> _maps(Object? raw) =>
    listOf(raw).whereType<Map>().map((row) => row.cast<String, dynamic>()).toList(growable: false);

List<String> _strings(Object? raw) => listOf(raw).whereType<String>().toList(growable: false);

/// One fault, grouped by what it is rather than by when it happened.
class PlatformErrorGroup {
  const PlatformErrorGroup({
    required this.id,
    required this.surface,
    required this.kind,
    required this.title,
    required this.occurrences,
    required this.affectedUsers,
    required this.isWidespread,
    required this.state,
    required this.isRegressed,
    this.topFrame,
    this.firstSeenAt,
    this.lastSeenAt,
    this.firstSeenRelease,
    this.lastSeenRelease,
    this.stateNote,
    this.stateChangedAt,
    this.stateChangedBy,
    this.events = const <PlatformErrorEvent>[],
  });

  final int id;

  /// Where it broke: `api`, `web`, `mobile`, `worker` or `scheduler`. The server's own word, so a
  /// surface this build does not know about is shown as it came rather than as "unknown".
  final String surface;

  final String kind;

  /// Already scrubbed on the server: identifiers, figures, hostnames and names were removed before
  /// the row was stored, so this reads as a shape rather than as a record. There is nothing left
  /// here for the handset to withhold a second time.
  final String title;

  final String? topFrame;

  final int occurrences;
  final int affectedUsers;

  /// Forty occurrences by one person and forty by forty people are different problems with the
  /// same count, and the second needs somebody tonight. The server decides which this is, because
  /// a threshold two clients each carry their own copy of is a threshold they will disagree about.
  final bool isWidespread;

  final String? firstSeenAt;
  final String? lastSeenAt;
  final String? firstSeenRelease;
  final String? lastSeenRelease;

  /// `open`, `acknowledged`, `resolved` or `ignored`.
  final String state;

  /// Declared fixed and seen since. Derived by the server and carried separately, because a group
  /// that reads "resolved" while still breaking somebody's screen is the one thing the explorer
  /// exists to stop — and a client that recomputed this from two timestamps would be a second
  /// opinion about when a fault counts as returned.
  final bool isRegressed;

  final String? stateNote;
  final String? stateChangedAt;
  final String? stateChangedBy;

  /// Only on the detail read; empty on a list row.
  final List<PlatformErrorEvent> events;

  bool get isQuiet => state == 'resolved' || state == 'ignored';

  factory PlatformErrorGroup.from(Map<String, dynamic> map) => PlatformErrorGroup(
    id: _int(map['id']),
    surface: _str(map['surface']) ?? 'api',
    kind: _str(map['kind']) ?? '',
    title: _str(map['title']) ?? '',
    topFrame: _str(map['top_frame']),
    occurrences: _int(map['occurrences']),
    affectedUsers: _int(map['affected_users']),
    isWidespread: map['is_widespread'] == true,
    firstSeenAt: _str(map['first_seen_at']),
    lastSeenAt: _str(map['last_seen_at']),
    firstSeenRelease: _str(map['first_seen_release']),
    lastSeenRelease: _str(map['last_seen_release']),
    state: _str(map['state']) ?? 'open',
    isRegressed: map['has_regressed'] == true,
    stateNote: _str(map['state_note']),
    stateChangedAt: _str(map['state_changed_at']),
    stateChangedBy: _str(map['state_changed_by']),
    events: _maps(map['events']).map(PlatformErrorEvent.from).toList(growable: false),
  );
}

/// One occurrence of a fault.
class PlatformErrorEvent {
  const PlatformErrorEvent({
    required this.id,
    this.occurredAt,
    this.release,
    this.route,
    this.method,
    this.status,
    this.user,
    this.company,
    this.trace = const <String>[],
  });

  final int id;
  final String? occurredAt;
  final String? release;
  final String? route;
  final String? method;
  final int? status;

  /// Who hit it, inside the platform: the difference between a mystery and "ask them what they
  /// were doing". A different decision from sending the name OUTSIDE, which has its own switch on
  /// the web's services screen and is off by default.
  final String? user;
  final String? company;

  /// This application's own frames only. The server dropped the framework's before storing, so a
  /// trace is the path through code somebody here can change.
  final List<String> trace;

  factory PlatformErrorEvent.from(Map<String, dynamic> map) => PlatformErrorEvent(
    id: _int(map['id']),
    occurredAt: _str(map['occurred_at']),
    release: _str(map['release']),
    route: _str(map['route']),
    method: _str(map['method']),
    status: _intOrNull(map['status']),
    user: _str(map['user']),
    company: _str(map['company']),
    trace: _strings(map['trace']),
  );
}

/// The list, with the two counts that are computed over the whole store rather than over the page.
class PlatformErrorList {
  const PlatformErrorList({
    required this.groups,
    required this.openTotal,
    required this.regressedTotal,
    this.states = const <String>[],
    this.surfaces = const <String>[],
    this.note,
    this.noteAr,
  });

  final List<PlatformErrorGroup> groups;

  /// How much is broken, and how much was declared fixed and came back. Both over everything:
  /// "is anything broken right now" is not a question about the first fifty rows.
  final int openTotal;
  final int regressedTotal;

  final List<String> states;
  final List<String> surfaces;

  final String? note;
  final String? noteAr;

  factory PlatformErrorList.from(Map<String, dynamic> payload) {
    final meta = mapOf(payload['meta']);

    return PlatformErrorList(
      groups: _maps(payload['data']).map(PlatformErrorGroup.from).toList(growable: false),
      openTotal: _int(meta['open_total']),
      regressedTotal: _int(meta['regressed_total']),
      states: _strings(meta['states']),
      surfaces: _strings(meta['surfaces']),
      note: _str(meta['note']),
      noteAr: _str(meta['note_ar']),
    );
  }
}

/// A Google or Apple account that can open this account — V4-OPS.
///
/// The provider's `subject` is deliberately NOT a field: the server does not publish it. It
/// identifies a person across every app that uses the same provider, and the screen's question
/// is *which account is linked*, which the address answers.
class FederatedIdentity {
  const FederatedIdentity({
    required this.provider,
    this.emailAtLink,
    this.linkedAt,
    this.lastUsedAt,
  });

  factory FederatedIdentity.from(Map<String, dynamic> json) => FederatedIdentity(
    provider: _str(json['provider']) ?? '',

    // Absent is ordinary rather than exceptional: Apple lets a user hide behind a per-app relay
    // address, and an empty string would put `''` on screen where "no address given" belongs.
    emailAtLink: _str(json['email_at_link']),
    linkedAt: _str(json['linked_at']),
    lastUsedAt: _str(json['last_used_at']),
  );

  final String provider;
  final String? emailAtLink;
  final String? linkedAt;
  final String? lastUsedAt;
}
