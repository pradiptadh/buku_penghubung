<?php

namespace Tests\Feature;

use App\Models\AbsenceReport;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenceAdvanceTest extends TestCase
{
    use RefreshDatabase;

    private User $mamaRaka;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->mamaRaka = User::where('email', 'mama.raka@sekolah.test')->firstOrFail();
    }

    /**
     * Ortu mengajukan izin seminggu ke depan — tersimpan pada tanggal itu
     * (bukan hari ini) dan muncul di daftar "Laporan mendatang".
     */
    public function test_parent_can_report_absence_for_a_future_date(): void
    {
        $target = today()->addDays(7);

        $this->actingAs($this->mamaRaka)
            ->post(route('ortu.absence'), [
                'type' => 'I',
                'note' => 'Menghadiri pernikahan keluarga',
                'date' => $target->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('absence_reports', [
            'student_id' => $this->mamaRaka->child()->id,
            'date' => $target,
            'type' => 'I',
            'note' => 'Menghadiri pernikahan keluarga',
        ]);
    }

    /**
     * Laporan mendatang tampil untuk orang tua dan bisa dibatalkan.
     */
    public function test_upcoming_report_is_listed_and_cancellable(): void
    {
        // Seeder: Raka izin 3 hari ke depan.
        $report = AbsenceReport::whereHas('student', fn ($q) => $q->where('name', 'Raka'))
            ->where('date', '>', today())->firstOrFail();

        $this->actingAs($this->mamaRaka)
            ->get(route('ortu.hadir'))
            ->assertOk()
            ->assertSee('Laporan mendatang');

        $this->actingAs($this->mamaRaka)
            ->post(route('ortu.absence.cancel', $report))
            ->assertRedirect();

        $this->assertDatabaseMissing('absence_reports', ['id' => $report->id]);
    }

    /**
     * Guru melihat izin mendatang di tab kehadiran — tahu sebelum hari H.
     */
    public function test_guru_sees_upcoming_absences(): void
    {
        $sari = User::where('email', 'ms.sari@sekolah.test')->firstOrFail();

        $this->actingAs($sari)
            ->get(route('guru.kehadiran'))
            ->assertOk()
            ->assertSee('Izin yang akan datang')
            ->assertSee('Raka');
    }

    /**
     * Tanggal lampau dan lebih dari 30 hari ke depan ditolak.
     */
    public function test_rejects_past_and_far_future_dates(): void
    {
        $yesterday = today()->subDay();
        $far = today()->addDays(31);

        $this->actingAs($this->mamaRaka)
            ->post(route('ortu.absence'), ['type' => 'I', 'note' => 'X', 'date' => $yesterday->toDateString()])
            ->assertSessionHasErrors('date');

        $this->actingAs($this->mamaRaka)
            ->post(route('ortu.absence'), ['type' => 'I', 'note' => 'X', 'date' => $far->toDateString()])
            ->assertSessionHasErrors('date');
    }

    /**
     * Laporan hari ini tidak bisa dibatalkan (sudah berjalan).
     */
    public function test_today_report_cannot_be_cancelled(): void
    {
        $dafa = AbsenceReport::whereHas('student', fn ($q) => $q->where('name', 'Dafa'))
            ->whereDate('date', today())->firstOrFail();
        $papaDafa = $dafa->student->parentUser;

        $this->actingAs($papaDafa)
            ->post(route('ortu.absence.cancel', $dafa))
            ->assertStatus(403);

        $this->assertDatabaseHas('absence_reports', ['id' => $dafa->id]);
    }
}
