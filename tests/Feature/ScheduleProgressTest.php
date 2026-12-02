<?php

namespace Tests\Feature;

use App\Models\ClassRoom;
use App\Models\ScheduleProgress;
use App\Models\ScheduleSlot;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleProgressTest extends TestCase
{
    use RefreshDatabase;

    private function todaySlotFor(string $className): ScheduleSlot
    {
        $todayDow = today()->isWeekday() ? today()->dayOfWeekIso : 1;

        return ScheduleSlot::where('class_id', ClassRoom::where('name', $className)->value('id'))
            ->where('day', $todayDow)->orderBy('start_time')->firstOrFail();
    }

    /**
     * Ketuk ✓ = selesai; ketuk lagi = batal (paritas toggle).
     */
    public function test_guru_toggles_progress_on_and_off(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $slot = $this->todaySlotFor('Kindy 2 Matahari');

        // Seeder menandai semua slot Kindy 2 → toggle pertama = batal.
        $this->actingAs($sari)->post(route('guru.jadwal.progress', $slot))->assertRedirect();
        $this->assertSame(0, ScheduleProgress::whereDate('date', today())
            ->where('schedule_slot_id', $slot->id)->count());

        // Toggle kedua = selesai lagi.
        $this->actingAs($sari)->post(route('guru.jadwal.progress', $slot))->assertRedirect();
        $this->assertSame(1, ScheduleProgress::whereDate('date', today())
            ->where('schedule_slot_id', $slot->id)->count());
    }

    /**
     * Guru tidak boleh menandai jadwal kelas lain.
     */
    public function test_guru_cannot_toggle_other_class_slot(): void
    {
        $this->seed(DatabaseSeeder::class);

        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();
        $slot = $this->todaySlotFor('Playgroup Bintang');

        $this->actingAs($sari)
            ->post(route('guru.jadwal.progress', $slot))
            ->assertForbidden();
    }

    /**
     * Ortu melihat kegiatan yang sudah selesai di jadwal anaknya.
     */
    public function test_ortu_sees_completed_activities_on_jadwal(): void
    {
        $this->seed(DatabaseSeeder::class);

        $mama = User::where('email', 'mama.maya@sekolah.test')->firstOrFail();

        $response = $this->actingAs($mama)->get(route('ortu.jadwal'));
        $response->assertOk();
        $response->assertSee('Selesai');
    }

    /**
     * Beranda ortu menampilkan kartu progres kegiatan hari ini.
     */
    public function test_ortu_beranda_shows_activity_progress_card(): void
    {
        $this->seed(DatabaseSeeder::class);

        $mama = User::where('email', 'mama.maya@sekolah.test')->firstOrFail();

        $response = $this->actingAs($mama)->get(route('ortu.beranda'));
        $response->assertOk();
        $response->assertSee('Kegiatan hari ini');
        $response->assertSee('selesai');
    }

    /**
     * "Tandai semua selesai" melengkapi sisa kegiatan hari itu.
     */
    public function test_progress_all_marks_remaining_activities(): void
    {
        $this->seed(DatabaseSeeder::class);

        $dewi = User::where('email', 'ms.dewi@sekolah.test')->firstOrFail();

        $this->actingAs($dewi)
            ->post(route('guru.jadwal.progressAll'))
            ->assertRedirect();

        // Seed: pg 2 + k1 3 + k2 6 = 11; Kindy 1 ditambah 3 → 14.
        $this->assertDatabaseCount('schedule_progress', 14);
    }
}
