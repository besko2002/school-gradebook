<?php

namespace App\Http\Controllers\Admin;

use App\Actions\EnrollmentWorkflows;
use App\Http\Controllers\Controller;
use App\Models\{Classroom, User};
use Illuminate\Http\Request;

class EnrollmentWorkflowController extends Controller
{
    public function previewTransfer(Request $request, Classroom $classroom, EnrollmentWorkflows $workflows)
    {
        [$student, $target, $action] = $this->transferInput($request);
        $preview = $workflows->transferPreview($classroom, $student, $target, $action);

        return view('admin.classes.transfer-preview', [
            'preview' => $preview,
            'source' => $classroom,
        ]);
    }

    public function transfer(Request $request, Classroom $classroom, EnrollmentWorkflows $workflows)
    {
        [$student, $target, $action] = $this->transferInput($request);
        $result = $workflows->transfer($classroom, $student, $target, $action);

        if (!$result['changed']) {
            return redirect()->route('admin.classes.show', $classroom)
                ->with('success', 'No enrollment change was needed. The existing statuses already match the requested outcome.');
        }

        $message = $action === 'withdraw'
            ? "{$student->name} was withdrawn from {$classroom->name}. The original enrollment row and published history are preserved."
            : "{$student->name} was transferred to {$target->name}. The source enrollment is retained as dropped, and published history is unchanged.";

        return redirect()->route('admin.classes.show', $classroom)->with('success', $message);
    }

    public function previewRollover(Request $request, Classroom $classroom, EnrollmentWorkflows $workflows)
    {
        $data = $request->validate([
            'target_class_id' => ['required', 'integer', 'exists:classes,id'],
        ]);
        $target = Classroom::with('academicSemester')->findOrFail($data['target_class_id']);
        $preview = $workflows->rolloverPreview($classroom, $target);

        return view('admin.classes.rollover-preview', [
            'preview' => $preview,
            'source' => $classroom,
        ]);
    }

    public function rollover(Request $request, Classroom $classroom, EnrollmentWorkflows $workflows)
    {
        $data = $request->validate([
            'target_class_id' => ['required', 'integer', 'exists:classes,id'],
        ]);
        $target = Classroom::findOrFail($data['target_class_id']);
        $result = $workflows->rollover($classroom, $target);

        $message = $result['changed'] === 0
            ? 'No rollover changes were needed. No active source enrollment was eligible.'
            : "{$result['changed']} student enrollment(s) rolled into {$target->name}. Source memberships are retained as completed and published history is unchanged.";
        if ($result['blocked'] > 0) {
            $message .= " {$result['blocked']} row(s) were skipped because the destination has an inactive enrollment history.";
        }

        return redirect()->route('admin.classes.show', $classroom)->with('success', $message);
    }

    /**
     * @return array{0: User, 1: ?Classroom, 2: string}
     */
    private function transferInput(Request $request): array
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'action' => ['required', 'in:transfer,withdraw'],
            'destination_class_id' => ['nullable', 'integer', 'required_if:action,transfer', 'exists:classes,id'],
        ]);

        $student = User::whereKey($data['student_id'])->where('role', 'student')->firstOrFail();
        $target = !empty($data['destination_class_id'])
            ? Classroom::findOrFail($data['destination_class_id'])
            : null;

        return [$student, $target, $data['action']];
    }
}
