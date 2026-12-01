<?php

namespace App\Http\Controllers;

use App\Models\Major;
use App\Models\SchoolProfile;
use App\Services\StudentPromotionService;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class StudentPromotionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, StudentPromotionService $service)
    {
        $schoolProfile = SchoolProfile::first();
        $data  = $service->getPromotionPreview($request?->search, $request?->major, $request?->level);
        $majors = Major::all();
        // dd($data['students']);
        return view(
            'student-promotion.index',
            [
                'majors' => $majors,
                'promotions' => $data['students'],
                'summary' => $data['summary'],
                'schoolProfile' => $schoolProfile
            ]
        );
    }

    public function promote(Request $request, StudentPromotionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'select_all_filtered' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'major' => ['nullable'],
            'level' => ['nullable'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'distinct', 'exists:students,id'],
        ]);

        $selectAllFiltered = $request->boolean('select_all_filtered');

        $studentIds = $selectAllFiltered
            ? $service->getEligibleStudentIds(
                $validated['search'] ?? null,
                $validated['major'] ?? null,
                $validated['level'] ?? null
            )
            : ($validated['student_ids'] ?? []);

        if (empty($studentIds)) {
            return redirect()
                ->route('students-promotion.index', $request->only(['search', 'major', 'level']))
                ->with('warning', 'Pilih minimal satu siswa yang siap diproses.');
        }

        $updatedCount = $service->promoteStudents($studentIds);

        if ($updatedCount === 0) {
            return redirect()
                ->route('students-promotion.index', $request->only(['search', 'major', 'level']))
                ->with('warning', 'Tidak ada data siswa yang diproses (pastikan kelas tujuan sudah tersedia).');
        }

        return redirect()
            ->route('students-promotion.index', $request->only(['search', 'major', 'level']))
            ->with('success', "{$updatedCount} data siswa berhasil diproses.");
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
