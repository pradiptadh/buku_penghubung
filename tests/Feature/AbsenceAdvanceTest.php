<?php

namespace Tests\Feature;

use App\Models\AbsenceReport;
use App\Models\Attendance;
use App\Models\SafetyAlert;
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
     * Form tetap tampil meski laporan hari ini sudah dikirim —
     * ortu bisa mengisi laporan lain untuk tanggal berbeda.
     */
    public function test_form_stays_available_after_reporting_today(): void
    {
        // Dafa (Playgroup) sudah punya laporan hari ini dari seeder.
        $dafaReport = AbsenceReport::whereHas('student', fn ($q) => $q->where('name', 'Dafa'))
            ->whereDate('date', today())->firstOrFail();
        $papaDafa = $dafaReport->student->parentUser;

        $response = $this->actingAs($papaDafa)->get(route('ortu.hadir'));
        $response->assertOk();
        $response->assertSee('Hari ini terkirim');      // konfirmasi hari ini
        $response->assertSee('Kirim ke guru');          // form tetap ada

        // Ortu mengajukan izin lain untuk tanggal mendatang — keduanya tersimpan.
        $nextWeek = today()->addDays(9)->toDateString();
        $this->actingAs($papaDafa)
            ->post(route('ortu.absence'), [
                'type' => 'I',
                'note' => 'Mudik lebaran',
                'date' => $nextWeek,
            ])
            ->assertRedirect();

        $this->assertSame(2, AbsenceReport::where('student_id', $dafaReport->student_id)->count());
        $this->assertDatabaseHas('absence_reports', [
            'student_id' => $dafaReport->student_id,
            'date' => today()->addDays(9),
            'note' => 'Mudik lebaran',
        ]);
    }

    /**
     * Kirim ulang untuk tanggal yang sama = memperbarui, bukan menduplikasi.
     */
    public function test_resubmitting_same_date_updates_instead_of_duplicating(): void
    {
        $target = today()->addDays(4)->toDateString();

        $this->actingAs($this->mamaRaka)
            ->post(route('ortu.absence'), ['type' => 'I', 'note' => 'Versi awal', 'date' => $target])
            ->assertRedirect();

        $this->actingAs($this->mamaRaka)
            ->post(route('ortu.absence'), ['type' => 'S', 'note' => 'Versi revisi', 'date' => $target])
            ->assertRedirect();

        $this->assertSame(1, AbsenceReport::where('student_id', $this->mamaRaka->child()->id)
            ->whereDate('date', $target)->count());
        $this->assertDatabaseHas('absence_reports', [
            'student_id' => $this->mamaRaka->child()->id,
            'date' => today()->addDays(4),
            'type' => 'S',
            'note' => 'Versi revisi',
        ]);
    }

    /**
     * Guru tidak sengaja menekan "A" (alarm aktif) → ortu melapor Sakit/Izin
     * lewat tab Kehadiran untuk hari ini: status Alpa TERGANTI dan alarm mati.
     */
    public function test_todays_report_replaces_accidental_alpa_and_resolves_alarm(): void
    {
        $mama = User::where('email', 'mama.maya@sekolah.test')->firstOrFail();
        $child = $mama->child();

        // Simulasi salah tekan: guru mencatat A + alarm aktif.
        Attendance::updateOrCreate(
            ['student_id' => $child->id, 'date' => today()],
            ['status' => 'A'],
        );
        $alert = SafetyAlert::create([
            'student_id' => $child->id,
            'date' => today(),
            'alarm_at' => now(),
        ]);

        $this->actingAs($mama)
            ->post(route('ortu.absence'), [
                'type' => 'S',
                'note' => 'Demam, istirahat di rumah',
                'date' => today()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('toast', 'Kehadiran diperbarui menjadi Sakit · alarm dimatikan');

        $this->assertSame('S', Attendance::whereDate('date', today())
            ->where('student_id', $child->id)->value('status'));

        $fresh = $alert->fresh();
        $this->assertNotNull($fresh->ack_at);
        $this->assertSame('aman', $fresh->ack_type);
        $this->assertSame('S', $fresh->ack_reason);
        $this->assertSame('Demam, istirahat di rumah', $fresh->ack_note);
    }

    /**
     * Ortu sempat menekan "Saya tidak tahu" (DARURAT) saat alarm salah
     * tekan A menyala, lalu sadar anak sakit dan melapor lewat tab
     * Kehadiran: status Alpa terganti DAN eskalasi darurat terselesaikan.
     */
    public function test_todays_report_resolves_pending_darurat_escalation(): void
    {
        $mama = User::where('email', 'mama.maya@sekolah.test')->firstOrFail();
        $child = $mama->child();

        Attendance::updateOrCreate(
            ['student_id' => $child->id, 'date' => today()],
            ['status' => 'A'],
        );
        $alert = SafetyAlert::create([
            'student_id' => $child->id,
            'date' => today(),
            'alarm_at' => now()->subMinutes(10),
            'ack_type' => 'darurat',
            'ack_at' => now()->subMinutes(8),
            'ack_by' => $mama->id,
        ]);

        $this->actingAs($mama)
            ->post(route('ortu.absence'), [
                'type' => 'S',
                'note' => 'Ternyata demam, istirahat di rumah',
                'date' => today()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('toast', 'Kehadiran diperbarui menjadi Sakit · alarm dimatikan');

        $this->assertSame('S', Attendance::whereDate('date', today())
            ->where('student_id', $child->id)->value('status'));

        $fresh = $alert->fresh();
        $this->assertSame('aman', $fresh->ack_type);
        $this->assertSame('S', $fresh->ack_reason);
        $this->assertSame('Ternyata demam, istirahat di rumah', $fresh->ack_note);
    }

    /**
     * Status selain Alpa (mis. Hadir) tidak ditimpa laporan ortu —
     * penimpaan hanya berlaku untuk kesalahan tekan "A".
     */
    public function test_todays_report_does_not_override_non_alpa_status(): void
    {
        $mama = User::where('email', 'mama.maya@sekolah.test')->firstOrFail();
        $child = $mama->child();

        Attendance::updateOrCreate(
            ['student_id' => $child->id, 'date' => today()],
            ['status' => 'H'],
        );

        $this->actingAs($mama)
            ->post(route('ortu.absence'), [
                'type' => 'I',
                'note' => 'Pergi ke dokter gigi',
                'date' => today()->toDateString(),
            ])
            ->assertRedirect();

        // Status kehadiran tetap milik guru; hanya laporan yang tercatat.
        $this->assertSame('H', Attendance::whereDate('date', today())
            ->where('student_id', $child->id)->value('status'));
        $this->assertDatabaseHas('absence_reports', [
            'student_id' => $child->id,
            'date' => today(),
            'type' => 'I',
        ]);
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
