<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">จัดการผู้ใช้</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">
            อนุมัติสิทธิ์ให้ผู้ที่เข้าผ่าน SSO — ผูกชมรมของเจ้าหน้าที่ชมรมทำที่หน้ารายชื่อชมรม
        </p>
    </div>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="max-w-sm flex-1">
            <label for="user-search" class="field-label">ค้นหา</label>
            <input
                id="user-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field-input"
                placeholder="ชื่อ อีเมล หรือ subject"
            >
        </div>
        <div>
            <label for="user-filter" class="field-label">กรอง</label>
            <select id="user-filter" wire:model.live="filter" class="field-input">
                <option value="pending">รออนุมัติ (ไม่มี role)</option>
                <option value="active">มี role แล้ว</option>
                <option value="all">ทั้งหมด</option>
            </select>
        </div>
    </div>

    @error('roles')
        <p class="mb-4 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
    @enderror

    <div class="overflow-x-auto">
        <table class="w-full min-w-[48rem] text-left text-sm">
            <thead class="border-b border-[var(--color-border)] text-[var(--color-text-muted)]">
                <tr>
                    <th class="py-2 pr-3 font-medium">ผู้ใช้</th>
                    <th class="py-2 pr-3 font-medium">Roles</th>
                    <th class="py-2 font-medium">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $managed)
                    <tr class="border-b border-[var(--color-border)] align-top" wire:key="user-{{ $managed->id }}">
                        <td class="py-3 pr-3">
                            <div class="font-medium">{{ $managed->name }}</div>
                            <div class="text-xs text-[var(--color-text-muted)]">{{ $managed->email }}</div>
                            @if ($managed->external_subject)
                                <div class="mt-0.5 font-mono text-xs text-[var(--color-text-muted)]">
                                    sub: {{ $managed->external_subject }}
                                </div>
                            @endif
                        </td>
                        <td class="py-3 pr-3">
                            @forelse ($managed->roles as $role)
                                <span class="mr-1 inline-flex items-center gap-1 rounded-[var(--radius-sm)] bg-[var(--color-border)]/60 px-2 py-0.5 text-xs">
                                    {{ $role->name }}
                                    <button
                                        type="button"
                                        class="cursor-pointer text-[var(--color-danger)] hover:underline"
                                        wire:click="removeRole({{ $managed->id }}, '{{ $role->name }}')"
                                        wire:confirm="ถอด role {{ $role->name }} ออกจากผู้ใช้นี้?"
                                        aria-label="ถอด role {{ $role->name }}"
                                    >
                                        ×
                                    </button>
                                </span>
                            @empty
                                <span class="text-[var(--color-warning)]">รออนุมัติ</span>
                            @endforelse
                        </td>
                        <td class="py-3">
                            <div class="flex flex-wrap gap-2">
                                @foreach ($assignableRoles as $roleName)
                                    @if (! $managed->roles->contains('name', $roleName))
                                        <button
                                            type="button"
                                            class="btn-secondary cursor-pointer px-2 py-1 text-xs"
                                            wire:click="assignRole({{ $managed->id }}, '{{ $roleName }}')"
                                        >
                                            + {{ $roleName }}
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="py-10 text-center text-[var(--color-text-muted)]">
                            ไม่พบผู้ใช้ในตัวกรองนี้
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $users->links() }}
    </div>
</div>
