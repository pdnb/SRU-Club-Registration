/**
 * Idempotent double-submit storm: same student + same idempotency key, many confirms.
 *
 * Env:
 *   BASE_URL, CLUB_SLUG, VUS (default 20), STORMS (confirms per VU, default 8)
 *
 * Expect: one registration per student; repeated outcomes via idempotency.
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Counter } from 'k6/metrics';
import { extractCsrf, extractSnapshot, livewireUpdate } from './lib/livewire.js';
import { uuidv4 } from 'https://jslib.k6.io/k6-utils/1.4.0/index.js';

const serverError = new Counter('server_error');
const outcomes = new Counter('idempotent_outcomes');

const baseUrl = (__ENV.BASE_URL || 'http://localhost').replace(/\/$/, '');
const clubSlug = __ENV.CLUB_SLUG || 'load-test-club';
const vus = Number(__ENV.VUS || 20);
const storms = Number(__ENV.STORMS || 8);

const students = new SharedArray('students', function () {
  const path = __ENV.STUDENTS_CSV || '../students.csv';
  const lines = open(path)
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter((l) => l.length > 0);

  return lines.slice(1).map((line) => {
    const parts = line.split(',');
    return {
      student_code: parts[0].replace(/^"|"$/g, ''),
      name: parts.slice(1).join(',').replace(/^"|"$/g, '') || parts[0],
    };
  });
});

export const options = {
  scenarios: {
    idempotent_storm: {
      executor: 'per-vu-iterations',
      vus: vus,
      iterations: 1,
      maxDuration: '10m',
    },
  },
  thresholds: {
    server_error: ['count==0'],
    'http_req_failed{name:lw_confirm}': ['rate<0.01'],
  },
};

export default function () {
  const index = __VU - 1;
  if (index >= students.length) {
    serverError.add(1);
    return;
  }

  const student = students[index];
  const page = http.get(`${baseUrl}/clubs/${clubSlug}`, { tags: { name: 'club_show' } });

  if (page.status !== 200) {
    serverError.add(1);
    return;
  }

  const csrf = extractCsrf(page.body);
  const snapshot = extractSnapshot(page.body);
  if (!csrf || !snapshot) {
    serverError.add(1);
    return;
  }

  const open = livewireUpdate(
    baseUrl,
    csrf,
    snapshot,
    {},
    [{ method: 'openConfirm', params: ['register'] }],
    { name: 'lw_openConfirm' },
  );

  if (!open.snapshot || open.response.status !== 200) {
    serverError.add(1);
    return;
  }

  const idempotencyKey = uuidv4();
  let firstCode = null;

  for (let i = 0; i < storms; i++) {
    const result = livewireUpdate(
      baseUrl,
      csrf,
      open.snapshot,
      {
        student_code: student.student_code,
        name: student.name,
        idempotencyKey: idempotencyKey,
      },
      [{ method: 'confirm', params: [] }],
      { name: 'lw_confirm' },
    );

    if (!result.response || result.response.status >= 500 || result.response.status === 0) {
      serverError.add(1);
      break;
    }

    let code = result.flashCode;
    if ((!code || code === null) && result.effects && result.effects.redirect) {
      code = 'REGISTERED';
    }

    outcomes.add(1, { code: String(code || 'null') });

    if (firstCode === null) {
      firstCode = code;
    }

    check(null, {
      'idempotent outcome stable': () =>
        code === firstCode ||
        code === 'ALREADY_REGISTERED' ||
        (firstCode === 'REGISTERED' && code === 'REGISTERED'),
    });

    sleep(0.02);
  }
}
