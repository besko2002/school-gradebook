<?php

namespace App\Http\Controllers;

use App\Models\ClassAnnouncement;
use App\Models\Classroom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ClassAnnouncementController extends Controller
{
    public function teacherIndex(Request $request): View
    {
        $teacherId = $request->user()->id;
        $classrooms = Classroom::where('teacher_id', $teacherId)->orderBy('name')->get();

        $announcements = $this->feed()
            ->whereHas('classroom', fn (Builder $query) => $query->where('teacher_id', $teacherId))
            ->simplePaginate(15);

        return view('announcements.index', compact('classrooms', 'announcements'));
    }

    public function studentIndex(Request $request): View
    {
        $studentId = $request->user()->id;
        $announcements = $this->feed()
            ->whereHas('classroom.enrollments', fn (Builder $query) => $query
                ->where('student_id', $studentId)->where('status', 'active'))
            ->simplePaginate(15);

        return view('announcements.index', compact('announcements'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $classroom = Classroom::whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
            abort_unless($classroom->teacher_id === $request->user()->id, 403);

            $announcement = new ClassAnnouncement([
                'author_id' => $request->user()->id,
                'title' => $data['title'],
                'body' => $data['body'],
            ]);
            $announcement->classroom()->associate($classroom);
            $announcement->save();
        });

        return redirect()->route('teacher.announcements.index')->with('success', 'Announcement posted.');
    }

    private function feed(): Builder
    {
        return ClassAnnouncement::with(['classroom', 'author'])->latest('id');
    }
}
