<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostPhotoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Guru melampirkan foto saat kirim info ke semua orang tua:
     * foto tersimpan dan muncul di halaman Info orang tua.
     */
    public function test_guru_can_attach_photos_to_mass_post(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $rina = User::where('email', 'ms.rina@sekolah.test')->firstOrFail();

        $this->actingAs($rina)
            ->post(route('guru.info.store'), [
                'target' => 'all',
                'periode' => 'harian',
                'kategori' => 'Kegiatan',
                'judul' => 'International Day berjalan lancar',
                'isi' => 'Apresiasi untuk semua anak yang tampil percaya diri.',
                'photos' => [UploadedFile::fake()->image('kelas.jpg', 900, 600)],
            ])
            ->assertRedirect(route('guru.info'));

        $post = Post::where('judul', 'International Day berjalan lancar')->firstOrFail();
        $this->assertCount(1, $post->photos);

        $path = $post->photos->first()->path;
        $this->assertStringStartsWith('posts/', $path);
        Storage::disk('public')->assertExists($path);

        $mama = User::where('email', 'mama.aruna@sekolah.test')->firstOrFail();
        $this->actingAs($mama)
            ->get(route('ortu.info'))
            ->assertOk()
            ->assertSee('/storage/'.$path);
    }

    /**
     * Guru mengirim foto per anak lewat catatan pribadi.
     */
    public function test_guru_can_attach_photo_to_private_post(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $rina = User::where('email', 'ms.rina@sekolah.test')->firstOrFail();
        $arunaId = Student::where('name', 'Aruna')->value('id');

        $this->actingAs($rina)
            ->post(route('guru.info.store'), [
                'target' => (string) $arunaId,
                'periode' => 'harian',
                'kategori' => 'Perkembangan anak',
                'judul' => 'Foto Aruna di International Day',
                'isi' => 'Aruna tampil sangat percaya diri hari ini.',
                'photos' => [UploadedFile::fake()->image('aruna.png', 600, 600)],
            ])
            ->assertRedirect(route('guru.info'));

        $post = Post::where('target_student_id', $arunaId)
            ->where('judul', 'Foto Aruna di International Day')->firstOrFail();

        $this->assertCount(1, $post->photos);
        $this->assertNull($post->signed_at);
    }

    /**
     * File non-gambar ditolak — info tidak tersimpan.
     */
    public function test_rejects_non_image_uploads(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $rina = User::where('email', 'ms.rina@sekolah.test')->firstOrFail();

        $this->actingAs($rina)
            ->post(route('guru.info.store'), [
                'target' => 'all',
                'periode' => 'harian',
                'kategori' => 'Kegiatan',
                'judul' => 'Coba lampiran',
                'isi' => 'Isi info.',
                'photos' => [UploadedFile::fake()->create('dokumen.txt', 20, 'text/plain')],
            ])
            ->assertSessionHasErrors('photos.0');

        // 16 = 15 post seed + 1 post International Day demo
        $this->assertDatabaseCount('posts', 16);
    }

    /**
     * Maksimal 6 foto per info.
     */
    public function test_rejects_more_than_six_photos(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $rina = User::where('email', 'ms.rina@sekolah.test')->firstOrFail();

        $this->actingAs($rina)
            ->post(route('guru.info.store'), [
                'target' => 'all',
                'periode' => 'harian',
                'kategori' => 'Kegiatan',
                'judul' => 'Coba lampiran',
                'isi' => 'Isi info.',
                'photos' => array_fill(0, 7, UploadedFile::fake()->image('f.jpg', 100, 100)),
            ])
            ->assertSessionHasErrors('photos');
    }
}
