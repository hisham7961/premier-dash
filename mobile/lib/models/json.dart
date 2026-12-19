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

import '../core/api_client.dart';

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

/// The identity at [raw], or a refusal — never a made-up one.
///
/// The counterpart to the readers above, and deliberately the opposite of tolerant. An
/// absent `keys` object means "nothing was grouped" and reads as empty; an absent `id` means
/// the server did not say who or what this row is, and there is no empty value for that. A
/// zero would be a different record and a different company's figures.
///
/// It throws an [ApiException] rather than letting `as int` throw a `_TypeError`, because
/// `ApiException` is what every caller of the data layer catches and a `_TypeError` escaped
/// all of them — including `AuthController.bootstrap`, where it left the splash screen
/// spinning for ever with nothing to read. A numeric string is accepted: PHP's `json_encode`
/// renders a `bigint` column as a string, so `"14"` is the server saying fourteen.
int idOf(Object? raw) => switch (raw) {
  final int value => value,
  final num value => value.toInt(),
  final String value when int.tryParse(value) != null => int.parse(value),
  _ => throw ApiException(
    status: 200,
    code: 'malformed_response',
    message: 'The server did not identify the record it answered with.',
  ),
};

/// A counterparty identity, which is a token rather than a number.
///
/// `"<connectionId>:<odooId>"` — `"2:901"`. Two connected Odoo accounts both number their
/// partners from 1, so a bare Odoo id collapsed two unrelated businesses into one customer;
/// the identity is the pair, and the API now sends it as a string.
///
/// Deliberately not tolerant of both shapes. Accepting an int as well would make this change
/// invisible and the next one too: a client that quietly accepts whichever of two
/// incompatible things it is handed cannot tell anyone when the contract moves. An int is
/// refused with the same `malformed_response` every other broken payload gets, which is a
/// failure a screen can show and a test can see — unlike the silent `?? 0` that preceded it,
/// which turned every row's identity into nought and sent every tap to `/customers/0`.
String identityOf(Object? raw) {
  if (raw is String && raw.isNotEmpty) return raw;

  throw ApiException(
    status: 200,
    code: 'malformed_response',
    message: 'The server identified a counterparty as "$raw", which is not an identity.',
  );
}
