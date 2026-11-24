<?php

namespace App\Http\Controllers\Admin;

use App\Actions\GuardianAccess;
use App\Http\Controllers\Controller;
use App\Models\{Guardian, GuardianStudentLink, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GuardianController extends Controller
{
    public function index()
    {
        return view('admin.guardians.index', [
            'guardians' => Guardian::withCount(['links' => fn ($q) => $q->whereNull('revoked_at')])->orderBy('name')->get(),
            'students' => User::where('role', 'student')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:guardians,email',
            'student_ids' => 'required|array|min:1|max:100',
            'student_ids.*' => 'required|integer|distinct|exists:users,id,role,student',
        ]);
        $guardian = DB::transaction(function () use ($request, $data) {
            $guardian = Guardian::create(['name' => $data['name'], 'email' => $data['email']]);
            foreach ($data['student_ids'] as $id) {
                GuardianStudentLink::create(['guardian_id' => $guardian->id, 'student_id' => $id, 'linked_by' => $request->user()->id]);
            }
            return $guardian;
        });
        return redirect()->route('admin.guardians.show', $guardian)->with('success', 'Guardian linked. Issue an access link below.');
    }

    public function show(Guardian $guardian)
    {
        return view('admin.guardians.show', [
            'guardian' => $guardian->load('links.student'),
            'students' => User::where('role', 'student')->orderBy('name')->get(),
        ]);
    }

    public function link(Request $request, Guardian $guardian)
    {
        $data = $request->validate(['student_id' => 'required|integer|exists:users,id,role,student']);
        DB::transaction(function () use ($request, $guardian, $data) {
            Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            GuardianStudentLink::updateOrCreate(['guardian_id' => $guardian->id, 'student_id' => $data['student_id']],
                ['linked_by' => $request->user()->id, 'revoked_at' => null]);
        });
        return back()->with('success', 'Student link active.');
    }

    public function unlink(Guardian $guardian, GuardianStudentLink $link)
    {
        abort_unless($link->guardian_id === $guardian->id, 404);
        DB::transaction(function () use ($guardian, $link) {
            Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            $link->update(['revoked_at' => $link->revoked_at ?? now()]);
        });
        return back()->with('success', 'Student link revoked. Existing guardian sessions cannot open this student’s reports.');
    }

    public function issue(Request $request, Guardian $guardian, GuardianAccess $access)
    {
        $data = $request->validate(['days' => 'required|integer|min:1|max:90']);
        $token = $access->issue($guardian, (int) $data['days'], $request->user()->id);
        // Render directly: never persist the raw link/token in a DB or flash session.
        return response()->view('admin.guardians.link-issued', [
            'guardian' => $guardian->fresh(), 'accessUrl' => route('guardian.access', $token),
        ]);
    }

    public function revoke(Guardian $guardian, GuardianAccess $access)
    {
        $access->revoke($guardian);
        return redirect()->route('admin.guardians.show', $guardian)->with('success', 'Guardian access revoked. All existing guardian sessions are blocked.');
    }
}
