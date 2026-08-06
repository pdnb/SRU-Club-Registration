# Deploy บน HestiaCP — Club Registration

คู่มือ deploy Laravel Livewire ระบบสมัครชมรมไปยัง **Hestia Control Panel**

เกี่ยวข้อง: [`deploy-checklist.md`](deploy-checklist.md), [`concurrency.md`](concurrency.md), root [`README.md`](../README.md)

แทนที่ placeholder ด้านล่าง:

| Placeholder | ความหมาย | ตัวอย่าง |
|-------------|----------|---------|
| `USER` | Hestia system user ของโดเมน | `clubreg` |
| `DOMAIN` | โดเมนเว็บ | `clubs.example.ac.th` |
| `APP` | path โปรเจกต์บนเซิร์ฟเวอร์ | `/home/USER/web/DOMAIN/app` |

---

## 0. สิ่งที่ต้องมีบนเซิร์ฟเวอร์

| รายการ | หมายเหตุ |
|--------|----------|
| PHP ≥ 8.3 | Web → Edit Domain → PHP version |
| PHP extensions | `pdo_mysql`, `redis`, `pcntl`, `posix`, `mbstring`, `tokenizer`, `xml`, `curl`, `zip`, `bcmath` |
| MySQL 8 | สร้างผ่าน Hestia → DB (utf8mb4) |
| Redis | ติดตั้งเอง — ใช้ cache / queue / session / registration locks |
| Composer | global หรือ binary ในโปรเจกต์ |
| Node.js + npm | `npm ci && npm run build` |
| SSH | สำหรับ deploy และจัดการไฟล์ |
| Supervisor / systemd | รัน Horizon + Reverb (Hestia ไม่มี UI สำหรับ long-running process) |

---

## 1. สร้างเว็บใน Hestia

1. **Web** → **Add Web Domain** → ใส่ `DOMAIN`
2. เปิด **SSL** (Let's Encrypt) + Force HTTPS
3. ตั้ง **PHP version = 8.3** (หรือสูงกว่า)
4. เปิด **SSH Access** ให้ user ของโดเมน (ถ้า deploy ด้วย user นั้น)

### Document root ต้องชี้ไปที่ `public/`

ค่าเริ่มต้นของ Hestia มักเป็น:

```text
/home/USER/web/DOMAIN/public_html
```

Laravel ต้องเสิร์ฟจากโฟลเดอร์ `public/` — แนะนำ symlink:

```bash
cd /home/USER/web/DOMAIN
git clone <repo-url> app
# สำรอง public_html เดิมถ้ามีไฟล์ default
rm -rf public_html
ln -s app/public public_html
```

โครงสร้างที่ได้:

```text
/home/USER/web/DOMAIN/app/           # โค้ด Laravel
/home/USER/web/DOMAIN/public_html →  # symlink → app/public
```

ถ้า Hestia รองรับ Custom Document Root ให้ชี้ไป `.../app/public` แทนได้

---

## 2. สร้าง Database

1. **DB** → **Add Database**
2. จดค่า: host (มัก `localhost`), database name, username, password
3. Charset: **utf8mb4** / Collation: `utf8mb4_unicode_ci`

---

## 3. ติดตั้ง Redis (ครั้งแรกบนเซิร์ฟเวอร์)

ต้องใช้ root / sudo:

```bash
sudo apt update
sudo apt install redis-server php8.3-redis
sudo systemctl enable --now redis-server
php -m | grep redis
```

ถ้า Redis เปิดออกนอกเครื่อง ให้ตั้งรหัสผ่านและ bind ตามนโยบายความปลอดภัยของเซิร์ฟเวอร์

---

## 4. ติดตั้ง dependencies + `.env`

```bash
cd /home/USER/web/DOMAIN/app

composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

แก้ `.env` ให้เป็นค่า production (อย่าใช้ค่า local defaults):

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://DOMAIN
APP_KEY=   # จาก key:generate — เก็บสำรองไว้

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
BROADCAST_CONNECTION=reverb

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

LOG_LEVEL=info

STUDENT_DIRECTORY_DRIVER=http
STUDENT_DIRECTORY_BASE_URL=https://sis.example.ac.th/api
STUDENT_DIRECTORY_TOKEN=...

AUTH_LOCAL_LOGIN_ENABLED=false

OIDC_CLIENT_ID=...
OIDC_CLIENT_SECRET=...
OIDC_REDIRECT_URI="${APP_URL}/auth/sso/callback"
OIDC_AUTHORIZE_URL=https://uapp.sru.ac.th/oauth/authorize
OIDC_TOKEN_URL=https://uapp.sru.ac.th/oauth/token
OIDC_USERINFO_URL=https://uapp.sru.ac.th/api/v2/me
OIDC_EMAIL_DOMAIN=sru.ac.th

REVERB_APP_ID=club-reg
REVERB_APP_KEY=   # สร้าง secret ที่แข็งแรง
REVERB_APP_SECRET=
REVERB_HOST=DOMAIN
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

สิทธิ์ไฟล์:

```bash
chmod 640 .env
chmod -R ug+rwx storage bootstrap/cache
# owner ควรเป็น USER ที่รัน PHP-FPM ของโดเมน
chown -R USER:USER /home/USER/web/DOMAIN/app
```

หลังแก้ `VITE_REVERB_*` แล้วต้อง `npm run build` อีกครั้งถ้าค่าเหล่านี้ถูก bake เข้า assets

---

## 5. Migrate + cache

```bash
cd /home/USER/web/DOMAIN/app

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache   # ถ้าใช้

php artisan about
```

ตรวจว่า drivers เป็น MySQL + Redis + Reverb ตามที่ตั้งไว้

---

## 6. Cron (Scheduler) ใน Hestia

**Cron Jobs** → เพิ่มทุกนาที (จำเป็นสำหรับ `AdmitVirtualQueueTicketsJob`):

```bash
* * * * * cd /home/USER/web/DOMAIN/app && php artisan schedule:run >> /dev/null 2>&1
```

---

## 7. Horizon + Reverb ด้วย Supervisor

Hestia ไม่จัดการ long-running process — สร้างด้วย root

`/etc/supervisor/conf.d/club-horizon.conf`:

```ini
[program:club-horizon]
process_name=%(program_name)s
command=php /home/USER/web/DOMAIN/app/artisan horizon
autostart=true
autorestart=true
user=USER
redirect_stderr=true
stdout_logfile=/home/USER/web/DOMAIN/app/storage/logs/horizon.log
stopwaitsecs=3600
```

`/etc/supervisor/conf.d/club-reverb.conf`:

```ini
[program:club-reverb]
process_name=%(program_name)s
command=php /home/USER/web/DOMAIN/app/artisan reverb:start --host=0.0.0.0 --port=8080
autostart=true
autorestart=true
user=USER
redirect_stderr=true
stdout_logfile=/home/USER/web/DOMAIN/app/storage/logs/reverb.log
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start club-horizon club-reverb
php /home/USER/web/DOMAIN/app/artisan horizon:status
```

### Proxy WebSocket ผ่าน Nginx (Reverb)

ฝั่ง browser ใช้ `REVERB_PORT=443` + `REVERB_SCHEME=https`  
process จริงฟังที่ `127.0.0.1:8080`

ใน Hestia: **Web** → domain → custom Nginx config (หรือ nginx templates) เพิ่ม:

```nginx
location /app {
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_pass http://127.0.0.1:8080;
}
```

Save / rebuild nginx config แล้ว reload ตามที่ Hestia ใช้

จำกัด `/horizon` ให้เฉพาะ admin ตาม RBAC ของแอป — อย่าเปิดสาธารณะ

---

## 8. ลำดับ Deploy รอบถัดไป

```bash
cd /home/USER/web/DOMAIN/app

php artisan down

git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan horizon:terminate
# supervisor จะสตาร์ท horizon ใหม่เอง
sudo supervisorctl restart club-reverb
# reload php-fpm ผ่าน Hestia หรือ:
# sudo systemctl reload php8.3-fpm

php artisan up
```

ตรวจหลัง deploy:

```bash
php artisan about
php artisan horizon:status
# Reverb ฟังที่ 8080 / proxy /app ทำงาน
# Scheduler tick ภายใน ~1 นาทีเมื่อ virtual queue เปิด
```

---

## 9. ความพร้อมข้อมูล + Smoke test

ดูรายการเต็มใน [`deploy-checklist.md`](deploy-checklist.md) หัวข้อ 5–6 — สรุปสั้น:

### ข้อมูล

- [ ] ปีการศึกษา + รอบสมัครสร้างแล้ว; `opens_at` / `closes_at` ถูกต้อง
- [ ] ชมรม / โควตา / ความจุถูกต้อง
- [ ] Virtual queue: `virtual_queue_enabled` + `virtual_queue_admit_rate` ตั้งใจแล้ว
- [ ] บัญชี admin พร้อม SSO (หรือ emergency local ชั่วคราว); ทดสอบ `/staff/users`
- [ ] `AUTH_LOCAL_LOGIN_ENABLED=false` ใน production
- [ ] `OIDC_*` ตั้งครบและ callback ตรงกับ IdP
- [ ] `STUDENT_DIRECTORY_DRIVER=http` ดึงรหัสนักศึกษาจริงได้

### Smoke (ทันทีหลังขึ้น)

- [ ] `GET /clubs` และ `GET /clubs/{slug}` โหลดได้โดยไม่ login
- [ ] Guest สมัครด้วยรหัส + ชื่อ
- [ ] สมัครซ้ำ → `ALREADY_REGISTERED`
- [ ] `/wall` แสดงที่นั่ง (poll)
- [ ] Staff SSO login; pending ถ้ายังไม่มี role; `/horizon` เฉพาะผู้มีสิทธิ์

---

## 10. Rollback บน Hestia

| ชั้น | การกระทำ |
|------|----------|
| App | checkout/redeploy release ก่อนหน้า; `php artisan up` ถ้างค้าง maintenance |
| Workers | `php artisan horizon:terminate` + restart build เดิม; หยุด Reverb ที่ผิดถ้าจำเป็น |
| Feature | ปิดรอบ / ปิด virtual queue ผ่าน staff UI ถ้ารวดเร็วกว่า rollback โค้ด |
| DB | แก้ไปข้างหน้าเป็นหลัก; rollback migration เมื่อ reversible และทดสอบแล้วเท่านั้น |
| Cache | `php artisan cache:clear` ถ้า config/keys ค้างหลัง rollback |

สำรอง DB ก่อน migrate ที่เปลี่ยน schema

---

## ข้อควรระวังบน Hestia

1. อย่าใช้ `STUDENT_DIRECTORY_DRIVER=fake` ใน production — วัน open day ถ้า SIS พัง ให้ใช้ `/staff/system/student-directory` (อัปโหลด JSON + เปิด fallback) แทน
2. อย่าเปิด `APP_DEBUG=true` หรือ `AUTH_LOCAL_LOGIN_ENABLED=true` ใน production (ยกเว้น emergency สั้น ๆ)
3. Document root ผิด = 404 / ไม่เจอ assets / เห็น listing
4. ไม่มี Horizon + Reverb + Cron = queue / staff Echo / virtual queue ใช้ไม่ได้ (Wall TV ใช้ poll ไม่พึ่ง Reverb)
5. `storage/` และ `bootstrap/cache` ต้องเขียนได้โดย PHP-FPM user (รวม `storage/app/private/student-directory/` สำหรับไฟล์ JSON สำรอง)
6. ถ้า build บนเครื่องอื่น ต้องมี `public/build` ขึ้นเซิร์ฟเวอร์ด้วย หรือ build บนเซิร์ฟเวอร์
7. Secrets ไม่อยู่ใน git / CI logs; `.env` สิทธิ์จำกัด; ตั้ง `OIDC_*` ให้ callback ตรง IdP
8. Admin คนแรก: SSO เข้า pending → ใช้ emergency local หรือ seed ชั่วคราวเพื่อ assign role แล้วปิด local login

### Open-day JSON fallback (สรุป)

1. เตรียมไฟล์ JSON รายชื่อล่วงหน้า
2. Admin (`system.manage`) อัปโหลดที่ `/staff/system/student-directory` แล้วกดเปิด fallback
3. ระบบลอง HTTP ก่อน — เมื่อ SIS ไม่พร้อมจึงอ่าน JSON; รหัสนอกไฟล์ = ไม่พบ
4. หลัง SIS กลับมา ปิด fallback ทันที

---

## Quick checklist

- [ ] Domain + SSL ใน Hestia
- [ ] PHP 8.3+ + extension `redis` / `pcntl` / `posix`
- [ ] Docroot → `public/` (symlink หรือ custom root)
- [ ] MySQL utf8mb4 + `.env` production
- [ ] Redis ติดตั้งและเชื่อมแล้ว
- [ ] `composer install --no-dev` + `npm run build`
- [ ] migrate + config/route/view cache
- [ ] Cron ทุกนาที → `schedule:run`
- [ ] Supervisor: Horizon + Reverb
- [ ] Nginx proxy `/app` → `127.0.0.1:8080`
- [ ] Smoke test สมัคร / wall / staff / horizon

---

## Quick reference

```env
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=mysql
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
BROADCAST_CONNECTION=reverb
STUDENT_DIRECTORY_DRIVER=http
AUTH_LOCAL_LOGIN_ENABLED=false
# + OIDC_*
```

```bash
php artisan horizon
php artisan reverb:start --host=0.0.0.0 --port=8080
# cron: * * * * * cd /home/USER/web/DOMAIN/app && php artisan schedule:run
```
