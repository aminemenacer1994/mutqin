# Windows PWA widget provider

Uses the supported PWA widget provider model with Adaptive Cards templates rendered from the widget snapshot JSON.

## Files

- `adaptive-card/smart-revision.json` — template bound to `widgets.smart_revision` fields.
- `provider/widget-provider.json` — manifest fragment for the packaged Mutqin PWA.

## Notes

- Windows restricts refresh frequency; honour `client_hints.stale_after` and `ttl_seconds`.
- Do not register a Start Menu shortcut as a widget—use the widget board entry only.