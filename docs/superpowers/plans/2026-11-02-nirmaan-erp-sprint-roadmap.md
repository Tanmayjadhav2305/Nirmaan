# Nirmaan ERP — Sprint Implementation Roadmap

> **For agentic workers:** After this roadmap is approved, each sprint gets a bite-sized task plan via `writing-plans`. Execute sprint plans with `subagent-driven-development` or `executing-plans`.

**Goal:** Build Nirmaan ERP module-wise from the approved PRD, shipping usable software every sprint.

**Architecture:** Flutter (field) + React Vite SPA (office/owner) + Laravel JSON API (Sanctum) + PostgreSQL (Eloquent). One API serves both clients. Multi-project, role-based access.

**Tech Stack:** Flutter, React + Vite + React Router, Laravel 11+, Eloquent, PostgreSQL, Sanctum, Laravel queues/storage, Meta WhatsApp Cloud API

**PRD:** `docs/superpowers/specs/2026-11-02-nirmaan-erp-product-requirements.md`

---

## Repo layout (target)

```
nirmaan/
├── apps/
│   ├── api/                 # Laravel
│   ├── web/                 # React Vite SPA
│   └── mobile/              # Flutter
├── docs/
│   └── superpowers/
│       ├── specs/
│       └── plans/
└── README.md
```

Monorepo (simple folders). No Drizzle. DB access only inside `apps/api`.

---

## Sprint overview

| Sprint | Name | Duration (suggested) | Outcome |
|---|---|---|---|
| 0 | Foundation + design system | 1.5–2 weeks | Auth, RBAC, projects, **professional UI shells** (web + mobile) |
| 1 | Site material — capture | 1.5–2 weeks | Mobile log delivery + GPS photos; web deliveries list/detail |
| 2 | Site material — bills & rates | 1.5–2 weeks | Bills enter/match/approve; agreed rates; billed lock |
| 3 | Site material — Tally & recon | 1 week | Export Ready-for-Tally; reconciliation screen |
| 4 | Customers — enquiry → booking | 1.5–2 weeks | Mobile enquiry; web enquiries; booking + availability |
| 5 | Customers — pipeline & follow-ups | 1–1.5 weeks | Kanban stages; notes; today’s follow-ups |
| 6 | Complaints | 1.5–2 weeks | Full ticket lifecycle mobile + web |
| 7 | Owner dashboard + harden | 1–1.5 weeks | Owner KPIs/feed; RBAC audit; visual QA |
| 8 | WhatsApp Business API | 1.5–2 weeks | Outbound templates + inbound complaint drafts |

**Total:** ~12–16 weeks calendar depending on team size (AI-assisted solo ≈ upper end).

**UI rule for every sprint:** feature screens ship at production visual quality (PRD §8.7). No “we’ll beautify later” debt on primary flows.

**Data rule:** No hardcoded prototype names/records in UI. All screens bind to API/DB. Seeds are for local/UAT only; production starts with real client data (empty states until then).
---

## Sprint 0 — Foundation + design system

**Goal:** Runnable API + web/mobile login; RBAC; **production-grade UI foundation** so later modules inherit quality.

### Deliverables
- [ ] Laravel API app with PostgreSQL connection, migrations baseline
- [ ] Models/migrations: `users`, `roles`, `projects`, `project_user`
- [ ] Sanctum auth: login, logout, me; role claims
- [ ] **RBAC foundation:** role middleware/policies stub + permission matrix from PRD §5 (deny-by-default)
- [ ] Seed: Son Signature project; users GJ, KS, PS, RM, MC with roles
- [ ] **Web design system:** tokens, typography, buttons, inputs, tables, badges, tabs, empty/loading states, app shell
- [ ] React: auth + role-aware shell that already looks client-ready (not grey scaffolding)
- [ ] **Flutter design system:** theme + shared widgets matching web language
- [ ] Flutter: auth + role-aware home shell
- [ ] Shared API client conventions (JSON errors, pagination)
- [ ] File storage config (local disk); attachment stub endpoint
- [ ] README: setup Postgres, `php artisan`, `npm`, Flutter run

### Exit criteria
- Each seeded user logs in on correct surface; cross-role API → 403.
- Stakeholder agrees web + mobile shells feel professional (PRD §8.7).

### Out of scope
- Business features (deliveries, etc.)
- WhatsApp (Sprint 8)
---

## Sprint 1 — Site material: capture & office visibility

**Goal:** Prototype steps 1–7 (truck → photos → submit → office sees delivery + proof).

### API / DB
- [ ] Migrations: `suppliers`, `materials`, `project_material_plans`, `unload_locations`, `deliveries`, `delivery_attachments`
- [ ] CRUD masters (admin/seed for v1)
- [ ] `POST /deliveries` with qty/unit validation; remaining-on-order calculation
- [ ] Attachment upload: material_photo, challan; store GPS metadata JSON; geofence check helper
- [ ] Delivery statuses: `new`, `unbilled`, `billed`
- [ ] List/filter/search deliveries; detail with attachments; summary cards (planned vs received)
- [ ] Export deliveries CSV

### Flutter (GJ)
- [ ] Home: Log delivery, New enquiry (stub), Tickets (stub), Logged today
- [ ] Delivery form (supplier, material, qty, vehicle, challan, unload at)
- [ ] Camera flows: material GPS stamp UI + challan; retake/use
- [ ] Submit → success screen with DL number + month progress

### React (KS)
- [ ] Deliveries list + summary cards + filters
- [ ] Delivery detail drawer/page with proofs and boundary flag

### Exit criteria
- Supervisor logs sample truck; accounts sees DL-xxxx within seconds with 2 proofs.

---

## Sprint 2 — Site material: bills & agreed rates

**Goal:** Prototype steps 8–11 (weekly bill → match → approve/send back → rates).

### API / DB
- [ ] `agreed_rates` with history/effective dating
- [ ] Owner-only rate mutate policy
- [ ] `supplier_bills`, `supplier_bill_lines`, `bill_attachments`, `bill_delivery`
- [ ] Enter bill + photo; match algorithm (supplier + period + material → unbilled deliveries)
- [ ] Qty compare; rate vs agreed (+ variance); payable at agreed rate
- [ ] Approve at agreed rate → deliveries `billed`; bill `ready_for_tally`; compute `saved`
- [ ] Send back with reason; status `sent_back`
- [ ] Bills list tabs: all / to_check / cleared / sent_back

### React (KS / MC)
- [ ] New bill form + Match UI (qty/rate cards + challan grid)
- [ ] Bills table + statuses
- [ ] Agreed rates table + add/edit (owner)

### Exit criteria
- Bill with overcharge flags correctly; approve marks 4 deliveries billed; saved amount shows; rate change dated.

---

## Sprint 3 — Site material: Tally bridge & reconciliation

**Goal:** Prototype step 12 + Ready for Tally.

### API / DB
- [ ] Export cleared bills package (CSV/Excel format agreed for Tally)
- [ ] Mark `posted_in_tally` (manual confirm or import ack)
- [ ] `tally_import` rows / snapshots
- [ ] Reconciliation query: planned, site recorded, billed, tally amount, avg rate, qty implied, check status
- [ ] Mismatch explanation payload (e.g. bags more in Tally)

### React
- [ ] Reconciliation screen; Import from Tally; Export for Tally
- [ ] Alert row for mismatches

### Exit criteria
- Demo cement mismatch scenario from prototype can be reproduced with seed data.

**Module checkpoint:** Site material feature-complete for v1. Demo + feedback before Customers.

---

## Sprint 4 — Customers: enquiry → booking

**Goal:** Prototype customers steps 1–4.

### API / DB
- [ ] `enquiries` + activity/notes; statuses per PRD
- [ ] Policy: no reminder scheduler for enquiries
- [ ] `flats` inventory; wing availability
- [ ] `bookings` create; flat → Booked lock; booking amount/payment fields
- [ ] Transition enquiry → customer on “came to office”; → booked on booking create

### Flutter (GJ)
- [ ] New enquiry form wired

### React (PS)
- [ ] Enquiries list/filters/export; Came to office action
- [ ] Enquiry/customer detail + timeline + Create booking
- [ ] New booking form + wing availability map

### Exit criteria
- Amit Pathak happy path: site enquiry → office → booking B-1102; flat no longer available.

---

## Sprint 5 — Customers: stages & follow-ups

**Goal:** Prototype customers steps 5–7.

### API / DB
- [ ] Booking stage enum: booked | agreement_pending | agreement_registered | possession
- [ ] Stage move endpoint; kanban payload
- [ ] `booking_notes` + tasks; next_follow_up_at from latest note
- [ ] Follow-ups query: overdue / today / this_week — **bookings only**

### React (PS)
- [ ] Bookings kanban + table toggle
- [ ] Booking detail: note composer, flat payment summary, timeline
- [ ] Today’s follow-ups board; Done/Call actions

### Exit criteria
- Note moves follow-up date; board columns update; enquiries never appear on follow-ups.

**Module checkpoint:** Customers v1 complete.

---

## Sprint 6 — Complaints

**Goal:** Prototype complaints steps 1–7.

### API / DB
- [ ] `labour_contractors`, `complaints`, attachments, `complaint_events` timeline
- [ ] Status machine per PRD; reopen increments counter; keeps history
- [ ] Assign engineer; assign labour; mark resolved (requires after photo + notes); verify close; reopen
- [ ] List filters: open / resolved / closed / reopened; overdue fix_by

### React (PS)
- [ ] New complaint form + photos
- [ ] Detail timeline; confirm close / reopen
- [ ] Complaints list dashboard

### Flutter (RM)
- [ ] My tickets Open/Resolved
- [ ] Assign labour screen
- [ ] Mark fixed with before/after

### Exit criteria
- C-0142 path: create → assign labour → resolve → customer close → reopen with history + count 1.

**Module checkpoint:** Complaints v1 complete.

---

## Sprint 7 — Owner dashboard & harden

**Goal:** Owner view step 1 + production readiness.

### API
- [ ] Dashboard aggregate endpoints: bills waiting, savings MTD, follow-ups due, late complaints, material progress, today feed

### React (MC)
- [ ] Owner dashboard UI matching PRD cards/feed
- [ ] Ensure agreed rates owner-only already enforced (regression)

### Cross-cutting harden
- [ ] **Full RBAC audit:** every route vs PRD permission matrix; automated 403 tests per role
- [ ] Seed demo dataset matching prototype narrative (Son Signature)
- [ ] Basic automated tests: auth, delivery create, bill match, booking lock, complaint reopen
- [ ] Error/empty states; mobile permission (camera/location) UX
- [ ] Deploy docs (API, web, Postgres)

### Exit criteria
- Owner login shows live numbers from prior modules; UAT checklist signed against PRD §13.
- Permission matrix fully enforced (API + UI).

---

## Sprint 8 — WhatsApp Business API (IN SCOPE)

**Goal:** Official Meta Cloud API — outbound templates + inbound complaint drafts (PRD §11.1).

### Client prerequisites (blockers)
- [ ] Meta Business verification + WhatsApp number
- [ ] Message templates submitted/approved
- [ ] Consent/opt-in wording approved

### Deliverables
- [ ] Laravel: WhatsApp client, webhook signature verify, queue workers
- [ ] Tables: `whatsapp_contacts`, `whatsapp_messages`, `notification_logs`, opt-in flags
- [ ] Outbound: complaint resolved → customer confirm template; booking follow-up reminder template
- [ ] Inbound: text + media → **draft complaint** linked to flat/customer when number matches; else unmatched inbox for PS
- [ ] Web (PS): unmatched WhatsApp inbox; link to complaint; notification log
- [ ] RBAC: only PS/MC manage WhatsApp inbox; system sends outbound via jobs
- [ ] No unofficial WhatsApp libs

### Exit criteria
- Send test template to a real number; receive inbound photo → draft complaint appears for PS.

---

## Cross-sprint engineering rules

1. **TDD where logic is non-trivial:** bill matching, geofence, flat locking, complaint status transitions, follow-up queries.
2. **Every sprint ends with:** migrate + seed + demo script + short changelog.
3. **No business logic in Flutter/React** beyond validation UX — server is source of truth.
4. **Feature flags** for open PRD questions (owner bill threshold; enquiry reminders).
5. **Do not start next module** until previous module checkpoint demo is accepted (or explicitly waived).

---

## Detailed task plans (next documents)

After PRD + this roadmap approval, write bite-sized plans one sprint at a time:

1. `docs/superpowers/plans/2026-11-02-sprint-0-foundation.md`
2. `docs/superpowers/plans/2026-11-02-sprint-1-site-material-capture.md`
3. …per sprint

Each will list exact files, tests, commands, and commits per `writing-plans` skill.

---

## Risks

| Risk | Mitigation |
|---|---|
| Geofence accuracy on Android/iOS | Store raw GPS + accuracy; configurable radius; flag not hard-block if accuracy poor |
| Tally file format unknown | Sprint 3 starts with client sample file; until then generic CSV |
| Camera/file size | Compress client-side; queue virus/processing later |
| Scope creep across modules | Hard module checkpoints |
| Solo AI-assisted pace | Prefer vertical slices inside sprint (API→mobile→web for one flow) |

---

## Approval checklist

- [x] Postgres + Eloquent (not Drizzle, not MySQL-default) confirmed
- [x] RBAC matrix + UI quality bar (§8.7) confirmed
- [x] WhatsApp Sprint 8 (outbound + inbound complaints) confirmed
- [x] Sprint order and durations acceptable
- [x] Repo layout acceptable
- [x] Sprint 0 detailed plan written — `2026-11-02-sprint-0-foundation.md`
- [x] Screenshot audit passed (2026-11-02); gaps filled (login, masters, mobile tabs)
