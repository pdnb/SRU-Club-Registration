# Page override: Rounds & clubs (staff)

> Overrides `MASTER.md` for `/staff` (`staff.dashboard`).

## Purpose

Let staff manage the selected registration round and its clubs. One job: **select round → adjust schedule/status → scan and edit club quotas**.

## Layout (staff-dense)

1. Header: “Rounds & clubs” + one supporting line + flash banner
2. Toolbar: round selector + status chip + schedule meta + club/seat summary
3. Round controls: bordered surface panel (interaction container) when `rounds.manage`
4. Clubs list (primary workspace): summary rows — name, seat chip, open/closed, links; **edit expands on demand**
5. Create round / Add club: Alpine disclosures, **collapsed by default**; auto-open when validation errors exist

## Desktop (`lg+`)

Multi-column form grids inside panels are fine. Clubs stay a vertical list (not a marketing card grid). Content width: `max-w-7xl` via console layout.

## Rules

- Denser than student pages; still 44px touch targets
- No hero image; no purple/indigo gradients
- No always-expanded club edit forms
- Create forms must not bury the clubs list
- Status urgency via semantic chips (success / warning / danger / muted), not brand color alone
- Humanize status labels in the UI (`waiting_room` → “Waiting room”); keep wire values unchanged
