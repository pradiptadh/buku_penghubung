<?php

namespace App\Http\Controllers;

use App\Models\AbsenceReport;
use App\Models\Attendance;
use App\Models\Pickup;
use App\Models\Post;
use App\Models\SafetyAlert;
use App\Models\ScheduleProgress;
use App\Models\ScheduleSlot;
use App\Models\Student;
use App\Services\MetricsService;
use App\Support\Tgl;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class OrtuController extends Controller
{
    /**
     * Beranda ortu — paritas ortuBeranda().
     */
    public function beranda(): View
    {
        $child = auth()->user()->child();
        abort_unless($child !== null, 403);

        $child->load(['class.teachers.user', 'parentUser']);

        $alert = SafetyAlert::whereDate('date', today())->where('student_id', $child->id)->first();
        $pickup = Pickup::whereDate('date', today())->where('student_id', $child->id)->first()
            ?? new Pickup(['status' => 'belajar']);

        $hadir = Attendance::whereDate('date', today())->where('student_id', $child->id)->value('status');

        $wajib = Post::with(['teacher', 'photos'])->where('class_id', $child->class_id)
            ->where('target_student_id', $child->id)->whereNull('signed_at')
            ->orderByDesc('created_at')->get();

        $infoHariIni = Post::with(['teacher', 'photos'])->where('class_id', $child->class_id)
            ->massal()->whereDate('created_at', today())
            ->orderByDesc('created_at')->get();

        // Progres kegiatan hari ini (checklist guru, gaya EdLink)
        [$jadwalHariIni, $jadwalDone, $berjalan, $berikutnya] = $this->scheduleToday($child);

        // Paritas prototipe: beranda hanya menandai info hari ini sebagai dilihat
        PostController::markSeen($child, true);

        return view('ortu.beranda', [
            'child' => $child,
            'guru' => $child->class->teachers->first()?->user,
            'alert' => $alert,
            'pickup' => $pickup,
            'hadir' => $hadir,
            'wajib' => $wajib,
            'infoHariIni' => $infoHariIni,
            'jadwalHariIni' => $jadwalHariIni,
            'jadwalDone' => $jadwalDone,
            'berjalan' => $berjalan,
            'berikutnya' => $berikutnya,
        ]);
    }

    /**
     * Kegiatan hari ini untuk kartu progres di beranda.
     *
     * @return array{0: Collection<int, ScheduleSlot>, 1: int, 2: ?ScheduleSlot, 3: ?ScheduleSlot}
     */
    private function scheduleToday(Student $child): array
    {
        if (! today()->isWeekday()) {
            return [collect(), 0, null, null];
        }

        $slots = ScheduleSlot::where('class_id', $child->class_id)
            ->where('day', today()->dayOfWeekIso)->orderBy('start_time')->get();

        if ($slots->isEmpty()) {
            return [$slots, 0, null, null];
        }

        $selesaiIds = ScheduleProgress::whereDate('date', today())
            ->whereIn('schedule_slot_id', $slots->pluck('id'))
            ->get()->keyBy('schedule_slot_id');

        $berjalan = null;
        $berikutnya = null;
        $now = now()->format('H:i:s');
        foreach ($slots as $slot) {
            if ($selesaiIds->has($slot->id)) {
                continue;
            }
            if ($slot->start_time <= $now) {
                $berjalan = $slot;
            } elseif ($berikutnya === null) {
                $berikutnya = $slot;
            }
        }

        return [$slots, $selesaiIds->count(), $berjalan, $berikutnya];
    }

    /**
     * Tab Info ortu — semua info kelas anak + tandai dilihat.
     */
    public function info(Request $request): View
    {
        $child = auth()->user()->child();
        abort_unless($child !== null, 403);

        $filter = $request->query('filter', 'semua');

        $posts = Post::with(['teacher', 'photos'])->where('class_id', $child->class_id)
            ->where(fn ($q) => $q->massal()->orWhere('target_student_id', $child->id))
            ->when($filter === 'pribadi', fn ($q) => $q->pribadi())
            ->when(in_array($filter, PostController::PERIODE, true),
                fn ($q) => $q->where('periode', $filter)->massal())
            ->orderByDesc('created_at')->get();

        PostController::markSeen($child);

        return view('ortu.info', ['child' => $child, 'posts' => $posts, 'filter' => $filter]);
    }

    /**
     * Tab Kehadiran ortu — riwayat 6 hari + lapor tidak masuk
     * (hari ini maupun tanggal mendatang, mis. izin seminggu ke depan).
     */
    public function hadir(): View
    {
        $child = auth()->user()->child();
        abort_unless($child !== null, 403);

        $days = MetricsService::lastSchoolDays(6);
        $byDate = Attendance::where('student_id', $child->id)
            ->whereIn('date', $days)->get()->keyBy(
                fn ($a) => $a->date->toDateString()
            );

        $report = AbsenceReport::whereDate('date', today())->where('student_id', $child->id)->first();

        $upcoming = AbsenceReport::where('student_id', $child->id)
            ->where('date', '>', today())->orderBy('date')->get();

        return view('ortu.hadir', [
            'child' => $child,
            'days' => $days,
            'byDate' => $byDate,
            'report' => $report,
            'upcoming' => $upcoming,
            'minDate' => today()->toDateString(),
            'maxDate' => today()->addDays(30)->toDateString(),
        ]);
    }

    /**
     * Lapor tidak masuk — hari ini atau tanggal mendatang (paritas absence() +
     * permintaan: izin bisa diajukan sebelum hari H, maks. 30 hari ke depan).
     */
    public function absence(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:S,I'],
            'note' => ['required', 'string', 'max:100'],
            'date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:today+30 days'],
        ]);

        $child = $request->user()->child();
        abort_unless($child !== null, 403);

        // Carbon (bukan string) supaya binding WHERE updateOrCreate konsisten
        // dengan nilai tersimpan di MySQL maupun SQLite (paritas kolom date).
        $date = Carbon::parse($data['date'])->startOfDay();

        AbsenceReport::updateOrCreate(
            ['student_id' => $child->id, 'date' => $date],
            ['type' => $data['type'], 'note' => $data['note'], 'reported_at' => now()],
        );

        $toast = $date->isToday()
            ? 'Laporan terkirim ke guru'
            : 'Laporan '.Tgl::panjang($date).' terkirim ke guru — sampai jumpa saat anak kembali';

        // Salah tekan "A" oleh guru: laporan ortu untuk HARI INI menggantikan
        // status Alpa (paritas safeOk) dan menyelesaikan alarm — termasuk
        // eskalasi DARURAT ("tidak tahu keberadaan anak") yang belum selesai.
        if ($date->isToday()) {
            $current = Attendance::whereDate('date', today())->where('student_id', $child->id)->first();

            if ($current && $current->status === 'A') {
                $current->update(['status' => $data['type']]);

                $alert = SafetyAlert::whereDate('date', today())
                    ->where('student_id', $child->id)
                    ->where(fn ($q) => $q->whereNull('ack_at')->orWhere('ack_type', 'darurat'))
                    ->first();

                if ($alert) {
                    $alert->update([
                        'ack_type' => 'aman',
                        'ack_reason' => $data['type'],
                        'ack_note' => $data['note'],
                        'ack_by' => $request->user()->id,
                        'ack_at' => now(),
                    ]);
                }

                $toast = 'Kehadiran diperbarui menjadi '.['S' => 'Sakit', 'I' => 'Izin'][$data['type']]
                    .($alert !== null ? ' · alarm dimatikan' : '');
            }
        }

        return back()->with('toast', $toast);
    }

    /**
     * Batalkan laporan izin mendatang (sebelum hari H tiba).
     */
    public function cancelAbsence(AbsenceReport $report): RedirectResponse
    {
        $child = auth()->user()->child();
        abort_unless($child !== null && $report->student_id === $child->id, 403);
        abort_unless($report->date->isFuture(), 403, 'Laporan hari ini tidak bisa dibatalkan');

        $tanggal = Tgl::panjang($report->date);
        $report->delete();

        return back()->with('toast', 'Laporan '.$tanggal.' dibatalkan');
    }
}
