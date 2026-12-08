<?php

namespace App\Http\Controllers;

use App\Models\ClassRoom;
use App\Models\Post;
use App\Models\PostPhoto;
use App\Models\PostView;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PostController extends Controller
{
    public const PERIODE = ['harian', 'mingguan', 'bulanan', 'tahunan'];

    public const KATEGORI = ['Kegiatan', 'Pembelajaran', 'Pengumuman', 'Perlengkapan', 'Kesehatan', 'Perkembangan anak'];

    /**
     * Tab Info guru — paritas guruInfo().
     */
    public function indexForTeacher(Request $request): View
    {
        $filter = $request->query('filter', 'semua');
        $class = $this->myClass();

        $posts = Post::with(['teacher', 'target', 'views', 'photos'])
            ->where('class_id', $class->id)
            ->when($filter === 'pribadi', fn ($q) => $q->pribadi())
            ->when(in_array($filter, self::PERIODE, true), fn ($q) => $q->where('periode', $filter)->massal())
            ->orderByDesc('created_at')
            ->get();

        return view('guru.info', compact('class', 'posts', 'filter'));
    }

    /**
     * Form buat info baru.
     */
    public function create(): View
    {
        $class = $this->myClass();

        return view('guru.info-create', compact('class'));
    }

    /**
     * Simpan info — massal atau pribadi (paritas compose/send).
     */
    public function store(Request $request): RedirectResponse
    {
        $teacher = Teacher::where('user_id', auth()->id())->firstOrFail();
        $studentIds = $teacher->class->students->pluck('id')->all();

        $data = $request->validate([
            'target' => ['required', Rule::in(array_merge(['all'], $studentIds))],
            'periode' => ['required', 'in:'.implode(',', self::PERIODE)],
            'kategori' => ['required', 'in:'.implode(',', self::KATEGORI)],
            'judul' => ['required', 'string', 'max:80'],
            'isi' => ['required', 'string'],
            // Foto kegiatan (opsional): maks. 6, JPG/PNG/WebP, maks. 5 MB per foto.
            // SVG sengaja tidak diterima dari unggahan (keamanan script).
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $post = Post::create([
            'class_id' => $teacher->class_id,
            'teacher_id' => auth()->id(),
            'periode' => $data['periode'],
            'kategori' => $data['kategori'],
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'target_student_id' => $data['target'] === 'all' ? null : $data['target'],
        ]);

        foreach (array_values($request->file('photos', [])) as $position => $file) {
            PostPhoto::create([
                'post_id' => $post->id,
                'path' => $file->store('posts', 'public'),
                'position' => $position,
            ]);
        }

        $toast = $data['target'] === 'all'
            ? 'Terkirim ke semua orang tua '.$teacher->class->name
            : 'Terkirim — menunggu tanda baca orang tua';

        return redirect()->route('guru.info')->with('toast', $toast);
    }

    /**
     * Form edit info — guru: kelasnya sendiri; pimpinan/admin: semua kelas.
     */
    public function edit(Post $post): View
    {
        $this->authorizeManage($post);

        $post->load(['photos', 'target']);
        $class = $post->class()->with('students')->firstOrFail();

        return view('guru.info-edit', [
            'post' => $post,
            'class' => $class,
            'backRoute' => $this->manageBackRoute(),
            'isLeader' => $this->isLeader(),
        ]);
    }

    /**
     * Simpan perubahan info. Mengubah isi catatan pribadi menghapus
     * tanda baca orang tua — mereka diminta membaca ulang.
     */
    public function update(Request $request, Post $post): RedirectResponse
    {
        $this->authorizeManage($post);
        $studentIds = $post->class->students->pluck('id')->all();

        $data = $request->validate([
            'target' => ['required', Rule::in(array_merge(['all'], $studentIds))],
            'periode' => ['required', 'in:'.implode(',', self::PERIODE)],
            'kategori' => ['required', 'in:'.implode(',', self::KATEGORI)],
            'judul' => ['required', 'string', 'max:80'],
            'isi' => ['required', 'string'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $kept = $post->photos->count();
        $new = count($request->file('photos', []));
        if ($kept + $new > 6) {
            return back()->withErrors([
                'photos' => "Maksimal 6 foto per info — saat ini sudah ada {$kept} foto.",
            ]);
        }

        $post->update([
            'periode' => $data['periode'],
            'kategori' => $data['kategori'],
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'target_student_id' => $data['target'] === 'all' ? null : $data['target'],
            'signed_by' => null,
            'signed_at' => null,
        ]);

        foreach (array_values($request->file('photos', [])) as $i => $file) {
            PostPhoto::create([
                'post_id' => $post->id,
                'path' => $file->store('posts', 'public'),
                'position' => $kept + $i,
            ]);
        }

        return redirect()->route($this->manageBackRoute())->with('toast', 'Info diperbarui');
    }

    /**
     * Hapus info beserta foto-fotonya.
     */
    public function destroy(Post $post): RedirectResponse
    {
        $this->authorizeManage($post);

        $post->photos->each(fn (PostPhoto $photo) => Storage::disk('public')->delete($photo->path));
        $post->delete();

        return redirect()->route($this->manageBackRoute())->with('toast', 'Info dihapus');
    }

    /**
     * Hapus satu foto lampiran (info tetap ada).
     */
    public function destroyPhoto(PostPhoto $photo): RedirectResponse
    {
        $this->authorizeManage($photo->post);

        Storage::disk('public')->delete($photo->path);
        $photo->delete();

        return back()->with('toast', 'Foto dihapus');
    }

    /**
     * Form buat info massal untuk pimpinan/admin — pilih kelas target.
     */
    public function createForLeader(): View
    {
        $classes = ClassRoom::orderBy('id')->get();

        return view('pimpinan.info-create', compact('classes'));
    }

    /**
     * Simpan info massal dari pimpinan/admin (kelas dipilih; hanya massal —
     * catatan pribadi tetap ranah guru yang mengenal anak sehari-hari).
     */
    public function storeForLeader(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'periode' => ['required', 'in:'.implode(',', self::PERIODE)],
            'kategori' => ['required', 'in:'.implode(',', self::KATEGORI)],
            'judul' => ['required', 'string', 'max:80'],
            'isi' => ['required', 'string'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $class = ClassRoom::findOrFail($data['class_id']);

        $post = Post::create([
            'class_id' => $class->id,
            'teacher_id' => auth()->id(),
            'periode' => $data['periode'],
            'kategori' => $data['kategori'],
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'target_student_id' => null,
        ]);

        foreach (array_values($request->file('photos', [])) as $position => $file) {
            PostPhoto::create([
                'post_id' => $post->id,
                'path' => $file->store('posts', 'public'),
                'position' => $position,
            ]);
        }

        return redirect()->route('pimpinan.aktivitas')
            ->with('toast', 'Terkirim ke semua orang tua '.$class->name);
    }

    /**
     * Tanda baca orang tua pada catatan pribadi anaknya (paritas sign).
     */
    public function sign(Post $post): RedirectResponse
    {
        $child = auth()->user()->child();
        abort_unless($child && $post->target_student_id === $child->id, 403);
        abort_if($post->signed_at, 403);

        $post->update(['signed_by' => auth()->id(), 'signed_at' => now()]);

        return back()->with('toast', 'Terima kasih, tanda baca tercatat');
    }

    /**
     * Tandai info massal sudah dilihat (paritas seen di render()).
     *
     * @param  bool  $todayOnly  beranda hanya menandai info hari ini
     */
    public static function markSeen(Student $child, bool $todayOnly = false): void
    {
        Post::where('class_id', $child->class_id)
            ->massal()
            ->when($todayOnly, fn ($q) => $q->whereDate('created_at', today()))
            ->get(['id'])
            ->each(fn ($p) => PostView::firstOrCreate(
                ['post_id' => $p->id, 'student_id' => $child->id],
                ['seen_at' => now()],
            ));
    }

    private function myClass(): ClassRoom
    {
        return Teacher::with('class.students')
            ->where('user_id', auth()->id())->firstOrFail()->class;
    }

    /**
     * Pimpinan/admin boleh mengelola info semua kelas; guru hanya kelasnya.
     */
    private function isLeader(): bool
    {
        return in_array(auth()->user()->role, ['pimpinan', 'admin'], true);
    }

    private function authorizeManage(Post $post): void
    {
        if ($this->isLeader()) {
            return;
        }

        $classId = Teacher::where('user_id', auth()->id())->value('class_id');
        abort_unless($post->class_id === $classId, 404);
    }

    /**
     * Rute kembali setelah edit/hapus: halaman Info guru atau Aktivitas pimpinan.
     */
    private function manageBackRoute(): string
    {
        return $this->isLeader() ? 'pimpinan.aktivitas' : 'guru.info';
    }
}
