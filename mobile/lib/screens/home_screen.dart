import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../app_controller.dart';
import 'dashboard_screen.dart';
import 'guests_screen.dart';
import 'history_screen.dart';
import 'login_screen.dart';
import 'scan_screen.dart';
import 'status_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  static const _dashboardTab = 0;
  static const _guestsTab = 1;
  static const _scanTab = 2;
  static const _historyTab = 3;

  int _tab = _scanTab;

  AppController get _controller => widget.controller;

  Future<void> _select(int tab) async {
    // Leaving the history means its conflicts have been read.
    if (_tab == _historyTab && tab != _historyTab) {
      await _controller.store.markAttentionSeen();
      unawaited(_controller.refreshStats());
    }

    setState(() => _tab = tab);
  }

  @override
  Widget build(BuildContext context) {
    final event = _controller.event!;
    final stats = _controller.stats;
    final gate = _controller.gate;

    return Scaffold(
      appBar: AppBar(
        backgroundColor: Theme.of(context).colorScheme.primary,
        foregroundColor: Colors.white,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              event.name,
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
              overflow: TextOverflow.ellipsis,
            ),
            Text(
              'Tugas: ${_controller.task!.label}${gate == null ? '' : ' · ${gate.name}'}',
              style: const TextStyle(fontSize: 13),
              overflow: TextOverflow.ellipsis,
            ),
          ],
        ),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: _ConnectionBadge(controller: _controller),
          ),
        ],
      ),
      body: Column(
        children: [
          if (!_controller.hasSession)
            _Banner(
              text: 'Sesi login berakhir. Scan tetap tersimpan di HP.',
              action: 'Login ulang',
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) =>
                      LoginScreen(controller: _controller, isRenewal: true),
                ),
              ),
            )
          else if (_controller.online && _controller.problem != null)
            _Banner(
              text: _controller.problem!,
              action: 'Coba lagi',
              onPressed: () => _controller.syncNow(),
            ),
          Expanded(
            child: switch (_tab) {
              _dashboardTab => DashboardScreen(controller: _controller),
              _guestsTab => GuestsScreen(controller: _controller),
              _scanTab => ScanScreen(controller: _controller),
              _historyTab => HistoryScreen(controller: _controller),
              _ => StatusScreen(controller: _controller),
            },
          ),
        ],
      ),
      // Hidden while typing, so it does not float above the keyboard.
      floatingActionButton: MediaQuery.viewInsetsOf(context).bottom > 0
          ? null
          : ScanButton(
              isSelected: _tab == _scanTab,
              onPressed: () => _select(_scanTab),
            ),
      floatingActionButtonLocation: FloatingActionButtonLocation.centerDocked,
      bottomNavigationBar: _BottomNav(
        selected: _tab,
        onSelect: _select,
        items: [
          const _NavItem(
            Icons.dashboard_outlined,
            Icons.dashboard,
            'Dashboard',
          ),
          const _NavItem(Icons.people_outline, Icons.people, 'Data'),
          const _NavItem(Icons.qr_code_scanner, Icons.qr_code_scanner, 'Scan'),
          _NavItem(
            Icons.history,
            Icons.history,
            'Riwayat',
            badge: stats.attention,
          ),
          _NavItem(
            Icons.sync,
            Icons.sync,
            'Sinkron',
            badge: stats.pending,
            badgeColor: const Color(0xFFB45309),
          ),
        ],
      ),
    );
  }
}

class _NavItem {
  const _NavItem(
    this.icon,
    this.selectedIcon,
    this.label, {
    this.badge = 0,
    this.badgeColor,
  });

  final IconData icon;
  final IconData selectedIcon;
  final String label;
  final int badge;
  final Color? badgeColor;
}

/// Five tabs. The scanner sits in the middle as a larger raised button, because it is used most.
class _BottomNav extends StatelessWidget {
  const _BottomNav({
    required this.selected,
    required this.onSelect,
    required this.items,
  });

  final int selected;
  final ValueChanged<int> onSelect;
  final List<_NavItem> items;

  int get _center => items.length ~/ 2;

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;

    return BottomAppBar(
      color: Colors.white,
      elevation: 12,
      height: 68,
      padding: EdgeInsets.zero,
      shape: const CircularNotchedRectangle(),
      notchMargin: 6,
      child: Row(
        children: [
          for (final (index, item) in items.indexed)
            Expanded(
              child: index == _center
                  ? _buildCenterLabel(item, primary, index)
                  : _buildItem(item, primary, index),
            ),
        ],
      ),
    );
  }

  Widget _buildItem(_NavItem item, Color primary, int index) {
    final isSelected = index == selected;
    final color = isSelected ? primary : const Color(0xFF64748B);

    return InkResponse(
      onTap: () => onSelect(index),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Badge(
            isLabelVisible: item.badge > 0,
            backgroundColor: item.badgeColor,
            label: Text('${item.badge}'),
            child: Icon(
              isSelected ? item.selectedIcon : item.icon,
              color: color,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            item.label,
            style: TextStyle(
              fontSize: 12,
              color: color,
              fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
            ),
          ),
        ],
      ),
    );
  }

  /// The button itself is [ScanButton]; the bar only shows its label under the notch.
  Widget _buildCenterLabel(_NavItem item, Color primary, int index) =>
      ExcludeSemantics(
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => onSelect(index),
          child: Align(
            alignment: Alignment.bottomCenter,
            child: Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                item.label,
                style: TextStyle(
                  fontSize: 12,
                  color: primary,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
          ),
        ),
      );
}

class ScanButton extends StatelessWidget {
  const ScanButton({
    super.key,
    required this.isSelected,
    required this.onPressed,
  });

  final bool isSelected;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;

    return SizedBox(
      width: 70,
      height: 70,
      child: FloatingActionButton(
        tooltip: 'Scan QR',
        heroTag: null,
        elevation: 6,
        shape: const CircleBorder(
          side: BorderSide(color: Colors.white, width: 3),
        ),
        backgroundColor: isSelected ? primary : const Color(0xFF2E5A8C),
        foregroundColor: Colors.white,
        onPressed: onPressed,
        child: const Icon(Icons.qr_code_scanner, size: 36),
      ),
    );
  }
}

class _ConnectionBadge extends StatelessWidget {
  const _ConnectionBadge({required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    final pending = controller.stats.pending;
    final online = controller.online;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: online ? const Color(0xFF15803D) : const Color(0xFFB45309),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            online ? Icons.cloud_done : Icons.cloud_off,
            size: 16,
            color: Colors.white,
          ),
          const SizedBox(width: 6),
          Text(
            pending > 0 ? '$pending antre' : (online ? 'Terhubung' : 'Offline'),
            style: const TextStyle(
              color: Colors.white,
              fontSize: 12,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class _Banner extends StatelessWidget {
  const _Banner({
    required this.text,
    required this.action,
    required this.onPressed,
  });

  final String text;
  final String action;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => Material(
    color: const Color(0xFFFEF3C7),
    child: Padding(
      padding: const EdgeInsets.only(left: 16, right: 4),
      child: Row(
        children: [
          Expanded(
            child: Text(text, style: const TextStyle(color: Color(0xFF78350F))),
          ),
          TextButton(onPressed: onPressed, child: Text(action)),
        ],
      ),
    ),
  );
}
