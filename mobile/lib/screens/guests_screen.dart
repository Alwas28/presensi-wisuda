import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../app_controller.dart';
import '../models.dart';
import '../scan_rules.dart';

const _green = Color(0xFF15803D);
const _grey = Color(0xFF64748B);

/// The guest list stored on this phone. Works without network.
class GuestsScreen extends StatefulWidget {
  const GuestsScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<GuestsScreen> createState() => _GuestsScreenState();
}

class _GuestsScreenState extends State<GuestsScreen> {
  static const _pageSize = 50;

  final _scroll = ScrollController();
  final List<Invitation> _items = [];
  String _text = '';
  GuestFilter _filter = GuestFilter.all;
  bool _loading = false;
  bool _hasMore = true;
  Timer? _debounce;
  int _request = 0;
  String _signature = '';

  AppController get _app => widget.controller;

  bool get _isConsumption => _app.task == ScanTask.consumption;

  String get _statsSignature {
    final stats = _app.stats;

    return '${stats.invitations}/${stats.present}/${stats.consumption}/${stats.scans}';
  }

  @override
  void initState() {
    super.initState();
    _signature = _statsSignature;
    _scroll.addListener(() {
      if (_scroll.position.extentAfter < 400) {
        unawaited(_loadMore());
      }
    });
    unawaited(_reload());
  }

  @override
  void didUpdateWidget(GuestsScreen oldWidget) {
    super.didUpdateWidget(oldWidget);

    // A scan or download changed the data: refresh what is on screen, keep the scroll position.
    if (_statsSignature != _signature) {
      _signature = _statsSignature;
      unawaited(_reload(keep: _items.length));
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _reload({int keep = 0}) async {
    final request = ++_request;
    final rows = await _app.store.browse(
      text: _text,
      filter: _filter,
      task: _app.task!,
      limit: keep < _pageSize ? _pageSize : keep,
    );

    if (!mounted || request != _request) {
      return;
    }

    setState(() {
      _items
        ..clear()
        ..addAll(rows);
      _hasMore = rows.length >= (keep < _pageSize ? _pageSize : keep);
    });
  }

  Future<void> _loadMore() async {
    if (_loading || !_hasMore) {
      return;
    }

    _loading = true;
    final request = _request;
    final rows = await _app.store.browse(
      text: _text,
      filter: _filter,
      task: _app.task!,
      limit: _pageSize,
      offset: _items.length,
    );
    _loading = false;

    if (!mounted || request != _request) {
      return;
    }

    setState(() {
      _items.addAll(rows);
      _hasMore = rows.length == _pageSize;
    });
  }

  void _search(String text) {
    _text = text;
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 250), _reload);
  }

  void _showDetail(Invitation invitation) => showModalBottomSheet<void>(
    context: context,
    useSafeArea: true,
    isScrollControlled: true,
    builder: (_) =>
        _Detail(invitation: invitation, named: _app.event!.namedAttendees),
  );

  @override
  Widget build(BuildContext context) {
    final stats = _app.stats;
    final download = _app.lastDownloadAt;

    return Column(
      children: [
        Container(
          color: Colors.white,
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                '${stats.invitations} undangan · ${stats.people} orang tersimpan di HP',
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
              Text(
                download == null
                    ? 'Belum diunduh'
                    : 'Diunduh terakhir pukul ${formatClock(download)}',
                style: const TextStyle(fontSize: 13, color: _grey),
              ),
              const SizedBox(height: 10),
              TextField(
                onChanged: _search,
                textInputAction: TextInputAction.search,
                decoration: const InputDecoration(
                  hintText: 'Cari nama, NIM, atau kode',
                  prefixIcon: Icon(Icons.search),
                  isDense: true,
                ),
              ),
              const SizedBox(height: 10),
              SegmentedButton<GuestFilter>(
                showSelectedIcon: false,
                segments: [
                  for (final filter in GuestFilter.values)
                    ButtonSegment(
                      value: filter,
                      label: Text(switch (filter) {
                        GuestFilter.all => 'Semua',
                        GuestFilter.done =>
                          _isConsumption ? 'Sudah ambil' : 'Sudah hadir',
                        GuestFilter.waiting =>
                          _isConsumption ? 'Belum ambil' : 'Belum hadir',
                      }),
                    ),
                ],
                selected: {_filter},
                onSelectionChanged: (value) {
                  setState(() => _filter = value.first);
                  unawaited(_reload());
                },
              ),
            ],
          ),
        ),
        const Divider(height: 1),
        Expanded(
          child: _items.isEmpty
              ? Center(
                  child: Text(
                    stats.invitations == 0
                        ? 'Data tamu belum diunduh.'
                        : 'Tidak ada tamu yang cocok.',
                  ),
                )
              : RefreshIndicator(
                  onRefresh: () => _app.syncNow(download: true),
                  child: ListView.separated(
                    padding: const EdgeInsets.only(bottom: 48),
                    controller: _scroll,
                    physics: const AlwaysScrollableScrollPhysics(),
                    itemCount: _items.length,
                    separatorBuilder: (_, _) => const Divider(height: 1),
                    itemBuilder: (context, index) => _GuestTile(
                      invitation: _items[index],
                      isConsumption: _isConsumption,
                      onTap: () => _showDetail(_items[index]),
                    ),
                  ),
                ),
        ),
      ],
    );
  }
}

class _GuestTile extends StatelessWidget {
  const _GuestTile({
    required this.invitation,
    required this.isConsumption,
    required this.onTap,
  });

  final Invitation invitation;
  final bool isConsumption;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final total = invitation.attendees.length;
    final done = invitation.attendees
        .where(
          (a) => isConsumption
              ? a.consumptionTakenAt != null
              : a.firstCheckedInAt != null,
        )
        .length;
    final color = done == 0 ? _grey : _green;

    return ListTile(
      tileColor: Colors.white,
      onTap: onTap,
      title: Text(
        invitation.name,
        style: const TextStyle(fontWeight: FontWeight.w600),
      ),
      subtitle: Text(
        [
          invitation.idLabel,
          ?invitation.category,
          if (invitation.status == 'revoked') 'DICABUT',
        ].join(' · '),
      ),
      trailing: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(
          color: color.withValues(alpha: 0.12),
          borderRadius: BorderRadius.circular(20),
        ),
        child: Text(
          isConsumption ? '$done/$total paket' : '$done/$total hadir',
          style: TextStyle(color: color, fontWeight: FontWeight.w700),
        ),
      ),
    );
  }
}

class _Detail extends StatelessWidget {
  const _Detail({required this.invitation, required this.named});

  final Invitation invitation;
  final bool named;

  String _arrival(Attendee attendee) {
    final time = attendee.lastMovementAt ?? attendee.firstCheckedInAt;

    return attendee.presence == Presence.notArrived || time == null
        ? attendee.presence.label
        : '${attendee.presence.label} · ${formatClock(time)}';
  }

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          invitation.name,
          style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
        ),
        Text(
          [
            if (invitation.nim != null) 'NIM ${invitation.nim}',
            'Kode ${invitation.code}',
            ?invitation.category,
            if (invitation.status == 'revoked') 'Undangan dicabut',
          ].join(' · '),
        ),
        const SizedBox(height: 16),
        for (final (index, attendee) in invitation.attendees.indexed)
          Card(
            color: Colors.white,
            margin: const EdgeInsets.only(bottom: 8),
            child: ListTile(
              leading: CircleAvatar(child: Text('${index + 1}')),
              title: Text(named ? attendee.name : 'Orang ke-${index + 1}'),
              subtitle: Text(
                [
                  if (named) ?attendee.relationship,
                  'Kedatangan: ${_arrival(attendee)}',
                  attendee.consumptionTakenAt == null
                      ? 'Konsumsi: belum'
                      : 'Konsumsi: ${formatClock(attendee.consumptionTakenAt!)}',
                ].join('\n'),
              ),
              isThreeLine: true,
            ),
          ),
      ],
    ),
  );
}
