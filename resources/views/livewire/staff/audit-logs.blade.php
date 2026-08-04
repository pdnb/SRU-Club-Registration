<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">Audit Logs</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">การเปลี่ยนแปลงโดยเจ้าหน้าที่และผู้ดูแล พร้อมผู้กระทำและข้อมูล</p>
    </div>

    <div class="mb-4 max-w-sm">
        <label for="action" class="field-label">กรองการกระทำ</label>
        <input id="action" type="search" wire:model.live.debounce.300ms="action" class="field-input" placeholder="round.updated">
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[48rem] text-left text-sm">
            <thead class="border-b border-[var(--color-border)] text-[var(--color-text-muted)]">
                <tr>
                    <th class="py-2 pr-3 font-medium">เมื่อ</th>
                    <th class="py-2 pr-3 font-medium">ผู้กระทำ</th>
                    <th class="py-2 pr-3 font-medium">การกระทำ</th>
                    <th class="py-2 pr-3 font-medium">เป้าหมาย</th>
                    <th class="py-2 font-medium">รายละเอียด</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr class="border-b border-[var(--color-border)] align-top" wire:key="audit-{{ $log->id }}">
                        <td class="py-3 pr-3 whitespace-nowrap text-[var(--color-text-muted)]">
                            {{ $log->created_at?->timezone(config('app.timezone'))->format('d M Y H:i:s') }}
                        </td>
                        <td class="py-3 pr-3">
                            {{ $log->actor?->name ?? '—' }}
                            <div class="text-xs text-[var(--color-text-muted)]">{{ $log->actor?->student_code }}</div>
                        </td>
                        <td class="py-3 pr-3 font-mono text-xs">{{ $log->action }}</td>
                        <td class="py-3 pr-3 font-mono text-xs">
                            {{ class_basename($log->auditable_type) }}#{{ $log->auditable_id }}
                        </td>
                        <td class="py-3">
                            <pre class="max-w-md overflow-x-auto whitespace-pre-wrap break-words text-xs text-[var(--color-text-muted)]">{{ json_encode($log->properties, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-10 text-center text-[var(--color-text-muted)]">ยังไม่มีรายการบันทึก</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $logs->links() }}
    </div>
</div>
