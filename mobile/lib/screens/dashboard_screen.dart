import 'package:material_ui/material_ui.dart';

import '../app_controller.dart';
import '../models.dart';
import '../scan_rules.dart';

const _green = Color(0xFF15803D);
const _amber = Color(0xFFB45309);
const _red = Color(0xFFB91C1C);

/// What this phone has scanned, what already reached the server, and how far the event is.
class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key, required this.controller});

  final AppController controller;

  String _time(DateTime? time) =>
      time == null ? 'belum pernah' : 'pukul ${formatClock(time)}';

  @override
  Widget build(BuildContext context) {
    final stats = controller.stats;
    final event = controller.event!;
    final isConsumption = controller.task == ScanTask.consumption;
    final unsent = stats.pending;

    return RefreshIndicator(
      onRefresh: () => controller.syncNow(download: true),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 56),
        children: [
          _Header(controller: controller),
          const SizedBox(height: 20),
          const _SectionTitle('Scan dari HP ini'),
          GridView.count(
            crossAxisCount: 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 12,
            crossAxisSpacing: 12,
            childAspectRatio: 1.55,
            children: [
              _StatTile(
                icon: Icons.qr_code_2,
                color: Theme.of(context).colorScheme.primary,
                value: stats.scans,
                label: 'Total scan',
              ),
              _StatTile(
                icon: Icons.cloud_done,
                color: _green,
                value: stats.synced,
                label: 'Sudah tersinkron',
              ),
              _StatTile(
                icon: Icons.schedule,
                color: _amber,
                value: unsent,
                label: 'Menunggu dikirim',
              ),
              _StatTile(
                icon: Icons.warning_amber,
                color: _red,
                value: stats.refused,
                label: 'Ganda / ditolak',
              ),
            ],
          ),
          const SizedBox(height: 12),
          _Card(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _Progress(
                  label: 'Sinkronisasi',
                  done: stats.synced,
                  total: stats.scans,
                  color: unsent == 0 ? _green : _amber,
                ),
                const SizedBox(height: 8),
                Text(
                  stats.scans == 0
                      ? 'Belum ada scan di HP ini.'
                      : unsent == 0
                      ? 'Semua scan sudah sampai di server.'
                      : '$unsent scan tersimpan di HP dan dikirim otomatis saat ada jaringan.',
                  style: TextStyle(color: unsent == 0 ? _green : _amber),
                ),
                const Divider(height: 24),
                if (isConsumption)
                  _Line('Paket diserahkan', '${stats.packages} paket')
                else ...[
                  _Line('Orang dicatat masuk', '${stats.peopleIn} orang'),
                  if (stats.peopleOut > 0)
                    _Line('Izin keluar', '${stats.peopleOut} orang'),
                ],
                _Line('Sinkron terakhir', _time(controller.lastSyncAt)),
              ],
            ),
          ),
          const SizedBox(height: 20),
          const _SectionTitle('Seluruh event'),
          _Card(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _Progress(
                  label: 'Tamu hadir',
                  done: stats.present,
                  total: stats.people,
                  unit: 'orang',
                  color: Theme.of(context).colorScheme.primary,
                ),
                const SizedBox(height: 16),
                _Progress(
                  label: 'Undangan hadir',
                  done: stats.invitationsPresent,
                  total: stats.invitations,
                  unit: 'undangan',
                  color: const Color(0xFF0E7490),
                ),
                const SizedBox(height: 16),
                _Progress(
                  label: 'Konsumsi diambil',
                  done: stats.consumption,
                  total: stats.consumptionQuota,
                  unit: 'paket',
                  color: const Color(0xFF7C3AED),
                ),
                const Divider(height: 24),
                Text(
                  'Termasuk scan HP petugas lain yang sudah diunduh '
                  '(${_time(controller.lastDownloadAt)}). '
                  'Tarik layar ke bawah untuk memperbarui.',
                  style: const TextStyle(fontSize: 13, color: Colors.black54),
                ),
                if (!event.isActive) ...[
                  const SizedBox(height: 8),
                  const Text(
                    'Event belum aktif. Scan baru diterima server saat event berstatus Aktif.',
                    style: TextStyle(fontSize: 13, color: _red),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 16),
          FilledButton.icon(
            style: FilledButton.styleFrom(
              minimumSize: const Size.fromHeight(50),
            ),
            onPressed: controller.syncing || !controller.hasSession
                ? null
                : () => controller.syncNow(download: true),
            icon: const Icon(Icons.sync),
            label: Text(
              controller.syncing ? 'Menyinkronkan…' : 'Sinkronkan sekarang',
            ),
          ),
        ],
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(18),
    decoration: BoxDecoration(
      borderRadius: BorderRadius.circular(20),
      gradient: LinearGradient(
        colors: [
          Theme.of(context).colorScheme.primary,
          const Color(0xFF2E5A8C),
        ],
      ),
    ),
    child: Row(
      children: [
        const CircleAvatar(
          radius: 24,
          backgroundColor: Colors.white24,
          child: Icon(Icons.badge_outlined, color: Colors.white),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Halo, ${controller.userName}',
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                ),
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 2),
              Text(
                'HP: ${controller.deviceName}',
                style: const TextStyle(color: Colors.white70, fontSize: 13),
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
        ),
      ],
    ),
  );
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(left: 4, bottom: 10),
    child: Text(
      text,
      style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
    ),
  );
}

class _Card extends StatelessWidget {
  const _Card({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => Card(
    margin: EdgeInsets.zero,
    color: Colors.white,
    child: Padding(padding: const EdgeInsets.all(16), child: child),
  );
}

class _StatTile extends StatelessWidget {
  const _StatTile({
    required this.icon,
    required this.color,
    required this.value,
    required this.label,
  });

  final IconData icon;
  final Color color;
  final int value;
  final String label;

  @override
  Widget build(BuildContext context) => _Card(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Icon(icon, color: color),
        Text(
          '$value',
          style: TextStyle(
            fontSize: 26,
            fontWeight: FontWeight.w800,
            color: color,
          ),
        ),
        Text(
          label,
          style: const TextStyle(fontSize: 13),
          overflow: TextOverflow.ellipsis,
        ),
      ],
    ),
  );
}

class _Progress extends StatelessWidget {
  const _Progress({
    required this.label,
    required this.done,
    required this.total,
    required this.color,
    this.unit = 'scan',
  });

  final String label;
  final int done;
  final int total;
  final Color color;
  final String unit;

  @override
  Widget build(BuildContext context) {
    final ratio = total == 0 ? 0.0 : (done / total).clamp(0.0, 1.0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                label,
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
            ),
            Text(
              '$done / $total $unit · ${(ratio * 100).round()}%',
              style: const TextStyle(fontSize: 13),
            ),
          ],
        ),
        const SizedBox(height: 6),
        ClipRRect(
          borderRadius: BorderRadius.circular(6),
          child: LinearProgressIndicator(
            value: ratio,
            minHeight: 10,
            color: color,
            backgroundColor: color.withValues(alpha: 0.15),
          ),
        ),
      ],
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Row(
      children: [
        Expanded(child: Text(label)),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
      ],
    ),
  );
}
