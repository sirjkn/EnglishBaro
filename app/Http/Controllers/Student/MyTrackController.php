<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\Track;
use App\Services\LevelAccessService;
use App\Services\RegionPricingService;
use App\Services\TrackUnlockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class MyTrackController extends Controller
{
    /**
     * There's no standalone track overview page: a student goes straight
     * into their course material, landing on whichever level they're
     * currently on (or level 1 if they haven't started).
     */
    public function show(Track $track, LevelAccessService $levelAccess, RegionPricingService $regionPricingService, TrackUnlockService $trackUnlock): RedirectResponse
    {
        // Links like the course page's "Continue" point at the course's entry
        // track, which may be locked for a student placed higher — send them
        // to the track they're actually on instead of a 403.
        if (! $trackUnlock->isUnlocked(Auth::user(), $track)) {
            $current = $trackUnlock->currentTrackInCourse(Auth::user(), $track->course_id);

            return redirect()->route('student.tracks.show', $current)
                ->with('status', "{$track->track_code} is locked. You're currently on {$current->track_code}.");
        }

        $this->authorize('learn', [$track, $regionPricingService->resolveRegion(request())]);

        $enrollment = Auth::user()->enrollments()
            ->where('track_id', $track->id)
            ->where('status', 'active')
            ->first();

        $targetLevel = $enrollment
            ? $this->currentLevelFor($enrollment, $track, $levelAccess)
            : $track->levels()->orderBy('number')->first();

        abort_unless($targetLevel, 404);

        return redirect()->route('student.tracks.level', [$track, $targetLevel]);
    }

    /**
     * Wherever the student actually left off, not just the first unfinished
     * level in order — a student who jumped ahead to a checkpoint level
     * (e.g. level 10) without finishing 1-9 should land back on level 10,
     * not get bounced back to level 1.
     */
    private function currentLevelFor(Enrollment $enrollment, Track $track, LevelAccessService $levelAccess): ?Level
    {
        if ($enrollment->last_viewed_lesson_id) {
            $lastViewedLevel = $enrollment->lastViewedLesson?->section?->level;

            if ($lastViewedLevel && $lastViewedLevel->track_id === $track->id) {
                return $lastViewedLevel;
            }
        }

        $statuses = $levelAccess->statusesFor($enrollment, $track);

        $current = collect($statuses)->first(fn ($status) => $status['unlocked'] && ! $status['completed']);

        return $current['level'] ?? $track->levels()->orderByDesc('number')->first();
    }
}
