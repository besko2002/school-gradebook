<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Support\ClassAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LearningController extends Controller
{
    public function index(Request $request, Classroom $classroom)
    {
        $teacher = $request->user()->role === 'teacher';
        $teacher ? ClassAccess::teacher($request->user(), $classroom) : ClassAccess::student($request->user(), $classroom);
        return view('learning.index', [
            'classroom' => $classroom,
            'teacher' => $teacher,
            'lessons' => Lesson::where('class_id', $classroom->id)->when(!$teacher, fn ($q) => $q->whereNotNull('published_at'))->latest()->get(),
            'quizzes' => Quiz::where('class_id', $classroom->id)->when(!$teacher, fn ($q) => $q->whereNotNull('published_at'))->latest()->get(),
            'completed' => DB::table('lesson_completions')->where('student_id', $request->user()->id)->pluck('lesson_id')->all(),
        ]);
    }

    public function create(Request $request, Classroom $classroom)
    {
        ClassAccess::teacher($request->user(), $classroom);
        return view('learning.lesson-form', ['classroom' => $classroom, 'lesson' => new Lesson]);
    }

    public function store(Request $request, Classroom $classroom)
    {
        ClassAccess::teacher($request->user(), $classroom);
        $data = $this->validated($request);
        $lesson = new Lesson(['class_id' => $classroom->id, 'created_by' => $request->user()->id]);
        $this->saveLesson($request, $classroom, $lesson, $data);
        return redirect()->route('learning.index', $classroom)->with('success', 'Lesson saved as draft.');
    }

    public function edit(Request $request, Lesson $lesson)
    {
        ClassAccess::teacher($request->user(), $lesson->classroom);
        return view('learning.lesson-form', ['lesson' => $lesson, 'classroom' => $lesson->classroom]);
    }

    public function update(Request $request, Lesson $lesson)
    {
        ClassAccess::teacher($request->user(), $lesson->classroom);
        $this->saveLesson($request, $lesson->classroom, $lesson, $this->validated($request));
        return redirect()->route('learning.index', $lesson->classroom)->with('success', 'Lesson updated.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255', 'body' => 'required|string|max:100000',
            'attachment' => 'nullable|file|mimes:pdf,txt,png,jpg,jpeg|max:10240',
        ]);
    }

    private function saveLesson(Request $request, Classroom $classroom, Lesson $lesson, array $data): void
    {
        $newPath = null;
        try {
            if ($request->hasFile('attachment')) {
                $newPath = $request->file('attachment')->store('lessons', 'materials');
            }
            $oldPath = DB::transaction(function () use ($request, $classroom, $lesson, $data, $newPath) {
                $lockedClass = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
                ClassAccess::teacher($request->user(), $lockedClass);
                $lesson = $lesson->exists ? $lesson->refresh() : $lesson;
                $oldPath = $lesson->attachment_path;
                $lesson->fill(['title' => $data['title'], 'body' => $data['body']]);
                if ($newPath) {
                    $lesson->attachment_path = $newPath;
                    $lesson->attachment_name = basename($request->file('attachment')->getClientOriginalName());
                }
                $lesson->save();

                return $oldPath;
            });
        } catch (\Throwable $error) {
            if ($newPath) Storage::disk('materials')->delete($newPath);
            throw $error;
        }
        if ($newPath && $oldPath) Storage::disk('materials')->delete($oldPath);
    }

    public function publish(Request $request, Lesson $lesson)
    {
        DB::transaction(function () use ($request, $lesson) {
            $classroom = Classroom::whereKey($lesson->class_id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher($request->user(), $classroom);
            $lesson->update(['published_at' => $lesson->published_at ?? now()]);
        });
        return back()->with('success', 'Lesson published.');
    }

    private function authorizeRead(Request $request, Lesson $lesson): void
    {
        if ($request->user()->role === 'teacher') {
            ClassAccess::teacher($request->user(), $lesson->classroom);
        } else {
            ClassAccess::student($request->user(), $lesson->classroom);
            abort_unless($lesson->published_at, 404);
        }
    }

    public function show(Request $request, Lesson $lesson)
    {
        $this->authorizeRead($request, $lesson);
        return view('learning.lesson', ['lesson' => $lesson]);
    }

    public function download(Request $request, Lesson $lesson)
    {
        $this->authorizeRead($request, $lesson);
        abort_unless($lesson->attachment_path && Storage::disk('materials')->exists($lesson->attachment_path), 404);
        return Storage::disk('materials')->download($lesson->attachment_path, $lesson->attachment_name, [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function complete(Request $request, Lesson $lesson)
    {
        ClassAccess::student($request->user(), $lesson->classroom);
        abort_unless($lesson->published_at, 404);
        DB::table('lesson_completions')->insertOrIgnore([
            'lesson_id' => $lesson->id, 'student_id' => $request->user()->id, 'completed_at' => now()->toIso8601String(),
        ]);
        return redirect()->route('learning.index', $lesson->classroom)->with('success', 'Lesson complete.');
    }
}
