import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_colors.dart';
import '../models/alert_event.dart';

class ActiveFireAlertScreen extends StatelessWidget {
  const ActiveFireAlertScreen({super.key, required this.alert});

  final AlertEvent alert;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.danger,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Align(
                alignment: Alignment.centerRight,
                child: IconButton(
                  tooltip: 'Close emergency alert',
                  onPressed: () => context.pop(),
                  icon: const Icon(Icons.close, color: Colors.white),
                ),
              ),
              const Spacer(),
              const Icon(
                Icons.warning_amber_rounded,
                color: Colors.white,
                size: 76,
              ),
              const SizedBox(height: 28),
              const Text(
                'FIRE ALERT',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 38,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 8),
              const Text(
                'Evacuate Immediately',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: Color(0xFFFFDAD6),
                  fontSize: 24,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 40),
              Container(
                padding: const EdgeInsets.all(24),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.12),
                  border: Border.all(color: Colors.white, width: 2),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Column(
                  children: [
                    Icon(Icons.thermostat, color: Colors.white, size: 42),
                    SizedBox(height: 14),
                    Text(
                      'Temperature threshold exceeded',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: 22,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    SizedBox(height: 8),
                    Text(
                      'Emergency response is required.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: Color(0xFFFFDAD6), fontSize: 16),
                    ),
                  ],
                ),
              ),
              const Spacer(),
              SizedBox(
                height: 64,
                child: FilledButton.icon(
                  style: FilledButton.styleFrom(
                    backgroundColor: Colors.white,
                    foregroundColor: AppColors.danger,
                  ),
                  onPressed: () => context.push('/alerts/${alert.id}'),
                  icon: const Icon(Icons.verified_user_outlined),
                  label: const Text('ACKNOWLEDGE'),
                ),
              ),
              const SizedBox(height: 12),
              SizedBox(
                height: 56,
                child: OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.white,
                    side: const BorderSide(color: Colors.white, width: 2),
                  ),
                  onPressed: () => context.push('/alerts/${alert.id}'),
                  icon: const Icon(Icons.visibility_outlined),
                  label: const Text('VIEW DETAILS'),
                ),
              ),
              const SizedBox(height: 18),
              const Text(
                'System ID: FGP-0992',
                textAlign: TextAlign.center,
                style: TextStyle(color: Color(0xFFFFDAD6)),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
