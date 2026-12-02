<?php

namespace App\Http\Controllers;

use App\Models\ScheduleProgress;
use App\Models\ScheduleSlot;
use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ScheduleController extends Controller
{
    /**
     * Tab Jadwal guru — lihat & edit per hari, plus checklist progres
     * kegiatan hari ini (gaya EdLink: ortu tahu sedang/ sudah berjalan).
     */
    public function indexForTeacher(Request $request): View
    {
        $class = Teacher::with('class.schedule')->where('user_id', auth()->id())->firstOrFail()->class;

        [$day, $slots, $editing] = $this->resolve($request, $class->id);
        [$isToday, $progress] = $this->progressForToday($slots, $day);

        return view('guru.jadwal', compact('class', 'day', 'slots', 'editing', 'isToday', 'progress'));
    }

    /**
     * Guru menandai satu kegiatan selesai / batal (checklist).
     */
    public function toggleProgress(Request $request, ScheduleSlot $slot): RedirectResponse
    {
        $classId = Teacher::where('user_id', auth()->id())->value('class_id');
        abort_unless($slot->class_id === $classId, 403);
        abort_unless($slot->day === $this->todayDow(), 403);

        $row = ScheduleProgress::whereDate('date', today())->where('schedule_slot_id', $slot->id)->first();

        if ($row !== null) {
            $row->delete();

            return back()->with('toast', 'Tanda selesai dibatalkan');
        }

        ScheduleProgress::create([
            'schedule_slot_id' => $slot->id,
            'date' => today(),
            'marked_by' => $request->user()->id,
            'marked_at' => now(),
        ]);

        return back()->with('toast', 'Kegiatan ditandai selesai');
    }

    /**
     * Tandai semua kegiatan hari ini selesai sekaligus.
     */
    public function progressAll(): RedirectResponse
    {
        $classId = Teacher::where('user_id', auth()->id())->value('class_id');
        $slots = ScheduleSlot::where('class_id', $classId)->where('day', $this->todayDow())->get();

        $existing = ScheduleProgress::whereDate('date', today())
            ->whereIn('schedule_slot_id', $slots->pluck('id'))
            ->pluck('schedule_slot_id');

        $n = 0;
        foreach ($slots as $slot) {
            if (! $existing->contains($slot->id)) {
                ScheduleProgress::create([
                    'schedule_slot_id' => $slot->id,
                    'date' => today(),
                    'marked_by' => auth()->id(),
                    'marked_at' => now(),
                ]);
                $n++;
            }
        }

        return back()->with('toast', $n > 0 ? "$n kegiatan ditandai selesai" : 'Semua kegiatan sudah selesai');
    }

    /**
     * Simpan jadwal satu hari: array jam[] & kegiatan[] (paritas jSave).
     */
    public function store(Request $request, int $day): RedirectResponse
    {
        $classId = Teacher::where('user_id', auth()->id())->value('class_id');
        abort_unless($classId !== null && $day >= 1 && $day <= 5, 404);

        $data = $request->validate([
            'jam' => ['required', 'array'],
            'jam.*' => ['nullable', 'date_format:H:i'],
            'kegiatan' => ['required', 'array'],
            'kegiatan.*' => ['nullable', 'string', 'max:80'],
        ]);

        $rows = [];
        foreach ($data['jam'] as $i => $jam) {
            $kegiatan = trim((string) ($data['kegiatan'][$i] ?? ''));
            if (! $jam && $kegiatan === '') {
                continue;
            }
            abort_unless($jam && $kegiatan !== '', 422, 'Setiap baris perlu jam dan kegiatan');
            $rows[] = ['jam' => $jam, 'kegiatan' => $kegiatan];
        }

        usort($rows, fn ($a, $b) => strcmp($a['jam'], $b['jam']));

        ScheduleSlot::where('class_id', $classId)->where('day', $day)->delete();
        foreach ($rows as $pos => $row) {
            ScheduleSlot::create([
                'class_id' => $classId,
                'day' => $day,
                'start_time' => $row['jam'],
                'activity' => $row['kegiatan'],
                'position' => $pos,
            ]);
        }

        return redirect()->route('guru.jadwal', ['day' => $day])
            ->with('toast', 'Jadwal tersimpan — orang tua melihat versi baru');
    }

    /**
     * Jadwal read-only untuk ortu, lengkap dengan status kegiatan hari ini.
     */
    public function showForParent(Request $request): View
    {
        $child = auth()->user()->child();
        abort_unless($child !== null, 403);

        [$day, $slots, $editing] = $this->resolve($request, $child->class_id);
        [$isToday, $progress] = $this->progressForToday($slots, $day);

        $runningSlotId = null;
        if ($isToday) {
            $now = now()->format('H:i:s');
            foreach ($slots as $slot) {
                if (! $progress->has($slot->id) && $slot->start_time <= $now) {
                    $runningSlotId = $slot->id;
                }
            }
        }

        return view('ortu.jadwal', [
            'class' => $child->class,
            'day' => $day,
            'slots' => $slots,
            'isToday' => $isToday,
            'progress' => $progress,
            'runningSlotId' => $runningSlotId,
        ]);
    }

    /**
     * @return array{0: int, 1: Collection<int, ScheduleSlot>, 2: bool}
     */
    private function resolve(Request $request, int $classId): array
    {
        $day = (int) ($request->query('day', $this->todayDow()));
        $day = ($day >= 1 && $day <= 5) ? $day : 1;

        $slots = ScheduleSlot::where('class_id', $classId)->where('day', $day)
            ->orderBy('start_time')->orderBy('position')->get();

        return [$day, $slots, $request->boolean('edit')];
    }

    /**
     * Progres kegiatan hari ini untuk hari yang sedang ditampilkan.
     *
     * @param  Collection<int, ScheduleSlot>  $slots
     * @return array{0: bool, 1: Collection<int, ScheduleProgress>}
     */
    private function progressForToday(Collection $slots, int $day): array
    {
        if ($day !== $this->todayDow() || $slots->isEmpty()) {
            return [false, collect()];
        }

        $progress = ScheduleProgress::whereDate('date', today())
            ->whereIn('schedule_slot_id', $slots->pluck('id'))
            ->get()->keyBy('schedule_slot_id');

        return [true, $progress];
    }

    private function todayDow(): int
    {
        return today()->isWeekday() ? today()->dayOfWeekIso : 1;
    }

    /**
     * Jam masuk kelas hari ini (slot pertama; fallback 07.30) — paritas startTs().
     */
    public static function startTs(int $classId): Carbon
    {
        $first = ScheduleSlot::where('class_id', $classId)->where('day', today()->isWeekday() ? today()->dayOfWeekIso : 1)
            ->orderBy('start_time')->value('start_time');

        return today()->setTimeFromTimeString(substr((string) $first, 0, 5) ?: '07:30');
    }
}
