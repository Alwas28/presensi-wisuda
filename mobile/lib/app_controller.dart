import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:uuid/uuid.dart';

import 'api_client.dart';
import 'local_store.dart';
import 'models.dart';
import 'scan_rules.dart';

/// Where the login token is kept. Separate so tests do not need the Android keystore.
abstract class TokenVault {
  Future<String?> read();

  Future<void> write(String? token);
}

class AppController extends ChangeNotifier {
  AppController({
    required this.store,
    required this.api,
    required this.vault,
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now;

  final LocalStore store;
  final ApiClient api;
  final TokenVault vault;
  final DateTime Function() _clock;

  static const _tick = Duration(seconds: 20);
  static const _downloadEvery = Duration(seconds: 60);

  bool ready = false;
  String serverAddress = '';
  String deviceName = '';
  String userName = '';
  String email = '';
  bool hasSession = false;

  EventInfo? _event;

  EventInfo? get event => _event;

  set event(EventInfo? value) {
    _event = value;
    venueUtcOffset = value?.utcOffset;
  }

  ScanTask? task;
  Gate? gate;

  /// True after the whole guest list has been downloaded at least once.
  bool hasGuests = false;
  LocalStats stats = const LocalStats();

  bool online = false;
  bool syncing = false;

  /// The admin gave this phone's task to another phone.
  bool released = false;
  String? problem;
  DateTime? lastSyncAt;
  DateTime? lastDownloadAt;

  Timer? _timer;
  Future<void>? _running;
  bool _again = false;
  bool _wantDownload = false;
  bool _switching = false;

  Future<void> init() async {
    serverAddress = await store.getMeta('server') ?? '';
    deviceName = await store.getMeta('device_name') ?? '';
    userName = await store.getMeta('user_name') ?? '';
    email = await store.getMeta('email') ?? '';
    released = await store.getMeta('released') == '1';
    lastSyncAt = parseTime(await store.getMeta('last_sync'));
    lastDownloadAt = parseTime(await store.getMeta('last_download'));
    hasGuests = await store.getMeta('since') != null;

    final savedEvent = await store.getMeta('event');

    if (savedEvent != null) {
      event = EventInfo.fromJson(
        jsonDecode(savedEvent) as Map<String, dynamic>,
      );
      task = ScanTask.parse((await store.getMeta('task'))!);
      final gateId = int.tryParse(await store.getMeta('gate_id') ?? '');
      gate = event!.gates.where((g) => g.id == gateId).firstOrNull;
    }

    if (serverAddress.isNotEmpty) {
      api.server = parseServerAddress(serverAddress);
    }

    api.token = await vault.read();
    hasSession = api.token != null;
    stats = await store.stats(maxConsumption: _event?.maxConsumption ?? 0);
    ready = true;
    notifyListeners();
  }

  void startAutoSync() {
    _timer ??= Timer.periodic(_tick, (_) => syncNow());
    unawaited(syncNow(download: true));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> login({
    required String server,
    required String email,
    required String password,
    required String deviceName,
  }) async {
    final address = parseServerAddress(server);

    if (stats.pending > 0 &&
        serverAddress.isNotEmpty &&
        '$address' != serverAddress) {
      throw ApiException(
        0,
        'Masih ada ${stats.pending} scan untuk $serverAddress. Login ke server itu dahulu.',
      );
    }

    var uuid = await store.getMeta('device_uuid');

    if (uuid == null) {
      uuid = const Uuid().v4();
      await store.setMeta('device_uuid', uuid);
    }

    final isNewServer = '$address' != serverAddress;
    final previousServer = api.server;
    final previousToken = api.token;
    final Map<String, dynamic> response;

    api.server = address;
    api.token = null;

    try {
      response = await api.login(
        email: email.trim(),
        password: password,
        deviceUuid: uuid,
        deviceName: deviceName.trim(),
      );
    } catch (_) {
      api.server = previousServer;
      api.token = previousToken;
      rethrow;
    }

    api.token = response['token'] as String;
    await vault.write(api.token);

    if (isNewServer && event != null) {
      await _forgetEvent();
    }

    serverAddress = '$address';
    this.email = email.trim();
    this.deviceName = deviceName.trim();
    userName = (response['user'] as Map<String, dynamic>)['name'] as String;
    await store.setMeta('server', serverAddress);
    await store.setMeta('email', this.email);
    await store.setMeta('device_name', this.deviceName);
    await store.setMeta('user_name', userName);

    hasSession = true;
    online = true;
    problem = null;
    notifyListeners();
    unawaited(syncNow(download: true));
  }

  /// Refuses while scans are waiting, because logging out erases the guest list.
  Future<void> logout() async {
    await _requireEmptyQueue();

    try {
      await api.logout();
    } on Exception {
      // The token is dropped on this phone either way.
    }

    api.token = null;
    await vault.write(null);
    hasSession = false;
    await _forgetEvent();
    notifyListeners();
  }

  Future<List<EventInfo>> fetchEvents() async => [
    for (final json in await api.events())
      EventInfo.fromJson(json as Map<String, dynamic>),
  ];

  Future<void> assign(
    EventInfo newEvent,
    ScanTask newTask,
    Gate? newGate,
  ) async {
    await _requireEmptyQueue();
    _switching = true;

    try {
      await _running;
      await api.assign(newEvent.id, newTask.value, newGate?.id);

      if (event?.id != newEvent.id) {
        await _forgetEvent();
      }

      event = newEvent;
      task = newTask;
      gate = newGate;
      released = false;
      await store.setMeta('event', jsonEncode(newEvent.toJson()));
      await store.setMeta('task', newTask.value);
      await store.setMeta('gate_id', newGate?.id.toString());
      await store.setMeta('released', null);
    } finally {
      _switching = false;
    }

    notifyListeners();
    unawaited(syncNow(download: true));
  }

  Future<void> _requireEmptyQueue() async {
    if (stats.pending > 0) {
      await syncNow();
    }

    if (stats.pending > 0) {
      throw ApiException(
        0,
        'Masih ada ${stats.pending} scan yang belum terkirim. Sambungkan ke jaringan dan sinkronkan dahulu.',
      );
    }
  }

  Future<void> _forgetEvent() async {
    await store.clearEvent();

    for (final key in const [
      'event',
      'task',
      'gate_id',
      'released',
      'last_sync',
      'last_download',
    ]) {
      await store.setMeta(key, null);
    }

    event = null;
    task = null;
    gate = null;
    released = false;
    hasGuests = false;
    lastSyncAt = null;
    lastDownloadAt = null;
    stats = const LocalStats();
  }

  /// Look up a guest on the phone. When online, an unknown QR triggers one quick refresh
  /// in case the guest was added after the last download.
  Future<Invitation?> find(String raw) async {
    final credential = Credential.parse(raw);
    final invitation = await store.findByCredential(credential);

    if (invitation != null || !online) {
      return invitation;
    }

    await syncNow(download: true)
        .timeout(const Duration(seconds: 6), onTimeout: () {});

    return store.findByCredential(credential);
  }

  Future<ScanRecord> record(
    Invitation invitation,
    ScanAction action,
    Set<int> attendeeIds,
  ) async {
    final record = await store.record(
      invitation.id,
      action,
      attendeeIds,
      event!,
      _clock(),
    );
    await refreshStats();
    unawaited(syncNow());

    return record;
  }

  Future<void> refreshStats() async {
    stats = await store.stats(maxConsumption: _event?.maxConsumption ?? 0);
    notifyListeners();
  }

  /// Send waiting scans, then fetch what other phones recorded. Safe to call at any time.
  Future<void> syncNow({bool download = false}) {
    if (event == null || !hasSession || _switching) {
      return Future.value();
    }

    _wantDownload = _wantDownload || download;

    if (_running != null) {
      _again = true;

      return _running!;
    }

    return _running = _syncLoop();
  }

  Future<void> _syncLoop() async {
    syncing = true;
    notifyListeners();

    try {
      do {
        _again = false;
        await _push();

        final isStale =
            lastDownloadAt == null ||
            _clock().difference(lastDownloadAt!) >= _downloadEvery;

        if (_wantDownload || isStale || !hasGuests) {
          _wantDownload = false;
          await _download();
        }
      } while (_again && !_switching);

      online = true;
      problem = null;
    } on NetworkException catch (error) {
      online = false;
      problem = error.message;
    } on ApiException catch (error) {
      online = true;
      problem = error.message;

      if (error.isUnauthenticated) {
        hasSession = false;
      }
    } catch (error) {
      // Never let an unexpected answer stop the scanner; the queue stays on the phone.
      debugPrint('Sync failed: $error');
      problem = 'Data dari server tidak terbaca. Akan dicoba lagi.';
    } finally {
      syncing = false;
      _running = null;
      stats = await store.stats(maxConsumption: _event?.maxConsumption ?? 0);
      notifyListeners();
    }
  }

  Future<void> _push() async {
    var isFirst = true;

    while (true) {
      final batch = await store.pending();

      // An empty first request doubles as a heartbeat for the admin's phone list.
      if (batch.isEmpty && !isFirst) {
        return;
      }

      isFirst = false;

      final waiting = await store.pendingCount();
      final response = await api.sync(
        event!.id,
        [for (final scan in batch) scan.toPayload()],
        waiting - batch.length,
        _clock(),
      );
      final results = response['results'] as List;
      final answered = {
        for (final r in results) (r as Map<String, dynamic>)['id'],
      };

      await store.saveResults(results);
      online = true;
      lastSyncAt = _clock();
      released = response['assigned'] == false;
      await store.setMeta('last_sync', lastSyncAt!.toIso8601String());
      await store.setMeta('released', released ? '1' : null);
      await refreshStats();

      if (batch.any((scan) => !answered.contains(scan.id))) {
        throw const NetworkException(
          'Jawaban server tidak lengkap. Akan dicoba lagi.',
        );
      }

      if (batch.isEmpty) {
        return;
      }
    }
  }

  Future<void> _download() async {
    final since = await store.getMeta('since');
    String? startedAt;
    int? afterId;

    while (true) {
      final page = await api.guests(event!.id, since: since, afterId: afterId);

      // Changes made while later pages load must be fetched again next time.
      startedAt ??= page['server_time'] as String;
      await store.saveInvitations(page['data'] as List);
      afterId = page['next_after_id'] as int?;
      await refreshStats();

      if (afterId == null) {
        // Rules such as the consumption limit may have been changed by the admin.
        event = EventInfo.fromJson(page['event'] as Map<String, dynamic>);
        await store.setMeta('event', jsonEncode(event!.toJson()));
        final isComplete = await store.finishDownload(
          (page['invitation_ids'] as List).cast<int>(),
          startedAt,
        );

        if (!isComplete) {
          throw const NetworkException(
            'Data tamu belum lengkap. Akan diunduh ulang.',
          );
        }

        break;
      }
    }

    hasGuests = true;
    lastDownloadAt = _clock();
    await store.setMeta('last_download', lastDownloadAt!.toIso8601String());
    await refreshStats();
  }
}
