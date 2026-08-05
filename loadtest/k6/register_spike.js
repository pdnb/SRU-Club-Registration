/**
 * Register spike: each VU = one unique student against /clubs/{slug}.
 *
 * Env:
 *   BASE_URL   default http://localhost
 *   CLUB_SLUG  default load-test-club
 *   VUS        default 200
 *   STUDENTS_CSV path relative to this file's parent (default ../students.csv)
 *
 * Prep:
 *   STUDENT_DIRECTORY_DRIVER=loadtest
 *   php artisan db:seed --class=LoadTestSeeder
 *
 * After:
 *   php artisan loadtest:verify --club=load-test-club
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Counter, Trend } from 'k6/metrics';
import { extractCsrf, extractSnapshot, submitClubAction } from './lib/livewire.js';

const domainOk = new Counter('domain_ok');
const clubFull = new Counter('club_full');
const waitlisted = new Counter('waitlisted');
const rateLimited = new Counter('rate_limited');
const lockBusy = new Counter('lock_busy');
const serverError = new Counter('server_error');
const otherDomain = new Counter('domain_other');
const confirmTrend = new Trend('confirm_duration', true);

const baseUrl = (__ENV.BASE_URL || 'http://localhost').replace(/\/$/, '');
const clubSlug = __ENV.CLUB_SLUG || 'load-test-club';
const vus = Number(__ENV.VUS || 200);
const p95Ms = Number(__ENV.P95_MS || 2000);

const students = new SharedArray('students', function () {
  const path = __ENV.STUDENTS_CSV || '../students.csv';
  const lines = open(path)
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter((l) => l.length > 0);

  // skip header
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
    register_spike: {
      executor: 'per-vu-iterations',
      vus: vus,
      iterations: 1,
      maxDuration: '15m',
    },
  },
  thresholds: {
    // Only network / 5xx count as http failures for our tagged confirm requests
    'http_req_failed{name:lw_confirm}': [
      {
        threshold: 'rate<0.01',
        abortOnFail: false,
      },
    ],
    confirm_duration: [`p(95)<${p95Ms}`],
    server_error: ['count==0'],
  },
};

function classify(flashCode, httpStatus) {
  if (httpStatus >= 500 || httpStatus === 0) {
    serverError.add(1);
    return 'server_error';
  }
  switch (flashCode) {
    case 'REGISTERED':
    case 'OK':
    case 'QUEUED':
      domainOk.add(1);
      return 'domain_ok';
    case 'WAITLISTED':
      waitlisted.add(1);
      domainOk.add(1);
      return 'waitlisted';
    case 'CLUB_FULL':
      clubFull.add(1);
      return 'club_full';
    case 'RATE_LIMITED':
      rateLimited.add(1);
      return 'rate_limited';
    case 'LOCK_BUSY':
      lockBusy.add(1);
      return 'lock_busy';
    default:
      // Successful redirect often leaves flashCode REGISTERED briefly then navigates;
      // treat null flash + 200 + redirect effect as ok in caller.
      otherDomain.add(1);
      return 'other';
  }
}

export default function () {
  const index = __VU - 1;
  if (index >= students.length) {
    console.error(`VU ${__VU}: no student row (CSV has ${students.length} students)`);
    serverError.add(1);
    return;
  }

  const student = students[index];
  const page = http.get(`${baseUrl}/clubs/${clubSlug}`, {
    tags: { name: 'club_show' },
  });

  check(page, {
    'club page 200': (r) => r.status === 200,
  });

  if (page.status !== 200) {
    serverError.add(1);
    return;
  }

  const csrf = extractCsrf(page.body);
  let snapshot = extractSnapshot(page.body);

  if (!csrf || !snapshot) {
    console.error(`VU ${__VU}: missing CSRF or Livewire snapshot`);
    serverError.add(1);
    return;
  }

  const started = Date.now();
  let result = submitClubAction(
    baseUrl,
    csrf,
    snapshot,
    'register',
    student.student_code,
    student.name,
    null,
  );
  confirmTrend.add(Date.now() - started);

  const status = result.response ? result.response.status : 0;
  let code = result.flashCode;

  // Redirect after success → treat as REGISTERED when flash missing
  if (
    (!code || code === null) &&
    status === 200 &&
    result.effects &&
    (result.effects.redirect || result.effects.redirects)
  ) {
    code = 'REGISTERED';
  }

  let kind = classify(code, status);

  // Capacity ≪ demand: after CLUB_FULL, join waitlist once
  if (kind === 'club_full' && result.snapshot) {
    sleep(0.05);
    const wlStarted = Date.now();
    const wl = submitClubAction(
      baseUrl,
      csrf,
      result.snapshot,
      'waitlist',
      student.student_code,
      student.name,
      null,
    );
    confirmTrend.add(Date.now() - wlStarted);

    let wlCode = wl.flashCode;
    if (
      (!wlCode || wlCode === null) &&
      wl.response &&
      wl.response.status === 200 &&
      wl.effects &&
      (wl.effects.redirect || wl.effects.redirects)
    ) {
      wlCode = 'WAITLISTED';
    }
    classify(wlCode, wl.response ? wl.response.status : 0);
  }

  check(null, {
    'no server error on confirm': () => kind !== 'server_error',
  });
}
