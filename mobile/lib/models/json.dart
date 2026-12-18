/// Readers for a payload whose shape is nearly, but not quite, guaranteed.
///
/// The server is PHP, and `json_encode` cannot tell an empty associative array from an empty
/// list: both come out as `[]`. So every field this app documents as an object arrives as a
/// list on the day it holds nothing — an ungrouped row's `keys`, a question with no withheld
/// figures, a period whose mirror recorded no sources. A plain `as Map?` cast asserts the
/// shape and throws on that list, which is how one empty `keys` turned a whole dashboard into
/// a red screen.
///
/// These read the shape instead of asserting it. Anything that is not an object reads as an
/// empty one, which is what an empty object means. That is tolerance of a known encoding, not
/// tolerance of wrong data: a figure is still only ever the one the server sent.
library;

/// The object at [raw], or an empty one when it is absent, null, or an empty PHP array.
Map<String, dynamic> mapOf(Object? raw) =>
    raw is Map ? raw.cast<String, dynamic>() : const <String, dynamic>{};

/// The object at [raw], or null when there is none — for a node whose absence is meaningful.
///
/// An empty array reads as absent here: a node the server sent as `[]` holds nothing, and a
/// caller asking "is this node there?" wants the same answer either way.
Map<String, dynamic>? mapOrNull(Object? raw) => raw is Map ? raw.cast<String, dynamic>() : null;

/// The list at [raw], or an empty one when it is absent, null, or not a list.
List<dynamic> listOf(Object? raw) => raw is List ? raw : const <dynamic>[];
