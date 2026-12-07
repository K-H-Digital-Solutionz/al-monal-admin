import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../core/theme/app_theme.dart';
import '../../auth/application/auth_provider.dart';

class RiderProfileButton extends StatelessWidget {
  const RiderProfileButton({super.key});

  String _initials(String name) {
    final parts =
        name.trim().split(RegExp(r'\s+')).where((part) => part.isNotEmpty);
    return parts
        .take(2)
        .map((part) => part.characters.first.toUpperCase())
        .join();
  }

  Widget _riderAvatar(String name, {double radius = 15}) {
    final initials = _initials(name);
    return CircleAvatar(
      radius: radius,
      backgroundColor: AppColors.gold,
      foregroundColor: AppColors.navy,
      child: initials.isEmpty
          ? Icon(Icons.person_outline, size: radius + 2)
          : Text(initials,
              style: TextStyle(
                  fontSize: radius * 0.78, fontWeight: FontWeight.w700)),
    );
  }

  void _openProfile(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (context) {
        final auth = context.watch<AuthProvider>();
        final user = auth.user;
        final rider = auth.rider;
        if (user == null) return const SizedBox.shrink();

        final onDuty = rider?.isActive == true;
        final dutyTime = (onDuty ? rider?.dutyStartedAt : rider?.statusChangedAt)?.toLocal();
        final localizations = MaterialLocalizations.of(context);

        return SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(24, 4, 24, 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Row(
                  children: [
                    _riderAvatar(user.name, radius: 27),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(user.name,
                              style: Theme.of(context).textTheme.titleLarge),
                          Text(
                              'Rider profile · ${onDuty ? "On duty" : "Off duty"}'),
                        ],
                      ),
                    ),
                    IconButton(
                      tooltip: 'Close profile',
                      icon: const Icon(Icons.close),
                      onPressed: () => Navigator.pop(context),
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                const Divider(height: 1),
                if (dutyTime != null)
                  _profileField(
                    Icons.schedule,
                    onDuty ? 'On duty since' : 'Off duty since',
                    '${localizations.formatMediumDate(dutyTime)} · ${localizations.formatTimeOfDay(TimeOfDay.fromDateTime(dutyTime))}',
                  ),
                _profileField(Icons.email_outlined, 'Email', user.email),
                _profileField(Icons.phone_outlined, 'Phone', user.phone),
                _profileField(
                    Icons.two_wheeler_outlined, 'Vehicle', rider?.vehicleType),
                _profileField(Icons.badge_outlined, 'Vehicle number',
                    rider?.vehicleNumber),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _profileField(IconData icon, String label, String? value) {
    if (value == null || value.trim().isEmpty) return const SizedBox.shrink();
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(icon),
      title: Text(label),
      subtitle: Text(value),
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = context.select((AuthProvider auth) => auth.user);
    return InkWell(
      onTap: user == null ? null : () => _openProfile(context),
      borderRadius: BorderRadius.circular(8),
      child: Tooltip(
        message: 'Open rider profile',
        child: Row(
          children: [
            _riderAvatar(user?.name ?? ''),
            const SizedBox(width: 8),
            Flexible(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    user?.name ?? 'Al Monal Rider',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                        fontWeight: FontWeight.w600, fontSize: 16),
                  ),
                  if (user != null)
                    const Text('Rider profile',
                        style: TextStyle(fontSize: 11, color: Colors.white70)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
