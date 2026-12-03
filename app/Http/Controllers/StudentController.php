<?php

namespace App\Http\Controllers;

use App\Models\ClassRoom;
use App\Models\Post;
use App\Models\PostPhoto;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    /**
     * Tab Data murid — paritas pimData().
     */
    public function index(Request $request): View
    {
        $classes = ClassRoom::with(['students.parentUser', 'teachers.user'])->orderBy('id')->get();

        return view('pimpinan.data-murid', [
            'classes' => $classes,
            'editId' => $request->query('edit'),
            'newClass' => $request->query('new'),
        ]);
    }

    /**
     * Daftarkan murid baru + akun ortu otomatis (password ortu123).
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'name' => ['required', 'string', 'max:40'],
            'parent' => ['required', 'string', 'max:60'],
            'parent_email' => ['nullable', 'email'],
        ]);

        $parent = User::create([
            'name' => $data['parent'],
            'email' => $this->parentEmail($data['parent'], $data['parent_email'] ?? null),
            'password' => Hash::make(User::defaultPasswordFor('ortu')),
            'role' => 'ortu',
        ]);

        $student = Student::create([
            'name' => $data['name'],
            'class_id' => $data['class_id'],
            'parent_user_id' => $parent->id,
        ]);

        return redirect()->route('pimpinan.data')
            ->with('toast', $student->name.' terdaftar · akun '.$parent->name.' dibuat (password ortu123)');
    }

    /**
     * Hapus murid beserta datanya. Akun orang tua ikut dihapus bila tidak
     * lagi memiliki anak lain (aplikasi ini satu akun ortu untuk satu anak).
     */
    public function destroy(Student $student): RedirectResponse
    {
        $parent = $student->parentUser;
        $parentName = $parent?->name;
        $studentName = $student->name;

        // Foto pada catatan pribadi murid ini dibersihkan dari disk
        // (baris DB ikut cascade, file tidak).
        Post::where('target_student_id', $student->id)->with('photos')->get()
            ->each(fn (Post $post) => $post->photos->each(
                fn (PostPhoto $photo) => Storage::disk('public')->delete($photo->path)
            ));

        $student->delete();

        $toast = $studentName.' dihapus';
        if ($parent && $parent->children()->count() === 0) {
            $parent->delete();
            $toast .= ' · akun '.$parentName.' juga dihapus (tidak punya anak lain)';
        }

        return redirect()->route('pimpinan.data')->with('toast', $toast);
    }

    /**
     * Edit nama murid & nama orang tua.
     */
    public function update(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'parent' => ['required', 'string', 'max:60'],
        ]);

        $student->update(['name' => $data['name']]);
        $student->parentUser?->update(['name' => $data['parent']]);

        return redirect()->route('pimpinan.data')->with('toast', 'Data '.$data['name'].' diperbarui');
    }

    /**
     * Email unik: pakai input manual atau slug nama ortu + penomoran bila bentrok.
     */
    private function parentEmail(string $parentName, ?string $manual): string
    {
        if ($manual) {
            return $manual;
        }

        $base = Str::slug($parentName, '.').'@sekolah.test';
        $email = $base;
        $i = 2;
        while (User::where('email', $email)->exists()) {
            $email = Str::slug($parentName, '.').$i.'@sekolah.test';
            $i++;
        }

        return $email;
    }
}
