# Mutqin Jetpack Glance widgets

Glance AppWidget backed by `WorkManager` refresh against `GET /api/v1/widgets/snapshot`.

## Integration

1. Add `widget/` module dependencies: `glance-appwidget`, `work-runtime-ktx`, `security-crypto`.
2. Store the widget bearer token in `EncryptedSharedPreferences`.
3. Schedule `WidgetSnapshotWorker` with expedited refresh capped by Android 14+ background limits.
4. Enrol via host activity calling `POST /api/v1/widgets/devices` after login.

## Distribution

- Play App Signing for release.
- Declare `RECEIVE_BOOT_COMPLETED` only if you reschedule WorkManager after reboot.