@extends('layouts.app')

@section('title', 'Kehadiran · '.auth()->user()->name)

@section('content')
  @php
      $statusLabel = ['H' => 'Hadir', 'S' => 'Sakit', 'I' => 'Izin', 'A' => 'Alpa'];
      $typeLabel = ['S' => 'Sakit', 'I' => 'Izin'];
  @endphp

  <div class="sec"><h3>Riwayat kehadiran</h3><span>{{ $child->name }}</span></div>

  <div class="card">
    @foreach (array_reverse($days) as $d)
      @php $v = $byDate[$d]->status ?? null; @endphp
      <div class="stu">
        <div class="nm"><b>{{ App\Support\Tgl::panjang($d) }}</b></div>
        @if ($v)
          <span class="pill {{ $v }}" style="width:auto;padding:0 10px">{{ $statusLabel[$v] }}</span>
        @else
          <span class="tag">Belum diisi</span>
        @endif
      </div>
    @endforeach
  </div>

  <div class="sec"><h3>Lapor tidak masuk</h3><span>hari ini atau mendatang</span></div>

  @if ($errors->any())
    <div class="errors">
      @foreach ($errors->all() as $error)
        {{ $error }}<br>
      @endforeach
    </div>
  @endif

  @if ($report)
    <div class="card">
      <span class="tag ok">✓ Hari ini terkirim {{ App\Support\Tgl::jam($report->reported_at) }}</span>
      <p style="margin:8px 0 0"><b>{{ $typeLabel[$report->type] }}</b> — {{ $report->note }}</p>
      <p class="small muted" style="margin:4px 0 0">Guru melihat laporan ini saat mengisi kehadiran.</p>
    </div>
  @endif

  <div class="card">
    <form method="POST" action="{{ route('ortu.absence') }}">
      @csrf
      <label class="f" for="abDate" style="margin-top:0">Tanggal tidak masuk</label>
      <input type="date" id="abDate" name="date" min="{{ $minDate }}" max="{{ $maxDate }}"
             value="{{ old('date', today()->toDateString()) }}" required>
      <div class="small muted" style="margin:4px 0 0">
        Hari ini atau pilih tanggal mendatang (hingga 30 hari ke depan) —
        boleh mengisi beberapa tanggal, satu per satu.
      </div>

      <label class="f" for="abType">Alasan</label>
      <select id="abType" name="type">
        <option value="S" @selected(old('type') === 'S')>Sakit</option>
        <option value="I" @selected(old('type') === 'I')>Izin / keperluan keluarga</option>
      </select>

      <label class="f" for="abNote">Keterangan</label>
      <input type="text" id="abNote" name="note" maxlength="100"
             placeholder="mis. Demam, periksa ke dokter" value="{{ old('note') }}" required>

      <button class="btn full" type="submit" style="margin-top:12px">Kirim ke guru</button>
    </form>
    <div class="small muted" style="margin-top:8px">
      Mengirim untuk tanggal yang sudah pernah dilaporkan akan memperbarui laporan lama.
    </div>
  </div>

  @if ($upcoming->isNotEmpty())
    <div class="sec"><h3>Laporan mendatang</h3><span>{{ $upcoming->count() }} tanggal</span></div>
    <div class="card">
      @foreach ($upcoming as $r)
        <div class="stu">
          <div class="nm">
            <b>{{ App\Support\Tgl::panjang($r->date) }}</b>
            <span class="small" style="color:#a64a17">{{ $typeLabel[$r->type] }} — {{ $r->note }}</span>
          </div>
          <form method="POST" action="{{ route('ortu.absence.cancel', $r) }}"
                onsubmit="return confirm('Batalkan laporan {{ App\Support\Tgl::panjang($r->date) }}?')">
            @csrf
            <button class="btn sm ghost" type="submit">Batalkan</button>
          </form>
        </div>
      @endforeach
      <div class="small muted" style="margin-top:8px">
        Untuk tanggal di atas, guru sudah tahu dan alarm keselamatan tidak akan berbunyi.
      </div>
    </div>
  @endif
@endsection
