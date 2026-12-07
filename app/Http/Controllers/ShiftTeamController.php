<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EmpData;
use App\Models\Project;
use App\Models\ShiftTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ShiftTeamController extends Controller
{
    public function index(Request $request)
    {
        if (!Schema::hasTable('shift_teams') || !Schema::hasTable('shift_team_members')) {
            return view('shift_teams.index', [
                'teams' => collect(),
                'employees' => collect(),
                'companies' => collect(),
                'projects' => collect(),
                'needsMigration' => true,
            ]);
        }

        $query = ShiftTeam::with(['company', 'project', 'employees.jabatan'])
            ->withCount('employees')
            ->orderBy('name');

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                  ->orWhere('code', 'like', "%{$s}%")
                  ->orWhereHas('employees', fn($eq) => $eq->where('name', 'like', "%{$s}%"));
            });
        }

        $teams = $query->get();
        $employees = EmpData::with(['jabatan', 'project', 'company'])
            ->orderBy('name')
            ->get();
        $companies = Company::orderBy('name')->get();
        $projects = Project::orderBy('name')->get();

        return view('shift_teams.index', [
            'teams' => $teams,
            'employees' => $employees,
            'companies' => $companies,
            'projects' => $projects,
            'needsMigration' => false,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:100',
            'code'        => 'nullable|string|max:50|unique:shift_teams,code',
            'company_id'  => 'nullable|exists:companies,id',
            'project_id'  => 'nullable|exists:projects,id',
            'color'       => 'nullable|string|max:30',
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
            'emp_ids'     => 'nullable|array',
            'emp_ids.*'   => 'exists:emp_data,id',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $code = !empty($validated['code'])
                ? strtoupper(trim($validated['code']))
                : strtoupper(Str::slug($validated['name'], '-'));

            // Ensure code uniqueness if auto-generated
            $baseCode = $code;
            $suffix = 1;
            while (ShiftTeam::where('code', $code)->exists()) {
                $code = $baseCode . '-' . $suffix++;
            }

            $team = ShiftTeam::create([
                'name'        => trim($validated['name']),
                'code'        => $code,
                'company_id'  => $validated['company_id'] ?? null,
                'project_id'  => $validated['project_id'] ?? null,
                'color'       => $validated['color'] ?? 'blue',
                'description' => $validated['description'] ?? null,
                'is_active'   => $request->boolean('is_active', true),
            ]);

            if (!empty($validated['emp_ids'])) {
                $team->employees()->sync($validated['emp_ids']);
            }
        });

        return redirect()->route('shift-teams.index')
            ->with('success', "Tim Shift '{$validated['name']}' berhasil dibuat.");
    }

    public function update(Request $request, ShiftTeam $shiftTeam)
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:100',
            'code'        => 'nullable|string|max:50|unique:shift_teams,code,' . $shiftTeam->id,
            'company_id'  => 'nullable|exists:companies,id',
            'project_id'  => 'nullable|exists:projects,id',
            'color'       => 'nullable|string|max:30',
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
            'emp_ids'     => 'nullable|array',
            'emp_ids.*'   => 'exists:emp_data,id',
        ]);

        DB::transaction(function () use ($shiftTeam, $validated, $request) {
            $shiftTeam->update([
                'name'        => trim($validated['name']),
                'code'        => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : $shiftTeam->code,
                'company_id'  => $validated['company_id'] ?? null,
                'project_id'  => $validated['project_id'] ?? null,
                'color'       => $validated['color'] ?? $shiftTeam->color,
                'description' => $validated['description'] ?? null,
                'is_active'   => $request->boolean('is_active', true),
            ]);

            if ($request->has('sync_members')) {
                $shiftTeam->employees()->sync($validated['emp_ids'] ?? []);
            }
        });

        return redirect()->route('shift-teams.index')
            ->with('success', "Data Tim '{$shiftTeam->name}' berhasil diperbarui.");
    }

    public function syncMembers(Request $request, ShiftTeam $shiftTeam)
    {
        $validated = $request->validate([
            'emp_ids'   => 'nullable|array',
            'emp_ids.*' => 'exists:emp_data,id',
        ]);

        $empIds = $validated['emp_ids'] ?? [];
        $shiftTeam->employees()->sync($empIds);

        return redirect()->route('shift-teams.index')
            ->with('success', "Anggota '{$shiftTeam->name}' berhasil diperbarui (" . count($empIds) . " karyawan).");
    }

    public function destroy(ShiftTeam $shiftTeam)
    {
        $name = $shiftTeam->name;
        $shiftTeam->delete();

        return redirect()->route('shift-teams.index')
            ->with('success', "Tim Shift '{$name}' berhasil dihapus.");
    }
}
