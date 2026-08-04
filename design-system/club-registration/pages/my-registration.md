# Page override: My registration

> Overrides `MASTER.md` for the student’s active registration status.

## Purpose

Answer: **Am I in? Where? Can I cancel?**

## Layout (mobile-first)

1. Status heading (Confirmed / Waitlisted / None)
2. Club name + round
3. Waitlist position if applicable (live)
4. Policy-aware Cancel (hidden/disabled when `CANCEL_NOT_ALLOWED` or window closed)
5. Link back to browse only if no active registration

## Cancel

Confirm via bottom sheet; explain that cancel frees the seat / waitlist slot. Success → empty state with browse CTA.

## Empty state

“You’re not registered this round.” + primary Browse clubs.
