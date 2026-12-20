import 'dart:convert';
import 'dart:io';

import 'package:crypto/crypto.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:presensi_petugas/api_client.dart';
import 'package:presensi_petugas/app_controller.dart';
import 'package:presensi_petugas/local_store.dart';
import 'package:presensi_petugas/models.dart';
import 'package:presensi_petugas/scan_rules.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

class MemoryVault implements TokenVault {
  String? token;

  @override
  Future<String?> read() async => token;

  @override
  Future<void> write(String? value) async => token = value;
}

/// A server small enough to switch off, refuse logins, or change guests between requests.
class FakeServer {
  bool isDown = false;
  bool isCaptivePortal = false;
  bool isUnauthorized = false;
  bool isAssigned = true;
  bool consumptionTaken = false;
  int maxConsumption = 2;
  bool namedAttendees = false;
  int pageSize = 500;
  int? hiddenId;
  String resultStatus = 'accepted';
  List<Map<String, dynamic>> invitations = [
    invitation(1, 'Budi', ['Budi', 'Siti']),
  ];
  final received = <Map<String, dynamic>>[];
  final guestQueries = <Map<String, String>>[];

  Map<String, dynamic> get event => {
    'id': 7,
    'name': 'Wisuda',
    'venue': null,
    'starts_at': '2026-12-19T08:00:00+08:00',
    'status': 'active',
    'allow_reentry': true,
    'max_consumption_per_invitation': maxConsumption,
    'named_attendees': namedAttendees,
    'invitations_count': invitations.length,
    'gates': [
      {'id': 3, 'name': 'Pintu Utama'},
    ],
  };

  Future<http.Response> handle(http.Request request) async {
    if (isDown) {
      throw http.ClientException('offline');
    }

    if (isCaptivePortal) {
      return http.Response('<html>Login WiFi</html>', 200);
    }

    final path = request.url.path;

    if (path.endsWith('/login')) {
      return _json({
        'token': 'rahasia',
        'user': {'name': 'Petugas'},
      });
    }

    if (isUnauthorized) {
      return _json({'message': 'Unauthenticated.'}, 401);
    }

    if (path.endsWith('/events')) {
      return _json({
        'data': [event],
      });
    }

    if (path.endsWith('/device')) {
      final task = (jsonDecode(request.body) as Map)['task'];

      return consumptionTaken && task == 'consumption'
          ? _json({'message': 'Meja konsumsi sudah dipegang HP lain.'}, 409)
          : _json({'task': task});
    }

    if (path.endsWith('/guests')) {
      guestQueries.add(request.url.queryParameters);
      final afterId = int.parse(request.url.queryParameters['after_id'] ?? '0');
      final rest = invitations.where((i) => (i['id'] as int) > afterId);
      final page = rest.take(pageSize).toList();
      final hasMore = rest.length > pageSize;

      return _json({
        'event': event,
        'data': page.where((i) => i['id'] != hiddenId).toList(),
        'next_after_id': hasMore ? page.last['id'] : null,
        'server_time': '2026-12-18T10:00:00+08:00',
        'invitation_ids': [for (final i in invitations) i['id']],
      });
    }

    if (path.endsWith('/sync')) {
      final scans = ((jsonDecode(request.body) as Map)['scans'] as List)
          .cast<Map<String, dynamic>>();
      received.addAll(scans);

      return _json({
        'results': [
          for (final scan in scans)
            {
              'id': scan['id'],
              'status': resultStatus,
              'message': 'x',
              'duplicates': resultStatus == 'duplicate' ? ['Budi'] : <String>[],
            },
        ],
        'server_time': '2026-12-18T10:00:00+08:00',
        'assigned': isAssigned,
      });
    }

    return _json({}, 200);
  }

  http.Response _json(Object body, [int status = 200]) => http.Response(
    jsonEncode(body),
    status,
    headers: {'content-type': 'application/json; charset=utf-8'},
  );

  static String tokenOf(int id) => 'token${id}abcdefghijklmnop';

  static Map<String, dynamic> invitation(
    int id,
    String name,
    List<String> people, {
    String status = 'active',
    String? expiresAt,
    String? nim,
  }) => {
    'id': id,
    'code': 'KODE000$id',
    'token_hash': sha256.convert(utf8.encode(tokenOf(id))).toString(),
    'status': status,
    'expires_at': expiresAt,
    'name': name,
    'nim': nim,
    'category': 'Wisudawan',
    'attendees': [
      for (final (index, person) in people.indexed)
        {
          'id': id * 10 + index,
          'name': person,
          'relationship': null,
          'presence': 'not_arrived',
          'first_checked_in_at': null,
          'last_movement_at': null,
          'consumption_taken_at': null,
        },
    ],
  };
}

void main() {
  sqfliteFfiInit();

  late FakeServer server;
  late LocalStore store;
  late AppController app;

  Future<void> start(ScanTask task) async {
    await app.login(
      server: '192.168.1.5:8000',
      email: 'a@b.id',
      password: 'x',
      deviceName: 'HP 1',
    );
    final event = (await app.fetchEvents()).single;
    await app.assign(event, task, event.gates.single);
    await app.syncNow(download: true);
  }

  Future<Invitation> scan(int id) async =>
      (await app.find('https://wisuda.example/i/${FakeServer.tokenOf(id)}'))!;

  setUp(() async {
    server = FakeServer();
    store = await LocalStore.open(
      databaseFactoryFfiNoIsolate,
      inMemoryDatabasePath,
    );
    app = AppController(
      store: store,
      api: ApiClient(MockClient(server.handle)),
      vault: MemoryVault(),
    );
    await app.init();
  });

  tearDown(() async {
    await app.syncNow();
    app.dispose();
    await store.close();
  });

  test('with network, a scan is sent right away', () async {
    await start(ScanTask.arrival);
    await app.record(await scan(1), ScanAction.checkIn, {10, 11});
    await app.syncNow();

    expect(server.received.single['attendee_ids'], [10, 11]);
    expect(server.received.single['action'], 'in');
    expect(app.stats.pending, 0);
    expect(app.stats.present, 2);
  });

  test('without network, scans queue, survive a restart, then reach the server once', () async {
    await start(ScanTask.arrival);
    server.isDown = true;
    await app.record(await scan(1), ScanAction.checkIn, {10});
    await app.syncNow();

    expect(app.online, isFalse);
    expect(app.stats.pending, 1);

    final restarted = AppController(
      store: store,
      api: ApiClient(MockClient(server.handle)),
      vault: MemoryVault()..token = 'rahasia',
    );
    await restarted.init();
    expect(restarted.event!.name, 'Wisuda');
    expect(restarted.hasGuests, isTrue);
    expect(restarted.stats.pending, 1);

    server.isDown = false;
    await restarted.syncNow();
    await restarted.syncNow();

    expect(server.received, hasLength(1));
    expect(restarted.stats.pending, 0);
  });

  test('a download does not erase scans still waiting in the queue', () async {
    await start(ScanTask.arrival);
    server.isDown = true;
    await app.record(await scan(1), ScanAction.checkIn, {10});

    await store.saveInvitations(server.invitations);

    final invitation = await scan(1);
    expect(invitation.attendees.first.presence, Presence.inside);
    expect(invitation.attendees.last.presence, Presence.notArrived);
  });

  test('the login page of a public WiFi is treated as no network', () async {
    await start(ScanTask.arrival);
    server.isCaptivePortal = true;
    await app.record(await scan(1), ScanAction.checkIn, {10});
    await app.syncNow();

    expect(app.online, isFalse);
    expect(app.stats.pending, 1);
  });

  test(
    'an expired session keeps the queue and sends it after logging in again',
    () async {
      await start(ScanTask.arrival);
      server.isUnauthorized = true;
      await app.record(await scan(1), ScanAction.checkIn, {10});
      await app.syncNow();

      expect(app.hasSession, isFalse);
      expect(app.event, isNotNull);
      expect(app.stats.pending, 1);

      server.isUnauthorized = false;
      await app.login(
        server: '192.168.1.5:8000',
        email: 'a@b.id',
        password: 'x',
        deviceName: 'HP 1',
      );
      await app.syncNow();

      expect(server.received, hasLength(1));
      expect(app.stats.pending, 0);
    },
  );

  test('consumption is given once per person, also before arrival', () async {
    await start(ScanTask.consumption);
    server.isDown = true;
    final invitation = await scan(1);
    await app.record(invitation, ScanAction.consumption, {10});

    // The invitation object is now outdated, as when two screens race.
    await expectLater(
      app.record(invitation, ScanAction.consumption, {10}),
      throwsA(isA<ScanConflict>()),
    );

    await app.record(await scan(1), ScanAction.consumption, {11});
    final decision = decide(
      await scan(1),
      ScanAction.consumption,
      app.event!,
      DateTime.now(),
    );

    expect(decision.isAllowed, isFalse);
    expect(decision.title, 'Konsumsi sudah diambil');
    expect(app.stats.consumption, 2);
    expect(app.stats.present, 0);
  });

  test('an invitation never gets more packages than the event limit', () async {
    server.invitations = [
      FakeServer.invitation(1, 'Budi', ['Budi', 'Siti', 'Rina']),
    ];
    await start(ScanTask.consumption);

    await expectLater(
      app.record(await scan(1), ScanAction.consumption, {10, 11, 12}),
      throwsA(isA<ScanConflict>()),
    );
    await app.record(await scan(1), ScanAction.consumption, {10, 11});

    expect(
      decide(
        await scan(1),
        ScanAction.consumption,
        app.event!,
        DateTime.now(),
      ).isAllowed,
      isFalse,
    );
  });

  test('a limit changed by the admin reaches the phone', () async {
    await start(ScanTask.consumption);
    server.maxConsumption = 1;
    await app.syncNow(download: true);

    expect(app.event!.maxConsumption, 1);
  });

  test('arrival follows the web rules: no double entry, leaving then returning is fine', () async {
    await start(ScanTask.arrival);
    final event = app.event!;
    await app.record(await scan(1), ScanAction.checkIn, {10, 11});

    expect(
      decide(await scan(1), ScanAction.checkIn, event, DateTime.now()).title,
      'Sudah masuk',
    );

    await app.record(await scan(1), ScanAction.checkOut, {10});
    final back = decide(
      await scan(1),
      ScanAction.checkIn,
      event,
      DateTime.now(),
    );

    expect(back.eligible.single.id, 10);
  });

  test('revoked and expired invitations are refused', () async {
    server.invitations = [
      FakeServer.invitation(1, 'A', ['A'], status: 'revoked'),
      FakeServer.invitation(2, 'B', [
        'B',
      ], expiresAt: '2020-01-01T00:00:00+08:00'),
    ];
    await start(ScanTask.arrival);

    for (final id in [1, 2]) {
      expect(
        decide(
          await scan(id),
          ScanAction.checkIn,
          app.event!,
          DateTime.now(),
        ).isAllowed,
        isFalse,
      );
    }
  });

  test('a guest added after the download is found when online', () async {
    await start(ScanTask.arrival);
    server.invitations = [
      ...server.invitations,
      FakeServer.invitation(2, 'Tamu Baru', ['Tamu Baru']),
    ];

    expect((await scan(2)).name, 'Tamu Baru');
    expect(server.guestQueries.last['since'], '2026-12-18T10:00:00+08:00');
  });

  test('deleted guests disappear and an unknown QR gives nothing', () async {
    await start(ScanTask.arrival);
    server.invitations = [];
    await app.syncNow(download: true);

    expect(await app.find(FakeServer.tokenOf(1)), isNull);
    expect(app.stats.people, 0);
  });

  test('a large list is downloaded page by page', () async {
    server.pageSize = 2;
    server.invitations = [
      for (var id = 1; id <= 5; id++)
        FakeServer.invitation(id, 'T$id', ['T$id']),
    ];
    await start(ScanTask.arrival);

    expect(app.stats.invitations, 5);
    expect(app.hasGuests, isTrue);
  });

  test('a list with a missing guest is not trusted and is downloaded in full again', () async {
    server.hiddenId = 2;
    server.invitations = [
      for (var id = 1; id <= 3; id++)
        FakeServer.invitation(id, 'T$id', ['T$id']),
    ];
    await start(ScanTask.arrival);

    expect(app.hasGuests, isFalse);

    server.hiddenId = null;
    await app.syncNow(download: true);

    expect(server.guestQueries.last.containsKey('since'), isFalse);
    expect(app.stats.invitations, 3);
    expect(app.hasGuests, isTrue);
  });

  test('guests are found by printed code and by any member name', () async {
    await start(ScanTask.arrival);

    expect((await app.find('kode0001'))!.name, 'Budi');
    expect((await store.search('sit')).single.name, 'Budi');
    expect(await store.search('%%'), hasLength(1));
    expect(await store.search('zzz'), isEmpty);
  });

  test(
    'a conflict reported by the server is flagged for the officer',
    () async {
      await start(ScanTask.arrival);
      server.resultStatus = 'duplicate';
      await app.record(await scan(1), ScanAction.checkIn, {10});
      await app.syncNow();

      expect(app.stats.attention, 1);
      expect((await store.history()).single.needsAttention, isTrue);
    },
  );

  test('a phone released by the admin is told to stop', () async {
    await start(ScanTask.consumption);
    server.isAssigned = false;
    await app.syncNow();

    expect(app.released, isTrue);
  });

  test(
    'a second consumption phone is refused and keeps its old task',
    () async {
      await start(ScanTask.arrival);
      server.consumptionTaken = true;

      await expectLater(
        app.assign(app.event!, ScanTask.consumption, null),
        throwsA(isA<ApiException>()),
      );
      expect(app.task, ScanTask.arrival);
    },
  );

  test('logout and changing task are refused while scans wait', () async {
    await start(ScanTask.arrival);
    server.isDown = true;
    await app.record(await scan(1), ScanAction.checkIn, {10});

    await expectLater(app.logout(), throwsA(isA<ApiException>()));
    await expectLater(
      app.assign(app.event!, ScanTask.consumption, null),
      throwsA(isA<ApiException>()),
    );

    server.isDown = false;
    await app.logout();
    expect(app.event, isNull);
    expect(app.stats.people, 0);
    expect(server.received, hasLength(1));
  });

  test('graduations without names speak in numbers of people', () async {
    server.invitations = [
      FakeServer.invitation(1, 'Andi', ['Andi', 'Andi']),
    ];
    await start(ScanTask.arrival);
    expect(app.event!.namedAttendees, isFalse);

    await app.record(await scan(1), ScanAction.checkIn, {10, 11});
    final decision = decide(
      await scan(1),
      ScanAction.checkIn,
      app.event!,
      DateTime.now(),
    );

    expect(decision.title, 'Sudah masuk');
    expect(decision.message, startsWith('2 orang masuk pukul '));
    expect(describePeople('Andi', ['Andi', 'Andi']), 'Andi · 2 orang');
    expect(
      describePeople('Budi', ['Budi', 'Siti'], withGuest: false),
      'Budi, Siti',
    );
  });

  test('the dashboard separates scans sent from scans waiting', () async {
    server.invitations = [
      FakeServer.invitation(1, 'Andi', ['Andi', 'Andi']),
      FakeServer.invitation(2, 'Budi', ['Budi', 'Budi']),
      FakeServer.invitation(3, 'Cici', ['Cici']),
    ];
    await start(ScanTask.arrival);
    await app.record(await scan(1), ScanAction.checkIn, {10, 11});
    await app.syncNow();

    server.isDown = true;
    await app.record(await scan(3), ScanAction.checkIn, {30});
    await app.syncNow();

    final stats = app.stats;
    expect(stats.scans, 2);
    expect(stats.synced, 1);
    expect(stats.pending, 1);
    expect(stats.peopleIn, 3);
    expect(stats.present, 3);
    expect(stats.people, 5);
    expect(stats.invitationsPresent, 2);
    expect(stats.consumptionQuota, 5);
  });

  test('the downloaded list filters by arrival or by consumption', () async {
    server.invitations = [
      FakeServer.invitation(1, 'Citra', ['Citra', 'Citra']),
      FakeServer.invitation(2, 'andi', ['andi']),
      FakeServer.invitation(3, 'Budi', ['Budi']),
    ];
    await start(ScanTask.arrival);
    await app.record(await scan(1), ScanAction.checkIn, {10});

    Future<List<String>> names(GuestFilter filter, ScanTask task) async => [
      for (final i in await store.browse(filter: filter, task: task)) i.name,
    ];

    expect(await names(GuestFilter.all, ScanTask.arrival), [
      'andi',
      'Budi',
      'Citra',
    ]);
    expect(await names(GuestFilter.done, ScanTask.arrival), ['Citra']);
    expect(await names(GuestFilter.waiting, ScanTask.arrival), [
      'andi',
      'Budi',
    ]);
    expect(await names(GuestFilter.done, ScanTask.consumption), isEmpty);
    expect(
      [for (final i in await store.browse(text: 'KODE0003')) i.name],
      ['Budi'],
    );
    expect(await store.browse(limit: 2, offset: 2), hasLength(1));
  });

  test('guests are found by NIM', () async {
    server.invitations = [
      FakeServer.invitation(1, 'Citra', ['Citra'], nim: '2101001'),
      FakeServer.invitation(2, 'Budi', ['Budi']),
    ];
    await start(ScanTask.arrival);

    final found = (await store.search('2101001')).single;
    expect(found.name, 'Citra');
    expect(found.idLabel, 'NIM 2101001');
    expect((await store.browse(text: '1001')).single.name, 'Citra');
    expect((await store.search('Budi')).single.idLabel, 'Kode KODE0002');
  });

  test(
    'updating the app keeps queued scans and downloads all guests again',
    () async {
      final path =
          '${Directory.systemTemp.createTempSync('presensi').path}/v1.db';
      final old = await databaseFactoryFfi.openDatabase(path);
      for (final sql in [
        'CREATE TABLE meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)',
        'CREATE TABLE invitations (id INTEGER PRIMARY KEY, code TEXT NOT NULL, '
            'token_hash TEXT NOT NULL, status TEXT NOT NULL, expires_at TEXT, '
            'name TEXT NOT NULL, category TEXT)',
        'CREATE TABLE attendees (id INTEGER PRIMARY KEY, invitation_id INTEGER NOT NULL, '
            'position INTEGER NOT NULL, name TEXT NOT NULL, relationship TEXT, '
            'presence TEXT NOT NULL, first_checked_in_at TEXT, last_movement_at TEXT, '
            'consumption_taken_at TEXT)',
        'CREATE TABLE scans (seq INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT NOT NULL UNIQUE, '
            'action TEXT NOT NULL, invitation_id INTEGER NOT NULL, guest_name TEXT NOT NULL, '
            'attendee_ids TEXT NOT NULL, attendee_names TEXT NOT NULL, scanned_at TEXT NOT NULL, '
            "status TEXT NOT NULL DEFAULT 'pending', message TEXT, attention INTEGER NOT NULL DEFAULT 0)",
        "INSERT INTO meta VALUES ('since', '2026-12-18'), ('event', 'tetap')",
        "INSERT INTO invitations VALUES (1, 'KODE0001', 'x', 'active', NULL, 'Budi', NULL)",
        "INSERT INTO scans (id, action, invitation_id, guest_name, attendee_ids, attendee_names, scanned_at) "
            "VALUES ('a', 'check_in', 1, 'Budi', '[10]', '[\"Budi\"]', '2026-12-18T01:00:00Z')",
        'PRAGMA user_version = 1',
      ]) {
        await old.execute(sql);
      }
      await old.close();

      final upgraded = await LocalStore.open(databaseFactoryFfi, path);
      expect(await upgraded.pendingCount(), 1);
      expect((await upgraded.search('Budi')).single.nim, isNull);
      expect(await upgraded.getMeta('since'), startsWith('2000-'));
      expect(await upgraded.getMeta('event'), 'tetap');
      await upgraded.close();
    },
  );

  test('clocks show the venue time zone, also after a restart', () {
    final event = EventInfo.fromJson(server.event);
    final restored = EventInfo.fromJson(
      jsonDecode(jsonEncode(event.toJson())) as Map<String, dynamic>,
    );
    venueUtcOffset = restored.utcOffset;

    expect(restored.startsAt.isAtSameMomentAs(event.startsAt), isTrue);
    expect(formatClock(DateTime.utc(2026, 12, 18, 17, 24)), '01:24');
  });

  test('server addresses: http only inside the local network', () {
    expect(
      '${parseServerAddress('192.168.1.5:8000/')}',
      'http://192.168.1.5:8000',
    );
    expect(
      '${parseServerAddress('wisuda.umkendari.ac.id')}',
      'https://wisuda.umkendari.ac.id',
    );
    expect('${parseServerAddress('https://a.id/app')}', 'https://a.id/app');
    expect(
      () => parseServerAddress('http://wisuda.example.com'),
      throwsFormatException,
    );
    expect(() => parseServerAddress(' '), throwsFormatException);
  });
}
