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
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'distinct', 'exists:students,id'],
        ]);

        $updatedCount = $service->promoteStudents($validated['student_ids']);

        if ($updatedCount === 0) {
            return redirect()
                ->route('students-promotion.index')
                ->with('warning', 'Tidak ada data siswa yang diproses (pastikan kelas tujuan sudah tersedia).');
        }

        return redirect()
            ->route('students-promotion.index')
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
