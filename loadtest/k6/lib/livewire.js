/**
 * Livewire 4 helpers for k6 — parse page snapshot + POST /livewire/update.
 */

import http from 'k6/http';

export function extractCsrf(html) {
  const match = html.match(/name="csrf-token"\s+content="([^"]+)"/);
  if (match) {
    return match[1];
  }
  const meta = html.match(/content="([^"]+)"\s+name="csrf-token"/);
  return meta ? meta[1] : null;
}

/**
 * Extract wire:snapshot JSON string from HTML (HTML-entity decoded).
 */
export function extractSnapshot(html) {
  const match = html.match(/wire:snapshot="([^"]+)"/);
  if (!match) {
    return null;
  }
  return decodeHtmlEntities(match[1]);
}

export function decodeHtmlEntities(value) {
  return value
    .replace(/&quot;/g, '"')
    .replace(/&#039;/g, "'")
    .replace(/&amp;/g, '&')
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>');
}

export function livewireHeaders(csrf) {
  return {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-Livewire': 'true',
    'X-CSRF-TOKEN': csrf,
    'X-Requested-With': 'XMLHttpRequest',
  };
}

/**
 * POST a Livewire update. Returns { response, snapshot, effects, flashCode }.
 */
export function livewireUpdate(baseUrl, csrf, snapshot, updates, calls, tags) {
  const payload = JSON.stringify({
    components: [
      {
        snapshot: typeof snapshot === 'string' ? snapshot : JSON.stringify(snapshot),
        updates: updates || {},
        calls: calls || [],
      },
    ],
  });

  const response = http.post(`${baseUrl}/livewire/update`, payload, {
    headers: livewireHeaders(csrf),
    tags: tags || {},
  });

  let nextSnapshot = null;
  let effects = {};
  let flashCode = null;

  try {
    const body = response.json();
    const component = body && body.components && body.components[0];
    if (component) {
      nextSnapshot = component.snapshot;
      effects = component.effects || {};
      flashCode = readFlashCode(nextSnapshot, effects);
    }
  } catch (e) {
    // non-JSON (5xx HTML, etc.)
  }

  return { response, snapshot: nextSnapshot, effects, flashCode };
}

function readFlashCode(snapshotEncoded, effects) {
  if (!snapshotEncoded) {
    return null;
  }

  try {
    const snap = typeof snapshotEncoded === 'string' ? JSON.parse(snapshotEncoded) : snapshotEncoded;
    const raw = snap && snap.data ? snap.data.flashCode : null;
    if (raw === null || raw === undefined) {
      return null;
    }
    // Livewire may wrap scalars as [value, meta]
    if (Array.isArray(raw)) {
      return raw[0];
    }
    return raw;
  } catch (e) {
    return null;
  }
}

export function propertyValue(snapshotEncoded, key) {
  const snap = typeof snapshotEncoded === 'string' ? JSON.parse(snapshotEncoded) : snapshotEncoded;
  const raw = snap.data[key];
  if (Array.isArray(raw)) {
    return raw[0];
  }
  return raw;
}

/**
 * Full guest register/waitlist flow against ClubShow.
 */
export function submitClubAction(baseUrl, csrf, snapshot, action, studentCode, name, idempotencyKey) {
  const open = livewireUpdate(
    baseUrl,
    csrf,
    snapshot,
    {},
    [{ method: 'openConfirm', params: [action] }],
    { name: 'lw_openConfirm', action },
  );

  if (open.response.status !== 200 || !open.snapshot) {
    return { ...open, stage: 'openConfirm' };
  }

  const updates = {
    student_code: studentCode,
    name: name,
  };

  if (idempotencyKey) {
    updates.idempotencyKey = idempotencyKey;
  }

  const confirm = livewireUpdate(
    baseUrl,
    csrf,
    open.snapshot,
    updates,
    [{ method: 'confirm', params: [] }],
    { name: 'lw_confirm', action },
  );

  return { ...confirm, stage: 'confirm', openFlash: open.flashCode };
}
