@extends('layouts.app')

@section('title', 'Jadwal · '.auth()->user()->name)

@section('content')
  @php
      $todayDow = today()->isWeekday() ? today()->dayOfWeekIso : 1;
      $doneCount = $progress->count();
      $total = $slots->count();
  @endphp

  <div class="sec"><h3>Jadwal {{ $class->name }}</h3>
    <span>Pulang {{ $total > 0 ? $slots->last()->jamLabel() : '–' }}{{ $isToday && $total > 0 ? ' · Selesai '.$doneCount.'/'.$total : '' }}</span>
  </div>

  <div class="chips">
    @for ($d = 1; $d <= 5; $d++)
      <a class="chip {{ $d === $day ? 'on' : '' }}" href="{{ route('ortu.jadwal', ['day' => $d]) }}">
        {{ App\Support\Tgl::HARI[$d] }}{{ $d === $todayDow ? ' · hari ini' : '' }}
      </a>
    @endfor
  </div>

  @if ($isToday && $total > 0)
    <div class="small muted" style="margin:0 4px 8px">Progres kegiatan hari ini diperbarui langsung oleh guru.</div>
    <div class="bar" style="margin:0 0 10px"><i style="width:{{ (int) round($doneCount / $total * 100) }}%"></i></div>
  @endif

  <div class="card">
    @if ($total > 0)
      <div class="sched">
        @foreach ($slots as $slot)
          @php $done = $progress->get($slot->id); @endphp
          <div class="t">{{ $slot->jamLabel() }}</div>
          <div class="{{ $done ? 'doneact' : '' }}">
            {{ $slot->activity }}
            @if ($done)
              <span class="tag ok">✓ Selesai {{ App\Support\Tgl::jam($done->marked_at) }}</span>
            @elseif ($runningSlotId === $slot->id)
              <span class="tag run">● Sedang berjalan</span>
            @endif
          </div>
        @endforeach
      </div>
    @else
      <div class="muted">Belum ada jadwal untuk hari ini.</div>
    @endif
  </div>
@endsection
