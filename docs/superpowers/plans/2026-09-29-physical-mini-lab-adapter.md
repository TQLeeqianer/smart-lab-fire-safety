# Physical Mini Lab Adapter Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Connect a separate read-only ESP32 display node to three addressable Mini Lab zone lights so the physical model mirrors the authoritative SmartLab area state without gaining sensor-ingestion or alert-creation capability.

**Architecture:** Laravel provisions one hashed display credential per physical model and exposes a read-only area-state endpoint. The endpoint delegates state derivation to the same presentation service used by Web and Flutter, then maps stored floor-plan zone IDs to LED indices. ESP32 firmware polls every five seconds, renders calm non-strobing effects, and enters an explicit offline pattern when valid responses stop.

**Tech Stack:** Laravel, MySQL, PHPUnit, ESP32 Arduino C++, ArduinoJson, Adafruit NeoPixel, WS2812B/NeoPixel, 5 V supply.

**Spec:** `docs/superpowers/specs/2026-09-29-competition-incident-command-centre-design.md`

## Global Constraints

- Use a second 30-pin ESP32 display node; do not modify the sensor ESP32 ingestion responsibilities.
- The display endpoint is read-only and cannot submit readings, create alerts, acknowledge incidents, or resolve incidents.
- Store only a SHA-256 credential hash; show the raw key once at provisioning or rotation.
- Poll every five seconds and treat 20 seconds without a valid response as offline.
- Use three WS2812B pixels through a 330 ohm data resistor with a 1000 uF capacitor across the 5 V supply.
- Use dim green for Normal, amber breathing for Warning, red pulse for Critical, steady red plus amber status for Response, one green sweep for Resolved, and slow white blink for Offline.
- Do not use rapid strobe; cap brightness at 30% for the booth model.
- The web preview remains labelled Preview until a physical device has authenticated within the last 20 seconds.
- Hardware completion cannot be claimed until firmware compilation, electrical inspection, and physical state comparison pass.

## Review Focus

- Missing, malformed, revoked, or wrong-area display credentials return no state data; Task 1 tests all four cases.
- Invalid or duplicate LED indices cannot be saved and can never address memory outside the three-pixel strip; Tasks 1 and 2 test mapping validation.
- A valid device that loses network connectivity becomes Offline after 20 seconds and does not retain a misleading green state; Tasks 2 and 3 test timeout behavior.
- A Resolved response triggers one sweep per incident ID instead of replaying on every poll; Task 3 pins incident identity caching.
- Power, shared ground, resistor, capacitor polarity, and maximum brightness are checked before the pixels are connected to the ESP32; Task 4 provides the physical gate.

---

### Task 1: Display Device Credential and Zone Mapping

**Files:**
- Create: `backend/database/migrations/2026_09_29_000001_create_physical_display_devices_table.php`
- Create: `backend/app/Models/PhysicalDisplayDevice.php`
- Create: `backend/app/Http/Requests/StorePhysicalDisplayDeviceRequest.php`
- Create: `backend/app/Http/Requests/UpdatePhysicalDisplayDeviceRequest.php`
- Create: `backend/app/Livewire/Admin/PhysicalDisplayManager.php`
- Create: `backend/resources/views/livewire/admin/physical-display-manager.blade.php`
- Modify: `backend/resources/views/livewire/admin/area-digital-twin.blade.php`
- Test: `backend/tests/Feature/Web/PhysicalDisplayManagerTest.php`

**Interfaces:**
- Produces model fields: `area_id`, `name`, `key_hash`, `zone_led_map`, `is_active`, `last_seen_at`, `last_ip`, and timestamps.
- `zone_led_map` is JSON object keyed by floor-plan zone ID with integer values `0`, `1`, or `2`.
- Produces `PhysicalDisplayDevice::matchesKey(string $rawKey): bool` and `PhysicalDisplayDevice::markSeen(?string $ip): void`.

- [ ] **Step 1: Write failing model and management tests**

```php
public function test_raw_key_is_shown_once_and_only_hash_is_stored(): void
{
    Livewire::actingAs($this->settingsAdmin())
        ->test(PhysicalDisplayManager::class, ['area' => $this->area()])
        ->set('name', 'Main Laboratory Model')
        ->set('zoneLedMap', [$this->chemicalZone()->id => 0, $this->equipmentZone()->id => 1, $this->exitZone()->id => 2])
        ->call('create')
        ->assertSet('newRawKey', fn ($value) => is_string($value) && strlen($value) >= 40);

    $this->assertDatabaseMissing('physical_display_devices', ['key_hash' => Livewire::last()->get('newRawKey')]);
}

public function test_duplicate_out_of_range_or_foreign_zone_mapping_is_rejected(): void
{
    $this->assertMappingRejected([1 => 0, 2 => 0]);
    $this->assertMappingRejected([1 => 3]);
    $this->assertForeignAreaZoneRejected();
}
```

- [ ] **Step 2: Run the focused test and confirm missing-schema failure**

Run: `cd backend; php artisan test tests/Feature/Web/PhysicalDisplayManagerTest.php`

Expected: FAIL because the table, model, and component do not exist.

- [ ] **Step 3: Add the migration and model**

```php
Schema::create('physical_display_devices', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('area_id')->constrained()->cascadeOnDelete();
    $table->string('name');
    $table->char('key_hash', 64)->unique();
    $table->json('zone_led_map');
    $table->boolean('is_active')->default(true);
    $table->timestamp('last_seen_at')->nullable();
    $table->ipAddress('last_ip')->nullable();
    $table->timestamps();
});
```

Cast `zone_led_map` to array, `is_active` to boolean, and `last_seen_at` to immutable datetime. Compare hashes with `hash_equals($this->key_hash, hash('sha256', $rawKey))`.

- [ ] **Step 4: Implement permission-safe provisioning UI**

Require `settings.manage`. Generate the raw key with `Str::random(64)`, store only `hash('sha256', $rawKey)`, display it once in a copy field, support rotate/deactivate, and validate exactly three unique LED indices from `0..2` whose zones belong to the area's published plan.

- [ ] **Step 5: Run focused tests**

Run: `cd backend; php artisan test tests/Feature/Web/PhysicalDisplayManagerTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add backend/database/migrations/2026_09_29_000001_create_physical_display_devices_table.php backend/app/Models/PhysicalDisplayDevice.php backend/app/Http/Requests/StorePhysicalDisplayDeviceRequest.php backend/app/Http/Requests/UpdatePhysicalDisplayDeviceRequest.php backend/app/Livewire/Admin/PhysicalDisplayManager.php backend/resources/views/livewire/admin/physical-display-manager.blade.php backend/resources/views/livewire/admin/area-digital-twin.blade.php backend/tests/Feature/Web/PhysicalDisplayManagerTest.php
git commit -m "feat: provision physical display devices"
```

### Task 2: Read-Only Physical Area-State Endpoint

**Files:**
- Create: `backend/app/Http/Middleware/AuthenticatePhysicalDisplay.php`
- Create: `backend/app/Http/Controllers/Api/PhysicalDisplayStateController.php`
- Create: `backend/app/Services/PhysicalDisplayStateService.php`
- Modify: `backend/bootstrap/app.php`
- Modify: `backend/routes/api.php`
- Modify: `backend/app/Services/DigitalTwinPresentationService.php`
- Test: `backend/tests/Feature/PhysicalDisplayStateApiTest.php`

**Interfaces:**
- Consumes: header `X-Display-Key`, `PhysicalDisplayDevice`, `DigitalTwinPresentationService::forArea()`, and stored `zone_led_map`.
- Produces: `GET /api/device/display-state` response:

```json
{
  "data": {
    "device_id": 1,
    "area_code": "LAB-01",
    "state": "critical",
    "incident_id": 42,
    "server_time": "2026-09-29T12:00:00+08:00",
    "poll_after_ms": 5000,
    "pixels": [
      {"index": 0, "zone_id": 10, "state": "critical"},
      {"index": 1, "zone_id": 11, "state": "normal"},
      {"index": 2, "zone_id": 12, "state": "normal"}
    ]
  }
}
```

- [ ] **Step 1: Write failing authentication and response tests**

```php
public function test_valid_display_key_returns_only_its_area_state(): void
{
    $this->withHeader('X-Display-Key', $this->rawKey)
        ->getJson('/api/device/display-state')
        ->assertOk()
        ->assertJsonPath('data.area_code', $this->area->code)
        ->assertJsonCount(3, 'data.pixels');
}

public function test_missing_malformed_revoked_and_wrong_keys_are_rejected(): void
{
    $this->getJson('/api/device/display-state')->assertUnauthorized();
    $this->withHeader('X-Display-Key', 'short')->getJson('/api/device/display-state')->assertUnauthorized();
    $this->assertRevokedKeyRejected();
    $this->assertOtherDeviceKeyCannotSelectAnArea();
}
```

- [ ] **Step 2: Run the API test and confirm missing-route failure**

Run: `cd backend; php artisan test tests/Feature/PhysicalDisplayStateApiTest.php`

Expected: FAIL with route not found.

- [ ] **Step 3: Add credential middleware**

Read exactly one `X-Display-Key`, reject values shorter than 40 characters, compare its SHA-256 hash to an active device, bind the matched device to the request, and never accept area IDs from query or path parameters.

- [ ] **Step 4: Implement deterministic pixel mapping**

`PhysicalDisplayStateService::forDevice(PhysicalDisplayDevice $device): array` loads the area's published plan, obtains presentation state, maps every stored zone ID to its unique LED index, sorts by index, and returns all three pixels. For an incident without a zone, keep all pixels Normal but retain the overall incident state and ID.

- [ ] **Step 5: Mark successful authenticated polls**

Update `last_seen_at` and `last_ip` only after a valid response is built. Do not write alert, sensor, lifecycle, asset, or presentation records.

- [ ] **Step 6: Add mutation-safety and mapping tests**

Snapshot counts for `sensor_readings`, `alert_events`, `alert_acknowledgements`, and audit records before and after ten polls; assert they are unchanged. Test Normal, Warning, Critical, Response, Resolved, missing-zone, malformed-map, and inactive-device responses.

- [ ] **Step 7: Run focused tests**

Run: `cd backend; php artisan test tests/Feature/PhysicalDisplayStateApiTest.php tests/Unit/DigitalTwinPresentationServiceTest.php`

Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add backend/app/Http/Middleware/AuthenticatePhysicalDisplay.php backend/app/Http/Controllers/Api/PhysicalDisplayStateController.php backend/app/Services/PhysicalDisplayStateService.php backend/bootstrap/app.php backend/routes/api.php backend/app/Services/DigitalTwinPresentationService.php backend/tests/Feature/PhysicalDisplayStateApiTest.php
git commit -m "feat: expose read only physical display state"
```

### Task 3: ESP32 Display Firmware

**Files:**
- Create: `firmware/esp32_physical_twin/esp32_physical_twin.ino`
- Create: `firmware/esp32_physical_twin/config.example.h`
- Create: `firmware/esp32_physical_twin/README.md`
- Create: `firmware/esp32_physical_twin/test/state_mapping_test.cpp`

**Interfaces:**
- Consumes: Wi-Fi SSID/password, HTTPS or local-LAN API base URL, one display key, `GET /api/device/display-state`, and three-pixel state payload from Task 2.
- Produces: `DisplayState parseState(String)`, `void renderPixels(const DisplayState&, uint32_t nowMs)`, five-second polls, 20-second offline timeout, and serial diagnostics without credential output.

- [ ] **Step 1: Write host-side state-mapping tests**

```cpp
void testCriticalMapsOnlyAffectedPixelRed() {
    DisplayState state = parseFixture("critical-zone-0.json");
    assert(pixelMode(state, 0) == PixelMode::CriticalPulse);
    assert(pixelMode(state, 1) == PixelMode::NormalDim);
    assert(pixelMode(state, 2) == PixelMode::NormalDim);
}

void testResolvedAnimationRunsOncePerIncident() {
    assert(shouldStartResolvedSweep(42, 0));
    assert(!shouldStartResolvedSweep(42, 42));
    assert(shouldStartResolvedSweep(43, 42));
}
```

Cover Normal, Warning, Critical, Response, Resolved, Offline, malformed JSON, missing pixels, duplicate indices, and indices outside `0..2`.

- [ ] **Step 2: Run host tests and confirm missing implementation failure**

Run the repository's available C++ compiler against `state_mapping_test.cpp` and the extracted pure mapping module.

Expected: FAIL because parsing and mapping functions do not exist.

- [ ] **Step 3: Implement configuration and safe constants**

```cpp
constexpr uint8_t PIXEL_PIN = 23;
constexpr uint8_t PIXEL_COUNT = 3;
constexpr uint8_t MAX_BRIGHTNESS = 76; // 30% of 255
constexpr uint32_t POLL_INTERVAL_MS = 5000;
constexpr uint32_t OFFLINE_AFTER_MS = 20000;
```

Keep secrets in local `config.h`, commit only `config.example.h`, and never print the display key.

- [ ] **Step 4: Implement bounded network behavior**

Poll only when connected, use a finite HTTP timeout, validate HTTP 200 and all three unique pixel indices before replacing current state, and retain the last valid state for at most 20 seconds. After timeout, enter Offline slow-white-blink state and retry Wi-Fi with non-blocking backoff.

- [ ] **Step 5: Implement calm LED effects**

Normal uses dim green; Warning breathes amber over a two-second cycle; Critical pulses red over 1.2 seconds; Response keeps affected pixel red and uses the Safety / Exit pixel amber when mapped; Resolved performs one 1.5-second green sweep per new incident ID; Offline toggles dim white every two seconds. No effect may block polling with `delay()`.

- [ ] **Step 6: Run host tests and firmware compilation**

Run the host state-mapping test, then compile `esp32_physical_twin.ino` for the exact purchased 30-pin ESP32 board using Arduino IDE or `arduino-cli` after the board package is installed.

Expected: all host tests pass and firmware compiles without pin, library, or memory errors.

- [ ] **Step 7: Commit**

```bash
git add firmware/esp32_physical_twin/esp32_physical_twin.ino firmware/esp32_physical_twin/config.example.h firmware/esp32_physical_twin/README.md firmware/esp32_physical_twin/test/state_mapping_test.cpp
git commit -m "feat: add physical twin display firmware"
```

### Task 4: Electrical and End-to-End Bench Verification

**Files:**
- Modify: `firmware/esp32_physical_twin/README.md`
- Create: `docs/competition/evidence/physical-mini-lab/bench-checklist.md`
- Create: `docs/competition/evidence/physical-mini-lab/README.md`
- Modify: `backend/tests/browser/incident-command-centre.mjs`

**Interfaces:**
- Consumes: completed Tasks 1-3, purchased ESP32/WS2812B parts, local Laravel server reachable from the booth Wi-Fi, and the software demonstration flow.
- Produces: signed bench checklist, state-comparison evidence, measured authentication freshness, and Web Physical Link Connected only after valid device contact.

- [ ] **Step 1: Complete the unpowered wiring inspection**

Document and photograph: external 5 V to strip 5 V, external ground shared with ESP32 ground, GPIO23 through 330 ohm resistor to pixel DIN, 1000 uF capacitor with correct polarity across strip 5 V/GND, no connection to DOUT, and three-pixel arrow direction from DIN to DOUT.

- [ ] **Step 2: Perform current-limited first power-up**

Set firmware brightness to 10%, power the ESP32 and strip, verify no heat or unstable reset, then raise only to the fixed 30% cap. Stop immediately if voltage drops, ESP32 resets, wiring heats, or pixels flicker unpredictably.

- [ ] **Step 3: Verify credential and connection evidence**

Provision one Main Laboratory display device, enter its raw key once in local firmware config, flash the board, and verify `last_seen_at` updates within ten seconds. Confirm an invalid key produces Offline and does not update `last_seen_at`.

- [ ] **Step 4: Compare every software and physical state**

For Normal, Warning, Critical, Response, Resolved, and network-offline, record one still image showing the Web command state and Mini Lab lights together. Confirm only the affected zone receives Critical red, Resolved sweeps once, and disconnecting Wi-Fi produces Offline within 20 seconds while Web/Mobile continue normally.

- [ ] **Step 5: Verify no write authority**

Capture database counts before and after at least 60 seconds of physical polling. Confirm no sensor reading, alert, acknowledgement, resolution, or audit action was created by the display device.

- [ ] **Step 6: Promote Physical Link status only from real evidence**

Update the presentation contract so `physical_link.status` is `connected` only when an active display device has `last_seen_at >= now()->subSeconds(20)`; otherwise return `offline` when configured or `preview` when none exists. Add API and browser assertions for all three labels.

- [ ] **Step 7: Run complete regressions**

Run: `cd backend; php artisan test`

Run: `cd backend; npm run build`

Run: `cd mobile; flutter test`

Run: `cd mobile; flutter analyze`

Expected: all pass with current counts recorded in the evidence README.

- [ ] **Step 8: Commit**

```bash
git add firmware/esp32_physical_twin/README.md docs/competition/evidence/physical-mini-lab/bench-checklist.md docs/competition/evidence/physical-mini-lab/README.md backend/app/Services/DigitalTwinPresentationService.php backend/tests/Feature/DigitalTwinApiTest.php backend/tests/browser/incident-command-centre.mjs
git commit -m "test: verify physical mini lab integration"
```

## Self-Review Record

- Spec coverage: credential isolation, read-only endpoint, three-zone mapping, all six LED states, calm effects, browser connection status, disconnection recovery, and physical verification map to Tasks 1-4.
- Deliberate dependency: this plan consumes `DigitalTwinPresentationService` from the software plan and should begin only after that contract passes.
- Placeholder scan: every implementation and verification step is concrete; no unfinished marker or undefined neighboring interface remains.
- Type consistency: `PhysicalDisplayDevice`, `zone_led_map`, `X-Display-Key`, `PhysicalDisplayStateService::forDevice()`, `poll_after_ms`, and pixel states match across Laravel, firmware, and tests.
- Review focus: authentication, mapping validation, network timeout, one-shot Resolved behavior, and electrical safety each have explicit tests or physical gates.
