# Cloudflare — ระบบสมัครชมรม

คู่มือตั้งค่า Cloudflare ที่ขอบเครือข่าย (edge) สำหรับแอป Laravel Livewire ระบบสมัครชมรม (รองรับ spike วันเปิดรอบ + bot) ตั้งค่าใน **Cloudflare dashboard**; เอกสารนี้เป็น runbook สำหรับผู้ดูแลระบบ

เกี่ยวข้อง: [`deploy-checklist.md`](deploy-checklist.md), [`deploy-hestia.md`](deploy-hestia.md), [`concurrency.md`](concurrency.md), [`load-test.md`](load-test.md)

## บทบาท Cloudflare กับแอป

| ชั้น | หน้าที่ |
|------|---------|
| **Cloudflare** | DNS proxy, TLS ที่ขอบ, WAF / Managed Challenge, rate limit ที่ขอบ, cache **เฉพาะ static assets**, ส่งต่อ WebSockets |
| **Laravel + Redis** | ความจุที่นั่ง, กัน oversell, registration locks, รอคิว, rate limit ในแอปตาม user id |

Cloudflare **ไม่แทน** Redis locks หรือกฎใน `RegistrationService` ยอม challenge / rate limit ที่ขอบ ดีกว่าปล่อย bot ท่วม PHP/MySQL — นักเรียนบางคนอาจเจอ challenge ซึ่งยอมรับได้เมื่อเทียบกับระบบล่มทั้งก้อน

## 1. DNS

1. เพิ่ม zone สำหรับ hostname สาธารณะ (เช่น `clubs.example.ac.th`)
2. สร้างเรคคอร์ด **A** / **AAAA** ชี้ไป IP ของ origin
3. ตั้ง proxy เป็น **Proxied** (ก้อนเมฆส้ม)
4. ที่ firewall ของ origin (หรือแผงโฮสต์) อนุญาต inbound **พอร์ต 80/443 เฉพาะจาก [ช่วง IP ของ Cloudflare](https://www.cloudflare.com/ips/)** อย่าเปิด origin ให้ทั้งอินเทอร์เน็ตขณะใช้ `TRUSTED_PROXIES=*`

## 2. SSL / TLS

| การตั้งค่า | ค่าที่แนะนำ |
|------------|-------------|
| SSL/TLS encryption mode | **Full (strict)** |
| Origin certificate | Cloudflare Origin CA **หรือ**ใบรับรองสาธารณะที่ถูกต้องบน Nginx |
| Always Use HTTPS | เปิด |
| Automatic HTTPS Rewrites | เปิด (ถ้าต้องการ) |

ห้ามใช้ **Flexible** ใน production (HTTPS ถึง CF แต่ HTTP ไป origin) — ทำให้ secure cookie พังและ Livewire สับสน

ฝั่งแอป:

```env
APP_URL=https://clubs.example.ac.th
TRUSTED_PROXIES=*
SESSION_SECURE_COOKIE=true
```

`TRUSTED_PROXIES=*` ปลอดภัย **เฉพาะเมื่อ** origin รับเฉพาะ IP ของ Cloudflare หากยังล็อก IP ไม่ได้ ให้ใส่รายการ CIDR ของ Cloudflare คั่นด้วยจุลภาคแทน `*`

Laravel อ่าน `TRUSTED_PROXIES` ผ่าน `config/app.php` → `bootstrap/app.php` เพื่อให้ `Request::ip()` และการตรวจ HTTPS เคารพ `X-Forwarded-For` / `X-Forwarded-Proto` (จำเป็นต่อ audit log และ session ที่ secure) rate limit การสมัครในแอปใช้ **user id** ไม่ใช่ IP

## 3. Cache (เฉพาะ static)

ห้าม cache HTML ของ Livewire และ `/livewire/*` ที่ขอบโดยเด็ดขาด

**Cache Rules (แนะนำ):**

1. **Bypass** (ไม่ cache) เมื่อ:
   - URI Path ขึ้นต้นด้วย `/livewire`
   - URI Path ขึ้นต้นด้วย `/staff`
   - URI Path ขึ้นต้นด้วย `/auth`
   - URI Path ขึ้นต้นด้วย `/login`
   - URI Path ขึ้นต้นด้วย `/horizon`
   - URI Path เป็น `/` หรือหน้า HTML สมัคร/ชมรม (หรือง่ายสุด: bypass ทุกอย่างยกเว้น allow-list ด้านล่าง)
2. **Cache** เมื่อ:
   - URI Path ขึ้นต้นด้วย `/build/`
   - นามสกุลไฟล์เป็น `css`, `js`, `woff2`, `png`, `jpg`, `svg`, `ico`, `webp` (static ใต้ `public/`)

เก็บ Cache Level / Browser Cache TTL ของ HTML ให้ระวัง การตั้ง “cache everything” จะทำให้ guest สมัครและ staff console พัง

## 4. Bot fight / WAF / challenge

| การควบคุม | คำแนะนำ |
|-----------|----------|
| Security level | Medium (ขึ้น High เฉพาะตอนถูกโจมตี) |
| Bot Fight Mode | ใช้ **Managed Challenge** กับ traffic ที่น่าสงสัย ดีกว่า Bot Fight แบบเข้ม — Livewire POST อาจวนลูป challenge ไม่ผ่าน |
| Under Attack Mode | เปิดชั่วคราวเฉพาะวันเปิดรอบถ้า origin รับไม่ไหว; UX จะช้าลง |
| WAF custom rules | ไม่บังคับ: Managed Challenge เมื่อเจอ ASN ไม่ดี / อัตรา request สูงผิดปกติ |

ปรับบน **staging** ด้วยเบราว์เซอร์จริง (guest สมัคร + staff SSO) ก่อนวันเปิดรอบ การ load test ด้วย k6 บน staging ควรมี bypass (อนุญาต IP หรือ hostname แยก) เพื่อไม่ให้ challenge ที่ขอบทำให้สคริปต์พัง — ดู [`load-test.md`](load-test.md)

## 5. Rate limiting (ที่ขอบ)

เพิ่มกฎ Rate Limiting (แผน Free มีข้อจำกัด; Pro+ ยืดหยุ่นกว่า) มุ่งที่การ abuse ไม่ใช่นักเรียนปกติ:

- Path มี `/livewire` — เช่น N ครั้ง / 10 วินาทีต่อ IP → Managed Challenge หรือ Block
- path สมัครของ guest ถ้าแยก URL ชัด — แนวเดียวกัน; เกณฑ์ต้องสูงพอสำหรับ NAT ในมหาวิทยาลัย (IP ร่วมกัน)

`RATE_LIMITED` จาก `RegistrationService` ในแอปยังทำงานต่อ user อยู่ rate limit ที่ขอบช่วยปกป้อง PHP-FPM เมื่อ bot ไม่ได้ยืนยันตัวตน

## 6. WebSockets (Reverb)

Staff Echo / เหตุการณ์ที่นั่งใช้ Laravel Reverb หลัง Nginx

1. ใน Cloudflare: เปิด **WebSockets** (เมนู Network)
2. ใช้ orange cloud บน hostname เดิม; เมื่อเปิด WebSockets แล้ว CF จะส่งต่อ `Upgrade` / `Connection`
3. ให้ path ของเบราว์เซอร์ตรงกับ Nginx และ Vite:
   - Echo ดีฟอลต์เป็น path `/ws` (`resources/js/echo.js` → `VITE_REVERB_PATH`)
   - [`deploy-hestia.md`](deploy-hestia.md) มีตัวอย่าง Nginx ที่ `/app` — **location path ต้องตรง**กับที่ client ใช้ (`VITE_REVERB_PATH` / `REVERB_SERVER_PATH`) เลือก path เดียวแล้วใช้ให้ครบทุกจุด
4. env production (browser → CF → Nginx → Reverb):

```env
REVERB_HOST=clubs.example.ac.th
REVERB_PORT=443
REVERB_SCHEME=https
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
# VITE_REVERB_PATH=/ws   # ต้องตรงกับ Nginx location
```

หลังเปลี่ยน `VITE_REVERB_*` ให้ build front-end ใหม่ Wall TV ใช้ Livewire poll จึงไม่ต้องพึ่ง Reverb

## 7. Checklist วันเปิดรอบ (Cloudflare)

- [ ] DNS orange cloud; origin firewall จำกัดเฉพาะ [IP ของ CF](https://www.cloudflare.com/ips/)
- [ ] SSL mode Full (strict); ใบรับรอง origin ใช้ได้
- [ ] ตั้ง `TRUSTED_PROXIES` และ `SESSION_SECURE_COOKIE=true` ในแอป
- [ ] Cache bypass Livewire / HTML; cache เฉพาะ `/build/*` (และนามสกุล static)
- [ ] ทดสอบกฎ bot / WAF / rate limit บน staging (รวม SSO callback)
- [ ] เปิด WebSockets; path ของ Reverb ตรงกับ Echo + Nginx
- [ ] เตรียม bypass สำหรับ load test ถ้า challenge ที่ขอบบล็อก k6
- [ ] คน on-call รู้วิธีเปิด/ปิด Under Attack Mode และปิดกฎ rate limit ที่ตั้งผิด

## นอกขอบเขตคู่มือนี้

Cloudflare Workers, R2, Zero Trust, Turnstile, automation ด้วย Terraform/API และการ cache HTML ของ Livewire — ถ้าต้องการให้ขอแยก
