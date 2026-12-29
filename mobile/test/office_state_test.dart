/// The office as the phone follows it: the projection read whole and by what changed, what is said of somebody's
/// hands, when it stops asking, and who walks and why.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/workforce/office_repository.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/office/picture.dart';
import 'package:premier_dashboard/models/office/plan.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/state/office_watch.dart';
import 'package:premier_dashboard/ui/office/hq_colors.dart';
import 'package:premier_dashboard/ui/office/office_kit.dart';
import 'package:premier_dashboard/ui/office/office_life.dart';

import 'office_people.dart';
import 'workforce_kept.dart';

/// Answers what a test puts there, and writes down what it was asked.
class _Office implements OfficeRepository {
  _Office(this._now);
  Json _now;
  Object? change;
  final asked = <String>[];

  @override
  Future<Json> now() async {
    asked.add('now');
    return _now;
  }

  @override
  Future<Json> after(int seq, String? known) async {
    asked.add('after $seq $known');
    if (change case final Object thrown when thrown is Exception || thrown is Error) throw thrown;
    return (change ?? mapOf(kept('office')['$office/events'])['data'])! as Json;
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Json _now() => mapOf(mapOf(kept('office')['$office/now'])['data']);
Json _change(Json over) => {...mapOf(mapOf(kept('office')['$office/events'])['data']), ...over};

ApiException _refusal(int status) => ApiException(status: status, code: 'x', message: 'x');

void main() {
  group('the picture', () {
    test('names everybody once, takes in who changed and lets go who left', () {
      final before = OfficePicture(_now());
      expect(before.figures.map((one) => one['id']), ['d1', 'd2', 'd3', 'd4', 'u7']);
      final layla = {...before.figure('d1')!, 'state': 'done', 'mark': 'done', 'doing': null};
      final after = before.followedBy(
        _change({
          'seq': 44,
          'figures': [layla],
          'gone': ['u7'],
        }),
      );
      expect(after.seq, 44);
      expect(after.figures, hasLength(4));
      expect(signOf(after.figure('d1')!), OfficeSign.done);
      // The house is not sent again and stays.
      expect(after.layout, before.layout);
    });

    test('says nothing in hand of nobody but an available employee', () {
      Hands? of(Json over) => handsOf({
        'being': 'ai',
        'state': 'available',
        'doing': null,
        'waiting': null,
        'is_withheld': false,
        ...over,
      });
      expect(of({}), Hands.nothing);
      expect(of({'being': 'human'}), isNull);
      expect(of({'state': 'paused'}), isNull);
      expect(of({'waiting': 2}), Hands.waiting);
      expect(of({'is_withheld': true, 'waiting': 2}), Hands.closed);
      expect(
        of({
          'is_withheld': true,
          'doing': {'title': 'x'},
        }),
        Hands.doing,
      );
    });

    test('a sign of its own for every standing, never told by colour alone', () {
      // Those that share a sign say the same: somebody is busy, or free.
      final signs = {for (final one in OfficeStanding.values) one.name: one.sign};
      expect(signs['working'], isNot(signs['waiting']));
      expect({
        signs['waiting'],
        signs['failed'],
        signs['still'],
        signs['done'],
        signs['unknown'],
        signs['reviewing'],
      }, hasLength(6));
    });

    test('the colours are those of the web', () {
      final css = File('../backend/resources/css/office.css').readAsStringSync();
      final said = <String, List<String>>{};
      for (final one in RegExp(r'--hq-([a-z-]+): #([0-9a-f]{6});').allMatches(css)) {
        said.putIfAbsent(one[1]!, () => []).add(one[2]!.toUpperCase());
      }
      String hex(Color color) =>
          (color.toARGB32() & 0xFFFFFF).toRadixString(16).padLeft(6, '0').toUpperCase();
      for (final (name, colour) in [
        ('paper', (HqColors one) => one.paper),
        ('card', (HqColors one) => one.card),
        ('plate', (HqColors one) => one.plate),
        ('plate-edge', (HqColors one) => one.plateEdge),
        ('ink', (HqColors one) => one.ink),
        ('muted', (HqColors one) => one.muted),
        ('line', (HqColors one) => one.line),
        ('chosen', (HqColors one) => one.chosen),
        ('on-chosen', (HqColors one) => one.onChosen),
        ('lead', (HqColors one) => one.lead),
        ('tint', (HqColors one) => one.tint),
        ('brass', (HqColors one) => one.brass),
        ('plan-floor', (HqColors one) => one.planFloor),
        ('plan-room', (HqColors one) => one.planRoom),
        ('plan-meet', (HqColors one) => one.planMeet),
        ('plan-rest', (HqColors one) => one.planRest),
        ('plan-held', (HqColors one) => one.planHeld),
        ('plan-wall', (HqColors one) => one.planWall),
        ('plan-glass', (HqColors one) => one.planGlass),
        ('plan-wood', (HqColors one) => one.planWood),
        ('plan-line', (HqColors one) => one.planLine),
        ('plan-rug', (HqColors one) => one.planRug),
        ('plan-soft', (HqColors one) => one.planSoft),
        ('plan-chair', (HqColors one) => one.planChair),
        ('plan-plant', (HqColors one) => one.planPlant),
        ('plan-leaf', (HqColors one) => one.planLeaf),
        ('plan-lamp', (HqColors one) => one.planLamp),
        ('plan-shade', (HqColors one) => one.planShade),
      ]) {
        expect(
          [hex(colour(HqColors.day)), hex(colour(HqColors.evening))],
          said[name],
          reason: name,
        );
      }
      expect(hex(HqColors.signPaper), said['sign-paper']!.single);
      for (final (name, sign) in [
        ('busy', OfficeSign.busy),
        ('waits', OfficeSign.waits),
        ('review', OfficeSign.review),
        ('stopped', OfficeSign.stopped),
        ('failed', OfficeSign.failed),
        ('done', OfficeSign.done),
        ('old', OfficeSign.old),
        ('off', OfficeSign.free),
      ]) {
        expect(hex(HqColors.sign(sign)), said['sign-$name']!.single, reason: name);
      }
    });
  });

  group('following it', () {
    testWidgets('asks as often as the server says, for what came after what it has', (
      tester,
    ) async {
      final office = _Office(_now());
      final watch = OfficeWatch(office, 21);
      await watch.begin();
      await tester.pump(const Duration(seconds: 4));
      expect(office.asked, ['now']);
      await tester.pump(const Duration(seconds: 2));
      expect(office.asked, ['now', 'after 40 k1']);
      watch.dispose();
    });

    testWidgets('asks nothing while nobody looks, and at once when somebody comes back', (
      tester,
    ) async {
      final office = _Office(_now());
      final watch = OfficeWatch(office, 21);
      await watch.begin();
      watch.look(isOn: false);
      await tester.pump(const Duration(minutes: 5));
      expect(office.asked, ['now']);
      watch.look(isOn: true);
      await tester.pump();
      expect(office.asked, ['now', 'after 40 k1']);
      watch.dispose();
    });

    testWidgets('keeps an old picture and says so, and asks more and more seldom', (tester) async {
      final office = _Office(_now())..change = _refusal(503);
      final watch = OfficeWatch(office, 21);
      await watch.begin();
      await tester.pump(const Duration(seconds: 6));
      expect((watch.isOld, watch.picture == null), (true, false));
      await tester.pump(const Duration(seconds: 6));
      expect(
        office.asked,
        hasLength(2),
        reason: 'ten seconds have not passed since the first failure',
      );
      await tester.pump(const Duration(seconds: 5));
      expect(office.asked, hasLength(3));
      office.change = null;
      await tester.pump(const Duration(seconds: 61));
      expect(watch.isOld, isFalse);
      watch.dispose();
    });

    testWidgets('asks for the whole of it where the server says that too much happened', (
      tester,
    ) async {
      final office = _Office(_now())..change = _change({'resync': true});
      final watch = OfficeWatch(office, 21);
      await watch.begin();
      office._now = {..._now(), 'seq': 90, 'known': 'k2'};
      await watch.again();
      expect(office.asked, ['now', 'after 40 k1', 'now']);
      expect(watch.picture!.seq, 90);
      watch.dispose();
    });

    testWidgets('takes the picture away with the right to it', (tester) async {
      for (final status in [403, 404, 409]) {
        final office = _Office(_now())..change = _refusal(status);
        final watch = OfficeWatch(office, 21);
        await watch.begin();
        await watch.again();
        expect((watch.picture, watch.isClosed), (null, true), reason: '$status');
        await tester.pump(const Duration(minutes: 3));
        expect(office.asked, hasLength(2));
        watch.dispose();
      }
    });

    testWidgets('an answer about another office is nobody’s', (tester) async {
      final office = _Office(_now())
        ..change = _change({
          'office_id': 22,
          'gone': ['d1'],
        });
      final watch = OfficeWatch(office, 21);
      await watch.begin();
      await watch.again();
      expect(watch.picture!.figure('d1'), isNotNull);
      watch.dispose();
      expect(OfficeWatch(office, 22).begin(), throwsStateError);
    });

    testWidgets('an answer that is under way when the page is left changes nothing', (
      tester,
    ) async {
      final watch = OfficeWatch(_Office(_now()), 21);
      await watch.begin();
      final under = watch.again();
      watch.dispose();
      await under;
      expect(watch.picture!.seq, 40);
    });

    testWidgets('what somebody brings is told once', (tester) async {
      final office = _Office(_now())
        ..change = _change({
          'errands': [
            {'from': 'd1', 'to': 'd2', 'thing': 'folder'},
          ],
        });
      final watch = OfficeWatch(office, 21);
      final told = <Object?>[];
      watch.errand.addListener(() => told.add(watch.errand.value));
      await watch.begin();
      await watch.again();
      expect(told, hasLength(1));
      watch.dispose();
    });
  });

  group('who walks', () {
    late OfficeKit kit;
    late HousePlan house;
    late Json layout;
    setUpAll(() async {
      TestWidgetsFlutterBinding.ensureInitialized();
      kit = await OfficeKit.load(rootBundle);
      layout = mapOf(
        (jsonDecode(File('../backend/tests/fixtures/office-layouts.json').readAsStringSync())
            as Map)['layout'],
      );
      house = HousePlan(layout, kit.furniture);
    });
    List<SeatPlan> desks() => [
      for (final seat in house.seats.values)
        if (seat.kind == 'work') seat,
    ];
    OfficePicture told(List<Json> figures) =>
        OfficePicture({..._now(), 'layout': layout, 'figures': figures, 'gatherings': <Object>[]});

    testWidgets('nobody at the beginning, and nobody whose state alone changed', (tester) async {
      final life = OfficeLife(house, kit, tester);
      final [first, second, ...] = desks();
      life.show(told([figureAt(0, first), figureAt(1, second)]));
      expect(life.isAnybodyWalking, isFalse);
      life.show(told([figureAt(0, first, as: states[2]), figureAt(1, second)]));
      expect(life.isAnybodyWalking, isFalse);
      expect(life.on(first.floor).map((one) => one.pose), ['wait', 'read']);
      life.dispose();
    });

    testWidgets('whoever the projection gives another place, and until they are there', (
      tester,
    ) async {
      final life = OfficeLife(house, kit, tester);
      final [first, second, ...] = desks();
      final last = desks().last;
      life
        ..show(told([figureAt(0, first), figureAt(1, second)]))
        ..show(told([figureAt(0, last), figureAt(1, second)]));
      expect(life.isAnybodyWalking, isTrue);
      expect(life.works, isNot(contains(last.id)), reason: 'the lamp is lit by who sits there');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      final (one, other) = (life.on(first.floor)[0], life.on(first.floor)[1]);
      expect((one.pose.startsWith('walk'), one.seat), (true, null));
      expect(other.pose, 'read');
      await tester.pump(const Duration(seconds: 17));
      expect(life.isAnybodyWalking, isFalse);
      expect((life.on(first.floor)[0].x, life.on(first.floor)[0].seat), (last.x, last.id));
      expect(life.works, contains(last.id));
      life.dispose();
    });

    testWidgets('nobody where less motion is wanted or nobody looks', (tester) async {
      final life = OfficeLife(house, kit, tester)..moves = false;
      final [first, second, third, ...] = desks();
      life
        ..show(told([figureAt(0, first), figureAt(1, second)]))
        ..show(told([figureAt(0, third), figureAt(1, second)]))
        ..bring({'from': 'd1', 'to': 'd2', 'thing': 'folder'});
      expect(life.isAnybodyWalking, isFalse);
      expect(life.on(first.floor).first.seat, third.id);
      life
        ..moves = true
        ..show(told([figureAt(0, first), figureAt(1, second)]));
      expect(life.isAnybodyWalking, isTrue);
      life.settle();
      expect(life.isAnybodyWalking, isFalse);
      life.dispose();
    });

    testWidgets('whoever brings something carries it there and comes back without it', (
      tester,
    ) async {
      final life = OfficeLife(house, kit, tester);
      final first = desks().first;
      final last = desks().last;
      life
        ..show(told([figureAt(0, first), figureAt(1, last)]))
        ..bring({'from': 'd1', 'to': 'd2', 'thing': 'folder'});
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      expect(life.on(first.floor).first.carries, 'folder');
      var isBack = false;
      for (var n = 0; n < 60 && life.isAnybodyWalking; n++) {
        await tester.pump(const Duration(seconds: 1));
        final one = life.on(first.floor).first;
        isBack |= one.pose.startsWith('walk') && one.carries == null;
      }
      expect((isBack, life.on(first.floor).first.seat), (true, first.id));
      life.dispose();
    });

    double far(OfficeLife life, SeatPlan from, Spot to) {
      final one = life.on(from.floor).firstWhere((one) => one.id == 'd1');
      return Spot(one.x, one.z).to(to);
    }

    testWidgets('whoever comes back while on the way out turns round to their desk', (
      tester,
    ) async {
      final life = OfficeLife(house, kit, tester);
      final [first, second, ...] = desks();
      final both = [figureAt(0, first), figureAt(1, second)];
      final desk = Spot(first.x, first.z);
      life
        ..show(told(both))
        ..show(told([both.last]));
      await tester.pump();
      await tester.pump(const Duration(seconds: 2));
      final gone = far(life, first, desk);
      expect(gone, greaterThan(1));
      life.show(told(both));
      expect(far(life, first, desk), closeTo(gone, 0.3), reason: 'nobody jumps');
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      expect(far(life, first, desk), lessThan(gone));
      await tester.pump(const Duration(seconds: 17));
      expect(life.on(first.floor).first.seat, first.id);
      expect(life.works, contains(first.id));
      life.dispose();
    });

    testWidgets('whoever is given another place on the way goes there from where they are', (
      tester,
    ) async {
      final life = OfficeLife(house, kit, tester);
      final [first, second, third, ...] = desks();
      final last = desks().last;
      final other = figureAt(1, second);
      life
        ..show(told([figureAt(0, first), other]))
        ..show(told([figureAt(0, last), other]));
      await tester.pump();
      await tester.pump(const Duration(seconds: 2));
      final one = life.on(first.floor).firstWhere((one) => one.id == 'd1');
      life.show(told([figureAt(0, third), other]));
      expect(far(life, first, Spot(one.x, one.z)), lessThan(0.3));
      await tester.pump();
      await tester.pump(const Duration(seconds: 17));
      expect(life.on(first.floor).firstWhere((one) => one.id == 'd1').seat, third.id);
      life.dispose();
    });

    testWidgets('whoever goes out leaves by the door and is gone', (tester) async {
      final life = OfficeLife(house, kit, tester);
      final [first, second, ...] = desks();
      life
        ..show(told([figureAt(0, first), figureAt(1, second)]))
        ..show(told([figureAt(1, second)]));
      expect(life.on(first.floor), hasLength(2));
      await tester.pump();
      await tester.pump(const Duration(seconds: 17));
      await tester.pump();
      expect(life.on(first.floor), hasLength(1));
      life.dispose();
    });
  });

  group('the pictures', () {
    test(
      'of everybody in the cast stand in every posture, on all sides, in what suits them',
      () async {
        final kit = await OfficeKit.load(rootBundle);
        final cast = mapOf(
          (jsonDecode(File('../backend/resources/office/cast.json').readAsStringSync())
              as Map)['cast'],
        );
        for (final MapEntry(key: who, :value) in cast.entries) {
          final (cloth, accent) = kit.usual(who);
          expect([cloth, accent], mapOf(value)['usual'], reason: who);
        }
        final told = jsonDecode(File('assets/office/sheets.json').readAsStringSync()) as Map;
        final sheets = mapOf(told['sheets']);
        for (final who in cast.keys) {
          final cuts = mapOf(sheets['floor/$who']).keys.toSet();
          for (final pose in ['type', 'read', 'wait', 'sit', 'consider']) {
            expect(
              cuts,
              containsAll([
                for (final side in [0, 90, 180, 270]) '${pose}_$side',
              ]),
              reason: '$who $pose',
            );
          }
          for (final pose in ['listen', 'stand', for (var n = 1; n <= kit.steps; n++) 'walk$n']) {
            expect(
              cuts,
              containsAll([for (var side = 0; side < 360; side += 45) '${pose}_$side']),
              reason: '$who $pose',
            );
          }
        }
      },
    );

    test('weigh less than four megabytes, each named with its source and licence', () {
      final all = Directory('assets/office').listSync(recursive: true).whereType<File>().toList();
      expect(all.fold<int>(0, (sum, file) => sum + file.lengthSync()), lessThan(4000000));
      final notices = File('assets/office/NOTICES.md').readAsStringSync();
      for (final file in all) {
        final name = file.path
            .substring('assets/office/'.length)
            .replaceAll(RegExp(r'\.(cloth|accent)\.webp$'), '.webp');
        if (name != 'NOTICES.md') expect(notices, contains('`$name`'), reason: name);
      }
    });
  });
}
