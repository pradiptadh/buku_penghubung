<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostPhoto;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostEditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Guru mengedit info kelasnya — tanda baca ortu direset.
     */
    public function test_guru_can_edit_own_class_post_and_signature_resets(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $post = Post::where('judul', 'Catatan untuk Maya')->firstOrFail();
        $this->assertNotNull($post->signed_at, 'prasyarat: post Maya sudah ditandatangani seeder');

        $this->actingAs($sari)
            ->patch(route('guru.info.update', $post), [
                'target' => (string) $post->target_student_id,
                'periode' => 'harian',
                'kategori' => 'Perkembangan anak',
                'judul' => 'Catatan untuk Maya (diperbarui)',
                'isi' => 'Isi yang diperbarui.',
            ])
            ->assertRedirect(route('guru.info'));

        $fresh = $post->fresh();
        $this->assertSame('Catatan untuk Maya (diperbarui)', $fresh->judul);
        $this->assertSame('Isi yang diperbarui.', $fresh->isi);
        $this->assertNull($fresh->signed_at);
        $this->assertNull($fresh->signed_by);
    }

    /**
     * Guru tidak boleh mengubah info kelas lain.
     */
    public function test_guru_cannot_edit_other_class_post(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $post = Post::where('judul', 'Catatan untuk Aruna')->firstOrFail(); // Playgroup

        $this->actingAs($sari)
            ->patch(route('guru.info.update', $post), [
                'target' => 'all',
                'periode' => 'harian',
                'kategori' => 'Kegiatan',
                'judul' => 'X',
                'isi' => 'Y',
            ])
            ->assertStatus(404);

        $this->assertSame('Catatan untuk Aruna', $post->fresh()->judul);
    }

    /**
     * Menghapus info menghapus juga baris foto-fotonya.
     */
    public function test_guru_can_delete_post_with_photos(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $post = Post::where('judul', 'like', '%International Day%')->firstOrFail();
        $this->assertSame(3, $post->photos->count(), 'prasyarat: post International Day punya 3 foto');

        $this->actingAs($sari)
            ->delete(route('guru.info.destroy', $post))
            ->assertRedirect(route('guru.info'));

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertSame(0, PostPhoto::where('post_id', $post->id)->count());
    }

    /**
     * Hapus satu foto lampiran tanpa menghapus infonya.
     */
    public function test_guru_can_remove_single_photo(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $photo = PostPhoto::firstOrFail();

        $this->actingAs($sari)
            ->delete(route('guru.info.photo.destroy', $photo))
            ->assertRedirect();

        $this->assertDatabaseMissing('post_photos', ['id' => $photo->id]);
        $this->assertDatabaseHas('posts', ['id' => $photo->post_id]);
    }

    /**
     * Edit bisa menambah foto baru (total tetap maksimal 6).
     */
    public function test_edit_can_add_photos(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $post = Post::where('judul', 'Catatan untuk Maya')->firstOrFail();

        $this->actingAs($sari)
            ->patch(route('guru.info.update', $post), [
                'target' => (string) $post->target_student_id,
                'periode' => 'harian',
                'kategori' => 'Perkembangan anak',
                'judul' => 'Foto Maya di International Day',
                'isi' => 'Maya tampil percaya diri.',
                'photos' => [UploadedFile::fake()->image('maya.png', 600, 600)],
            ])
            ->assertRedirect(route('guru.info'));

        $this->assertSame(1, $post->fresh()->photos->count());
    }
}
