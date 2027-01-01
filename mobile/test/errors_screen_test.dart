import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/platform_errors.dart';

/// The handset's fault explorer, held to the properties its server half already enforces.
///
/// The model is where most of them live: a client that recomputed `is_regressed` from two
/// timestamps would be a second opinion about when a fault counts as returned, and a client that
/// decided `is_widespread` for itself would be a threshold two surfaces disagree about.
void main() {
  group('the model carries the server\'s judgements rather than forming its own', () {
    test('a fault that came back is read from the payload, not derived from two dates', () {
      /*
       * Resolved on Monday, seen on Thursday. The server says so; the handset must not work it out
       * — and must not fail to show it because its own arithmetic differed.
       */
      final group = PlatformErrorGroup.from(<String, dynamic>{
        'id': 7,
        'surface': 'api',
        'kind': 'RuntimeException',
        'title': 'Division by zero',
        'occurrences': 12,
        'affected_users': 4,
        'is_widespread': true,
        'state': 'resolved',
        'has_regressed': true,
        'state_changed_at': '2026-12-14T09:00:00Z',
        'last_seen_at': '2026-12-17T09:00:00Z',
      });

      expect(group.isRegressed, isTrue);
      expect(group.state, 'resolved');

      // And the quiet-state helper still reads the stored state: the two are different questions,
      // and a screen needs both to draw "resolved, and back".
      expect(group.isQuiet, isTrue);
    });

    test('a widespread fault is the server\'s call', () {
      final narrow = PlatformErrorGroup.from(<String, dynamic>{
        'id': 1,
        'occurrences': 40,
        'affected_users': 1,
        'is_widespread': false,
        'state': 'open',
      });

      final wide = PlatformErrorGroup.from(<String, dynamic>{
        'id': 2,
        'occurrences': 40,
        'affected_users': 40,
        'is_widespread': true,
        'state': 'open',
      });

      // Same count, different problem — and the handset does not decide which.
      expect(narrow.occurrences, wide.occurrences);
      expect(narrow.isWidespread, isFalse);
      expect(wide.isWidespread, isTrue);
    });

    test('an absent field is absent, not zero and not a guess', () {
      final sparse = PlatformErrorGroup.from(<String, dynamic>{'id': 3, 'title': 'Something'});

      expect(sparse.lastSeenAt, isNull);
      expect(sparse.topFrame, isNull);
      expect(sparse.stateNote, isNull);

      // A state that did not arrive defaults to `open` rather than to a quiet one: a fault nobody
      // has triaged must not read as resolved because a field was missing.
      expect(sparse.state, 'open');
      expect(sparse.isRegressed, isFalse);
    });

    test('an empty string is nothing, because serializers disagree about absence', () {
      final blank = PlatformErrorEvent.from(<String, dynamic>{'id': 4, 'route': '', 'user': ''});

      expect(blank.route, isNull);
      expect(blank.user, isNull);
    });

    test('the two counts come off the meta and cover the whole store', () {
      final list = PlatformErrorList.from(<String, dynamic>{
        'data': <dynamic>[
          <String, dynamic>{'id': 1, 'state': 'open'},
        ],
        'meta': <String, dynamic>{
          'open_total': 31,
          'regressed_total': 2,
          'states': <dynamic>['open', 'acknowledged', 'resolved', 'ignored'],
          'surfaces': <dynamic>['api', 'web', 'mobile', 'worker', 'scheduler'],
          'note': 'Scrubbed before storage.',
          'note_ar': 'نُظِّفت قبل التخزين.',
        },
      });

      // One row on the page and thirty-one open: "is anything broken right now" is not a question
      // about the first fifty rows, so the count must not be the length of `data`.
      expect(list.groups.length, 1);
      expect(list.openTotal, 31);
      expect(list.regressedTotal, 2);
      expect(list.states, hasLength(4));
      expect(list.surfaces, contains('scheduler'));
      expect(list.noteAr, isNotNull);
    });
  });

  group('every word the screen asks for exists in both languages', () {
    const english = Strings(Locale('en'));
    const arabic = Strings(Locale('ar'));

    test('a state, a move and a surface all have names', () {
      /*
       * The screen resolves these by interpolation — `strings('errors.states.$option')` — so a
       * missing entry reaches the reader as the key itself. These are the exact values the server
       * sends in `meta.states` and `meta.surfaces`, plus the two the screen adds for its filter.
       */
      for (final state in [
        'open_ish',
        'any',
        'open',
        'acknowledged',
        'resolved',
        'ignored',
        'regressed',
      ]) {
        expect(english('errors.states.$state'), isNot('errors.states.$state'), reason: state);
        expect(arabic('errors.states.$state'), isNot('errors.states.$state'), reason: state);
      }

      for (final move in ['open', 'acknowledged', 'resolved', 'ignored']) {
        expect(english('errors.moves.$move'), isNot('errors.moves.$move'), reason: move);
        expect(arabic('errors.moves.$move'), isNot('errors.moves.$move'), reason: move);
      }

      for (final surface in ['api', 'web', 'mobile', 'worker', 'scheduler']) {
        expect(english('errors.surfaces.$surface'), isNot('errors.surfaces.$surface'));
        expect(arabic('errors.surfaces.$surface'), isNot('errors.surfaces.$surface'));
      }
    });

    test('the reason the server would refuse an ignore without is written here too', () {
      // The screen asks for a reason before it sends, rather than letting the server refuse — and
      // if the request is refused anyway, the refusal has to read as a sentence.
      for (final strings in [english, arabic]) {
        expect(strings('errors.problems.ignoring_needs_a_reason'), isNot(contains('errors.')));
        expect(strings('errors.problems.request_failed'), isNot(contains('errors.')));
        expect(strings('errors.noteHint'), isNot(contains('errors.')));
      }
    });

    test('the counts are labelled, and the one that matters is named plainly', () {
      expect(english('errors.regressedTotal'), 'Came back');
      expect(arabic('errors.regressedTotal'), isNot('errors.regressedTotal'));
      expect(english('errors.openTotal'), isNot('errors.openTotal'));
    });

    test('the two numbers share one sentence with two placeholders', () {
      // Two counts in one line, because forty by one and forty by forty are different problems.
      for (final strings in [english, arabic]) {
        final sentence = strings('errors.timesAndPeople');
        expect(sentence, contains('{times}'));
        expect(sentence, contains('{people}'));
      }
    });
  });
}
