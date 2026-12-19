# Vehicles module plan

Spare-part history per vehicle, with a clickable 3D view of the owner's Yamaha LC135 v2.
The decisions below came from a self-answered grilling session (2026-12-19); the owner asked for recommended answers without waiting.

## Decisions

1. **Data:** `vehicles` → `vehicle_parts` → `vehicle_part_changes`. A part's history is its changes, newest first.
2. **Vehicles:** many per user. The 3D view is shown when `model_key = 'lc135-v2'`; other vehicles get the list view only.
3. **Due status:** from the last change plus `interval_km` and/or `interval_months` (whichever comes first).
   `never` (no change logged), `ok`, `soon` (within 10% of the km interval or 14 days), `overdue`. A part with no interval is `ok` once logged.
   Logging a change with a higher mileage raises `vehicles.current_mileage`; mileage can also be set directly.
4. **Default parts** are created when a vehicle with `model_key = 'lc135-v2'` is created (see the slot table).
5. **Brand and store** are free text; the API returns the user's previous values for suggestions.
6. **Cost** in RM is stored on a change; receipt photos use the existing uploaded-files attachments. No Finance link yet.
7. **3D model:** a stylised LC135-style underbone built in code with three.js (no external model file, no logos). Every serviceable part is a named group keyed by `slot_key`.
8. **3D interaction:** orbit-drag rotate, wheel/pinch zoom, hover label, click to select. Parts are tinted by status. Preset views (side, front, top, engine) and reset. A list view sits beside it as the accessible fallback. Lazy-loaded, touch friendly.
9. **Few clicks:** "Log change" from the part drawer, the parts list, the New menu and Ctrl+K. The date defaults to today, the mileage to the vehicle's current mileage, and the brand and store to the last change of that part.
10. **Done means:** working CRUD for vehicles, parts and changes; a 3D view that zooms, rotates and opens a part on click; API feature tests; and a Playwright run that signs in through the real login form in all four designs, with screenshots.

## API contract (`/api/vehicles/v1/admin`, auth:api, owner-scoped)

| Method | Path | Notes |
|---|---|---|
| GET | `vehicles` | list with `parts_count`, `overdue_count`, `soon_count` |
| POST | `vehicles` | `name`*, `make`, `model`, `year`, `plate_no`, `current_mileage`, `model_key` (`lc135-v2` or null), `notes`; seeds default parts for lc135-v2 |
| GET | `vehicles/{vehicle}` | vehicle + `parts[]` (each with status fields below) |
| PUT | `vehicles/{vehicle}` | same fields as POST |
| DELETE | `vehicles/{vehicle}` | cascades parts and changes |
| PATCH | `vehicles/{vehicle}/mileage` | `current_mileage`* |
| GET | `vehicles/{vehicle}/suggestions` | `{ brands: [], stores: [] }` (distinct, most recent first) |
| POST | `vehicles/{vehicle}/parts` | `name`*, `category`, `slot_key`, `interval_km`, `interval_months`, `notes` |
| PUT/DELETE | `parts/{part}` | |
| GET | `parts/{part}/changes` | history, newest first, with `attachments[]` |
| POST | `parts/{part}/changes` | multipart: `changed_at`* (date), `mileage`* (int), `brand`, `part_number`, `store`, `cost`, `notes`, `receipts[]` (images) |
| PUT/DELETE | `changes/{change}` | PUT may also add `receipts[]` |

Part status fields: `last_change` (`{ id, changed_at, mileage, brand, store, cost }` or null), `changes_count`, `next_due_km`, `next_due_date`, `km_left`, `days_left`, `status` (`never|ok|soon|overdue`).

## 3D slots (LC135 v2)

| slot_key | Default part | Category | Interval |
|---|---|---|---|
| engine_oil | Engine oil | Engine | 3,000 km / 3 months |
| oil_filter | Oil filter | Engine | 6,000 km / 6 months |
| air_filter | Air filter | Engine | 10,000 km / 12 months |
| spark_plug | Spark plug | Engine | 8,000 km / 12 months |
| coolant | Coolant | Engine | 20,000 km / 24 months |
| clutch | Clutch plates | Engine | 20,000 km |
| drive_chain | Drive chain | Drivetrain | 15,000 km |
| front_sprocket | Front sprocket | Drivetrain | 15,000 km |
| rear_sprocket | Rear sprocket | Drivetrain | 15,000 km |
| front_brake | Front brake pads | Brakes | 10,000 km |
| rear_brake | Rear brake shoes | Brakes | 12,000 km |
| front_tyre | Front tyre | Wheels | 15,000 km / 36 months |
| rear_tyre | Rear tyre | Wheels | 12,000 km / 36 months |
| battery | Battery | Electrical | 24 months |
| headlight | Headlight bulb | Electrical | none |
| fork_oil | Fork oil | Suspension | 20,000 km / 24 months |
| throttle_cable | Throttle cable | Controls | 20,000 km |

## Frontend

- Pages: `src/pages/apps/vehicles/index.vue` (vehicles list) and `src/pages/apps/vehicles/[id].vue` (3D view + parts list + part drawer). Code in `src/views/modules/vehicles/`.
- `src/views/modules/vehicles/MotorcycleViewer.vue` (lazy): props `parts` (`[{ id, slot_key, name, status }]`), `selectedSlot`; emits `select(slotKey)`. Exposes `setView(name)` and `reset()`.
- Navigation entry, the shell module list (`src/designs/shared/modules.js`, module id `vehicles`) and a quick action "Log part change".
