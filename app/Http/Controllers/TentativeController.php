<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Program;
use App\Models\ProgramActivity;
use App\Services\DataEraser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TentativeController extends Controller
{
    public function index(Request $request): View
    {
        $canManage = $request->user()->can('tentative.manage');

        return view('tentative.index', [
            'programs' => Program::withCount('activities')
                ->when(! $canManage, fn ($q) => $q->published())
                ->orderByDesc('start_date')
                ->get(),
            'canManage' => $canManage,
        ]);
    }

    public function show(Request $request, Program $program): View
    {
        $canManage = $request->user()->can('tentative.manage');
        abort_if($program->status !== Program::PUBLISHED && ! $canManage, 404);

        return view('tentative.show', [
            'program' => $program,
            'days' => $program->activities()->get()->groupBy(fn (ProgramActivity $a) => $a->date->toDateString()),
            'canManage' => $canManage,
        ]);
    }

    public function create(): View
    {
        return view('tentative.form', ['program' => new Program(['status' => Program::DRAFT])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $program = Program::create($this->validatedProgram($request) + ['created_by' => $request->user()->id]);
        AuditLog::record('program_created', 'tentative', "Created program {$program->title}");

        return redirect()->route('tentative.show', $program)->with('success', 'Program created. Add the activities below.');
    }

    public function edit(Program $program): View
    {
        return view('tentative.form', ['program' => $program]);
    }

    public function update(Request $request, Program $program): RedirectResponse
    {
        $program->update($this->validatedProgram($request));
        AuditLog::record('program_updated', 'tentative', "Updated program {$program->title}");

        return redirect()->route('tentative.show', $program)->with('success', 'Program updated.');
    }

    public function destroy(Program $program): RedirectResponse
    {
        app(DataEraser::class)->deleteProgram($program);
        AuditLog::record('program_deleted', 'tentative', "Permanently deleted program {$program->title}");

        return redirect()->route('tentative.index')->with('success', 'Program deleted.');
    }

    public function storeActivity(Request $request, Program $program): RedirectResponse
    {
        $data = $this->validatedActivity($request, $program);
        $data['sort_order'] = (int) $program->activities()->whereDate('date', $data['date'])->max('sort_order') + 1;
        $activity = $program->activities()->create($data);

        AuditLog::record('activity_created', 'tentative', "Added \"{$activity->name}\" to {$program->title}");

        return back()->with('success', 'Activity added.');
    }

    public function updateActivity(Request $request, Program $program, ProgramActivity $activity): RedirectResponse
    {
        abort_unless($activity->program_id === $program->id, 404);
        $activity->update($this->validatedActivity($request, $program));
        AuditLog::record('activity_updated', 'tentative', "Updated \"{$activity->name}\" in {$program->title}");

        return back()->with('success', 'Activity updated.');
    }

    public function destroyActivity(Program $program, ProgramActivity $activity): RedirectResponse
    {
        abort_unless($activity->program_id === $program->id, 404);
        $activity->delete();
        AuditLog::record('activity_deleted', 'tentative', "Removed \"{$activity->name}\" from {$program->title}");

        return back()->with('success', 'Activity removed.');
    }

    /**
     * Saves a new order for one day's activities (drag & drop or up/down buttons).
     */
    public function reorder(Request $request, Program $program): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['order' => ['required', 'array', 'max:200'], 'order.*' => ['integer']]);
        $ids = $program->activities()->whereIn('id', $data['order'])->pluck('id')->all();

        DB::transaction(function () use ($data, $ids) {
            foreach (array_values(array_filter($data['order'], fn ($id) => in_array((int) $id, $ids, true))) as $position => $id) {
                ProgramActivity::whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Order saved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedProgram(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'venue' => ['nullable', 'string', 'max:150'],
            'status' => ['required', 'in:draft,published'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedActivity(Request $request, Program $program): array
    {
        return $request->validate([
            'date' => ['required', 'date', 'after_or_equal:'.$program->start_date->toDateString(), 'before_or_equal:'.$program->end_date->toDateString()],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'venue' => ['nullable', 'string', 'max:150'],
            'person_in_charge' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'date.after_or_equal' => 'The date must be within the program dates.',
            'date.before_or_equal' => 'The date must be within the program dates.',
        ]);
    }
}
