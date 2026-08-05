<?php

namespace App\Services\Clubs;

use App\Exceptions\DomainException;
use App\Models\Club;
use App\Models\ClubInviteCode;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ClubInviteCodeService
{
    public const MAX_BATCH = 200;

    /**
     * @return list<ClubInviteCode>
     */
    public function generate(Club $club, User $actor, int $count): array
    {
        if ($count < 1 || $count > self::MAX_BATCH) {
            throw new DomainException(
                'INVITE_CODE_BATCH_INVALID',
                'ระบุจำนวนรหัสระหว่าง 1 ถึง '.self::MAX_BATCH,
                422
            );
        }

        return DB::transaction(function () use ($club, $actor, $count) {
            $created = [];

            for ($i = 0; $i < $count; $i++) {
                $created[] = $this->createUniqueCode($club, $actor);
            }

            return $created;
        });
    }

    public function setRequireInviteCode(Club $club, bool $required): Club
    {
        $club->require_invite_code = $required;
        $club->save();

        return $club->fresh();
    }

    public function consume(Club $club, User $user, string $rawCode): ClubInviteCode
    {
        $code = preg_replace('/\D+/', '', $rawCode) ?? '';

        if (strlen($code) !== 6) {
            throw new DomainException('INVITE_CODE_INVALID', 'รหัสสมัครต้องเป็นตัวเลข 6 หลัก', 422);
        }

        $invite = ClubInviteCode::query()
            ->where('code', $code)
            ->lockForUpdate()
            ->first();

        if (! $invite || (int) $invite->club_id !== (int) $club->id) {
            throw new DomainException('INVITE_CODE_INVALID', 'รหัสสมัครไม่ถูกต้อง', 422);
        }

        if (! $invite->isUnused()) {
            throw new DomainException('INVITE_CODE_USED', 'รหัสสมัครนี้ถูกใช้ไปแล้ว', 409);
        }

        $invite->fill([
            'status' => ClubInviteCode::STATUS_USED,
            'used_by_user_id' => $user->id,
            'used_at' => now(),
        ])->save();

        return $invite->fresh();
    }

    /**
     * @param  array{code?: string, registration_id?: int, intent_id?: int}  $result
     */
    public function attachResult(ClubInviteCode $invite, array $result): void
    {
        $updates = [];

        if (isset($result['registration_id'])) {
            $updates['registration_id'] = (int) $result['registration_id'];
        }

        if (isset($result['intent_id'])) {
            $updates['registration_intent_id'] = (int) $result['intent_id'];
        }

        if ($updates !== []) {
            $invite->fill($updates)->save();
        }
    }

    private function createUniqueCode(Club $club, User $actor): ClubInviteCode
    {
        for ($attempt = 0; $attempt < 40; $attempt++) {
            $code = $this->randomCode();

            // Postgres aborts the whole transaction on unique violations; a nested
            // transaction creates a savepoint so we can retry without 25P02.
            try {
                return DB::transaction(function () use ($club, $actor, $code) {
                    return ClubInviteCode::query()->create([
                        'club_id' => $club->id,
                        'code' => $code,
                        'status' => ClubInviteCode::STATUS_UNUSED,
                        'created_by_user_id' => $actor->id,
                    ]);
                });
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new DomainException(
            'INVITE_CODE_GENERATE_FAILED',
            'สร้างรหัสไม่สำเร็จ กรุณาลองใหม่',
            500
        );
    }

    protected function randomCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
