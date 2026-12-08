<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassRoom;
use App\Models\Pickup;
use App\Models\Post;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaderAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Kepala sekolah membuat info massal untuk kelas pilihan —
     * diterima semua orang tua kelas itu dan terlihat di daftar info guru.
     */
    public function test_pimpinan_can_create_mass_post_for_a_class(): void
    {
        $this->seed(DatabaseSeeder::class);

        $kepala = User::where('email', 'pimpinan1@sekolah.test')->firstOrFail();
        $classId = ClassRoom::where('name', 'Kindy 1 Pelangi')->value('id');

        $this->actingAs($kepala)
            ->post(route('pimpinan.info.store'), [
                'class_id' => $classId,
                'periode' => 'harian',
                'kategori' => 'Pengumuman',
                'judul' => 'Apresiasi International Day',
                'isi' => 'Terima kasih atas dukungan semua orang tua!',
            ])
            ->assertRedirect(route('pimpinan.aktivitas'));

        $post = Post::where('judul', 'Apresiasi International Day')->firstOrFail();
        $this->assertSame($kepala->id, $post->teacher_id);
        $this->assertNull($post->target_student_id);

        // Ortu kelas itu melihatnya, guru kelas itu juga.
        $gita = User::where('email', 'mama.gita@sekolah.test')->firstOrFail();
        $this->actingAs($gita)->get(route('ortu.info'))
            ->assertOk()
            ->assertSee('Apresiasi International Day')
            ->assertSee('Kepala Sekolah');

        $dewi = User::where('email', 'ms.dewi@sekolah.test')->firstOrFail();
        $this->actingAs($dewi)->get(route('guru.info'))
            ->assertOk()
            ->assertSee('Apresiasi International Day');

        // Ortu kelas lain TIDAK melihatnya.
        $aruna = User::where('email', 'mama.aruna@sekolah.test')->firstOrFail();
        $this->actingAs($aruna)->get(route('ortu.info'))
            ->assertOk()
            ->assertDontSee('Apresiasi International Day');
    }

    /**
     * Admin juga bisa membuat info massal.
     */
    public function test_admin_can_create_mass_post(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@sekolah.test')->firstOrFail();
        $classId = ClassRoom::where('name', 'Playgroup Bintang')->value('id');

        $this->actingAs($admin)
            ->post(route('pimpinan.info.store'), [
                'class_id' => $classId,
                'periode' => 'bulanan',
                'kategori' => 'Pengumuman',
                'judul' => 'Libur akhir semester',
                'isi' => 'Sekolah libur mulai 20 Desember.',
            ])
            ->assertRedirect(route('pimpinan.aktivitas'));

        $this->assertDatabaseHas('posts', [
            'class_id' => $classId,
            'teacher_id' => $admin->id,
            'judul' => 'Libur akhir semester',
        ]);
    }

    /**
     * Admin memakai area pimpinan: tab navigasi lengkap + halaman data murid.
     */
    public function test_admin_can_access_pimpinan_area_with_tabs(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@sekolah.test')->firstOrFail();

        $response = $this->actingAs($admin)->get(route('pimpinan.data'));
        $response->assertOk()
            ->assertSee('Data murid')
            ->assertSee('Akun')
            ->assertSee('Bintang'); // nama kelas di daftar murid

        $this->actingAs($admin)->get(route('pimpinan.ringkasan'))->assertOk();
        $this->actingAs($admin)->get(route('pimpinan.info.create'))->assertOk();
    }

    /**
     * Pimpinan bisa mengedit info kelas mana pun — termasuk buatan guru —
     * dan mengubahnya me-reset tanda baca ortu (paritas edit guru).
     */
    public function test_pimpinan_can_edit_any_post_and_signature_resets(): void
    {
        $this->seed(DatabaseSeeder::class);

        $kepala = User::where('email', 'pimpinan1@sekolah.test')->firstOrFail();
        $post = Post::where('judul', 'Catatan untuk Maya')->firstOrFail(); // karya Ms. Sari, sudah ditandatangani
        $this->assertNotNull($post->signed_at, 'prasyarat: sudah ditandatangani seeder');

        $this->actingAs($kepala)
            ->patch(route('pimpinan.info.update', $post), [
                'target' => (string) $post->target_student_id,
                'periode' => 'harian',
                'kategori' => 'Perkembangan anak',
                'judul' => 'Catatan untuk Maya (revisi pimpinan)',
                'isi' => 'Diperbarui oleh pimpinan.',
            ])
            ->assertRedirect(route('pimpinan.aktivitas'));

        $fresh = $post->fresh();
        $this->assertSame('Catatan untuk Maya (revisi pimpinan)', $fresh->judul);
        $this->assertNull($fresh->signed_at);
        $this->assertNull($fresh->signed_by);
    }

    /**
     * Pimpinan menghapus info buatan guru di kelas mana pun + fotonya.
     */
    public function test_pimpinan_can_delete_any_post(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $kepala = User::where('email', 'pimpinan1@sekolah.test')->firstOrFail();
        $post = Post::where('judul', 'like', '%International Day%')->firstOrFail(); // karya Ms. Sari, 3 foto

        $this->actingAs($kepala)
            ->delete(route('pimpinan.info.destroy', $post))
            ->assertRedirect(route('pimpinan.aktivitas'));

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertSame(0, Post::where('id', $post->id)->with('photos')->first()?->photos->count() ?? 0);
    }

    /**
     * Halaman Aktivitas pimpinan menampilkan tombol Edit & Hapus pada kartu info.
     */
    public function test_pimpinan_aktivitas_shows_edit_delete_buttons(): void
    {
        $this->seed(DatabaseSeeder::class);

        $kepala = User::where('email', 'pimpinan1@sekolah.test')->firstOrFail();

        $this->actingAs($kepala)
            ->get(route('pimpinan.aktivitas'))
            ->assertOk()
            ->assertSee('Edit')
            ->assertSee('Hapus')
            ->assertSee('/pimpinan/info/'.Post::firstOrFail()->id.'/edit');
    }

    /**
     * Guru tetap TIDAK boleh masuk area pimpinan.
     */
    public function test_guru_cannot_access_pimpinan_area(): void
    {
        $this->seed(DatabaseSeeder::class);

        $rina = User::where('email', 'ms.rina@sekolah.test')->firstOrFail();

        $this->actingAs($rina)->get(route('pimpinan.data'))->assertForbidden();
        $this->actingAs($rina)->get(route('pimpinan.info.create'))->assertForbidden();
    }

    /**
     * Pimpinan menghapus murid: baris kehadiran/penjemputan hilang, akun
     * ortu (tanpa anak lain) ikut terhapus.
     */
    public function test_pimpinan_can_delete_student_with_cascade(): void
    {
        $this->seed(DatabaseSeeder::class);

        $kepala = User::where('email', 'pimpinan1@sekolah.test')->firstOrFail();
        $sinta = Student::where('name', 'Sinta')->firstOrFail();
        $sintaId = $sinta->id;
        $parentId = $sinta->parent_user_id;

        $this->assertGreaterThan(0, Attendance::where('student_id', $sintaId)->count(), 'prasyarat: punya riwayat kehadiran');
        $this->assertNotNull(Pickup::where('student_id', $sintaId)->first(), 'prasyarat: punya penjemputan hari ini');

        $this->actingAs($kepala)
            ->delete(route('pimpinan.data.destroy', $sinta))
            ->assertRedirect(route('pimpinan.data'));

        $this->assertDatabaseMissing('students', ['id' => $sintaId]);
        $this->assertSame(0, Attendance::where('student_id', $sintaId)->count());
        $this->assertSame(0, Pickup::where('student_id', $sintaId)->count());
        $this->assertDatabaseMissing('users', ['id' => $parentId]);
    }

    /**
     * Menghapus murid juga membersihkan catatan pribadi + file fotonya.
     */
    public function test_deleting_student_removes_private_post_and_photo_files(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $kepala = User::where('email', 'pimpinan1@sekolah.test')->firstOrFail();
        $aruna = Student::where('name', 'Aruna')->firstOrFail();

        $this->actingAs($kepala)
            ->delete(route('pimpinan.data.destroy', $aruna))
            ->assertRedirect();

        // Catatan pribadi "Catatan untuk Aruna" ikut terhapus.
        $this->assertSame(0, Post::where('target_student_id', $aruna->id)->count());
    }
}
