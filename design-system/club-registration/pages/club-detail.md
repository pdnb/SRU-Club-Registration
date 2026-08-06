# Page override: Club detail

> Overrides `MASTER.md` for public deep-linked club page (`/clubs/{slug}`).

## Purpose

One club, one decision: **Register**, **Join waitlist**, or **Log in to register**.

## First viewport (mobile)

Keep the first screen lean:

1. Back + club name (brand/product signal = university registration chrome, not a marketing hero)
2. Seat / waitlist status strip (live)
3. Sticky bottom CTA

Defer eligibility rules and policy copy below the fold.

## CTA states

| Condition | Sticky CTA |
|-----------|------------|
| Anonymous + open | Log in to register |
| Eligible + seats | Register |
| Eligible + full + waitlist | Join waitlist |
| Already registered | View my registration (secondary style) |
| Round not open | Disabled + countdown to `opens_at` |
| Not eligible / closed / full no waitlist | No primary CTA; explanatory banner |

## Confirm

Register / waitlist opens a **bottom sheet** with club name, consequence copy (1 seat rule), and Confirm / Cancel. Idempotent submit; pending label on button.

## Imagery

Logo or club media may appear as a single column-width cover above the title when available. Keep it inside the standard content column with the same flat campus UI language.

Do not turn club detail into a marketing hero. No full-bleed hero, no inset marketing card collage.
