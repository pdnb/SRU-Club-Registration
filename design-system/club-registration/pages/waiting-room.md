# Page override: Waiting room

> Overrides `MASTER.md` for virtual-queue / pre-open waiting room.

## Purpose

Keep thousands of students calm and oriented until the gate opens. One job: **show position/countdown and readiness**.

## Layout (mobile-first)

1. Round name
2. Large countdown or “You’re in line” status (tabular nums)
3. Short instruction (one sentence)
4. Optional queue position / estimated wait — secondary hierarchy
5. No secondary marketing content

## Interaction

- `overscroll-behavior: contain` on the page shell
- Disable pull-to-refresh frustration where possible
- When ticket invalid / `QUEUE_REQUIRED`: clear error + how to re-enter
- When gate opens: single CTA “Continue to clubs” (full-width sticky)

## Motion

Countdown tick only. Respect `prefers-reduced-motion` (static clock text ok).

## Anti-patterns for this page

- ❌ Club lists, promos, or stats strips competing with the countdown
- ❌ Multiple CTAs
- ❌ Autoplaying video / heavy illustration
