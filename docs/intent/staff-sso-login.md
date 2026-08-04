# Intent: Staff University SSO Login

Confirmed 2026-08-04 via grilling session.

## Outcome

เจ้าหน้าที่เข้า console ด้วย SSO มหาวิทยาลัย (OIDC) แทนรหัสผ่านเป็นทางหลัก

## User

`admin` / `staff` / `club_officer` (และคนที่ SSO เข้ามาแล้วยังไม่มี role)

## Why now

เลิกพึ่งรหัสผ่าน local ใน production; ใช้บัญชีมหาวิทยาลัยเป็นแหล่งความจริง

## Success

- กด SSO → callback → login session
- user ใหม่ถูก JIT จาก `sub` / `email` / `name`
- ไม่มี role แล้วเจอหน้ารออนุมัติ
- admin มีหน้า assign role
- มี role แล้วเข้า console ตาม RBAC เดิม
- local password เหลือเป็น emergency/dev

## Constraint

มี client id/secret + authorize/token/userinfo URL จริง (SRU uapp); จับคู่ด้วย `sub` → `external_subject`; ผูกชมรมของ officer ยังทำที่หน้าเดิม ไม่รวมในหน้า Users

## Out of scope

student password login; Fake SSO เป็นทางหลัก; JIT แล้ว auto-assign role; เลือกชมรมตอน assign `club_officer`; เปลี่ยน guest student registration flow
