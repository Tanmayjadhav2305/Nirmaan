# Nirmaan ERP — Product Requirements Specification

**Date:** 2026-11-02  
**Source:** Client guided prototype tour (29 steps) — Overview (1), Site material (12), Customers (7), Complaints (7), Owner view (2)  
**Status:** Approved for build (2026-11-02)  

---

## 1. Product summary

**Nirmaan ERP** is a construction / real-estate project operations system that puts **site, office, and buyers** in one place.

It replaces:
- WhatsApp GPS photos for material delivery
- Material Excel on Google Drive
- Rates told to bill-checkers by word of mouth
- Site enquiry sheets
- Bookings Excel / coloured rows
- Ad-hoc complaint tracking

**Sample project in prototype:** Son Signature (also written Sun Signature in some screens — treat as one project name; confirm with client).

**Tagline from prototype:** *The site, the office and your buyers, in one place.*

### Real data (not prototype mocks)

Prototype names (Ganesh Jadhav, Amit Pathak, Pooja Sawant, DL-0631, etc.) are **demo fiction only**.

- Production UI always reads/writes **PostgreSQL** via the Laravel API — no hardcoded people, flats, bills, or tickets in screens.
- Lists, dashboards, KPIs, timelines, and WhatsApp links are empty until real records exist.
- **Dev/UAT only:** optional seed/demo dataset to test flows; never shipped as fake “live” data to the client’s production project.
- Client creates real users, projects, suppliers, flats, etc. (or we import their masters).
---

## 2. Goals and success criteria

### Goals
1. Site supervisor logs a truck delivery with GPS-proof photos in under a minute.
2. Accounts sees deliveries live and matches weekly supplier bills against site proof + agreed rates.
3. Sales captures site enquiries, converts office visits to bookings, and runs follow-ups from notes.
4. After-sales complaints move site engineer → labour → proof → customer confirm → close/reopen with full history.
5. Owner sees a live cross-module dashboard.

### Success (v1)
- Module-wise delivery: each module shippable and usable on its own after its sprints.
- Mobile for field roles; desktop web for office/owner.
- Shared Laravel API + PostgreSQL; Flutter and React consume the same API.

---

## 3. Tech stack (decided)

| Layer | Choice | Notes |
|---|---|---|
| Mobile | Flutter | Site supervisor, site engineer |
| Web | React (Vite SPA) | Accounts, sales, owner |
| API | PHP Laravel | JSON API; client preference |
| ORM | **Eloquent** (Laravel) | **Not Drizzle** — Drizzle is TypeScript/Node-only |
| Database | **PostgreSQL** | Preferred over MySQL for JSON, reporting, reconciliation |
| Auth | Laravel Sanctum | Token/session for Flutter + React |
| Files | Laravel storage (local → S3-compatible later) | Delivery photos, challans, bill scans, complaint photos |
| Accounting bridge | Export file for Tally (default assumption) | Confirm with client (export vs manual posting) |

### Why not Drizzle
Drizzle is a TypeScript ORM. This backend is Laravel/PHP. Use **Eloquent + Laravel migrations**. React/Flutter never talk to the DB directly.

### Why PostgreSQL over MySQL
- Better fit for JSON metadata (GPS EXIF overlays, audit payloads)
- Stronger analytics/reconciliation queries
- First-class Laravel support (`pgsql` driver)
- MySQL remains acceptable if hosting forces it; **default = Postgres**

---

## 4. Platforms and surfaces

### Mobile (Flutter) — field
| Role | Primary actions |
|---|---|
| Site supervisor (GJ) | Home: Log delivery, New enquiry, Tickets shortcut; delivery wizard; logged today |
| Site engineer (RM) | My tickets; assign labour; mark resolved with before/after |

### Desktop web (React) — office / owner
| Role | Primary actions |
|---|---|
| Accounts (KS) | Deliveries, Supplier bills, Agreed rates, Reconciliation |
| Sales & CRM (PS) | Enquiries, Bookings, Follow-ups, Complaints create/verify/close |
| Owner (MC) | Dashboard; agreed rates (owner-only rate changes) |

---

## 5. Roles and permissions (RBAC — required)

Access is **role-based and project-scoped**. Enforced on:
1. **API** (Laravel policies/gates — source of truth; never trust the client)
2. **Web nav** (hide unauthorized menus)
3. **Mobile home** (show only allowed actions)

A user may have one primary role per project (v1). Owner may be on all projects.

| Code | Name | Surface | Capabilities |
|---|---|---|---|
| GJ | Site supervisor | Mobile | Create deliveries + photos; create site enquiries; view site tickets shortcut |
| KS | Accounts — bill checking | Web | Deliveries list/detail; enter/match/approve/send-back bills; Tally-ready status; recon view (read); export |
| PS | Sales & CRM | Web | Enquiries; mark came to office; bookings; notes/follow-ups; create/assign/close/reopen complaints |
| RM | Site engineer | Mobile | View **assigned** tickets only; assign labour; mark resolved with proof |
| MC | Owner | Web | Dashboard; change agreed rates; full read across modules; (optional) bill approval above threshold — open question |

### Permission matrix (v1)

| Capability | GJ | KS | PS | RM | MC |
|---|---|---|---|---|---|
| Log delivery + photos | ✓ | — | — | — | read |
| View deliveries / proofs | own project | ✓ | — | — | ✓ |
| Enter / match / approve bills | — | ✓ | — | — | read (+ approve if threshold on) |
| Change agreed rates | — | — | — | — | ✓ |
| Reconciliation / Tally export | — | ✓ | — | — | ✓ |
| Create site enquiry | ✓ | — | — | — | read |
| Manage enquiries / bookings / follow-ups | — | — | ✓ | — | ✓ |
| Create / close / reopen complaints | — | — | ✓ | — | ✓ |
| Work assigned complaint tickets | — | — | — | ✓ | read |
| Owner dashboard KPIs | — | — | — | — | ✓ |

**Rules**
- Every API route checks **auth + role + project membership**
- Flat booking lock, bill approve, rate edit, complaint close = server-side authorization
- UI hiding is convenience only; API must still reject unauthorized calls
- Sprint 0 ships role scaffolding; Sprint 7 includes a full permission audit

Multi-project: users are scoped to one or more **Projects**. Prototype shows project switcher (Son Signature).
---

## 6. Information architecture (web nav)

```
Project: [Son Signature]
├── Dashboard
├── Materials
│   ├── Deliveries
│   ├── Supplier bills
│   ├── Agreed rates
│   └── Reconciliation
├── Customers
│   ├── Enquiries
│   ├── Bookings
│   └── Follow-ups
└── After-sales
    └── Complaints
```

Mobile bottom nav (supervisor): Home · Site Material · Activity · Tickets  
Mobile bottom nav (engineer): Home · Deliveries · Property · Tickets  

**Mobile tab behaviour (v1)**
- **Activity (GJ):** today’s site activity for this project (deliveries logged, enquiries saved) — read-only feed from API  
- **Tickets (GJ):** read-only list of open site complaints (awareness); engineer owns workflow  
- **Deliveries (RM):** read-only recent deliveries at site (context while on site)  
- **Property (RM):** simple flat lookup (wing/flat → open complaints / booking contact) — lightweight, not a full CRM  

---

## 7. Module requirements

### 7.1 Overview (prototype tour only)
Marketing / guided tour landing — **not a production screen**. Production entry is role-based home/dashboard after login.

---

### 7.2 Site material

#### Journey A — Log delivery (mobile, GJ)

**Home**
- Greeting + date
- Actions: Log delivery, New enquiry, Tickets
- Logged today list (material, qty, supplier) with + Add

**Step 1 — Enter what came in**
- Supplier (dropdown, master list)
- Material (dropdown, master list)
- Quantity + unit (unit depends on material: brass, bags, nos, MT, etc.)
- Vehicle no.
- Challan / slip no.
- Unloaded at (site location dropdown, e.g. Wing B - stockyard)
- Hint: remaining on order (e.g. “32 brass still to come on this order”)
- CTA: Next: photos

**Step 2 — Material photo (GPS-stamped)**
- Camera capture
- Auto stamp: lat/long/accuracy, datetime, project/site name
- Geofence: must be inside site boundary → badge “GPS locked - Inside site boundary”
- Outside boundary → flag for office (status/flag on delivery)
- Retake / Use photo

**Step 3 — Signed receipt slip photo**
- Photo of signed supplier challan
- Show both proofs attached (material + slip)
- CTA: Submit delivery

**Success**
- Delivery number e.g. `DL-0631`
- “Accounts can see it now”
- Summary: material, qty, supplier, vehicle
- Month progress: received vs planned (e.g. 65/100 brass)
- Done

#### Journey B — Office deliveries (web, KS)

**Deliveries list**
- Summary cards: each material planned vs received (progress bars)
  - Aggregate 20 mm, Crushed sand, Cement OPC 53, Red bricks, TMT steel (configurable per project)
- Search, Export, Filter (e.g. This week)
- Table columns: No., Received, Supplier, Material, Qty, Vehicle, Challan, Proof, Status
- Statuses: New, Unbilled, Billed (and others as needed)
- Proof column: photo/doc count

**Delivery detail**
- Material, status (e.g. Unbilled)
- GPS material photo + challan photo
- Supplier, vehicle, unloaded at, qty
- Agreed rate at time of delivery
- Note: photo inside site boundary (or flagged)

#### Journey C — Supplier bills (web, KS)

**Enter bill**
- Supplier, Bill no., Bill date, Period from/to, GST %
- Line items: Item, Qty, Unit, Rate on bill, Amount
- GST + Bill total
- Attach bill photo (tax invoice scan)
- CTA: Match with deliveries

**Check / match bill**
- Auto-find unbilled deliveries for supplier + period + material
- Quantity card: match / mismatch (e.g. 23 = 23 brass; N deliveries with photos)
- Rate card: bill rate vs agreed rate (flag overcharge)
- Payable at agreed rate
- Actions: Send back to supplier | Approve at agreed rate
- Matched delivery challan cards with thumbnails

**Bills list**
- Tabs: All, To check, Cleared, Sent back
- + New bill, Search
- Columns: Bill no., Supplier, Period, Deliveries count, Billed, Approved, Saved, Status
- Statuses: To check, Ready for Tally, Posted in Tally, Sent back (with reason e.g. qty short)
- On approve: linked deliveries marked billed (cannot double-bill)

#### Journey D — Agreed rates (web, Owner primarily)

- Table: Supplier, Item, Agreed rate, Unit, Allowed variance %, Applies from, Set by
- + Add rate
- Rule: **Only owner can change a rate**
- Every change dated; old bills checked against rate that applied then
- Bills auto-checked against this list

#### Journey E — Reconciliation (web, Owner / Accounts)

- Compare: Planned | Recorded on site | Billed | Amount in Tally | Avg rate | Qty implied by Tally | Check
- Actions: Import from Tally, Export for Tally
- Flag mismatches (e. of cement bags more in Tally) with explanatory alert
- Subtitle pattern: site records vs bills vs Tally

---

### 7.3 Customers

#### Journey A — Site enquiry (mobile, GJ)

**New enquiry form**
- Name, Mobile
- Looking for: 1 BHK / 2 BHK / 3 BHK (multi or single select per prototype toggles)
- Budget (dropdown ranges)
- Interest (e.g. Hot)
- Came through (reference, walk-in, newspaper, channel partner, existing customer, etc.)
- Plans to visit office (date)
- Notes
- Save enquiry  
**Replaces:** site enquiry sheet

#### Journey B — Enquiries (web, PS)

**Policy (prototype explicit):**  
Site enquiries get **no call reminders**. They advance only when they come to the office (or marked not interested / booked later).

**List**
- Filters: All, Site visit, Customer, Booked, Not interested (counts)
- Columns: Name, Mobile, Looking for, Budget, Came through, Site visit, Office visit, Status
- Action on row: **Came to office** → status becomes Customer; timestamp recorded
- Export

**Customer detail**
- Profile: looking for, budget, came through, interest
- Timeline (site note + office notes)
- Add note
- Create booking

#### Journey C — Booking (web, PS)

**New booking**
- Wing, Flat (from availability), Configuration (auto), Carpet area (auto)
- Agreement value, Parking, Booking amount, Paid by, Booking date
- Next follow-up date + initial task text
- Wing availability map: Available / Booked / Selected — booked flat cannot be selected again
- Save booking  
**Replaces:** bookings Excel

#### Journey D — Bookings board (web, PS)

- Kanban by agreement stage:
  1. Booked
  2. Agreement pending
  3. Agreement registered
  4. Possession
- Header: project flat progress (e.g. 41 of 96 booked)
- Card: name, flat, latest note, next follow-up, Due/Overdue/Done badge
- Table view toggle + New booking
- Open booking detail

#### Journey E — Booking detail / notes (web, PS)

- Status badge (e.g. Agreement pending)
- New note after call: text, next follow-up date, optional task checkbox
- Flat summary: carpet, agreement value, received so far %, stamp duty/registration progress
- Timeline newest first (calls, documents, payments, site visit)
- **Latest note sets next follow-up**

#### Journey F — Follow-ups (web, PS)

- Today’s follow-ups board: Overdue | Today | This week
- Cards from latest note on each **booking** only
- Explicit rule: **Site enquiries never appear here**
- Actions: Call / Done (move or clear)

---

### 7.4 Complaints (After-sales)

#### Journey A — Create (web, PS)

**New complaint**
- Customer (booked flat holder)
- Received by (e.g. WhatsApp from customer)
- Type (Leakage, Door alignment, Electrical, etc.)
- Where (location text)
- Priority (High / Medium / Low)
- What the customer said
- Customer photos
- Assign to (site engineer)
- Fix by (date / SLA)
- Create and assign → ticket id e.g. `C-0142`

#### Journey B — Engineer mobile (RM)

**My tickets**
- Tabs: Open / Resolved
- Sorted by nearest fix-by first
- Card: id, priority, issue, flat, customer, from whom, fix by

**Assign labour**
- Labour/contractor dropdown (trade)
- Instruction text
- Work on date/time
- Assign labour

**Mark as fixed**
- Before / After photos
- What was done
- Done by, ponding test (or type-specific checks) Passed
- Mark resolved → status **Resolved — to verify** (not closed)

#### Journey C — Verify / close (web, PS)

- Detail with full timeline + ownership
- Status: Resolved on site — waiting for customer confirm
- Actions: Not fixed, reopen | Customer confirmed, close
- Time to fix vs due date shown

#### Journey D — Reopen

- Same ticket id; full history kept
- Badge: Reopened - Nx
- Reassign + new fix-by
- Reopen count visible for repeat problems

#### Journey E — Complaints list

- Tabs: Open, Resolved, Closed, Reopened
- Columns: ID, Flat, Customer, Issue, With (assignee), Age, Fix by, Status
- Overdue fix-by in red
- + New complaint, Search

**Status model (canonical)**
`New` → `Assigned` → `In progress` (optional) → `Resolved - to verify` → `Closed`  
↔ `Reopened` (back to Assigned / engineer)

---

### 7.5 Owner view

**Dashboard**
- Greeting + project + date
- KPI cards:
  - Bills waiting for a check (count, amount, oldest age)
  - Saved on rate mismatches (month total, bills corrected)
  - Follow-ups due today (count, overdue callout)
  - Complaints past fix-by (count, open count, avg fix time)
- Material received vs planned (bars)
- Today on site feed (deliveries GPS, enquiries, bill approvals, complaints) with tags

**End-of-tour client questions** (product decisions — see §11)

---

## 8. Cross-cutting requirements

### 8.0 Authentication (required)
- Login with email (or phone) + password; Laravel Sanctum token for web + mobile
- Logout; protected routes only
- `users` table is source of truth — no anonymous module access
- Owner (or admin) can create/deactivate users and assign role + projects (Settings)
- Password change; forgot-password can be v1.1 if time-boxed (note in Sprint 7)

### 8.1 Projects
- Multi-project support from day one in data model
- Project fields: name, site geofence (polygon/center+radius), wings/flats inventory, material plans, members
- Web header: project switcher when user has multiple projects

### 8.2 Masters & Settings (required for real data — not shown as tour screens but needed to operate)

Prototype assumes dropdowns already filled. Production needs Owner/Admin screens (web):

| Master | Who manages | Notes |
|---|---|---|
| Users | Owner | Create user, role, project access, active/inactive |
| Suppliers | Accounts / Owner | Name, contact, GSTIN optional |
| Materials | Owner | Name, default unit |
| Material plans | Owner / Accounts | Per project planned qty |
| Unload locations | Owner | Per project (e.g. Wing B stockyard) |
| Flats / wings | Owner / Sales | Inventory for availability map |
| Labour / contractors | Owner / Engineer lead | Trade + name |
| Complaint types | Owner | Default SLA days / priority |
| Site geofence | Owner | Center+radius or polygon for GPS check |

Also: web **global search** (prototype header: flats, suppliers, bills) — search across key entities scoped to project.
### 8.3 Files & GPS
- Store original image + extracted/ stamped metadata
- Geofence check at capture time; persist pass/fail flag
- Attachments linked to delivery / bill / complaint / note

### 8.4 Audit & timeline
- Immutable activity timeline on bookings, complaints, bill checks
- Rate change history with effective dates

### 8.5 Notifications (v1 minimal)
- Engineer: new ticket assigned
- Accounts: new delivery (optional in-app badge)
- Sales: follow-up due (list is source of truth in v1)
- Push notifications: phase with Flutter later if needed

### 8.6 Export
- Deliveries export
- Enquiries export
- Supplier bills → Ready for Tally export
- Reconciliation import/export Tally

### 8.7 UI / UX quality (NON-NEGOTIABLE)

Frontend quality is a **product requirement**, not a nice-to-have. Web and mobile must feel like a shipped professional construction ERP — **not** generic “AI-generated” UI.

**Design direction:** Industrial / refined dark operations tool  
- Deep charcoal/black surfaces, controlled teal accent (prototype lineage)
- Clear hierarchy for dense data (tables, kanban, tickets)
- Calm, trustworthy, site-and-office — not startup purple glow, not cream-serif template, not glassmorphism spam

**Web (React)**
- Dedicated design tokens: color, type scale, spacing, radii, elevation, motion
- Distinctive professional typography (no Inter / Roboto / Arial as primary; no default system-only look)
- Dense but readable tables; polished kanban cards; intentional empty/loading/error states
- Micro-interactions on primary actions only (submit, status change) — purposeful, not noisy
- Consistent sidebar, page headers, filters, badges, status pills across modules
- Responsive down to tablet; primary target = desktop office

**Mobile (Flutter)**
- Same visual language (tokens mirrored: colors, type roles, radii)
- Large tap targets for site use; forms optimized for one-thumb flow
- Camera/GPS steps feel native and clear (badges, retake/use, progress)
- Bottom nav + headers consistent per role
- Offline-ish feedback: uploading / failed retry states look intentional

**Hard bans (AI-slop avoidance)**
- Purple-on-white / purple-indigo gradient themes
- Generic card grids with soft shadows everywhere
- Rounded-full pill spam, emoji as UI, glow-everything dark mode
- Cookie-cutter dashboard widgets with no hierarchy
- Shipping “placeholder grey boxes” as final UI

**Process**
- Sprint 0 ships a **UI foundation** (tokens + shell + sample list/detail) before feature screens pile up
- Every module sprint includes UI polish pass for that module’s screens
- Final sprint includes visual QA pass on web + mobile against prototype flows
- Prefer refining real screens over adding more features when schedule slips
---

## 9. Domain data model (logical)

Core entities (tables to be refined in Sprint 0 migrations):

- `users`, `roles`, `project_user`
- `projects` (geofence, tally settings)
- `suppliers`, `materials`, `project_material_plans`, `unload_locations`
- `agreed_rates` (supplier_id, material_id, rate, unit, variance_pct, applies_from, set_by, created_at)
- `deliveries` + `delivery_attachments` (type: material_photo | challan)
- `supplier_bills` + `supplier_bill_lines` + `bill_delivery` (pivot) + `bill_attachments`
- `enquiries` (status: site_visit | customer | booked | not_interested)
- `enquiry_notes` / activity
- `flats`, `bookings`, `booking_notes`, `booking_tasks`
- `complaints`, `complaint_attachments`, `complaint_events`
- `labour_contractors`
- `complaint_types`
- `tally_snapshots` / import rows (for reconciliation)
- `whatsapp_contacts`, `whatsapp_messages`, `notification_logs` (Sprint 8)

---

## 10. Module build order

1. Foundation (auth/login, users, projects, roles, design systems, Flutter + React shells)
2. **Site material** (+ masters needed for deliveries)
3. **Customers** (+ flats inventory)
4. **Complaints**
5. **Owner dashboard** + Settings/masters polish + harden
6. **WhatsApp Business API**

---

## 11. Open client decisions (from prototype end screen)

Defaults proposed until client answers:

| # | Question | Proposed default for build |
|---|---|---|
| 01 | Owner approval above bill amount? | No hard gate in v1; owner sees “bills waiting”; optional threshold later |
| 02 | Units per material | Configurable per material master (brass, bags, nos, MT, cum) |
| 03 | Tally export vs manual | **Export file** from Cleared bills + Reconciliation |
| 04 | Other projects day one? | Data model multi-project; seed Son Signature; add projects via admin |
| 05 | Fix-by SLA by complaint type | Configurable defaults per type; editable on create |
| 06 | Enquiry call reminders? | **No reminders** (as prototype); feature flag for later |
| 07 | WhatsApp Business API? | **In scope for v1** — see §11.1 (Meta Cloud API only) |

### 11.1 WhatsApp API integration (IN SCOPE)

**Decision:** Include official **Meta WhatsApp Business Cloud API** in v1 (after core modules). No unofficial/scraped WhatsApp libraries.

The prototype mentions WhatsApp manually today; Nirmaan will automate:

| Direction | In v1? | Behaviour |
|---|---|---|
| **Outbound** | Yes | Template messages: complaint resolved → ask customer confirm; follow-up reminders (bookings); optional booking/status updates |
| **Inbound** | Yes (complaints-first) | Customer messages business number with text/photos → creates **draft complaint** for PS to review, assign engineer, set fix-by |
| Enquiry inbound | Later | Optional; not required for first WhatsApp sprint |

**Not replaced by WhatsApp**
- Site GPS delivery capture stays in Flutter (geofence + stamped photos)
- Staff can still create complaints manually (“Received by: WhatsApp” remains a source option)

**Technical requirements**
- Meta Business Manager + verified business + WhatsApp Business number
- Approved message templates
- Laravel webhook (incoming) + queue jobs (outgoing)
- Media download → complaint attachments
- Opt-in / consent log per contact (India compliance — confirm legal copy with client)
- Delivery/read status stored on notification log table

**Prerequisites (client must provide before WhatsApp sprint):** Business verification access, phone number, template list approval.---

## 12. Non-goals (v1)

- Buyer-facing consumer app
- Full Tally two-way sync API (file export/import only)
- Payroll / HR / full inventory warehouse
- Prototype tour chrome in production
- Offline-first sync (nice-to-have later; capture should tolerate poor network with retry)

---

## 13. Acceptance mapping (prototype coverage)

| Prototype section | Steps | Covered in § | Gaps filled beyond screenshots |
|---|---|---|---|
| Overview | 1 | §7.1 | Tour not in production |
| Site material | 12 | §7.2 | Masters/geofence admin §8.2 |
| Customers | 7 | §7.3 | Flat inventory admin |
| Complaints | 7 | §7.4 | Complaint types SLA |
| Owner view | 2 | §7.5 + §11 | — |
| (Implied) | — | §8.0–8.2, §11.1 | Login, RBAC, Settings, WhatsApp, UI bar, mobile Activity/Property |

**Audit note (2026-11-02):** All 29 tour steps mapped. Extra items above are required to run with real DB data (not mock names).

---

## 14. Approval

**Approved to build** — proceed Sprint 0 → module sprints per roadmap.
