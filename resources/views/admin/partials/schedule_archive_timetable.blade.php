@if (!$archiveTableAvailable)
    <div class="m-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
        Schedule Archives are not available yet. Apply the required database migration first.
    </div>
@else
    <div class="overflow-x-auto">
        <div class="min-w-[840px]">
            <div class="grid border-b border-slate-200 bg-slate-100" style="grid-template-columns:90px repeat({{ count($days) }},minmax(0,1fr));">
                <div class="px-2 py-2 text-center text-[10px] font-bold uppercase text-slate-500">Time</div>
                @foreach ($days as $day)
                    <div class="border-l border-slate-200 px-2 py-2 text-center text-[11px] font-bold text-slate-700">{{ $day }}</div>
                @endforeach
            </div>
            <div class="relative grid bg-white" style="grid-template-columns:90px repeat({{ count($days) }},minmax(0,1fr));grid-template-rows:repeat({{ $slotCount }},26px);">
                @for ($slot = 0; $slot < $slotCount; $slot += 2)
                    @php
                        $minutes = $gridStart + $slot * $slotMinutes;
                        $hour = \Illuminate\Support\Carbon::createFromTime(intdiv($minutes, 60), 0);
                        $hourEnd = (clone $hour)->addHour();
                    @endphp
                    <div class="flex items-center justify-end border-b border-slate-200 bg-slate-50 px-2 text-[10px] font-semibold text-slate-500" style="grid-column:1;grid-row:{{ $slot + 1 }}/span 2;">{{ $hour->format('g') }}–{{ $hourEnd->format('g A') }}</div>
                @endfor
                @for ($slot = 0; $slot < $slotCount; $slot++)
                    @php $minutes = $gridStart + $slot * $slotMinutes; @endphp
                    @foreach ($days as $dayIndex => $day)
                        <div class="border-b border-l border-slate-100 {{ $minutes % 60 === 0 ? '!border-b-slate-200' : '' }}" style="grid-column:{{ $dayIndex + 2 }};grid-row:{{ $slot + 1 }};"></div>
                    @endforeach
                @endfor
                @if ($selectedShift === 'day')
                    <div class="pointer-events-none z-10 flex items-center justify-center bg-slate-900 text-[11px] font-bold tracking-[3px] text-white" style="grid-column:2/span {{ count($days) }};grid-row:11/span 2;">NOON BREAK</div>
                @endif
                @foreach ($archives as $archive)
                    @php
                        $dayIndex = array_search($archive->day, $days, true);
                        if ($dayIndex === false) continue;
                        $start = \Illuminate\Support\Carbon::parse($archive->start_time);
                        $end = \Illuminate\Support\Carbon::parse($archive->end_time);
                        $startMinutes = max($start->hour * 60 + $start->minute, $gridStart);
                        $endMinutes = min($end->hour * 60 + $end->minute, $gridEnd);
                        if ($endMinutes <= $startMinutes) continue;
                        $row = intdiv($startMinutes - $gridStart, $slotMinutes) + 1;
                        $span = max(1, (int) ceil(($endMinutes - $startMinutes) / $slotMinutes));
                    @endphp
                    <article class="z-20 m-[3px] flex flex-col items-center justify-center overflow-hidden rounded-md border border-emerald-600 bg-emerald-500 px-1.5 py-1 text-center leading-tight text-white shadow-sm" style="grid-column:{{ $dayIndex + 2 }};grid-row:{{ $row }}/span {{ $span }};">
                        <strong class="text-[12px] font-extrabold tracking-wide">{{ $archive->course_code ?? '—' }}</strong>
                        <span class="mt-1 text-[10px] font-semibold">{{ $archive->section_name ?? 'Section' }}</span>
                        <span class="text-[10px]">{{ $archive->room_name ?? 'Room not set' }}</span>
                        <span class="mt-1 text-[9px] font-medium opacity-90">{{ $archive->course_name ?? '' }}</span>
                    </article>
                @endforeach
            </div>
        </div>
    </div>
    @if ($archives->isEmpty())
        <div class="border-t border-slate-100 px-4 py-3 text-center text-xs text-slate-500">No archived {{ $selectedShift }}-shift classes for this teacher.</div>
    @endif
@endif
