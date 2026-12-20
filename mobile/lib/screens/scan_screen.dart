import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:wakelock_plus/wakelock_plus.dart';

import '../app_controller.dart';
import '../feedback.dart';
import '../local_store.dart';
import '../models.dart';
import '../scan_rules.dart';
import 'search_sheet.dart';

const _green = Color(0xFF15803D);
const _red = Color(0xFFB91C1C);

class _Result {
  const _Result({
    required this.isSuccess,
    required this.title,
    required this.message,
    this.guest,
    this.footnote,
  });

  final bool isSuccess;
  final String title;
  final String message;
  final String? guest;
  final String? footnote;
}

class ScanScreen extends StatefulWidget {
  const ScanScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<ScanScreen> createState() => _ScanScreenState();
}

class _ScanScreenState extends State<ScanScreen> {
  static const _autoCloseSeconds = 10;

  /// A QR still in front of the camera is ignored until it has been away this long.
  static const _sameCodePause = Duration(seconds: 4);

  final _camera = MobileScannerController(
    formats: const [BarcodeFormat.qrCode],
  );
  final _feedback = ScanFeedback();

  bool _isCheckOut = false;
  bool _busy = false;
  _Result? _result;
  Invitation? _choice;
  List<Attendee> _eligible = const [];
  Set<int> _selected = {};

  String? _lastCode;
  DateTime _lastSeen = DateTime.fromMillisecondsSinceEpoch(0);
  Timer? _closeTimer;
  int _secondsLeft = 0;

  AppController get _app => widget.controller;

  ScanAction get _action => _app.task == ScanTask.consumption
      ? ScanAction.consumption
      : (_isCheckOut ? ScanAction.checkOut : ScanAction.checkIn);

  @override
  void initState() {
    super.initState();
    unawaited(WakelockPlus.enable());
  }

  @override
  void dispose() {
    _closeTimer?.cancel();
    _feedback.dispose();
    unawaited(_camera.dispose());
    unawaited(WakelockPlus.disable());
    super.dispose();
  }

  void _onDetect(BarcodeCapture capture) {
    final code = capture.barcodes.firstOrNull?.rawValue;

    if (code == null) {
      return;
    }

    final now = DateTime.now();
    final isSame =
        code == _lastCode && now.difference(_lastSeen) < _sameCodePause;

    if (isSame) {
      _lastSeen = now;

      return;
    }

    if (_busy ||
        _result != null ||
        _choice != null ||
        !_app.hasGuests ||
        _app.released) {
      return;
    }

    _lastCode = code;
    _lastSeen = now;
    unawaited(_lookUp(code));
  }

  Future<void> _lookUp(String code) async {
    setState(() => _busy = true);
    final invitation = await _app.find(code);

    if (!mounted) {
      return;
    }

    setState(() => _busy = false);

    if (invitation == null) {
      _show(
        _Result(
          isSuccess: false,
          title: 'QR tidak terdaftar',
          message: 'Tidak ada di data event ini. Arahkan tamu ke panitia.',
          footnote: _app.lastDownloadAt == null
              ? null
              : 'Data tamu di HP: pukul ${formatClock(_app.lastDownloadAt!)}',
        ),
      );
    } else {
      await _handle(invitation);
    }
  }

  Future<void> _handle(Invitation invitation) async {
    final event = _app.event!;
    final decision = decide(invitation, _action, event, DateTime.now());

    if (!decision.isAllowed) {
      _show(
        _Result(
          isSuccess: false,
          guest: invitation.name,
          title: decision.title!,
          message: decision.message!,
        ),
      );

      return;
    }

    // Record at once only when there is no doubt about who is standing here.
    if (invitation.attendees.length == 1) {
      await _record(invitation, {decision.eligible.first.id});

      return;
    }

    final limit = _limit(invitation, decision.eligible);

    unawaited(_feedback.play(ScanSound.select));
    setState(() {
      _choice = invitation;
      _eligible = decision.eligible;
      _selected = {
        for (final attendee in decision.eligible.take(limit)) attendee.id,
      };
    });
  }

  /// How many people may be recorded now: everyone eligible, but never more packages than are left.
  int _limit(Invitation invitation, List<Attendee> eligible) =>
      _action == ScanAction.consumption
      ? remainingPackages(
          invitation,
          _app.event!,
        ).clamp(0, eligible.length).toInt()
      : eligible.length;

  Future<void> _record(Invitation invitation, Set<int> attendeeIds) async {
    if (_busy) {
      return;
    }

    setState(() => _busy = true);

    try {
      final record = await _app.record(invitation, _action, attendeeIds);
      final count = record.attendeeNames.length;
      final named = _app.event!.namedAttendees;

      _show(
        _Result(
          isSuccess: true,
          guest: named ? invitation.category : null,
          title: switch (record.action) {
            ScanAction.checkIn =>
              named ? 'Silakan masuk' : 'Silakan masuk $count orang',
            ScanAction.checkOut =>
              named ? 'Izin keluar tercatat' : 'Izin keluar $count orang',
            ScanAction.consumption => 'Serahkan $count paket',
          },
          message: named
              ? record.attendeeNames.join('\n')
              : [invitation.name, ?invitation.category].join('\n'),
          footnote: _app.online
              ? null
              : 'Tersimpan di HP. Dikirim saat ada jaringan.',
        ),
      );
    } on ScanConflict {
      _show(
        const _Result(
          isSuccess: false,
          title: 'Data baru saja berubah',
          message: 'Tamu ini baru dicatat di HP lain. Scan ulang QR-nya.',
        ),
      );
    } finally {
      if (mounted) {
        setState(() {
          _busy = false;
          _choice = null;
        });
      }
    }
  }

  void _show(_Result result) {
    if (!mounted) {
      return;
    }

    unawaited(
      _feedback.play(result.isSuccess ? ScanSound.success : ScanSound.error),
    );
    _closeTimer?.cancel();
    setState(() {
      _choice = null;
      _result = result;
      _secondsLeft = _autoCloseSeconds;
    });

    // Refusals stay until the officer has read them.
    if (result.isSuccess) {
      _closeTimer = Timer.periodic(const Duration(seconds: 1), (_) {
        if (_secondsLeft <= 1) {
          _close();
        } else {
          setState(() => _secondsLeft--);
        }
      });
    }
  }

  void _close() {
    _closeTimer?.cancel();
    _lastSeen = DateTime.now();
    setState(() => _result = null);
  }

  Future<void> _search() async {
    final invitation = await showModalBottomSheet<Invitation>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => SearchSheet(store: _app.store),
    );

    if (invitation != null && mounted) {
      await _handle(invitation);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_app.released) {
      return const _Notice(
        icon: Icons.phonelink_off,
        title: 'Tugas HP ini sudah dilepas admin',
        message:
            'Jangan scan dengan HP ini. Pilih tugas lagi lewat menu Sinkron.',
      );
    }

    if (!_app.hasGuests) {
      return _Notice(
        icon: Icons.cloud_download_outlined,
        title: _app.syncing
            ? 'Mengunduh data tamu…'
            : 'Data tamu belum lengkap',
        message: _app.syncing
            ? '${_app.stats.invitations} undangan tersimpan. Jangan tutup aplikasi.'
            : _app.problem ?? 'Sambungkan HP ke jaringan.',
        action: _app.syncing ? null : () => _app.syncNow(download: true),
      );
    }

    return PopScope(
      canPop: _result == null && _choice == null,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          _closeTimer?.cancel();
          setState(() {
            _result = null;
            _choice = null;
          });
        }
      },
      child: Stack(
        fit: StackFit.expand,
        children: [
          MobileScanner(
            controller: _camera,
            onDetect: _onDetect,
            errorBuilder: (context, error) => _Notice(
              icon: Icons.no_photography_outlined,
              title: error.errorCode == MobileScannerErrorCode.permissionDenied
                  ? 'Izin kamera belum diberikan'
                  : 'Kamera tidak dapat dibuka',
              message:
                  error.errorCode == MobileScannerErrorCode.permissionDenied
                  ? 'Buka Pengaturan HP > Aplikasi > Presensi Petugas > Izin, lalu aktifkan Kamera. Tamu tetap bisa dicari lewat nama.'
                  : 'Tutup aplikasi kamera lain, lalu coba lagi. Tamu tetap bisa dicari lewat nama.',
              action: () => _camera.start(),
            ),
          ),
          const IgnorePointer(child: _Frame()),
          Positioned(left: 0, right: 0, top: 12, child: _buildTop()),
          Positioned(left: 16, right: 16, bottom: 46, child: _buildBottom()),
          if (_busy && _choice == null)
            const ColoredBox(
              color: Colors.black45,
              child: Center(
                child: CircularProgressIndicator(color: Colors.white),
              ),
            ),
          if (_choice != null)
            BlockSemantics(
              child: _app.event!.namedAttendees
                  ? _buildChoice(_choice!)
                  : _buildCount(_choice!),
            ),
          if (_result != null) BlockSemantics(child: _buildResult(_result!)),
        ],
      ),
    );
  }

  Widget _buildTop() {
    final stats = _app.stats;

    return Column(
      children: [
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
          decoration: BoxDecoration(
            color: Colors.black87,
            borderRadius: BorderRadius.circular(20),
          ),
          child: Text(
            _app.task == ScanTask.consumption
                ? 'Konsumsi diambil: ${stats.consumption} paket'
                : 'Hadir: ${stats.present} dari ${stats.people} orang',
            style: const TextStyle(
              color: Colors.white,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
        if (_app.task == ScanTask.arrival) ...[
          const SizedBox(height: 10),
          SegmentedButton<bool>(
            style: SegmentedButton.styleFrom(
              backgroundColor: Colors.white,
              selectedBackgroundColor: _isCheckOut
                  ? const Color(0xFFFBBF24)
                  : const Color(0xFFBBF7D0),
            ),
            segments: const [
              ButtonSegment(
                value: false,
                label: Text('Masuk'),
                icon: Icon(Icons.login),
              ),
              ButtonSegment(
                value: true,
                label: Text('Izin keluar'),
                icon: Icon(Icons.logout),
              ),
            ],
            selected: {_isCheckOut},
            onSelectionChanged: (value) =>
                setState(() => _isCheckOut = value.first),
          ),
        ],
      ],
    );
  }

  Widget _buildBottom() => Row(
    children: [
      Expanded(
        child: FilledButton.icon(
          onPressed: _search,
          icon: const Icon(Icons.search),
          label: const Text('Cari nama atau NIM'),
        ),
      ),
      const SizedBox(width: 12),
      ValueListenableBuilder(
        valueListenable: _camera,
        builder: (_, state, _) => IconButton.filled(
          tooltip: 'Senter',
          iconSize: 26,
          padding: const EdgeInsets.all(13),
          onPressed: state.torchState == TorchState.unavailable
              ? null
              : _camera.toggleTorch,
          icon: Icon(
            state.torchState == TorchState.on
                ? Icons.flash_on
                : Icons.flash_off,
          ),
        ),
      ),
    ],
  );

  Widget _buildChoice(Invitation invitation) {
    final isConsumption = _action == ScanAction.consumption;
    final limit = isConsumption
        ? remainingPackages(invitation, _app.event!)
        : invitation.attendees.length;

    return Material(
      color: Colors.white,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 20, 20, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  switch (_action) {
                    ScanAction.checkIn => 'Siapa yang datang?',
                    ScanAction.checkOut => 'Siapa yang izin keluar?',
                    ScanAction.consumption => 'Siapa yang mengambil konsumsi?',
                  },
                  style: const TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  'Undangan ${invitation.name}'
                  '${invitation.category == null ? '' : ' · ${invitation.category}'}'
                  '${isConsumption ? '\nSisa jatah: $limit paket' : ''}',
                ),
              ],
            ),
          ),
          Expanded(
            child: ListView(
              children: [
                for (final attendee in invitation.attendees)
                  _buildChoiceTile(attendee, limit: limit),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 48),
            child: Row(
              children: [
                OutlinedButton(
                  style: OutlinedButton.styleFrom(
                    minimumSize: const Size(96, 52),
                  ),
                  onPressed: () => setState(() => _choice = null),
                  child: const Text('Batal'),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    onPressed: _selected.isEmpty || _busy
                        ? null
                        : () => _record(invitation, _selected),
                    child: Text(switch (_action) {
                      ScanAction.checkIn =>
                        'Catat masuk ${_selected.length} orang',
                      ScanAction.checkOut =>
                        'Catat keluar ${_selected.length} orang',
                      ScanAction.consumption =>
                        'Serahkan ${_selected.length} paket',
                    }),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Graduations: names are not recorded, so the officer only says how many came.
  Widget _buildCount(Invitation invitation) {
    final limit = _limit(invitation, _eligible);
    final unit = _action == ScanAction.consumption ? 'paket' : 'orang';
    final done = switch (_action) {
      ScanAction.checkIn =>
        invitation.attendees.where((a) => a.presence == Presence.inside).length,
      ScanAction.checkOut => 0,
      ScanAction.consumption =>
        invitation.attendees.where((a) => a.consumptionTakenAt != null).length,
    };
    final doneText = switch (_action) {
      ScanAction.checkIn => '$done orang sudah di dalam',
      ScanAction.checkOut => '',
      ScanAction.consumption => '$done paket sudah diambil',
    };

    return Material(
      color: Colors.white,
      child: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 20, 20, 48),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Spacer(),
              Icon(
                Icons.school,
                size: 56,
                color: Theme.of(context).colorScheme.primary,
              ),
              const SizedBox(height: 12),
              Text(
                invitation.name,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 26,
                  fontWeight: FontWeight.w800,
                ),
              ),
              if (invitation.category != null)
                Text(
                  invitation.category!,
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 16),
                ),
              const SizedBox(height: 28),
              Text(
                switch (_action) {
                  ScanAction.checkIn => 'Berapa orang yang hadir?',
                  ScanAction.checkOut => 'Berapa orang yang izin keluar?',
                  ScanAction.consumption => 'Berapa paket yang diambil?',
                },
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w600,
                ),
              ),
              if (done > 0) ...[
                const SizedBox(height: 4),
                Text(
                  doneText,
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Color(0xFFB45309)),
                ),
              ],
              const SizedBox(height: 20),
              Row(
                children: [
                  for (
                    var count = 1;
                    count <= invitation.attendees.length;
                    count++
                  ) ...[
                    if (count > 1) const SizedBox(width: 14),
                    Expanded(
                      child: _CountButton(
                        count: count,
                        unit: unit,
                        onPressed: count > limit || _busy
                            ? null
                            : () => _record(invitation, {
                                for (final a in _eligible.take(count)) a.id,
                              }),
                      ),
                    ),
                  ],
                ],
              ),
              const Spacer(),
              OutlinedButton(
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(52),
                ),
                onPressed: () => setState(() => _choice = null),
                child: const Text('Batal'),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildChoiceTile(Attendee attendee, {required int limit}) {
    final canSelect = _eligible.any((a) => a.id == attendee.id);
    final isSelected = _selected.contains(attendee.id);
    final taken = attendee.consumptionTakenAt;
    final status = _action == ScanAction.consumption
        ? (taken == null ? null : 'Sudah mengambil pukul ${formatClock(taken)}')
        : (canSelect && attendee.presence == Presence.notArrived
              ? null
              : attendee.presence.label);
    final details = [?attendee.relationship, ?status].join(' · ');

    return CheckboxListTile(
      controlAffinity: ListTileControlAffinity.leading,
      value: isSelected,
      onChanged: !canSelect || (!isSelected && _selected.length >= limit)
          ? null
          : (value) => setState(
              () => value!
                  ? _selected.add(attendee.id)
                  : _selected.remove(attendee.id),
            ),
      title: Text(attendee.name, style: const TextStyle(fontSize: 18)),
      subtitle: details.isEmpty ? null : Text(details),
    );
  }

  Widget _buildResult(_Result result) => Semantics(
    liveRegion: true,
    child: Material(
      color: result.isSuccess ? _green : _red,
      child: InkWell(
        onTap: _close,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(24, 24, 24, 52),
          child: Column(
            children: [
              Expanded(
                child: Center(
                  child: SingleChildScrollView(
                    child: Column(
                      children: [
                        Icon(
                          result.isSuccess ? Icons.check_circle : Icons.cancel,
                          size: 104,
                          color: Colors.white,
                        ),
                        const SizedBox(height: 16),
                        Text(
                          result.title,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 32,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        if (result.guest != null) ...[
                          const SizedBox(height: 6),
                          Text(
                            result.guest!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 18,
                            ),
                          ),
                        ],
                        const SizedBox(height: 18),
                        Text(
                          result.message,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 22,
                            fontWeight: FontWeight.w600,
                            height: 1.4,
                          ),
                        ),
                        if (result.footnote != null) ...[
                          const SizedBox(height: 18),
                          Text(
                            result.footnote!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 15,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ),
              ),
              FilledButton(
                style: FilledButton.styleFrom(
                  backgroundColor: Colors.white,
                  foregroundColor: result.isSuccess ? _green : _red,
                  minimumSize: const Size.fromHeight(56),
                ),
                onPressed: _close,
                child: Text(
                  result.isSuccess
                      ? 'Scan berikutnya ($_secondsLeft)'
                      : 'Scan berikutnya',
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class _CountButton extends StatelessWidget {
  const _CountButton({
    required this.count,
    required this.unit,
    required this.onPressed,
  });

  final int count;
  final String unit;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => FilledButton(
    style: FilledButton.styleFrom(
      padding: const EdgeInsets.symmetric(vertical: 22),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
    ),
    onPressed: onPressed,
    child: Column(
      children: [
        Icon(count == 1 ? Icons.person : Icons.people, size: 40),
        const SizedBox(height: 6),
        Text(
          '$count $unit',
          style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800),
        ),
      ],
    ),
  );
}

class _Frame extends StatelessWidget {
  const _Frame();

  @override
  Widget build(BuildContext context) => Center(
    child: FractionallySizedBox(
      widthFactor: 0.65,
      child: AspectRatio(
        aspectRatio: 1,
        child: DecoratedBox(
          decoration: BoxDecoration(
            border: Border.all(color: Colors.white, width: 4),
            borderRadius: BorderRadius.circular(24),
          ),
        ),
      ),
    ),
  );
}

class _Notice extends StatelessWidget {
  const _Notice({
    required this.icon,
    required this.title,
    required this.message,
    this.action,
  });

  final IconData icon;
  final String title;
  final String message;
  final VoidCallback? action;

  @override
  Widget build(BuildContext context) => ColoredBox(
    color: const Color(0xFFF4F6F9),
    child: Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(32),
        child: Column(
          children: [
            Icon(icon, size: 64, color: Theme.of(context).colorScheme.primary),
            const SizedBox(height: 16),
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 8),
            Text(message, textAlign: TextAlign.center),
            if (action != null) ...[
              const SizedBox(height: 20),
              FilledButton(onPressed: action, child: const Text('Coba lagi')),
            ],
          ],
        ),
      ),
    ),
  );
}
