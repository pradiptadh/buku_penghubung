@extends('layouts.app')

@section('title', 'Jadwal · '.auth()->user()->name)

@section('content')
  @php
      $pulang = $slots->isNotEmpty() ? $slots->last()->jamLabel() : '–';
      $todayDow = today()->isWeekday() ? today()->dayOfWeekIso : 1;
      $doneCount = $progress->count();
      $total = $slots->count();
  @endphp

  <div class="sec"><h3>Jadwal {{ $class->name }}</h3>
    <span>Pulang {{ $pulang }}{{ $isToday && $total > 0 ? ' · Selesai '.$doneCount.'/'.$total : '' }}</span>
  </div>

  <div class="chips">
    @for ($d = 1; $d <= 5; $d++)
      <a class="chip {{ $d === $day ? 'on' : '' }}"
         href="{{ route('guru.jadwal', array_filter(['day' => $d, 'edit' => $editing ? 1 : null])) }}">
        {{ App\Support\Tgl::HARI[$d] }}{{ $d === $todayDow ? ' · hari ini' : '' }}
      </a>
    @endfor
  </div>

  @if ($editing)
    <div class="card">
      <div class="small muted" style="margin-bottom:8px">
        Edit jadwal hari {{ App\Support\Tgl::HARI[$day] }}. Baris terakhir dianggap jam pulang.
      </div>

      <form method="POST" action="{{ route('guru.jadwal.store', $day) }}">
        @csrf
        @foreach ($slots as $slot)
          <div class="jrow">
            <input type="time" name="jam[]" value="{{ substr($slot->start_time, 0, 5) }}" aria-label="Jam">
            <input type="text" name="kegiatan[]" maxlength="80" value="{{ $slot->activity }}" placeholder="Kegiatan" aria-label="Kegiatan">
            <button class="x" type="button" data-del-row aria-label="Hapus baris">×</button>
          </div>
        @endforeach

        @if ($slots->isEmpty())
          <div class="jrow">
            <input type="time" name="jam[]" value="" aria-label="Jam">
            <input type="text" name="kegiatan[]" maxlength="80" value="" placeholder="Kegiatan" aria-label="Kegiatan">
            <button class="x" type="button" data-del-row aria-label="Hapus baris">×</button>
          </div>
        @endif

        <div class="jtpl">
          <div class="jrow">
            <input type="time" name="jam[]" value="" aria-label="Jam">
            <input type="text" name="kegiatan[]" maxlength="80" value="" placeholder="Kegiatan" aria-label="Kegiatan">
            <button class="x" type="button" data-del-row aria-label="Hapus baris">×</button>
          </div>
        </div>

        <button class="btn ghost sm" type="button" data-add-row>+ Tambah baris</button>

        <div style="display:flex;gap:8px;margin-top:12px">
          <a class="btn ghost" href="{{ route('guru.jadwal', ['day' => $day]) }}">Batal</a>
          <button class="btn" type="submit" style="flex:1">Simpan jadwal</button>
        </div>
      </form>
    </div>
  @else
    @if ($isToday && $total > 0)
      <div class="small muted" style="margin:0 4px 8px">
        Ketuk ✓ saat kegiatan selesai — orang tua langsung melihat progresnya.
        Selesai <b>{{ $doneCount }}</b> dari {{ $total }} kegiatan.
      </div>
      <div class="bar" style="margin:0 0 10px"><i style="width:{{ (int) round($doneCount / $total * 100) }}%"></i></div>

      @if ($doneCount < $total)
        <form method="POST" action="{{ route('guru.jadwal.progressAll') }}">
          @csrf
          <button class="btn ghost full" type="submit" style="margin-bottom:12px">
            Kelas selesai — tandai semua kegiatan selesai ({{ $total - $doneCount }})
          </button>
        </form>
      @endif
    @endif

    <div class="card">
      @if ($slots->isNotEmpty())
        <div class="sched {{ $isToday ? 'withcheck' : '' }}">
          @foreach ($slots as $slot)
            @php $done = $progress->get($slot->id); @endphp
            <div class="t">{{ $slot->jamLabel() }}</div>
            <div class="{{ $done ? 'doneact' : '' }}">
              {{ $slot->activity }}
              @if ($done)
                <span class="tag ok">✓ {{ App\Support\Tgl::jam($done->marked_at) }}</span>
              @endif
            </div>
            @if ($isToday)
              <div>
                <form method="POST" action="{{ route('guru.jadwal.progress', $slot) }}">
                  @csrf
                  <button class="chk {{ $done ? 'on' : '' }}" type="submit"
                          aria-label="{{ $done ? 'Batal tandai selesai' : 'Tandai selesai' }}"
                          title="{{ $done ? 'Batal tandai selesai' : 'Tandai selesai' }}">✓</button>
                </form>
              </div>
            @endif
          @endforeach
        </div>
      @else
        <div class="muted">Belum ada jadwal untuk hari ini.</div>
      @endif
    </div>

    <a class="btn ghost full" style="display:block;text-align:center"
       href="{{ route('guru.jadwal', ['day' => $day, 'edit' => 1]) }}">
      Edit jadwal hari {{ App\Support\Tgl::HARI[$day] }}
    </a>
  @endif
@endsection
