@php
    $user = auth()->user();

    $items = [
        [
            'label' => 'Dashboard',
            'route' => 'staff.dashboard',
            'route_pattern' => 'staff.dashboard',
            'permission' => 'metrics.view',
        ],
        [
            'label' => 'Monitor',
            'route' => 'staff.monitor',
            'route_pattern' => 'staff.monitor',
            'permission' => 'metrics.view',
        ],
        [
            'label' => 'รายชื่อชมรม',
            'route' => 'staff.roster',
            'route_pattern' => 'staff.roster',
            'visible' => $user?->canAccessOfficerTools() ?? false,
        ],
        [
            'label' => 'จัดการรหัสสมัคร',
            'route' => 'staff.invite-codes',
            'route_pattern' => 'staff.invite-codes',
            'visible' => $user?->hasPermission('clubs.manage_invite_codes') ?? false,
        ],
        [
            'label' => 'จัดการรอบและชมรม',
            'route' => 'staff.rounds',
            'route_pattern' => 'staff.rounds',
            'visible' => $user?->hasPermission('rounds.manage')
                || $user?->hasPermission('clubs.manage')
                || $user?->hasPermission('quotas.manage'),
        ],
        [
            'label' => 'จัดการปีการศึกษา',
            'route' => 'staff.years',
            'route_pattern' => 'staff.years',
            'permission' => 'academic_years.manage',
        ],
        // [
        //     'label' => 'นักศึกษา',
        //     'route' => 'staff.students',
        //     'route_pattern' => 'staff.students',
        //     'permission' => 'students.view',
        // ],
        [
            'label' => 'จัดการผู้ใช้',
            'route' => 'staff.users',
            'route_pattern' => 'staff.users',
            'permission' => 'users.manage',
        ],
        [
            'label' => 'Student Directory',
            'route' => 'staff.system.student-directory',
            'route_pattern' => 'staff.system.student-directory',
            'permission' => 'system.manage',
        ],
        [
            'label' => 'Audit Logs',
            'route' => 'staff.audit',
            'route_pattern' => 'staff.audit',
            'permission' => 'audit.view',
        ],
    ];

    $visibleItems = collect($items)->filter(function (array $item) use ($user) {
        if (! ($item['visible'] ?? true)) {
            return false;
        }

        if (isset($item['permission']) && ! $user?->hasPermission($item['permission'])) {
            return false;
        }

        return \Illuminate\Support\Facades\Route::has($item['route']);
    });
@endphp

<nav class="flex flex-col gap-1" aria-label="คอนโซล">
    @foreach ($visibleItems as $item)
        @php
            $active = request()->routeIs($item['route_pattern'] ?? $item['route'])
                || (($item['route'] ?? '') === 'staff.roster' && request()->routeIs('staff.club-members'))
                || (($item['route'] ?? '') === 'staff.invite-codes' && request()->routeIs('staff.club-invite-codes*'));
        @endphp
        <a
            href="{{ route($item['route']) }}"
            @class([
                'inline-flex min-h-11 items-center rounded-[var(--radius-md)] px-3 text-sm font-medium transition-colors',
                'bg-[var(--color-primary)]/10 text-[var(--color-primary)]' => $active,
                'text-[var(--color-secondary)] hover:bg-[var(--color-border)]/60' => ! $active,
            ])
            @if ($active) aria-current="page" @endif
            wire:navigate
        >
            {{ $item['label'] }}
        </a>
    @endforeach

    <a
        href="{{ route('clubs.index') }}"
        class="mt-4 inline-flex min-h-11 items-center rounded-[var(--radius-md)] px-3 text-sm font-medium text-[var(--color-text-muted)] hover:bg-[var(--color-border)]/60"
        wire:navigate
    >
        กลับไปหน้าหลัก
    </a>
</nav>
