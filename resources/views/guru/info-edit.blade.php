@extends('layouts.app')

@section('title', 'Edit info · '.auth()->user()->name)

@section('content')
  <div class="sec"><h3>Edit info</h3><span>{{ $class->name }}</span></div>

  @if ($errors->any())
    <div class="errors">
      @foreach ($errors->all() as $error)
        {{ $error }}<br>
      @endforeach
    </div>
  @endif

  @php
      $prefix = ($isLeader ?? false) ? 'pimpinan.info' : 'guru.info';
      $back = $backRoute ?? 'guru.info';
  @endphp

  @if ($post->photos->isNotEmpty())
    <div class="card">
      <b>Foto terlampir ({{ $post->photos->count() }})</b>
      <div class="small muted" style="margin:2px 0 8px">Hapus foto yang tidak perlu — langsung tersimpan.</div>
      <div class="fpreview">
        @foreach ($post->photos as $photo)
          <div style="text-align:center">
            <img src="{{ $photo->url() }}" alt="Foto kegiatan" style="width:62px;height:62px;object-fit:cover;border-radius:10px;border:1.5px solid var(--line)">
            <form method="POST" action="{{ route($prefix.'.photo.destroy', $photo) }}"
                  onsubmit="return confirm('Hapus foto ini?')">
              @csrf
              @method('DELETE')
              <button class="mini" type="submit" style="color:var(--red)">Hapus</button>
            </form>
          </div>
        @endforeach
      </div>
    </div>
  @endif

  <div class="card">
    <form method="POST" action="{{ route($prefix.'.update', $post) }}" enctype="multipart/form-data">
      @csrf
      @method('PATCH')

      <label class="f" for="target" style="margin-top:0">Kirim ke</label>
      <select id="target" name="target">
        <option value="all" @selected(old('target', $post->target_student_id ?? 'all') === 'all')>
          Semua orang tua {{ $class->name }}
        </option>
        @foreach ($class->students as $s)
          <option value="{{ $s->id }}" @selected(old('target', $post->target_student_id ?? 'all') === (string) $s->id)>
            Pribadi — orang tua {{ $s->name }}
          </option>
        @endforeach
      </select>
      <div class="note" style="margin:8px 0 0">
        Catatan pribadi <b>wajib ditandatangani</b> orang tua sebagai bukti sudah dibaca.
      </div>

      <div class="grid2">
        <div>
          <label class="f" for="periode">Periode</label>
          <select id="periode" name="periode">
            @foreach (App\Http\Controllers\PostController::PERIODE as $p)
              <option value="{{ $p }}" @selected(old('periode', $post->periode) === $p)>{{ ucfirst($p) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="f" for="kategori">Kategori</label>
          <select id="kategori" name="kategori">
            @foreach (App\Http\Controllers\PostController::KATEGORI as $k)
              <option value="{{ $k }}" @selected(old('kategori', $post->kategori) === $k)>{{ $k }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <label class="f" for="judul">Judul</label>
      <input type="text" id="judul" name="judul" maxlength="80" value="{{ old('judul', $post->judul) }}" required>

      <label class="f" for="isi">Isi info</label>
      <textarea id="isi" name="isi" required>{{ old('isi', $post->isi) }}</textarea>

      @if ($post->photos->count() < 6)
        <label class="f" for="fPhotos">Tambah foto (opsional)</label>
        <input type="file" id="fPhotos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
        <div class="fpreview" id="photoPreview"></div>
        <div class="small muted" id="photoHint">
          Total foto maksimal 6 — saat ini sudah ada {{ $post->photos->count() }}.
        </div>
      @endif

      <div style="display:flex;gap:8px;margin-top:12px">
        <a class="btn ghost" href="{{ route($back) }}">Batal</a>
        <button class="btn" type="submit" style="flex:1">Simpan perubahan</button>
      </div>
    </form>
  </div>

  <div class="note">
    Mengubah isi catatan pribadi akan <b>menghapus tanda baca</b> orang tua —
    mereka diminta membaca dan menandatangani ulang info yang diperbarui.
  </div>
@endsection
